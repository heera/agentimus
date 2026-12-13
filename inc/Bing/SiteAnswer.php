<?php
/**
 * What this site answers TODAY at the addresses Bing flags.
 *
 * Bing's crawl-issues list is its last word on a page, and that word can be
 * weeks old: on the site this was built on, one of two "404" pages had been
 * answering 200 for five weeks — Bing simply had not come back. Listing it as
 * broken would send the owner to fix a page that works. So each flagged page
 * is asked once, by the site itself, what it answers now; the card can then
 * tell "still broken" from "fixed, Bing hasn't looked again".
 *
 * @package Agentimus
 */

namespace Agentimus\Bing;

defined( 'ABSPATH' ) || exit;

/**
 * Asks this site about its own flagged pages.
 */
class SiteAnswer {

	/**
	 * @var int The most pages asked about in one poll.
	 *
	 * The Refresh button is a poll and runs inside one request, so the worst
	 * case (every ask timing out) has to stay well inside it. Pages past the
	 * budget keep their last answer and are asked first next time.
	 */
	const BUDGET = 10;

	/** @var int Seconds one ask may take. */
	const TIMEOUT = 4;

	/**
	 * Stamp each flagged page with this site's current answer.
	 *
	 * Redirect rows are left alone — they are not problems, so there is
	 * nothing to confirm. Every other row carries `now` (the HTTP code this
	 * site answered; 0 = not known) and `nowAt` (when it was asked; 0 = never).
	 * A row keeps its previous answer until its turn comes round again, and
	 * the rows asked longest ago go first.
	 *
	 * @param array $rows     Fresh rows from {@see Client::crawl_issues()}.
	 * @param array $previous The rows stored by the last poll.
	 * @return array The rows, each non-redirect one carrying now + nowAt.
	 */
	public static function annotate( array $rows, array $previous ) {
		$before = array();
		foreach ( $previous as $row ) {
			if ( is_array( $row ) && isset( $row['url'] ) ) {
				$before[ (string) $row['url'] ] = $row;
			}
		}

		$queue = array();
		foreach ( $rows as $i => $row ) {
			if ( Summary::is_redirect( (int) $row['code'] ) ) {
				continue;
			}
			$old = isset( $before[ (string) $row['url'] ] ) ? $before[ (string) $row['url'] ] : array();
			// An answer is only carried while Bing's own verdict is unchanged:
			// if Bing now reports a different code, the old comparison is about
			// a different situation.
			$same                = isset( $old['code'] ) && (int) $old['code'] === (int) $row['code'];
			$rows[ $i ]['now']   = $same && isset( $old['now'] ) ? (int) $old['now'] : 0;
			$rows[ $i ]['nowAt'] = $same && isset( $old['nowAt'] ) ? (int) $old['nowAt'] : 0;
			$queue[ $i ]         = $rows[ $i ]['nowAt'];
		}

		// Oldest answer first; never-asked rows (0) lead.
		asort( $queue );
		$home = home_url( '/' );
		foreach ( array_slice( array_keys( $queue ), 0, self::BUDGET ) as $i ) {
			$rows[ $i ]['now']   = self::ask( (string) $rows[ $i ]['url'], $home );
			$rows[ $i ]['nowAt'] = time();
		}

		return $rows;
	}

	/**
	 * Ask this site for one address and return the HTTP code it answers.
	 *
	 * The address is asked exactly as Bing holds it, with no cache-busting:
	 * what a cache in front of the site serves IS what a crawler gets, and a
	 * made-up query string would both miss that answer and seed the cache
	 * with a page nobody asked for. Redirects are not followed — "this now
	 * redirects" is itself the answer.
	 *
	 * @param string $url  The flagged address.
	 * @param string $home This site's home URL.
	 * @return int HTTP status code; 0 when the address is not this site's or
	 *             the request failed.
	 */
	public static function ask( $url, $home ) {
		// Bing only lists the verified site's own addresses — but this is a
		// request made from the server, so the host is checked, not assumed.
		if ( ! Rest::hosts_match( $url, $home ) || ! preg_match( '#^https?://#i', $url ) ) {
			return 0;
		}
		$response = wp_remote_get( $url, array(
			'timeout'             => self::TIMEOUT,
			'redirection'         => 0,
			'limit_response_size' => 2048,
		) );
		if ( is_wp_error( $response ) ) {
			return 0;
		}
		return (int) wp_remote_retrieve_response_code( $response );
	}
}
