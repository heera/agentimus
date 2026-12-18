<?php
/**
 * The Bing summary — one composition shared by the admin REST route and the
 * MCP read tool, so an assistant asking "can AI search find this site?" gets
 * exactly what the owner's own screen shows: index size, crawl health, and
 * the conflicts between Bing's view and the site's declared policy.
 *
 * @package Agentimus
 */

namespace Agentimus\Bing;

defined( 'ABSPATH' ) || exit;

final class Summary {

	/** @var int Errors over the window below this stay a fact, not a warning. */
	const MIN_ERRORS = 25;

	/**
	 * Build the summary payload.
	 *
	 * @param Settings            $bing The Bing connection store.
	 * @param \Agentimus\Settings $core The core settings — the declared policy.
	 * @param int                 $days Window length in days (already clamped by the caller).
	 * @return array
	 */
	public static function build( Settings $bing, \Agentimus\Settings $core, $days ) {
		$days = max( 1, (int) $days );
		$view = $bing->public_view();
		// IndexNow travels on both branches: it needs no Bing connection to
		// work, and the card is where an owner looks for "does Bing know?".
		$view['indexnow'] = \Agentimus\IndexNow::state();
		if ( empty( $view['connected'] ) ) {
			return array_merge( $view, array( 'days' => $days ) );
		}

		$rows = Table::window( $days );

		// ⛔⛔ THE HEADLINE TILES MUST COME FROM A DAY BING ACTUALLY REPORTED.
		// They read the most recent row, and Bing answers for dates it has no
		// numbers for {@see Table::reported()} — so a window ending on one of
		// those printed "0 pages in Bing's index" under a heading that means it,
		// beside a chart whose other twenty-nine days said 229. The newest day
		// that carries numbers is the honest "where the index stands"; a day
		// that says nothing cannot speak for the site.
		$latest = null;
		for ( $i = count( $rows ) - 1; $i >= 0; $i-- ) {
			if ( Table::reported( $rows[ $i ] ) ) {
				$latest = $rows[ $i ];
				break;
			}
		}

		$errors = 0;
		$trend  = array();
		foreach ( $rows as $row ) {
			$errors  += $row['code_4xx'] + $row['code_5xx'];
			// The whole day travels with its bar, so a click can open the day's
			// crawl picture without another request.
			$trend[] = array(
				'date'            => $row['date_at'],
				// ⭐ Whether this day is a reading at all. Every number below it
				// is 0 when this is false, and those zeros are Bing's silence,
				// not the site's. The screen draws the day as a gap it can name
				// rather than as a collapse to nothing.
				'reported'        => Table::reported( $row ),
				'inIndex'         => $row['in_index'],
				'crawled'         => $row['crawled'],
				'ok'              => $row['code_2xx'],
				'redirects'       => $row['code_301'] + $row['code_302'],
				'clientErrors'    => $row['code_4xx'],
				'serverErrors'    => $row['code_5xx'],
				'blockedByRobots' => $row['blocked_robots'],
			);
		}

		$totals = array(
			'inIndex'         => $latest ? $latest['in_index'] : 0,
			'crawledLatest'   => $latest ? $latest['crawled'] : 0,
			'crawlErrors'     => $errors,
			'blockedByRobots' => $latest ? $latest['blocked_robots'] : 0,
		);

		return array_merge( $view, array(
			'days'      => $days,
			'totals'    => $totals,
			'trend'     => $trend,
			'conflicts' => self::conflicts( $totals, $rows, $core ),
			// Bing's own sitemap record — url, lastReadAt (Bing's date, '' when
			// never read), urls — so the card can answer "does Bing know my
			// sitemap?" the way the Google card answers it from sitemaps.list.
			// feedsAt distinguishes "no sitemap registered" (fetched, empty)
			// from "not fetched yet" (0) — the card must never claim the first
			// while the truth is the second.
			'feeds'     => array_values( (array) $bing->get( 'feeds', array() ) ),
			'feedsAt'   => (int) $bing->get( 'feeds_at', 0 ),
			// The pages behind "which ones?" — Bing's own list of pages it
			// flags right now, grouped the way the Google card groups its
			// problem rows. ⚠️ Not the detail of totals.crawlErrors: that
			// counts failed REQUESTS over the window, this names PAGES Bing
			// holds an open issue for today.
			'crawlIssues' => self::crawl_issues(
				(array) $bing->get( 'crawl_issues', array() ),
				(int) $bing->get( 'crawl_issues_at', 0 ),
				(int) $bing->get( 'crawl_issues_total', 0 )
			),
		) );
	}

