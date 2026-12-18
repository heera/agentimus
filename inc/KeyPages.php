<?php
/**
 * Key pages — a nightly look at the pages that matter most, the way an AI gets them.
 *
 * Which pages: the homepage, the busiest pages by crawler reads and readers AI
 * sent (last 30 days), and any page the owner pinned from Page Insight.
 *
 * What counts as broken (his rulings, 2026-12-14):
 *
 *  - FAILURES, which clear the moment the page works again:
 *      · the page answers an error, or redirects off the site;
 *      · its Markdown copy answers an error — only where a copy should exist.
 *  - CHANGES, which can be on purpose, so they are reported as a change and
 *    accepted as the new normal after {@see ACCEPT_AFTER}, the RobotsWatch law:
 *      · JSON-LD that was on the page last time is gone;
 *      · a noindex appeared, or robots.txt now blocks a crawler that sends
 *        readers (search and answer crawlers — never a training crawler, whose
 *        block is the owner's choice, not a break).
 *
 * ⛔ An answer nobody got is not a break. A request that failed outright (code 0)
 * leaves the last record standing: "couldn't ask" is never reported as "broken",
 * and never as "fixed" either.
 *
 * ⭐ First look remembers silently for the CHANGE kinds: a page that never had
 * JSON-LD did not lose it. Failures count from the first look — an error is an
 * error whether or not we saw the page work before.
 *
 * Asks this site for its own pages through {@see Bing\SiteAnswer}, exactly as
 * Page Insight does: no cache-busting, so what a cache serves is what is judged.
 *
 * @package Agentimus
 */

namespace Agentimus;

defined( 'ABSPATH' ) || exit;

final class KeyPages {

	/** Per-page records and the last run's time. Not autoloaded. */
	const OPTION = 'agentimus_key_pages';

	/** Post IDs the owner pinned. */
	const PINS = 'agentimus_key_pages_pins';

	/** Daily check. */
	const CRON = 'agentimus_key_pages_check';

	/** How many of the busiest pages are watched without being asked. */
	const AUTO = 10;

	/** Most pages an owner can pin. */
	const PIN_MAX = 20;

	/** Seconds one run of the check spends before handing the rest on {@see check()}. */
	const BUDGET = 45;

	/** How soon a run that ran out of time is followed up. */
	const FOLLOW_UP = 2 * MINUTE_IN_SECONDS;

	/** Tonight's list, kept for Page Insight {@see watch_list()}. */
	const LIST_CACHE = 'agentimus_key_pages_list';

	/** A change still standing after this long is accepted as the new normal. */
	const ACCEPT_AFTER = 14 * DAY_IN_SECONDS;

	/** The body read for JSON-LD and noindex: the head is near the top. */
	const BODY_BYTES = 524288;

	/** Crawlers that send readers. A block on one of these hides the page from an answer. */
	const READER_CRAWLERS = array( 'Bingbot', 'Googlebot', 'OAI-SearchBot', 'PerplexityBot' );

	/** Break kinds. */
	const PAGE     = 'page';
	const MARKDOWN = 'markdown';
	const SCHEMA   = 'schema';
	const HIDDEN   = 'hidden';

	/* -- Schedule ------------------------------------------------------------ */

