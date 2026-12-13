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
	 * The Refresh button is a poll and runs inside one request, so the asking
	 * also stops at {@see MAX_SECONDS}. Pages past either limit keep their
	 * last answer and are asked first next time.
	 */
	const BUDGET = 25;

	/** @var int Seconds one request may take. */
	const TIMEOUT = 4;

	/** @var int Seconds after which no further page is asked in this poll. */
	const MAX_SECONDS = 15;

	/** @var int Redirects followed from one address before giving up. */
	const MAX_HOPS = 4;

	/**
	 * Stamp each flagged page with this site's current answer.
	 *
	 * Every row is asked, redirects included: a redirect is only harmless if
	 * the page it lands on works, and on the site this was built on one of
	 * Bing's "301" rows landed on a 404. Each asked row carries
	 *   now   — the HTTP code this site answered for the address itself,
	 *   final — the code where it ends up after following redirects
	 *           (= now when there is no redirect; 0 = could not be followed),
	 *   to    — the address it ends up at, '' when it did not redirect,
	 *   nowAt — when it was asked (0 = never).
	 * A row keeps its previous answer until its turn comes round again.
	 * Never-asked rows go first, then the longest-waiting; among equals,
	 * pages Bing reports an error for go before redirects.
	 *
	 * @param array $rows     Fresh rows from {@see Client::crawl_issues()}.
	 * @param array $previous The rows stored by the last poll.
	 * @return array The rows, each carrying now, final, to, nowAt.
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
			$old = isset( $before[ (string) $row['url'] ] ) ? $before[ (string) $row['url'] ] : array();
			// An answer is only carried while Bing's own verdict is unchanged:
			// if Bing now reports a different code, the old comparison is about
			// a different situation.
			$same                = isset( $old['code'] ) && (int) $old['code'] === (int) $row['code'];
			$rows[ $i ]['now']   = $same && isset( $old['now'] ) ? (int) $old['now'] : 0;
			$rows[ $i ]['to']    = $same && isset( $old['to'] ) ? (string) $old['to'] : '';
			// A row stored before redirects were followed has no `final`:
			// with no redirect involved, its answer is where it lands.
			$rows[ $i ]['final'] = $same && isset( $old['final'] ) ? (int) $old['final'] : ( '' === $rows[ $i ]['to'] ? $rows[ $i ]['now'] : 0 );
			$rows[ $i ]['nowAt'] = $same && isset( $old['nowAt'] ) ? (int) $old['nowAt'] : 0;
			$queue[]             = array(
				'i'        => $i,
				'at'       => $rows[ $i ]['nowAt'],
				'redirect' => Summary::is_redirect( (int) $row['code'] ) ? 1 : 0,
				'links'    => (int) ( isset( $row['inLinks'] ) ? $row['inLinks'] : 0 ),
			);
		}

		usort( $queue, static function ( $a, $b ) {
			if ( $a['at'] !== $b['at'] ) {
				return $a['at'] - $b['at'];
			}
			if ( $a['redirect'] !== $b['redirect'] ) {
				return $a['redirect'] - $b['redirect'];
			}
			if ( $a['links'] !== $b['links'] ) {
				return $b['links'] - $a['links'];
			}
			return $a['i'] - $b['i'];
		} );

		$home    = home_url( '/' );
		$started = microtime( true );
		foreach ( array_slice( $queue, 0, self::BUDGET ) as $item ) {
			if ( microtime( true ) - $started > self::MAX_SECONDS ) {
				break;
			}
			$i                   = $item['i'];
			$answer              = self::follow( (string) $rows[ $i ]['url'], $home );
			$rows[ $i ]['now']   = $answer['now'];
			$rows[ $i ]['final'] = $answer['final'];
			$rows[ $i ]['to']    = $answer['to'];
			$rows[ $i ]['nowAt'] = time();
		}

		return $rows;
	}

	/**
	 * Ask this site for one address and follow it to where it ends up.
	 *
	 * Redirects are followed by hand, one hop at a time, so every hop can be
	 * held to this site's own host: a redirect that leaves the site is
	 * reported (`to`) but never requested.
	 *
	 * @param string $url  The flagged address.
	 * @param string $home This site's home URL.
	 * @return array{now:int,final:int,to:string} now/final 0 = no answer.
	 */
	public static function follow( $url, $home ) {
		$now = self::ask( $url, $home, $location );
		if ( ! Summary::is_redirect( $now ) || '' === $location ) {
			return array( 'now' => $now, 'final' => $now, 'to' => '' );
		}

		$final = 0;
		$to    = self::resolve( $location, $url );
		for ( $hop = 0; $hop < self::MAX_HOPS; $hop++ ) {
			$code = self::ask( $to, $home, $location );
			if ( ! Summary::is_redirect( $code ) || '' === $location ) {
				$final = $code;
				break;
			}
			$to = self::resolve( $location, $to );
		}
		return array( 'now' => $now, 'final' => $final, 'to' => $to );
	}

	/**
	 * Ask this site for one address and return the HTTP code it answers.
	 *
	 * The address is asked exactly as given, with no cache-busting: what a
	 * cache in front of the site serves IS what a crawler gets, and a made-up
	 * query string would both miss that answer and seed the cache with a page
	 * nobody asked for.
	 *
	 * @param string      $url      The address.
	 * @param string      $home     This site's home URL.
	 * @param string|null $location Set to the Location header, '' when none.
	 * @return int HTTP status code; 0 when the address is not this site's or
	 *             the request failed.
	 */
	public static function ask( $url, $home, &$location = null ) {
		$location = '';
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
		$header   = wp_remote_retrieve_header( $response, 'location' );
		$location = is_array( $header ) ? (string) reset( $header ) : (string) $header;
		return (int) wp_remote_retrieve_response_code( $response );
	}

	/**
	 * Make a Location header absolute against the address that sent it.
	 *
	 * @param string $location The Location header value.
	 * @param string $base     The address that answered with it.
	 * @return string
	 */
	public static function resolve( $location, $base ) {
		$location = trim( (string) $location );
		if ( preg_match( '#^https?://#i', $location ) ) {
			return $location;
		}
		$scheme = (string) wp_parse_url( $base, PHP_URL_SCHEME );
		$host   = (string) wp_parse_url( $base, PHP_URL_HOST );
		$port   = wp_parse_url( $base, PHP_URL_PORT );
		$origin = $scheme . '://' . $host . ( $port ? ':' . $port : '' );
		if ( 0 === strpos( $location, '//' ) ) {
			return $scheme . ':' . $location;
		}
		if ( 0 === strpos( $location, '/' ) ) {
			return $origin . $location;
		}
		$path = (string) wp_parse_url( $base, PHP_URL_PATH );
		$dir  = substr( $path, 0, (int) strrpos( $path, '/' ) + 1 );
		return $origin . ( '' === $dir ? '/' : $dir ) . $location;
	}
}