	/**
	 * Whether an HTTP code is a redirect — an address that sent Bing on, not
	 * one that failed it.
	 *
	 * @param int $code HTTP status code.
	 * @return bool
	 */
	public static function is_redirect( $code ) {
		return $code >= 300 && $code < 400;
	}

	/**
	 * Group the pages Bing flags into the card's folds.
	 *
	 * Grouped by what the page answers, in the order an owner should read
	 * them. Bing's code decides — unless this site was asked itself and
	 * answered differently ({@see SiteAnswer}), in which case TODAY's answer
	 * decides: a page Bing last saw broken that answers fine now goes to the
	 * `healed` fold, because Bing's word on a page can be weeks old.
	 *
	 * Three folds are NOT problems — `healed`, `gone` (410: removed on
	 * purpose) and `redirect`. `problems` counts
	 * every row outside them, and that is the number the "Needs a look" badge
	 * shows.
	 *
	 * @param array $rows  Stored rows: url, code, inLinks, and (non-redirects) now, nowAt.
	 * @param int   $at    Unix time the list was fetched; 0 = never.
	 * @param int   $total How many rows Bing sent before the storage cap.
	 * @return array{at:int,total:int,listed:int,problems:int,groups:array}
	 */
	public static function crawl_issues( array $rows, $at, $total ) {
		$meta = array(
			'not-found' => array(
				'label' => __( 'Page Not Found', 'agentimus' ),
				'sub'   => __( 'Bing asked for these addresses and this site answered “not found” (404). If the page moved, add a redirect; if you removed it on purpose, answer 410 instead and it moves out of this list.', 'agentimus' ),
			),
			'refused'   => array(
				'label' => __( 'Request Refused', 'agentimus' ),
				'sub'   => __( 'This site turned Bing’s crawler away from these addresses (a 4xx answer other than “not found”) — usually a login wall, a firewall rule, or a rate limit.', 'agentimus' ),
			),
			'server'    => array(
				'label' => __( 'Server Error', 'agentimus' ),
				'sub'   => __( 'This site failed to answer Bing for these addresses (5xx). Check your server and any firewall in front of it.', 'agentimus' ),
			),
			'other'     => array(
				'label' => __( 'Other Issues Bing Flags', 'agentimus' ),
				'sub'   => __( 'Bing lists these addresses without an error code this card can name. Bing Webmaster Tools says what it found.', 'agentimus' ),
			),
			'healed'    => array(
				'label' => __( 'Answering Fine Now — Bing Hasn’t Looked Again', 'agentimus' ),
				'sub'   => __( 'Bing last got an error at these addresses, but they work today. Nothing to fix: Bing clears each one on its next visit. “Ask Bing” on a row shows when it last looked.', 'agentimus' ),
			),
			'gone'      => array(
				'label' => __( 'Removed on Purpose', 'agentimus' ),
				'sub'   => __( 'These addresses answer 410 — “gone, on purpose”. That is the right answer for a page you removed, and Bing drops it in time. Nothing to fix; a row still showing links is one your other pages may still point at.', 'agentimus' ),
			),
			'redirect'  => array(
				'label' => __( 'Redirects Bing Still Follows', 'agentimus' ),
				'sub'   => __( 'Not errors. Bing asked for these addresses and this site sent it on to another one — mostly old links, an http:// address, or one written without its closing slash. Each is followed to where it lands; one that lands on a broken page is listed as a problem instead. Nothing to fix unless your own pages still link to one.', 'agentimus' ),
			),
		);

		$buckets = array_fill_keys( array_keys( $meta ), array() );
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['url'] ) ) {
				continue;
			}
			$code = (int) ( isset( $row['code'] ) ? $row['code'] : 0 );
			$now   = (int) ( isset( $row['now'] ) ? $row['now'] : 0 );
			$to    = (string) ( isset( $row['to'] ) ? $row['to'] : '' );
			$final = (int) ( isset( $row['final'] ) ? $row['final'] : 0 );
			// No redirect was involved (`to` empty), so where the address
			// lands IS what it answered. This also reads rows stored before
			// redirects were followed, which carry `now` alone — without it a
			// page answering 200 was filed back under "not found".
			if ( 0 === $final && '' === $to ) {
				$final = $now;
			}
			// What the address ends up answering: where it lands today when
			// the site was asked and got an answer, Bing's last word otherwise.
			// A redirect is followed — one that lands on a broken page IS a
			// broken page, whatever code the first hop carried.
			$answer = $final > 0 ? $final : $code;
			if ( $answer >= 200 && $answer < 400 ) {
				// Works today. Bing's own code says which quiet fold: it was
				// always a redirect, or it was an error that has since healed.
				$key = $code >= 400 ? 'healed' : ( self::is_redirect( $code ) ? 'redirect' : 'other' );
			} elseif ( 410 === $answer ) {
				// "Gone, on purpose" — the owner's own signal, not an accident.
				$key = 'gone';
			} elseif ( 404 === $answer ) {
				$key = 'not-found';
			} elseif ( $answer >= 400 && $answer < 500 ) {
				$key = 'refused';
			} elseif ( $answer >= 500 && $answer < 600 ) {
				$key = 'server';
			} else {
				$key = 'other';
			}
			$buckets[ $key ][] = array(
				'url'     => (string) $row['url'],
				'code'    => $code,
				'inLinks' => (int) ( isset( $row['inLinks'] ) ? $row['inLinks'] : 0 ),
				'now'     => $now,
				'final'   => $final,
				'to'      => $to,
				'nowAt'   => (int) ( isset( $row['nowAt'] ) ? $row['nowAt'] : 0 ),
				// The post this address is, so the row can open its Page Insight. 0 = not one post.
				'postId'  => \Agentimus\Search\Pages::resolve( (string) $row['url'] ),
			);
		}

		$groups   = array();
		$problems = 0;
		$listed   = 0;
		foreach ( $buckets as $key => $bucket ) {
			if ( ! $bucket ) {
				continue;
			}
			// Most-linked first: a broken page many links point at is the one
			// worth fixing first.
			usort( $bucket, static function ( $a, $b ) {
				if ( $a['inLinks'] !== $b['inLinks'] ) {
					return $b['inLinks'] - $a['inLinks'];
				}
				return strcmp( $a['url'], $b['url'] );
			} );
			$problem = ! in_array( $key, array( 'healed', 'gone', 'redirect' ), true );
			$listed += count( $bucket );
			if ( $problem ) {
				$problems += count( $bucket );
			}
			$groups[] = array(
				'key'      => $key,
				'label'    => $meta[ $key ]['label'],
				'sub'      => $meta[ $key ]['sub'],
				'problem'  => $problem,
				'count'    => count( $bucket ),
				'rows'     => $bucket,
			);
		}

		return array(
			'at'       => (int) $at,
			'total'    => max( (int) $total, $listed ),
			'listed'   => $listed,
			'problems' => $problems,
			'groups'   => $groups,
		);
	}

	/**
	 * Bing's view vs the declared policy — evidence, not settings reads.
	 *
	 * @param array               $totals The summary totals.
	 * @param array               $rows   The window rows, oldest first.
	 * @param \Agentimus\Settings $core   Core settings.
	 * @return array<int,array{id:string,level:string,title:string,body:string,url:string}>
	 */
	private static function conflicts( array $totals, array $rows, \Agentimus\Settings $core ) {
		$out = array();

		// ── robots.txt closes doors the policy holds open ──────────────────
		$signal         = (array) $core->get( 'content_signal', array() );
		$search_welcome = ! isset( $signal['search'] ) || false !== $signal['search'];
		if ( $search_welcome && $totals['blockedByRobots'] > 0 ) {
			$out[] = array(
				'id'    => 'bing-robots-blocked',
				'level' => 'warn',
				'title' => __( 'Bing reports pages blocked by robots.txt, but your policy welcomes search', 'agentimus' ),
				'body'  => sprintf(
					/* translators: %s: number of pages. */
					__( 'Bing says %s of your pages are closed to it by robots.txt. Your site policy says search crawlers are welcome — so something in robots.txt is saying more than you chose. Agentimus writes your robots.txt: check for another plugin or a manual rule adding lines. Once robots.txt opens up, this warning clears with Bing’s next numbers.', 'agentimus' ),
					number_format_i18n( $totals['blockedByRobots'] )
				),
				'url'   => home_url( '/robots.txt' ),
			);
		}

		// ── the crawler keeps hitting errors ───────────────────────────────
		// Currency rule: the week made it significant, but only a still-erroring
		// site fires — the most recent day must carry errors too.
		// ⚠️ The most recent day BING REPORTED, not the most recent row. A date
		// Bing answered for without numbers {@see Table::reported()} carries
		// zeros, and reading those as "no errors today" would switch this
		// warning off on a site that is still erroring — the currency rule
		// defeated by a non-answer rather than by a fix.
		$last_day_errors = 0;
		for ( $i = count( $rows ) - 1; $i >= 0; $i-- ) {
			if ( Table::reported( $rows[ $i ] ) ) {
				$last_day_errors = $rows[ $i ]['code_4xx'] + $rows[ $i ]['code_5xx'];
				break;
			}
		}
		if ( $totals['crawlErrors'] >= self::MIN_ERRORS && $last_day_errors > 0 ) {
			$errors_4xx = 0;
			$errors_5xx = 0;
			foreach ( $rows as $row ) {
				$errors_4xx += $row['code_4xx'];
				$errors_5xx += $row['code_5xx'];
			}
			// The advice must match what the numbers say: 4xx = pages that no
			// longer exist (a links-and-redirects chore), 5xx = the site failing
			// to answer (a server chore). "Check your server" over a pile of
			// 404s sends the owner to the wrong room.
			if ( 0 === $errors_5xx ) {
				$body = sprintf(
					/* translators: 1: error count, 2: number of days. */
					__( 'Bing’s crawler got %1$s error answers in the last %2$d days — including some on the most recent day. Every one was a “page not found” kind of answer (4xx), which usually means pages that no longer exist: links or a sitemap entry still point at deleted or moved URLs. Open Bing Webmaster Tools to see which URLs, then fix the links or add redirects. Pages that answer with errors drop out of Bing’s index, and ChatGPT search finds pages through that index today. Once the errors stop, this warning clears with Bing’s next numbers.', 'agentimus' ),
					number_format_i18n( $totals['crawlErrors'] ),
					count( $rows )
				);
			} elseif ( 0 === $errors_4xx ) {
				$body = sprintf(
					/* translators: 1: error count, 2: number of days. */
					__( 'Bing’s crawler got %1$s error answers in the last %2$d days — including some on the most recent day. Every one was a server error (5xx) — the site failed to answer. Check your server and any firewall in front of it. Pages that answer with errors drop out of Bing’s index, and ChatGPT search finds pages through that index today. Once the errors stop, this warning clears with Bing’s next numbers.', 'agentimus' ),
					number_format_i18n( $totals['crawlErrors'] ),
					count( $rows )
				);
			} else {
				$body = sprintf(
					/* translators: 1: error count, 2: number of days, 3: 4xx count, 4: 5xx count. */
					__( 'Bing’s crawler got %1$s error answers in the last %2$d days — including some on the most recent day. %3$s were “page not found” kind of answers (4xx) — usually pages that no longer exist, so fix the links or add redirects — and %4$s were server errors (5xx), so also check your server and any firewall in front of it. Pages that answer with errors drop out of Bing’s index, and ChatGPT search finds pages through that index today. Once the errors stop, this warning clears with Bing’s next numbers.', 'agentimus' ),
					number_format_i18n( $totals['crawlErrors'] ),
					count( $rows ),
					number_format_i18n( $errors_4xx ),
					number_format_i18n( $errors_5xx )
				);
			}
			$out[] = array(
				'id'    => 'bing-crawl-errors',
				'level' => 'warn',
				'title' => __( 'Bing keeps hitting errors on your site', 'agentimus' ),
				'body'  => $body,
				'url'   => 'https://www.bing.com/webmasters/',
			);
		}

		return $out;
	}
}