	/** Hook the check and self-heal its schedule. */
	public static function boot() {
		add_action( self::CRON, array( self::class, 'run' ) );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/** Deactivation. The records stay: they describe the site, not our schedule. */
	public static function clear_schedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/* -- Pins ---------------------------------------------------------------- */

	/** @return int[] */
	public static function pins() {
		$pins = get_option( self::PINS, array() );
		return array_values( array_unique( array_filter( array_map( 'intval', is_array( $pins ) ? $pins : array() ) ) ) );
	}

	/** @param int $post_id Post ID. */
	public static function is_pinned( $post_id ) {
		return in_array( (int) $post_id, self::pins(), true );
	}

	/**
	 * Pin or unpin a page.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $on      Pin when true.
	 * @return bool|\WP_Error True on success.
	 */
	public static function set_pin( $post_id, $on ) {
		$post_id = (int) $post_id;
		$pins    = array_values( array_diff( self::pins(), array( $post_id ) ) );
		if ( $on ) {
			if ( count( $pins ) >= self::PIN_MAX ) {
				return new \WP_Error(
					'agentimus_key_pages_full',
					/* translators: %d: most pages that can be watched by hand. */
					sprintf( __( 'You can watch up to %d pages by hand. Stop watching one first.', 'agentimus' ), self::PIN_MAX )
				);
			}
			$pins[] = $post_id;
		}
		update_option( self::PINS, $pins, false );
		delete_transient( self::LIST_CACHE ); // The list changed: work it out afresh.
		return true;
	}

	/* -- Which pages --------------------------------------------------------- */

	/**
	 * The pages watched tonight, homepage first, then pins, then the busiest.
	 *
	 * @return array<string,array{post:int,url:string,md:string,title:string,why:string}> By record key.
	 */
	public static function targets() {
		$out   = array();
		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( $front > 0 && get_post( $front ) ) {
			$out = self::add( $out, $front, 'home' );
		} else {
			$out['home'] = array(
				'post'  => 0,
				'url'   => home_url( '/' ),
				'md'    => '',
				'title' => __( 'Homepage', 'agentimus' ),
				'why'   => 'home',
			);
		}
		foreach ( self::pins() as $id ) {
			$out = self::add( $out, $id, 'pinned' );
		}
		$busy = PostTraffic::pages( array( 'per_page' => self::AUTO * 2 ) );
		$auto = 0;
		foreach ( isset( $busy['pages'] ) ? (array) $busy['pages'] : array() as $row ) {
			if ( $auto >= self::AUTO ) {
				break;
			}
			$before = count( $out );
			$out    = self::add( $out, (int) $row['postId'], 'busy' );
			if ( count( $out ) > $before ) {
				++$auto;
			}
		}
		return $out;
	}

	/**
	 * Tonight's list, worked out once a day rather than on every Page Insight
	 * open: {@see targets()} scans the request log. Refreshed by every run and
	 * dropped when a pin changes, so a page pinned or unpinned shows at once.
	 *
	 * @return array {@see targets()}.
	 */
	public static function watch_list() {
		$kept = get_transient( self::LIST_CACHE );
		if ( is_array( $kept ) && isset( $kept['day'], $kept['targets'] ) && SiteDay::today() === $kept['day'] && is_array( $kept['targets'] ) ) {
			return $kept['targets'];
		}
		$targets = self::targets();
		self::keep_list( $targets );
		return $targets;
	}

	/** @param array $targets {@see targets()}. */
	private static function keep_list( array $targets ) {
		set_transient( self::LIST_CACHE, array( 'day' => SiteDay::today(), 'targets' => $targets ), DAY_IN_SECONDS );
	}

	/**
	 * Add one published, public post to the target list, once.
	 *
	 * @param array  $out     Targets so far.
	 * @param int    $post_id Post ID.
	 * @param string $why     home | pinned | busy.
	 * @return array
	 */
	private static function add( array $out, $post_id, $why ) {
		$key = 'p' . (int) $post_id;
		if ( isset( $out[ $key ] ) ) {
			return $out;
		}
		$post = get_post( (int) $post_id );
		if ( ! $post || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			return $out;
		}
		$url     = (string) get_permalink( $post );
		$tracked = in_array( $post->post_type, Content::post_types(), true );
		$out[ $key ] = array(
			'post'  => (int) $post->ID,
			'url'   => $url,
			'md'    => $tracked && Endpoints::markdown_urls_work() ? Endpoints::markdown_url( $url ) : '',
			'title' => Worklist::title_of( $post ),
			'why'   => $why,
		);
		return $out;
	}

	/* -- The check ----------------------------------------------------------- */

	/**
	 * Daily: look at every key page and keep what was found.
	 *
	 * Also the follow-up {@see check()} books when it runs out of time: the
	 * same hook, so a round is finished by whichever run comes next.
	 */
	public static function run() {
		$targets = self::targets();
		self::keep_list( $targets );
		$robots = (string) RobotsWatch::served()['contents'];
		self::check(
			$targets,
			static function ( array $t ) use ( $robots ) {
				return self::observe( $t['url'], $t['md'], $robots );
			}
		);
	}

	/**
	 * Look at the pages of tonight's round not yet looked at, inside a time
	 * budget, saving after every page.
	 *
	 * ⭐ A ROUND THAT RUNS OUT OF TIME IS FINISHED LATER, NEVER LOST. Up to 31
	 * pages, several requests each: saved only at the end, one PHP time limit
	 * threw the whole night away. Now each page is kept the moment it is
	 * looked at, and pages left when the budget is spent are looked at by a
	 * follow-up run {@see FOLLOW_UP} later — tonight, not tomorrow, so a page
	 * late in the list is never pushed out night after night. The round's
	 * progress lives in the option (`round`), so the next run — follow-up or
	 * nightly — carries on where this one stopped. At least one page is looked
	 * at per run, so a round always finishes.
	 *
	 * @param array    $targets {@see targets()}.
	 * @param callable $observe Called with one target; returns {@see observe()}'s result.
	 * @return bool Whether the round is complete.
	 */
	public static function check( array $targets, callable $observe ) {
		$started = microtime( true );
		$budget  = self::budget();
		$stored  = get_option( self::OPTION, array() );
		$state   = self::state();
		$pages   = $state['pages'];
		$done    = is_array( $stored ) && isset( $stored['round'] ) && is_array( $stored['round'] ) ? $stored['round'] : array();
		$looked  = 0;
		foreach ( $targets as $key => $t ) {
			if ( isset( $done[ $key ] ) ) {
				continue;
			}
			if ( $looked > 0 && microtime( true ) - $started >= $budget ) {
				wp_schedule_single_event( time() + self::FOLLOW_UP, self::CRON );
				return false;
			}
			$now           = time();
			$prev          = isset( $pages[ $key ] ) && is_array( $pages[ $key ] ) ? $pages[ $key ] : null;
			$seen          = $observe( $t );
			$pages[ $key ] = array_merge(
				array(
					'post'  => $t['post'],
					'url'   => $t['url'],
					'title' => $t['title'],
					'why'   => $t['why'],
				),
				self::evaluate( $prev, $seen, $now )
			);
			$done[ $key ] = 1;
			++$looked;
			update_option( self::OPTION, array( 'at' => $now, 'pages' => $pages, 'round' => $done ), false );
		}
		// Round complete: keep tonight's pages, in tonight's order. A page no
		// longer on the list drops off only now, so its record stood until then.
		$records = array();
		foreach ( array_keys( $targets ) as $key ) {
			if ( isset( $pages[ $key ] ) ) {
				$records[ $key ] = $pages[ $key ];
			}
		}
		update_option( self::OPTION, array( 'at' => $looked > 0 ? time() : $state['at'], 'pages' => $records ), false );
		return true;
	}

	/**
	 * Seconds one run may spend starting new pages: {@see BUDGET}, or less
	 * when PHP's own limit is short (a web-run cron often gets 30 s) — half of
	 * it, leaving the other half for the page already under way.
	 *
	 * @return float
	 */
	private static function budget() {
		$budget = (float) self::BUDGET;
		$limit  = (int) ini_get( 'max_execution_time' );
		if ( $limit > 0 ) {
			$budget = min( $budget, max( 5.0, $limit / 2 ) );
		}
		/**
		 * Seconds the nightly key-page check spends before it hands the rest
		 * of its pages to a follow-up run.
		 *
		 * @param float $budget Seconds.
		 */
		return max( 0.0, (float) apply_filters( 'agentimus_key_pages_budget', $budget ) );
	}

	/**
	 * Ask the site for one page, as a crawler would get it.
	 *
	 * A failed answer is asked once more before it counts: one bad second at
	 * night is not an outage.
	 *
	 * @param string $url    Page address.
	 * @param string $md     Its Markdown copy's address, or '' when none should exist.
	 * @param string $robots The robots.txt the site serves.
	 * @return array{page:int,offsite:bool,md:int,schema:?bool,noindex:?bool,blocked:string[]}
	 */
	public static function observe( $url, $md, $robots ) {
		$home = home_url( '/' );
		$page = Bing\SiteAnswer::follow( $url, $home );
		if ( ! self::page_ok( $page, $home ) ) {
			$page = Bing\SiteAnswer::follow( $url, $home );
		}
		$code    = (int) ( $page['final'] ? $page['final'] : $page['now'] );
		$offsite = '' !== (string) $page['to'] && ! Bing\Rest::hosts_match( (string) $page['to'], $home );

		$mdc = 0;
		if ( '' !== $md ) {
			$m = Bing\SiteAnswer::follow( $md, $home );
			if ( 200 !== (int) $m['final'] && 200 !== (int) $m['now'] ) {
				$m = Bing\SiteAnswer::follow( $md, $home );
			}
			$mdc = (int) ( $m['final'] ? $m['final'] : $m['now'] );
		}

		$schema  = null;
		$noindex = null;
		if ( 200 === $code && ! $offsite ) {
			$at       = '' !== (string) $page['to'] ? (string) $page['to'] : $url;
			$response = wp_remote_get( $at, array( 'timeout' => 10, 'redirection' => 0, 'limit_response_size' => self::BODY_BYTES ) );
			if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
				$body    = (string) wp_remote_retrieve_body( $response );
				$header  = wp_remote_retrieve_header( $response, 'x-robots-tag' );
				$schema  = self::has_schema( $body );
				$noindex = self::has_noindex( $body, is_array( $header ) ? implode( ', ', $header ) : (string) $header );
			}
		}

		$path    = (string) wp_parse_url( $url, PHP_URL_PATH );
		$blocked = array();
		foreach ( self::READER_CRAWLERS as $bot ) {
			if ( self::robots_blocks( $robots, $bot, '' === $path ? '/' : $path ) ) {
				$blocked[] = $bot;
			}
		}

		return array(
			'page'    => $code,
			'offsite' => $offsite,
			'md'      => $mdc,
			'schema'  => $schema,
			'noindex' => $noindex,
			'blocked' => $blocked,
		);
	}

	/**
	 * @param array  $answer SiteAnswer::follow() result.
	 * @param string $home   Home URL.
	 */
	private static function page_ok( array $answer, $home ) {
		$code = (int) ( $answer['final'] ? $answer['final'] : $answer['now'] );
		return 200 === $code && ( '' === (string) $answer['to'] || Bing\Rest::hosts_match( (string) $answer['to'], $home ) );
	}

	/**
	 * Fold tonight's look into the page's record. PURE.
	 *
	 * @param array|null $prev Last record, or null on the first look.
	 * @param array      $seen observe() result.
	 * @param int        $now  Unix time.
	 * @return array Record: what was seen, the baselines, and `breaks` (kind => since).
	 */
	public static function evaluate( $prev, array $seen, $now ) {
		$prev   = is_array( $prev ) ? $prev : null;
		$breaks = $prev && isset( $prev['breaks'] ) && is_array( $prev['breaks'] ) ? $prev['breaks'] : array();
		$since  = static function ( $kind ) use ( $breaks, $now ) {
			return isset( $breaks[ $kind ] ) ? (int) $breaks[ $kind ] : (int) $now;
		};
		$out = array(
			'page'       => (int) $seen['page'],
			'offsite'    => ! empty( $seen['offsite'] ),
			'md'         => (int) $seen['md'],
			'hadSchema'  => $prev ? ! empty( $prev['hadSchema'] ) : false,
			'baseNoindex' => $prev ? ! empty( $prev['baseNoindex'] ) : false,
			'baseBlocked' => $prev && isset( $prev['baseBlocked'] ) ? array_values( (array) $prev['baseBlocked'] ) : array(),
			'blocked'    => array_values( (array) $seen['blocked'] ),
			'noindex'    => $seen['noindex'],
			'schema'     => $seen['schema'],
			'at'         => (int) $now,
		);
		$next = array();

		// Failures. Code 0 = nobody answered: keep what we knew.
		if ( 0 === $out['page'] ) {
			if ( isset( $breaks[ self::PAGE ] ) ) {
				$next[ self::PAGE ] = (int) $breaks[ self::PAGE ];
			}
		} elseif ( $out['page'] >= 400 || $out['offsite'] ) {
			$next[ self::PAGE ] = $since( self::PAGE );
		}
		if ( 0 === $out['md'] ) {
			if ( isset( $breaks[ self::MARKDOWN ] ) ) {
				$next[ self::MARKDOWN ] = (int) $breaks[ self::MARKDOWN ];
			}
		} elseif ( 200 !== $out['md'] ) {
			$next[ self::MARKDOWN ] = $since( self::MARKDOWN );
		}

		// JSON-LD. Only judged when the page body was read.
		if ( null === $seen['schema'] ) {
			if ( isset( $breaks[ self::SCHEMA ] ) ) {
				$next[ self::SCHEMA ] = (int) $breaks[ self::SCHEMA ];
			}
		} elseif ( $seen['schema'] || ! $prev ) {
			$out['hadSchema'] = (bool) $seen['schema'];
		} elseif ( $out['hadSchema'] ) {
			$next[ self::SCHEMA ] = $since( self::SCHEMA );
			if ( $now - $next[ self::SCHEMA ] >= self::ACCEPT_AFTER ) {
				unset( $next[ self::SCHEMA ] );
				$out['hadSchema'] = false;
			}
		}

		// Hidden from readers' crawlers: a noindex that appeared, or a new robots block.
		$noindex_new = null !== $seen['noindex'] && $seen['noindex'] && ! $out['baseNoindex'];
		$blocks_new  = array_values( array_diff( $out['blocked'], $out['baseBlocked'] ) );
		if ( ! $prev ) {
			$out['baseNoindex'] = (bool) $seen['noindex'];
			$out['baseBlocked'] = $out['blocked'];
		} elseif ( $noindex_new || $blocks_new ) {
			$next[ self::HIDDEN ] = $since( self::HIDDEN );
			if ( $now - $next[ self::HIDDEN ] >= self::ACCEPT_AFTER ) {
				unset( $next[ self::HIDDEN ] );
				$out['baseNoindex'] = $out['baseNoindex'] || $noindex_new;
				$out['baseBlocked'] = $out['blocked'];
			}
		} else {
			// Nothing new: follow the page down, so a block lifted and later
			// re-added is news again.
			if ( false === $seen['noindex'] ) {
				$out['baseNoindex'] = false;
			}
			$out['baseBlocked'] = $out['blocked'];
		}

		$out['breaks'] = $next;
		return $out;
	}

	/* -- Reading a page ------------------------------------------------------ */

	/**
	 * Whether the HTML carries a JSON-LD block. PURE.
	 *
	 * @param string $html Page HTML.
	 */
	public static function has_schema( $html ) {
		return (bool) preg_match( '#<script\b[^>]*\btype\s*=\s*["\']?application/ld\+json#i', (string) $html );
	}

	/**
	 * Whether the page tells search crawlers to keep it out. PURE.
	 *
	 * Counts a `robots`, `googlebot` or `bingbot` meta tag, and the
	 * X-Robots-Tag header (a value aimed at another crawler by name is left out).
	 *
	 * @param string $html   Page HTML.
	 * @param string $header X-Robots-Tag header value(s), comma-joined.
	 */
	public static function has_noindex( $html, $header = '' ) {
		if ( preg_match_all( '#<meta\b[^>]*>#i', (string) $html, $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				if ( preg_match( '#\bname\s*=\s*["\']?(robots|googlebot|bingbot)\b#i', $tag )
					&& preg_match( '#\bcontent\s*=\s*["\'][^"\']*\b(noindex|none)\b#i', $tag ) ) {
					return true;
				}
			}
		}
		// "otherbot: noindex, nofollow" speaks to that bot alone, up to the next
		// "name:" — a directive with no name before it speaks to every crawler.
		$aimed = '';
		foreach ( explode( ',', strtolower( (string) $header ) ) as $part ) {
			$part = trim( $part );
			if ( preg_match( '/^([a-z0-9_-]+)\s*:\s*(.*)$/', $part, $m ) ) {
				$aimed = $m[1];
				$part  = trim( $m[2] );
			}
			if ( in_array( $part, array( 'noindex', 'none' ), true ) && in_array( $aimed, array( '', 'googlebot', 'bingbot' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether robots.txt keeps a crawler out of a path (RFC 9309). PURE.
	 *
	 * The crawler obeys the group naming it; with none, the `*` group. Within
	 * the group the longest matching rule wins, and Allow wins a tie.
	 *
	 * @param string $robots robots.txt text.
	 * @param string $bot    Crawler product token, e.g. "Bingbot".
	 * @param string $path   Path, with its query if any.
	 */
	public static function robots_blocks( $robots, $bot, $path ) {
		$groups  = array();
		$current = null;
		$in_ua   = false;
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $robots ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $field, $value ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$field = strtolower( $field );
			if ( 'user-agent' === $field ) {
				if ( ! $in_ua ) {
					$groups[] = array( 'agents' => array(), 'rules' => array() );
					$current  = count( $groups ) - 1;
				}
				$groups[ $current ]['agents'][] = strtolower( $value );
				$in_ua = true;
				continue;
			}
			$in_ua = false;
			if ( null !== $current && ( 'allow' === $field || 'disallow' === $field ) ) {
				$groups[ $current ]['rules'][] = array( $field, $value );
			}
		}

		$bot   = strtolower( $bot );
		$rules = null;
		foreach ( $groups as $g ) {
			if ( in_array( $bot, $g['agents'], true ) ) {
				$rules = array_merge( (array) $rules, $g['rules'] );
			}
		}
		if ( null === $rules ) {
			foreach ( $groups as $g ) {
				if ( in_array( '*', $g['agents'], true ) ) {
					$rules = array_merge( (array) $rules, $g['rules'] );
				}
			}
		}

		$best = -1;
		$deny = false;
		foreach ( (array) $rules as $rule ) {
			list( $kind, $pattern ) = $rule;
			if ( '' === $pattern ) {
				continue; // "Disallow:" with nothing allows everything.
			}
			$regex = '#^' . str_replace( array( '\*', '\$' ), array( '.*', '$' ), preg_quote( $pattern, '#' ) ) . '#';
			if ( ! preg_match( $regex, $path ) ) {
				continue;
			}
			$len = strlen( $pattern );
			if ( $len > $best || ( $len === $best && 'allow' === $kind ) ) {
				$best = $len;
				$deny = 'disallow' === $kind;
			}
		}
		return $deny;
	}

	/* -- Reading the results ------------------------------------------------- */

	/** @return array{at:int,pages:array} */
	public static function state() {
		$s = get_option( self::OPTION, array() );
		return array(
			'at'    => is_array( $s ) && isset( $s['at'] ) ? (int) $s['at'] : 0,
			'pages' => is_array( $s ) && isset( $s['pages'] ) && is_array( $s['pages'] ) ? $s['pages'] : array(),
		);
	}

	/**
	 * Every open break, grouped by kind, pages in the order they were watched.
	 *
	 * @return array<string,array<int,array{post:int,url:string,title:string,since:int,page:int,md:int,blocked:string[],noindex:bool}>>
	 */
	public static function breaks() {
		$out = array();
		foreach ( self::state()['pages'] as $r ) {
			foreach ( isset( $r['breaks'] ) ? (array) $r['breaks'] : array() as $kind => $since ) {
				$out[ $kind ][] = array(
					'post'    => (int) ( isset( $r['post'] ) ? $r['post'] : 0 ),
					'url'     => (string) ( isset( $r['url'] ) ? $r['url'] : '' ),
					'title'   => (string) ( isset( $r['title'] ) ? $r['title'] : '' ),
					'since'   => (int) $since,
					'page'    => (int) ( isset( $r['page'] ) ? $r['page'] : 0 ),
					'md'      => (int) ( isset( $r['md'] ) ? $r['md'] : 0 ),
					'blocked' => array_values( array_diff( isset( $r['blocked'] ) ? (array) $r['blocked'] : array(), isset( $r['baseBlocked'] ) ? (array) $r['baseBlocked'] : array() ) ),
					'noindex' => ! empty( $r['noindex'] ) && empty( $r['baseNoindex'] ),
				);
			}
		}
		return $out;
	}

	/**
	 * One page's watch, for Page Insight.
	 *
	 * @param int $post_id Post ID.
	 * @return array{pinned:bool,watched:bool,why:string,at:int,breaks:string[]}
	 */
	public static function for_post( $post_id ) {
		$state   = self::state();
		$key     = 'p' . (int) $post_id;
		$r       = isset( $state['pages'][ $key ] ) ? $state['pages'][ $key ] : null;
		// ⭐ ON TONIGHT'S LIST, not "looked at last time": before the first run a
		// busy page read "not checked every night" — true of the past, wrong
		// about the promise. The list is the same one run() walks.
		$targets = self::watch_list();
		$t       = isset( $targets[ $key ] ) ? $targets[ $key ] : null;
		return array(
			'pinned'  => self::is_pinned( $post_id ),
			'watched' => null !== $t,
			'why'     => null !== $t ? (string) $t['why'] : '',
			'at'      => is_array( $r ) && isset( $r['at'] ) ? (int) $r['at'] : 0,
			'breaks'  => is_array( $r ) && isset( $r['breaks'] ) ? array_keys( (array) $r['breaks'] ) : array(),
		);
	}
}
