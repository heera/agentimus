<?php
/**
 * Repository — the read/maintenance side of the activity log: dashboard stats,
 * retention pruning and clearing. All timestamps are stored/queried in GMT, and
 * counted in the site's own days ({@see \Agentimus\SiteDay});
 * the UI renders relative times client-side, so there's no timezone ambiguity.
 *
 * @package Agentimus
 */

namespace Agentimus\Activity;

use Agentimus\Settings;
use Agentimus\SiteDay;
use Agentimus\Endpoints;
use Agentimus\Guard;
use Agentimus\ReviewBadge;
use Agentimus\VerifierRegistry;
use Agentimus\Search\Pages;

defined( 'ABSPATH' ) || exit;

final class Repository {

	/** Default reporting window — and the default retention: the dashboard reports
	 *  on exactly the days it keeps (filter `agentimus_activity_retention_days`). */
	const WINDOW_DAYS = 30;

	/** Default rows in each dashboard breakdown; each filterable (see stats()). */
	const TOP_CLIENTS   = 8;
	const TOP_ENDPOINTS = 12;

	/** Recent Requests: rows shown, and how many of the newest served hits they are grouped from. */
	const RECENT_ROWS = 50;
	const RECENT_SPAN = 2000;

	/** Max distinct values offered per filter dropdown {@see log_facets()}. */
	const FACET_LIMIT = 200;

	/** Hard ceiling on stored rows — a backstop to the daily age-based prune so an
	 *  extreme-traffic day can't bank unbounded rows before the cron fires.
	 *  Generous; filter `agentimus_activity_max_rows` (0 disables the cap). */
	const MAX_ROWS = 50000;

	/** Review-queue option keys and TTL, kept here as aliases for callers and tests
	 *  that referenced them before the queue moved to {@see ReviewQueue}. */
	const DISMISS_OPTION  = ReviewQueue::DISMISS_OPTION;
	const REVERIFY_OPTION = ReviewQueue::REVERIFY_OPTION;
	const REVERIFY_TTL    = ReviewQueue::REVERIFY_TTL;

	/**
	 * One stored setting, without needing a Settings instance — prune() runs on cron with
	 * nothing to hand it one.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Value when unset (an upgrading site has no such key yet).
	 * @return mixed
	 */
	private static function setting( $key, $default ) {
		$all = get_option( Settings::OPTION, array() );
		return ( is_array( $all ) && array_key_exists( $key, $all ) ) ? $all[ $key ] : $default;
	}

	/**
	 * Days of activity KEPT. Governs the prune cutoff, the request log's floor and its filter
	 * dropdowns — everything that answers "what still exists".
	 *
	 * Owners set this in Settings → Visit log; the filter still wins, so code beats UI.
	 * An upgrading site has no such key and gets {@see WINDOW_DAYS}, exactly as before.
	 *
	 * @return int
	 */
	public static function retention_days() {
		/**
		 * Filter the activity-log retention, in days. Governs the prune cutoff and how far
		 * back the request log can page.
		 *
		 * @param int $days The stored setting, default 30.
		 */
		$days = (int) apply_filters( 'agentimus_activity_retention_days', (int) self::setting( 'activity_retention_days', self::WINDOW_DAYS ) );
		return max( 1, $days );
	}

	/**
	 * Days of activity REPORTED ON — the dashboard's totals, chart, breakdowns, per-row
	 * trends and review queue.
	 *
	 * Capped at {@see WINDOW_DAYS}: keeping 90 days shouldn't stretch the summary cards, and
	 * the Request log is where a deeper history is meant to be read. Never EXCEEDS retention
	 * either — a 30-day chart on a 7-day retention would draw 23 days of zeros, which reads
	 * as "no crawlers came" rather than "we deleted it". So: min(30, retention).
	 *
	 * @return int
	 */
	public static function report_days() {
		return min( self::WINDOW_DAYS, self::retention_days() );
	}

	/**
	 * Whether the daily cron deletes records once they age past the retention.
	 *
	 * OFF is not "keep forever": {@see trim_to_cap()} still drops the oldest rows once the
	 * table passes {@see max_rows()}. The setting chooses WHICH rule collects, never whether
	 * one does.
	 *
	 * @return bool
	 */
	public static function auto_prune() {
		return (bool) self::setting( 'activity_auto_prune', true );
	}

	/**
	 * Hard ceiling on stored rows. A cap of 0 disables the trim — reachable only through the
	 * filter, never the UI, because an unbounded table is how a shared host runs out of disk.
	 *
	 * @return int
	 */
	public static function max_rows() {
		/**
		 * Filter the hard row cap on the activity table. 0 disables it.
		 *
		 * @param int $max The stored setting, default 50000.
		 */
		return (int) apply_filters( 'agentimus_activity_max_rows', (int) self::setting( 'activity_max_rows', self::MAX_ROWS ) );
	}

	/**
	 * Assemble the dashboard payload.
	 *
	 * @param Settings $settings Settings store.
	 * @return array
	 */
	public static function stats( Settings $settings ) {
		global $wpdb;
		$table = Table::name();

		// The dashboard reports on the retained span, capped at 30 days.
		//
		// Every cutoff is a CALENDAR-day boundary — the site's own midnight, through
		// SiteDay — the same clock as the "today" tile, the daily chart and the
		// referral counters. The 7/30-day windows used to be rolling
		// (`now - N*86400`), which made those tiles legitimately SHRINK between
		// midnights as old hits aged out second by second — an owner watching
		// auto-refresh read that as data loss (2026-07-14, live sighting).
		// One clock everywhere: numbers only move at midnight, matching the chart
		// they sit above. "7 days" = today plus the 6 full days before it.
		$window = self::report_days();
		$today  = SiteDay::start( SiteDay::today() );
		$week   = SiteDay::start( SiteDay::since( 7 ) );
		$month  = SiteDay::start( SiteDay::since( $window ) );
		$reads  = self::reads_sql();

		return array(
			'enabled'    => (bool) $settings->enabled( 'enable_activity' ),
			// Whether ordinary page reads are recorded — then every count below holds
			// pages too, not only the agent files. {@see Audience::limits()}
			'pageViews'  => (bool) $settings->enabled( 'log_page_views' ),
			// Two different numbers once an owner keeps more than the dashboard shows: `window`
			// is what these cards cover, `retention` is what still exists (and what the Request
			// log can page through). The UI must not use one where it means the other.
			'window'     => $window,
			// ⭐ The window's FIRST DAY, shipped beside the totals it produced. A
			// screen that links from one of those numbers has to filter the target
			// by the same span, and recomputing this date in the browser would put
			// the boundary in a second timezone. {@see Audience::from_stats()}
			'since'      => SiteDay::since( $window ),
			'today'      => SiteDay::today(),
			'retention'  => self::retention_days(),
			'autoPrune'  => self::auto_prune(),
			'maxRows'    => self::max_rows(),
			// Whether flagged clients' addresses are being stored: the card may only say
			// "no IP addresses" while this is off. {@see FlaggedIps}
			'storesIps'  => (bool) $settings->enabled( 'store_flagged_ips' ),
			'totals'     => array(
				'today'  => self::count_since( $today ),
				'week'   => self::count_since( $week ),
				'month'  => self::count_since( $month ),
				// Of `month`, the ordinary page reads; the rest are agent files. Same rules
				// as `month`, so the Machines card's split adds up to its headline.
				'pages'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE $reads AND hit_at >= %s AND endpoint = %s", $month, PageViews::LABEL ) ), // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived table name; every value is bound via prepare().
				'all'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ), // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived table name (not user input); SQL identifiers can't be bound via prepare().
				'agents' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT agent) FROM $table WHERE $reads AND hit_at >= %s", $month ) ), // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived table name; the value is bound via prepare().
				// ⭐⭐ COUNTED HERE, BESIDE THE NUMBERS IT SITS NEXT TO — his rule,
				// 2026-08-21: one source of truth, no surface counting for itself.
				// This is the log, the same table, the same $month boundary and the
				// same instant as the three totals above, so the Machines card can
				// never again disagree with the Requests screen beneath it.
				// ⛔ It replaced a count taken from the REVIEW QUEUE, which is a
				// different population: the queue holds what still needs a decision,
				// so a dismissed impostor left it and the headline fell back to
				// zero — on his site, 11 forgeries in the window read as "0 caught
				// faking an identity". A queue is a to-do list; this is a record.
				'impostors' => self::count_since( $month, 2 ),
			),
			// Rows in each breakdown are filterable (a site may want more or fewer),
			// clamped to a sane 1–200: agentimus_activity_{clients,endpoints}_limit.
			'byAgent'      => self::group_counts( 'agent', $month, self::clamp_limit( apply_filters( 'agentimus_activity_clients_limit', self::TOP_CLIENTS ) ) ),
			'byEndpoint'   => self::group_counts( 'endpoint', $month, self::clamp_limit( apply_filters( 'agentimus_activity_endpoints_limit', self::TOP_ENDPOINTS ) ) ),
			'daily'        => self::daily(),
			'recent'       => self::recent( self::RECENT_ROWS ),
			'threats'      => self::threats( $settings ),
			'referrals'    => Referrals::summary( $window ),
			// What the referral map could NOT name. An empty, disabled shell unless the
			// owner turned the diagnostic on, so it costs no query on a normal dashboard.
			'unknownSources' => UnknownSources::summary( $window ),
		);
	}

	/**
	 * Count rows on/after a GMT threshold.
	 *
	 * @param string $threshold GMT datetime.
	 * @return int
	 */
	/**
	 * Rows grouped by a whitelisted column over a window, busiest first.
	 *
	 * ⭐⭐ ONE DEFINITION OF "COUNT BY CLIENT", his rule 2026-08-21. The weekly
	 * digest used to carry its own copy of this query with its own window; two
	 * hand-written aggregates of the same thing agree only until one is edited.
	 * The dashboard's breakdown and the digest's now differ in ARGUMENTS — the
	 * window each asks about — and in nothing else.
	 *
	 * ⛔ {@see reads_sql()}, like every read total: a turned-away request fetched
	 * nothing and must never inflate a client's hits. {@see count_between()} for
	 * the one deliberate exception (verdict counts, which DO include refusals).
	 *
	 * @param string $column 'agent' or 'endpoint' (anything else falls back to 'agent').
	 * @param string $from   GMT threshold, inclusive.
	 * @param int    $limit  Max rows.
	 * @param string $to     Optional GMT upper bound, exclusive. Open-ended when ''.
	 * @return array<int,array{label:string,hits:int}>
	 */
	public static function counts_by( $column, $from, $limit, $to = '' ) {
		global $wpdb;
		$table  = Table::name();
		$column = in_array( $column, array( 'agent', 'endpoint' ), true ) ? $column : 'agent';

		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived table name and $column is whitelisted just above; SQL identifiers cannot be bound via prepare(), and every VALUE is.
		$where  = self::reads_sql() . ' AND hit_at >= %s';
		$params = array( $from );
		if ( '' !== $to ) {
			$where   .= ' AND hit_at < %s';
			$params[] = $to;
		}
		$params[] = $limit;
		$rows     = $wpdb->get_results(
			$wpdb->prepare( "SELECT $column AS label, COUNT(*) AS hits FROM $table WHERE $where GROUP BY $column ORDER BY hits DESC LIMIT %d", $params ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return array_map(
			static function ( $r ) {
				return array(
					'label' => (string) $r['label'],
					'hits'  => (int) $r['hits'],
				);
			},
			(array) $rows
		);
	}

	private static function count_since( $threshold, $verdict = null ) {
		global $wpdb;
		$table = Table::name();
		$reads = self::reads_sql();
		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived table name; every value is bound via prepare().
		if ( null === $verdict ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE $reads AND hit_at >= %s", $threshold ) );
		}
		// ⛔ SAME SPLIT AS count_between(), deliberately: a verdict count INCLUDES
		// refusals. A forgery that was turned away is exactly what that number
		// reports, and excluding it is the bug Guard::maybe_block() documents —
		// switching enforcement on used to make the site's own security signal
		// read zero.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE hit_at >= %s AND verdict = %d", $threshold, $verdict ) );
		// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Count rows in a half-open GMT window [$from, $to). With no verdict, refused
	 * requests are excluded — a turned-away request fetched nothing, so it must never
	 * inflate "agent visits". A verdict filter (e.g. 2 = proven impostor) deliberately
	 * COUNTS refusals: a forgery turned away is exactly what that count reports. The
	 * refused-vs-not convention lives here with the table, not in each caller.
	 *
	 * @param string   $from    GMT datetime, inclusive.
	 * @param string   $to      GMT datetime, exclusive.
	 * @param int|null $verdict Verdict filter, or null for reads only.
	 * @return int
	 */
	public static function count_between( $from, $to, $verdict = null ) {
		global $wpdb;
		$table = Table::name();
		$reads = self::reads_sql();
		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived table name; every value is bound via prepare().
		if ( null === $verdict ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE $reads AND hit_at >= %s AND hit_at < %s", $from, $to ) );
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE hit_at >= %s AND hit_at < %s AND verdict = %d", $from, $to, $verdict ) );
		// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Top counts grouped by a column over the window, each row carrying a within-window
	 * volume trend (for a growth/down arrow). The trend is computed from a gap-filled daily
	 * series built here; retention == window, so there is no prior period to compare against
	 * {@see trend_pct}. The series itself isn't shipped — only the resulting trend.
	 *
	 * @param string $column 'agent' or 'endpoint' (whitelisted).
	 * @param string $since  GMT threshold (the reporting window; sets the shown totals).
	 * @param int    $limit  Max rows.
	 * @return array<int,array{label:string,hits:int,trend:int|null}>
	 */
	private static function group_counts( $column, $since, $limit ) {
		global $wpdb;
		$table  = Table::name();
		$column = in_array( $column, array( 'agent', 'endpoint' ), true ) ? $column : 'agent';

		// The calendar-day window the sparkline series spans — matched to {@see daily()}
		// so the two charts line up.
		$days  = self::report_days();
		$start = SiteDay::start( SiteDay::since( $days ) );
		$day   = SiteDay::sql( 'hit_at', $start );
		$reads = self::reads_sql();

		$rows = self::counts_by( $column, $since, $limit );
		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived table and $column is whitelisted just above; SQL identifiers can't be bound via prepare(), only the values ($start), which are.
		// One bounded pass (distinct labels x days) for every label's per-day counts; the
		// top-N are picked out below, aligned to a gap-filled day list.
		$series_rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT $column AS label, $day AS d, COUNT(*) AS c FROM $table WHERE $reads AND hit_at >= %s GROUP BY $column, $day", $start ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$by = array(); // label => ( 'Y-m-d' => count ).
		foreach ( (array) $series_rows as $r ) {
			$by[ (string) $r['label'] ][ (string) $r['d'] ] = (int) $r['c'];
		}
		$dates = array(); // Ordered oldest → newest, gap-filled.
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$dates[] = SiteDay::shift( SiteDay::today(), -$i );
		}

		// Per client only: who its requests really came from. A file is not a
		// claimant, so the endpoint breakdown carries no such split.
		$identity = 'agent' === $column ? self::identity_split( $since ) : null;

		return array_map(
			static function ( $r ) use ( $by, $dates, $identity ) {
				$label  = (string) $r['label'];
				$counts = isset( $by[ $label ] ) ? $by[ $label ] : array();
				$series = array();
				foreach ( $dates as $d ) {
					$series[] = isset( $counts[ $d ] ) ? (int) $counts[ $d ] : 0;
				}
				// The two half-window sums the trend is computed FROM ride along,
				// so the admin's tooltip can explain the arrow with real numbers
				// instead of leaving a bare percentage to be guessed at.
				$n    = count( $series );
				$half = intdiv( $n, 2 );
				$row  = array(
					'label'   => $label,
					'hits'    => (int) $r['hits'],
					'trend'   => self::trend_pct( $series ),
					'earlier' => array_sum( array_slice( $series, 0, $half ) ),
					'recent'  => array_sum( array_slice( $series, $n - $half ) ),
				);
				if ( null !== $identity ) {
					$split = isset( $identity[ $label ] ) ? $identity[ $label ] : array( 'verified' => 0, 'spoofed' => 0, 'spoofedRefused' => 0 );
					// `hits` counts reads; a spoofed request that was served is one
					// of them, a refused one is not. What is left after the proven
					// and the disproven is what nobody checked.
					$row['verified']       = $split['verified'];
					$row['spoofed']        = $split['spoofed'];
					$row['spoofedRefused'] = $split['spoofedRefused'];
					$row['unchecked']      = max( 0, $row['hits'] - $split['verified'] - ( $split['spoofed'] - $split['spoofedRefused'] ) );
				}
				return $row;
			},
			(array) $rows
		);
	}

	/**
	 * Per declared client name: how many of its requests were proven to be
	 * that client, and how many were proven NOT to be.
	 *
	 * ⭐ The number a name-counting tool cannot produce: "GPTBot, 1,265 requests"
	 * says who was CLAIMED. This says how many of those were really there.
	 *
	 * ⛔ `verified` counts reads (refused = 0), like `hits`. `spoofed` counts
	 * EVERY disproven request, served or turned away — the same deliberate
	 * exception the site-wide impostor count makes ({@see count_between()}): a
	 * refused impostor is still an impostor. `spoofedRefused` says how many of
	 * them got nothing, so the two can be told apart on screen.
	 *
	 * @param string $since GMT threshold, inclusive.
	 * @return array<string,array{verified:int,spoofed:int,spoofedRefused:int}> By client label.
	 */
	public static function identity_split( $since ) {
		global $wpdb;
		$table = Table::name();
		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived table name; identifiers cannot be bound via prepare().
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT agent AS label, SUM( verdict = 1 AND refused = 0 ) AS verified, SUM( verdict = 2 ) AS spoofed, SUM( verdict = 2 AND refused = 1 ) AS spoofed_refused FROM $table WHERE hit_at >= %s AND verdict IN ( 1, 2 ) GROUP BY agent",
				$since
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ (string) $r['label'] ] = array(
				'verified'       => (int) $r['verified'],
				'spoofed'        => (int) $r['spoofed'],
				'spoofedRefused' => (int) $r['spoofed_refused'],
			);
		}
		return $out;
	}

	/**
	 * Within-window volume trend as a signed percentage: the recent half of a daily
	 * series against the earlier half. `null` means "new" — activity now with no earlier
	 * baseline, where a percentage would mislead. When odd-length, the middle day is
	 * dropped so the two halves stay the same size. Pure, so it is unit-testable.
	 *
	 * @param array<int,int> $series Daily counts, oldest → newest.
	 * @return int|null Signed % change, capped to ±999; null = new.
	 */
	public static function trend_pct( array $series ) {
		$n = count( $series );
		if ( $n < 2 ) {
			return 0;
		}
		$half    = intdiv( $n, 2 );
		$earlier = array_sum( array_slice( $series, 0, $half ) );
		$recent  = array_sum( array_slice( $series, $n - $half ) );
		if ( 0 === $earlier ) {
			return $recent > 0 ? null : 0;
		}
		$pct = (int) round( ( $recent - $earlier ) / $earlier * 100 );
		return max( -999, min( 999, $pct ) );
	}

	/**
	 * Clamp a (filtered) breakdown row-limit to a sane 1–200, so a stray filter value
	 * can't request zero rows or an unbounded query.
	 *
	 * @param mixed $n Requested limit.
	 * @return int
	 */
	private static function clamp_limit( $n ) {
		return max( 1, min( 200, (int) $n ) );
	}

	/** Per-day detail keeps at most this many rows per dimension; the rest roll
	 *  into a "+N more" so the inline card never grows with traffic. */
	const DAY_TOP = 5;

	/**
	 * Hits per day for the sparkline, gap-filled so every day is present. Each day
	 * also carries a compact breakdown — its top clients and top endpoints (capped
	 * at {@see DAY_TOP}) plus the *distinct* count of each — so the chart can show a
	 * "who/what drove this day" detail card without ever ballooning: a day with 50
	 * distinct endpoints still returns 5 rows and `endpointCount = 50`.
	 *
	 * @return array<int,array{date:string,hits:int,clients:array,clientCount:int,endpoints:array,endpointCount:int}>
	 */
	private static function daily() {
		global $wpdb;
		$table = Table::name();
		$days  = self::report_days();
		$since = SiteDay::start( SiteDay::since( $days ) );
		$day   = SiteDay::sql( 'hit_at', $since );
		$reads = self::reads_sql();

		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived table name; the value ($since) is bound via prepare().
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT $day AS d, COUNT(*) AS c FROM $table WHERE $reads AND hit_at >= %s GROUP BY $day", $since ),
			OBJECT_K
		);
		// Per-day breakdowns, each ordered by count DESC across all days — so the
		// first rows bucketed into a given day are that day's busiest (a global
		// DESC sort preserves the order within each day's subgroup too).
		$client_rows   = $wpdb->get_results(
			$wpdb->prepare( "SELECT $day AS d, agent AS label, COUNT(*) AS c FROM $table WHERE $reads AND hit_at >= %s GROUP BY $day, agent ORDER BY c DESC", $since ),
			ARRAY_A
		);
		$endpoint_rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT $day AS d, endpoint AS label, COUNT(*) AS c FROM $table WHERE $reads AND hit_at >= %s GROUP BY $day, endpoint ORDER BY c DESC", $since ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$by_client   = self::bucket_breakdown( $client_rows );
		$by_endpoint = self::bucket_breakdown( $endpoint_rows );
		$empty       = array( 'top' => array(), 'count' => 0 );

		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$date = SiteDay::shift( SiteDay::today(), -$i );
			$c    = isset( $by_client[ $date ] ) ? $by_client[ $date ] : $empty;
			$e    = isset( $by_endpoint[ $date ] ) ? $by_endpoint[ $date ] : $empty;
			$out[] = array(
				'date'          => $date,
				'hits'          => isset( $rows[ $date ] ) ? (int) $rows[ $date ]->c : 0,
				'clients'       => $c['top'],
				'clientCount'   => $c['count'],
				'endpoints'     => $e['top'],
				'endpointCount' => $e['count'],
			);
		}
		return $out;
	}

	/**
	 * Fold count-ordered {d,label,c} rows into per-day {top: first DAY_TOP rows,
	 * count: distinct labels}. Input is sorted by count DESC, so the kept rows are
	 * each day's busiest, while `count` still reflects the full distinct total.
	 *
	 * @param array $rows Ordered breakdown rows.
	 * @return array<string,array{top:array<int,array{label:string,hits:int}>,count:int}>
	 */
	private static function bucket_breakdown( $rows ) {
		$by = array();
		foreach ( (array) $rows as $r ) {
			$date = (string) $r['d'];
			if ( ! isset( $by[ $date ] ) ) {
				$by[ $date ] = array( 'top' => array(), 'count' => 0 );
			}
			++$by[ $date ]['count'];
			if ( count( $by[ $date ]['top'] ) < self::DAY_TOP ) {
				$by[ $date ]['top'][] = array( 'label' => (string) $r['label'], 'hits' => (int) $r['c'] );
			}
		}
		return $by;
	}

	/**
	 * Most recent activity, grouped by client, address and User-Agent IN THE QUERY.
	 * Grouping after a 50-hit cut let one crawler's burst fill the card: on heera.it
	 * 10-27, 47 of 50 hits were one bot and "Latest 50" showed four rows. The groups
	 * come from the newest RECENT_SPAN served hits — bounded so the query never walks
	 * the whole log — and each is dated by its newest hit and shows the network of
	 * its newest hit that has one.
	 *
	 * @param int $limit Rows (groups).
	 * @return array<int,array{endpoint:string,agent:string,ua:string,network:string,verdict:int,at:string,hits:int}>
	 */
	private static function recent( $limit ) {
		global $wpdb;
		$table = Table::name();
		$reads = self::reads_sql();
		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived table name; the values are bound via prepare().
		$groups = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COUNT(*) AS hits, MAX(id) AS last_id, MAX(CASE WHEN network <> '' THEN id END) AS net_id
				FROM ( SELECT id, endpoint, agent, ua, network FROM $table WHERE $reads ORDER BY id DESC LIMIT %d ) AS h
				GROUP BY agent, endpoint, ua ORDER BY last_id DESC LIMIT %d",
				self::RECENT_SPAN,
				$limit
			),
			ARRAY_A
		);
		$ids = array();
		foreach ( (array) $groups as $g ) {
			$ids[] = (int) $g['last_id'];
			if ( null !== $g['net_id'] ) {
				$ids[] = (int) $g['net_id'];
			}
		}
		$by_id = array();
		if ( $ids ) {
			$in   = implode( ',', array_unique( $ids ) ); // Integers we cast above.
			$rows = $wpdb->get_results( "SELECT id, endpoint, agent, ua, network, verdict, hit_at FROM $table WHERE id IN ( $in )", ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$by_id[ (int) $r['id'] ] = $r;
			}
		}
		// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$out = array();
		foreach ( (array) $groups as $g ) {
			$last = (int) $g['last_id'];
			if ( ! isset( $by_id[ $last ] ) ) {
				continue; // Pruned between the two reads.
			}
			$row = $by_id[ $last ];
			$net = null !== $g['net_id'] ? (int) $g['net_id'] : 0;
			if ( '' === (string) $row['network'] && isset( $by_id[ $net ] ) ) {
				$row['network'] = $by_id[ $net ]['network'];
				$row['verdict'] = $by_id[ $net ]['verdict'];
			}
			$out[] = self::hit_row( $row ) + array( 'hits' => (int) $g['hits'] );
		}
		return $out;
	}

	/**
	 * Every hit recorded on one of the site's days, newest first and capped —
	 * the *full* day, not the recent window {@see recent()} is limited to. Powers
	 * the dashboard's per-day "View requests" modal.
	 *
	 * @param string $date  The site's day, 'Y-m-d'.
	 * @param int    $limit Max rows to return.
	 * @return array{date:string,total:int,rows:array<int,array{endpoint:string,agent:string,ua:string,network:string,verdict:int,path:string,title:string,at:string}>,capped:bool}
	 */
	public static function day_requests( $date, $limit = 500 ) {
		global $wpdb;
		$table = Table::name();
		$limit = max( 1, min( 2000, (int) $limit ) );
		// Half-open range on hit_at (indexed) instead of DATE(hit_at) = date.
		$start = SiteDay::start( $date );
		$end   = SiteDay::end( $date );
		$reads = self::reads_sql();

		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived table name; the values are bound via prepare().
		$total = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE $reads AND hit_at >= %s AND hit_at < %s", $start, $end )
		);
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT endpoint, agent, ua, network, verdict, path, accept, hit_at FROM $table WHERE $reads AND hit_at >= %s AND hit_at < %s ORDER BY id DESC LIMIT %d", $start, $end, $limit ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter

		// Each page row names its page, as the Request Log does. A day can hold
		// hundreds of reads of the same few pages, so each path is named once.
		$names = array();
		$out   = array();
		foreach ( (array) $rows as $r ) {
			$path = isset( $r['path'] ) ? (string) $r['path'] : '';
			if ( '' !== $path && isset( $names[ $path ] ) ) {
				$row           = self::hit_row( $r );
				$row['title']  = $names[ $path ][0];
				$row['postId'] = $names[ $path ][1];
			} else {
				$row = self::named_row( $r );
				if ( '' !== $path ) {
					$names[ $path ] = array( $row['title'], $row['postId'] );
				}
			}
			$out[] = $row;
		}

		return array(
			'date'   => (string) $date,
			'total'  => $total,
			'rows'   => $out,
			'capped' => $total > count( $out ),
		);
	}

	/**
	 * The oldest moment a record can still exist, or '' when there is no such moment.
	 *
	 * The floor exists ONLY because the nightly prune deletes below it. With auto-delete off,
	 * rows age indefinitely (until the cap trims them), so clamping to a retention "floor"
	 * would hide surviving records that the log is supposed to show.
	 *
	 * @return string GMT datetime, or '' for no lower bound.
	 */
	private static function history_floor() {
		if ( ! self::auto_prune() ) {
			return '';
		}
		return gmdate( 'Y-m-d H:i:s', time() - self::retention_days() * DAY_IN_SECONDS );
	}

	/**
	 * Every different user agent in the log, busiest first.
	 *
	 * ⚠️ Reads the whole table, so this belongs behind an owner's click and nowhere
	 * on a public request. The table is capped, which keeps that bounded.
	 *
	 * @param int $limit Most different user agents to return.
	 * @return array<int,array{ua:string,hits:int,verified:int,last:string}>
	 */
	public static function ua_index( $limit = 5000 ) {
		global $wpdb;
		$table = Table::name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table name.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ua, COUNT(*) AS hits, SUM( verdict = 1 ) AS verified, MAX( hit_at ) AS last_at FROM {$table} GROUP BY ua ORDER BY hits DESC LIMIT %d", (int) $limit ), ARRAY_A );

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'ua'       => (string) $row['ua'],
				'hits'     => (int) $row['hits'],
				'verified' => (int) $row['verified'],
				'last'     => (string) $row['last_at'],
			);
		}
		return $out;
	}

	/**
	 * The distinct values the log's filters can offer, so the UI can present dropdowns
	 * instead of asking an owner to type a crawler's exact name from memory.
	 *
	 * Every list is bounded by the retained window (a value that can't be matched isn't
	 * worth offering) and ordered by how often it appears, so the clients you actually get
	 * sit at the top. Each is capped: `agent` and `endpoint` are low-cardinality by design,
	 * but `network` grows with the internet, and a select with 5,000 entries is not a
	 * control — it's a wall.
	 *
	 * @return array{agents:string[],endpoints:string[],networks:string[]}
	 */
	public static function log_facets() {
		global $wpdb;
		$table = Table::name();
		// '' (auto-delete off) means every stored row is fair game; 1970 is an inert bound.
		$since = self::history_floor();
		$since = ( '' === $since ) ? '1970-01-01 00:00:00' : $since;

		$distinct = static function ( $column ) use ( $wpdb, $table, $since ) {
			// $column is whitelisted by the caller below; SQL identifiers can't be bound.
			// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table/$column are ours, not user input; $since is bound via prepare().
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT $column FROM $table WHERE hit_at >= %s AND $column <> '' GROUP BY $column ORDER BY COUNT(*) DESC LIMIT %d",
					$since,
					self::FACET_LIMIT
				)
			);
			// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter
			return array_values( array_map( 'strval', (array) $rows ) );
		};

		return array(
			'agents'    => $distinct( 'agent' ),
			'endpoints' => $distinct( 'endpoint' ),
			'networks'  => $distinct( 'network' ),
			// Every operator that has ever signed to this site. Usually empty —
			// almost nothing signs yet — and that emptiness is itself the answer
			// the filter's "Any signature" option exists to deliver.
			'signers'   => $distinct( 'signer' ),
		);
	}

	/**
	 * Shape one raw hit row for the client. The single place that decides what a request
	 * row looks like — {@see recent()}, {@see day_requests()} and {@see log()} all use it.
	 *
	 * @param array $r Raw row (endpoint, agent, ua, network, verdict, hit_at).
	 * @return array{endpoint:string,agent:string,ua:string,network:string,verdict:int,at:string}
	 */
	private static function hit_row( array $r ) {
		$accept = isset( $r['accept'] ) ? (string) $r['accept'] : '';
		return array(
			'endpoint'        => (string) $r['endpoint'],
			'agent'           => (string) $r['agent'],
			'ua'              => (string) $r['ua'],
			'network'         => (string) $r['network'], // '' unless "identify every bot" is on.
			'verdict'         => (int) $r['verdict'],     // 1 = forward-confirmed; a network with verdict != 1 is self-declared (PTR only).
			// Web Bot Auth face: with verdict 1, WHO the signature proves ("OpenAI agent");
			// with verdict 0, WHO signed validly but is not an operator this site
			// recognises ("agents.acme.example") — proof of identity that earns no
			// standing, which is still worth showing; with verdict 2, WHO the failed
			// signature claimed ("chatgpt.com"). '' = no signature was involved at all
			// and the verdict came from DNS/ranges (or nothing).
			'signer'          => isset( $r['signer'] ) ? (string) $r['signer'] : '',
			// TRUE = turned away at the door, never served. Counts toward no read total;
			// the row exists so a proven impostor can't be refused in silence.
			'refused'         => ! empty( $r['refused'] ),
			// Which page a `page` row read, site-relative. '' for every other surface
			// (its label already IS the address) and for rows recorded before 1.51.7.
			'path'            => isset( $r['path'] ) ? (string) $r['path'] : '',
			// The request's Accept header. '' when the client sent none, and on rows
			// recorded before the column existed.
			'accept'          => $accept,
			// TRUE when that header names markdown at all.
			'asksMarkdown'    => Endpoints::accepts_markdown( $accept ),
			// TRUE when it ranks markdown above HTML: the test a page URL uses to
			// decide whether it may answer with markdown, when that is turned on.
			'prefersMarkdown' => Endpoints::prefers_markdown( $accept ),
			'at'              => gmdate( 'c', strtotime( $r['hit_at'] . ' UTC' ) ),
		);
	}

	/**
	 * A log row, with its page NAMED — the post's title, "Homepage", "Tag: x" —
	 * by the same namer every search surface uses ({@see Pages::title()}), so a
	 * page reads the same here as on the opportunity cards. '' when the row has
	 * no path; the path itself when the site cannot name it (a gone post).
	 *
	 * @param array $r Raw row.
	 * @return array
	 */
	private static function named_row( array $r ) {
		$row  = self::hit_row( $r );
		$path = $row['path'];
		if ( '' === $path ) {
			$row['title']  = '';
			$row['postId'] = 0;
			return $row;
		}
		// The stored path is host-relative (a subdirectory install's base is part
		// of it), so the URL is the site's own origin plus the path — never
		// home_url( $path ), which would add the base a second time.
		$home         = wp_parse_url( home_url( '/' ) );
		$origin       = ( isset( $home['scheme'] ) ? $home['scheme'] : 'https' ) . '://' . ( isset( $home['host'] ) ? $home['host'] : '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		$url           = $origin . $path;
		// The post this page is, so a row can open its Page Insight. 0 = not one post.
		$row['postId'] = Pages::resolve( $url );
		$row['title']  = Pages::title( $row['postId'], $url );
		return $row;
	}

	/**
	 * The filtered, paged request log — the "what did this agent actually do" view the
	 * dashboard's rollups can't answer. Every argument is optional; with none, it returns
	 * the newest page of the whole retained window.
	 *
	 * Paging is KEYSET (`id < $before`), not OFFSET. Walking back through tens of thousands
	 * of rows with OFFSET costs more on every page, and a crawler inserting mid-walk shifts
	 * the window so a row can be skipped or repeated. An id cursor is stable and flat-cost.
	 *
	 * Rows are bounded on `hit_at`, NOT translated into an id range. `id` happens to be
	 * monotonic with `hit_at` in production (Recorder always stamps "now"), but nothing
	 * enforces it — a backfill or a test fixture can insert an old hit with a fresh id, and
	 * an id-range filter would silently drop it. The ordering key stays `id` (stable, unique);
	 * only the range predicate is time.
	 *
	 * `ua` is a PREFIX match: `KEY ua(191)` can serve `LIKE 'x%'` but never `LIKE '%x%'`.
	 *
	 * @param array $args from, to (Y-m-d), agent, endpoint, network, verdict, signer
	 *                    ('*' = signed by anyone), ua, before, per_page.
	 * @return array{rows:array,total:int,perPage:int,cursor:?int,hasMore:bool,retentionDays:int,autoPrune:bool,maxRows:int,verifyOn:bool,identifyOn:bool}
	 */
	/**
	 * One filter value, or several, as a clean list.
	 *
	 * ⭐ ONE PLACE THAT DECIDES WHAT "SEVERAL" MEANS, so the REST layer, the MCP
	 * ability and any future caller cannot disagree about it. Accepts an array or
	 * a comma-separated string (what a query string can carry), trims each part,
	 * drops the empties and de-duplicates — a picker that sends the same value
	 * twice must not widen the SQL by a redundant OR.
	 *
	 * ⚠️ PUBLIC because it is the contract, not a detail: it is what every caller
	 * means by "several", and it is pinned by tests so the meaning cannot drift.
	 * Pure — no DB — like {@see trend_pct()}.
	 *
	 * @param mixed $value Array, comma-separated string, or scalar.
	 * @return array<int,string> Values, in the order given, never containing ''.
	 */
	public static function as_list( $value ) {
		if ( is_array( $value ) ) {
			$parts = $value;
		} elseif ( is_scalar( $value ) ) {
			$parts = explode( ',', (string) $value );
		} else {
			return array();
		}
		$out = array();
		foreach ( $parts as $p ) {
			if ( ! is_scalar( $p ) ) {
				continue;
			}
			$p = trim( (string) $p );
			if ( '' !== $p && ! in_array( $p, $out, true ) ) {
				$out[] = $p;
			}
		}
		return $out;
	}

	/**
	 * The WHERE clause every request-log read shares: the date window and the
	 * value filters, as SQL fragments and their bound values. One place, so the
	 * row list and the visit list can never disagree about what a filter means.
	 *
	 * @param array $args See {@see log()}.
	 * @return array{0:string[],1:array} WHERE fragments (AND-ed) and their values.
	 */
	private static function filter( array $args ) {
		global $wpdb;

		// Nothing older than the floor exists, so asking for it would only scan. With
		// auto-delete off there is no floor: older rows survive until the cap trims them, and
		// the log must still page back to them.
		$floor = self::history_floor();
		$start = ! empty( $args['from'] ) ? SiteDay::start( $args['from'] ) : $floor;
		if ( '' === $start ) {
			$start = '1970-01-01 00:00:00';
		} elseif ( '' !== $floor && $start < $floor ) {
			$start = $floor;
		}
		// Half-open upper bound, matching day_requests(): [start, end).
		$end = ! empty( $args['to'] )
			? SiteDay::end( $args['to'] )
			: gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );

		$where  = array( 'hit_at >= %s', 'hit_at < %s' );
		$params = array( $start, $end );

		// ⭐⭐ EVERY VALUE FILTER TAKES A LIST — his call, 2026-08-21: one choice per
		// control "is not very flexible". A single value still works and still
		// compiles to `col = %s`; a list compiles to IN (...). ⛔ An empty list is
		// NO filter, never `IN ()` — which is a syntax error in MySQL and would
		// have turned "clear the picker" into a 500.
		foreach ( array( 'agent', 'endpoint', 'network' ) as $col ) {
			$vals = self::as_list( isset( $args[ $col ] ) ? $args[ $col ] : '' );
			if ( ! $vals ) {
				continue;
			}
			if ( 1 === count( $vals ) ) {
				$where[]  = "$col = %s";
				$params[] = $vals[0];
			} else {
				$where[] = "$col IN (" . implode( ', ', array_fill( 0, count( $vals ), '%s' ) ) . ')';
				$params  = array_merge( $params, $vals );
			}
		}
		// 'refused' is an OUTCOME, not a verdict value — it shares this control
		// because "was this client turned away?" is the same question the
		// verification filter answers, asked one step further along.
		// ⚠️ So a multi-pick here can mix the two: "Spoofed OR Refused" is a
		// perfectly ordinary thing to ask, and they live in different columns.
		// The parts are OR'd inside one bracketed group, which then AND's with
		// every other filter — pick two verifications and you widen that control,
		// you do not widen the query.
		$verdicts = self::as_list( isset( $args['verdict'] ) ? $args['verdict'] : '' );
		if ( $verdicts ) {
			$parts = array();
			$ints  = array();
			foreach ( $verdicts as $v ) {
				if ( 'refused' === $v ) {
					$parts[] = 'refused = 1';
					continue;
				}
				// Its opposite: what every read count on the Dashboard holds.
				if ( 'served' === $v ) {
					$parts[] = 'refused = 0';
					continue;
				}
				if ( is_numeric( $v ) ) {
					$ints[] = (int) $v;
				}
			}
			if ( $ints ) {
				$ints    = array_values( array_unique( $ints ) );
				$parts[] = 1 === count( $ints )
					? 'verdict = %d'
					: 'verdict IN (' . implode( ', ', array_fill( 0, count( $ints ), '%d' ) ) . ')';
				$params  = array_merge( $params, $ints );
			}
			if ( $parts ) {
				$where[] = '(' . implode( ' OR ', $parts ) . ')';
			}
		}
		// ⭐⭐ THE SIGNATURE FILTER, AND ITS WILDCARD. The first question an owner
		// asks about Web Bot Auth is "has ANYTHING signed to me yet?" — and no list
		// of exact names can ask it, because you cannot pick the name of an
		// operator you have never seen. `*` means "carried a signature at all";
		// exact values narrow to one signer. The two mix inside one OR'd group,
		// exactly like verdict/refused above, so picking more widens this control
		// and never the query.
		// ⛔ `*` cannot collide with a stored value: a signer is a bare host or a
		// catalog label, and neither can ever be a lone asterisk.
		$signers = self::as_list( isset( $args['signer'] ) ? $args['signer'] : '' );
		if ( $signers ) {
			$parts = array();
			$names = array();
			foreach ( $signers as $s ) {
				if ( '*' === $s ) {
					$parts[] = "signer <> ''";
					continue;
				}
				$names[] = $s;
			}
			if ( $names ) {
				$names   = array_values( array_unique( $names ) );
				$parts[] = 1 === count( $names )
					? 'signer = %s'
					: 'signer IN (' . implode( ', ', array_fill( 0, count( $names ), '%s' ) ) . ')';
				$params  = array_merge( $params, $names );
			}
			if ( $parts ) {
				$where[] = '(' . implode( ' OR ', $parts ) . ')';
			}
		}
		if ( ! empty( $args['ua'] ) ) {
			// esc_like, or a needle of "%x" silently becomes a full-table contains-search.
			$where[]  = 'ua LIKE %s';
			$params[] = $wpdb->esc_like( (string) $args['ua'] ) . '%';
		}
		if ( ! empty( $args['q'] ) ) {
			// The search box: every word must appear in one of these columns.
			// Contains, not prefix, and esc_like so a typed % or _ is a character.
			// The table is capped (50,000 rows) and already cut to the dates, so
			// a few LIKEs stay cheap.
			foreach ( (array) $args['q'] as $word ) {
				$word = (string) $word;
				if ( '' === $word ) {
					continue;
				}
				$like     = '%' . $wpdb->esc_like( $word ) . '%';
				$where[]  = '(agent LIKE %s OR path LIKE %s OR ua LIKE %s OR network LIKE %s)';
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
			}
		}
		if ( ! empty( $args['hide_self'] ) && function_exists( 'home_url' ) ) {
			// The site's own loopbacks (cron, site health), hidden unless asked
			// for (review 12-06: they filled the top of the log).
			$where[]  = 'ua NOT LIKE %s';
			$params[] = self::self_ua_like( home_url( '/' ) );
		}
		if ( ! empty( $args['post'] ) ) {
			// One post's reads, on the `post_hit` index — the same rows its traffic counts.
			$where[]  = 'post_id = %d';
			$params[] = (int) $args['post'];
		}

		return array( $where, $params );
	}

	/**
	 * What counts as a read, as a WHERE fragment with its value already bound.
	 *
	 * ⛔ refused = 0: a turned-away request fetched nothing. And never the site's
	 * own calls (cron, site health), the rows the Request Log hides: they are not
	 * AI, and a card that counted them disagreed with the log it opens (his call,
	 * 12-17). Every read count on the dashboard, the Report and the weekly email
	 * goes through here.
	 *
	 * @return string
	 */
	private static function reads_sql() {
		global $wpdb;
		return $wpdb->prepare( 'refused = 0 AND ua NOT LIKE %s', self::self_ua_like( home_url( '/' ) ) );
	}

	/**
	 * A LIKE pattern for the user agent WordPress sends when this site calls
	 * itself: "WordPress/<version>; <home URL>".
	 *
	 * @param string $home The site's home URL.
	 * @return string
	 */
	public static function self_ua_like( $home ) {
		$home = rtrim( (string) $home, '/' );
		return 'WordPress/%; ' . addcslashes( $home, '\\_%' ) . '%';
	}

	public static function log( array $args = array() ) {
		global $wpdb;
		$table    = Table::name();
		$per_page = self::clamp_limit( isset( $args['per_page'] ) ? $args['per_page'] : 50 );
		$before   = isset( $args['before'] ) ? max( 0, (int) $args['before'] ) : 0;
		list( $where, $params ) = self::filter( $args );

		$filter_sql    = implode( ' AND ', $where );
		$filter_params = $params;

		// The cursor narrows the page, never the total — "showing 50 of 3,412" must count
		// the whole filtered set, not what's left below the cursor.
		if ( $before > 0 ) {
			$where[]  = 'id < %d';
			$params[] = $before;
		}
		$page_sql = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived name; every value is bound via prepare().
		$total = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE $filter_sql", $filter_params )
		);

		// ⭐⭐ SORTING, AND THE PAGING THAT FOLLOWS IT — his call, 2026-08-21:
		// "sortable all". The default (newest first) keeps KEYSET paging: `id <
		// cursor` is exact, never drifts when rows arrive mid-read, and never
		// makes the database count past what it skips.
		// ⛔ A keyset cursor cannot survive a different sort — `id < n` says
		// nothing about where you were in a list ordered by agent — so any other
		// column pages by OFFSET instead. The mode follows the sort rather than
		// the two being configured apart, because a cursor carried into a sorted
		// query is the kind of bug that looks like "some rows are missing".
		// ⚠️ Every sorted query still ends `, id DESC`: without a tiebreak, two
		// rows from the same client land in an order MySQL is free to change
		// between pages, which drops or repeats rows across a page boundary.
		$sortable = array(
			'at'       => 'hit_at',
			'client'   => 'agent',
			'endpoint' => 'endpoint',
			'ua'       => 'ua',
			// Status is two columns on screen — refused first, then the verdict —
			// so it is two columns in the ORDER BY, in that reading order.
			'status'   => 'refused, verdict',
			'network'  => 'network',
		);
		$sort_by  = isset( $args['orderby'] ) && isset( $sortable[ $args['orderby'] ] ) ? (string) $args['orderby'] : 'at';
		$sort_dir = ( isset( $args['order'] ) && 'asc' === strtolower( (string) $args['order'] ) ) ? 'ASC' : 'DESC';
		// An EXPLICIT offset opts out of keyset even on the default sort — the
		// numbered pager jumps to "page 7", which no cursor can address. Keyset
		// stays for cursor callers (MCP walks by `before`) and for page one,
		// where the two modes return the same rows anyway.
		$offset_req = max( 0, (int) ( isset( $args['offset'] ) ? $args['offset'] : 0 ) );
		$keyset     = ( 'at' === $sort_by && 'DESC' === $sort_dir && 0 === $offset_req );
		$offset     = $keyset ? 0 : $offset_req;

		if ( $keyset ) {
			$order_sql = 'id DESC';
			$tail_sql  = 'LIMIT %d';
			$tail_args = array( $per_page + 1 );
		} else {
			$cols      = explode( ',', $sortable[ $sort_by ] );
			$order_sql = implode( ', ', array_map( static function ( $c ) use ( $sort_dir ) {
				return trim( $c ) . ' ' . $sort_dir;
			}, $cols ) ) . ', id DESC';
			$tail_sql  = 'LIMIT %d OFFSET %d';
			$tail_args = array( $per_page + 1, $offset );
			// An offset page is cut from the FILTERED set, never from the cursor's
			// narrowed one — $page_sql adds `id < before`, which has no meaning here.
			$page_sql  = $filter_sql;
			$params    = $filter_params;
		}

		// Fetch one extra row to learn whether another page exists, without a second query.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, endpoint, agent, ua, network, verdict, signer, refused, path, accept, hit_at FROM $table WHERE $page_sql ORDER BY $order_sql $tail_sql",
				array_merge( $params, $tail_args )
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$rows     = (array) $rows;
		$has_more = count( $rows ) > $per_page;
		if ( $has_more ) {
			array_pop( $rows );
		}

		$last = end( $rows );

		return array(
			'rows'          => array_map( array( self::class, 'named_row' ), $rows ),
			'total'         => $total,
			'perPage'       => $per_page,
			// ⛔ A cursor ONLY in keyset mode. Handing one back from a sorted page
			// would invite the caller to page with a value that cannot locate it.
			'cursor'        => ( $keyset && $has_more && $last ) ? (int) $last['id'] : null,
			'hasMore'       => $has_more,
			// What the caller asked for, echoed back so a screen can render its
			// own header state from the answer rather than from what it hoped.
			'sort'          => array( 'by' => $sort_by, 'dir' => strtolower( $sort_dir ) ),
			'offset'        => $offset,
		) + self::log_meta();
	}

	/**
	 * The request log read as visits: each visitor's requests grouped while no more
	 * than {@see Visits::GAP} seconds pass between them. Newest visit first, unless
	 * `orderby` names one of {@see VISIT_SORTS} ({@see sorted_visits()}).
	 *
	 * Two ways to page, like the row list: `offset` (visits to skip — the numbered
	 * pager) or `before` (the previous page's `cursor`). Either way the answer counts
	 * every visit in `visitTotal`, from one light pass that keeps only where each
	 * visit starts; an offset then opens the page at that visit.
	 *
	 * The filters are the row list's own ({@see filter()}), applied BEFORE grouping:
	 * filter to one page and a visit counts only its requests for that page.
	 *
	 * Reads newest-first in chunks until the page's visits are all complete. The
	 * scan is bounded; on the rare log where one visitor never paused, the last
	 * visit can end at the bound and says so with `partial`.
	 *
	 * @param array $args The {@see log()} filters, plus before and per_page.
	 * @return array{visits:array,total:int,perPage:int,cursor:?int,hasMore:bool,gapSeconds:int}
	 */
	public static function visits( array $args = array() ) {
		global $wpdb;
		$table    = Table::name();
		$per_page = self::clamp_limit( isset( $args['per_page'] ) ? $args['per_page'] : 25 );
		$before   = isset( $args['before'] ) ? max( 0, (int) $args['before'] ) : 0;

		list( $where, $params ) = self::filter( $args );
		$filter_sql             = implode( ' AND ', $where );

		// ⭐ A header click sorts EVERY visit under the filters, not the page on
		// screen. Newest first stays on the walk below; any other order sorts the
		// counting pass's summaries and opens just this page's visits.
		$sort = self::visit_sort( $args );
		if ( null !== $sort ) {
			return self::sorted_visits( $filter_sql, $params, $sort[0], $sort[1], $per_page, isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0 );
		}

		$heads  = self::visit_heads( $filter_sql, $params );
		$offset = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;
		if ( $offset > 0 ) {
			// Past the last visit is an empty page, not the first one again.
			$before = isset( $heads[ $offset ] ) ? $heads[ $offset ] + 1 : 1;
		}

		$chunk  = 500;
		$budget = 20000;
		$pager  = new Visits( $per_page );
		$cursor = $before;
		$read   = 0;
		$done   = false;
		$seeded = false;

		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived name; every value is bound via prepare().
		$total = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE $filter_sql", $params )
		);

		while ( ! $done && $read < $budget ) {
			$page_sql    = $filter_sql . ( $cursor > 0 ? ' AND id < %d' : '' );
			$page_params = $cursor > 0 ? array_merge( $params, array( $cursor ) ) : $params;
			$rows        = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, endpoint, agent, ua, network, verdict, signer, refused, path, accept, hit_at FROM $table WHERE $page_sql ORDER BY id DESC LIMIT %d",
					array_merge( $page_params, array( $chunk ) )
				),
				ARRAY_A
			);
			if ( ! $rows ) {
				break;
			}

			// Page two onwards: the rows just above the cursor belong to visits an
			// earlier page showed. Read the gap's worth of them, so a row below that
			// chains onto one is skipped rather than shown as a visit of its own.
			if ( ! $seeded && $before > 0 ) {
				$top  = gmdate( 'Y-m-d H:i:s', strtotime( $rows[0]['hit_at'] . ' UTC' ) + Visits::GAP );
				$seed = (array) $wpdb->get_results(
					$wpdb->prepare(
						"SELECT id, agent, ua, network, hit_at FROM $table WHERE $filter_sql AND id >= %d AND hit_at <= %s ORDER BY id DESC LIMIT %d",
						array_merge( $params, array( $before, $top, $budget ) )
					),
					ARRAY_A
				);
				foreach ( $seed as $row ) {
					$pager->seed( $row );
				}
			}
			$seeded = true;

			foreach ( $rows as $row ) {
				++$read;
				if ( $pager->add( $row ) ) {
					$done = true;
					break;
				}
			}
			$cursor = (int) $rows[ count( $rows ) - 1 ]['id'];
			if ( count( $rows ) < $chunk ) {
				break;
			}
		}
		// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$page    = $pager->result();
		$partial = ! $done && $read >= $budget;
		$visits  = array();
		foreach ( $page['visits'] as $i => $visit ) {
			$visits[] = array(
				'id'      => (int) $visit['head']['id'],
				'agent'   => (string) $visit['head']['agent'],
				'network' => (string) $visit['head']['network'],
				'ua'      => (string) $visit['head']['ua'],
				'count'   => (int) $visit['count'],
				'first'   => gmdate( 'c', $visit['first'] ),
				'last'    => gmdate( 'c', $visit['last'] ),
				'seconds' => (int) ( $visit['last'] - $visit['first'] ),
				'rows'    => array_map( array( self::class, 'named_row' ), $visit['rows'] ),
				// Only the page's last visit can be cut by the scan bound.
				'partial' => $partial && count( $page['visits'] ) - 1 === $i,
			);
		}

		// The next page starts AT the first visit not taken, so `before` is one past it.
		// A scan that hit its bound mid-visit resumes below the last row it read; the
		// seed then carries that visit on, so its remaining rows are skipped, not
		// shown again as a new visit.
		$next = null !== $page['next'] ? $page['next'] + 1 : ( $partial ? $cursor : null );

		return array(
			'visits'     => $visits,
			'visitTotal' => count( $heads ),
			'total'      => $total,
			'perPage'    => $per_page,
			'offset'     => $offset,
			'cursor'     => $next,
			'hasMore'    => null !== $next,
			'gapSeconds' => Visits::GAP,
		) + self::log_meta();
	}

	/** Columns By visitor sorts by. */
	const VISIT_SORTS = array( 'client', 'requests', 'read', 'network', 'last' );

	/**
	 * The visit order asked for, or null for the default (last request, newest
	 * first), which keeps the walk that pages by cursor.
	 *
	 * @param array $args Arguments with optional orderby / order.
	 * @return array{0:string,1:string}|null Column and 'asc' / 'desc'.
	 */
	private static function visit_sort( array $args ) {
		$by  = isset( $args['orderby'] ) ? (string) $args['orderby'] : '';
		$dir = ( isset( $args['order'] ) && 'asc' === strtolower( (string) $args['order'] ) ) ? 'asc' : 'desc';
		if ( ! in_array( $by, self::VISIT_SORTS, true ) || ( 'last' === $by && 'desc' === $dir ) ) {
			return null;
		}
		return array( $by, $dir );
	}

	/**
	 * One page of visits in a chosen order. Every visit's summary comes from the
	 * counting pass; only the page's visits then read their rows — a visitor's
	 * rows between its first and last time are exactly that visit, because a
	 * visit is every request of one visitor with no gap longer than {@see Visits::GAP}.
	 *
	 * @param string $filter_sql WHERE fragments, AND-ed.
	 * @param array  $params     Their values.
	 * @param string $by         One of {@see VISIT_SORTS}.
	 * @param string $dir        'asc' or 'desc'.
	 * @param int    $per_page   Visits per page.
	 * @param int    $offset     Visits to skip.
	 * @return array Same shape as {@see visits()}.
	 */
	private static function sorted_visits( $filter_sql, array $params, $by, $dir, $per_page, $offset ) {
		global $wpdb;
		$table = Table::name();
		$sums  = self::visit_pass( $filter_sql, $params, true )->summaries();
		$sign  = 'asc' === $dir ? 1 : -1;

		usort(
			$sums,
			static function ( $a, $b ) use ( $by, $sign ) {
				switch ( $by ) {
					case 'client':
						$c = strcasecmp( $a['agent'], $b['agent'] );
						break;
					case 'network':
						$c = strcasecmp( $a['network'], $b['network'] );
						break;
					case 'requests':
						$c = $a['count'] <=> $b['count'];
						break;
					case 'read':
						$c = $a['read'] <=> $b['read'];
						break;
					default:
						$c = $a['last'] <=> $b['last'];
				}
				// Ties: newest visit first, the same way every time, so no visit
				// repeats or drops across a page boundary.
				return 0 !== $c ? $sign * $c : $b['id'] <=> $a['id'];
			}
		);

		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived name; every value is bound via prepare().
		$total  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE $filter_sql", $params ) );
		$visits = array();
		foreach ( array_slice( $sums, $offset, $per_page ) as $sum ) {
			$rows = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, endpoint, agent, ua, network, verdict, signer, refused, path, accept, hit_at FROM $table WHERE $filter_sql AND agent = %s AND network = %s AND ua = %s AND hit_at >= %s AND hit_at <= %s AND id <= %d ORDER BY id DESC LIMIT %d",
					array_merge(
						$params,
						array( $sum['agent'], $sum['network'], $sum['ua'], gmdate( 'Y-m-d H:i:s', $sum['first'] ), gmdate( 'Y-m-d H:i:s', $sum['last'] ), $sum['id'], Visits::ROW_CAP )
					)
				),
				ARRAY_A
			);
			$head     = $rows ? $rows[0] : array( 'id' => $sum['id'], 'agent' => $sum['agent'], 'network' => $sum['network'], 'ua' => $sum['ua'] );
			$visits[] = array(
				'id'      => (int) $sum['id'],
				'agent'   => (string) $head['agent'],
				'network' => (string) $head['network'],
				'ua'      => (string) $head['ua'],
				'count'   => (int) $sum['count'],
				'first'   => gmdate( 'c', $sum['first'] ),
				'last'    => gmdate( 'c', $sum['last'] ),
				'seconds' => (int) ( $sum['last'] - $sum['first'] ),
				'rows'    => array_map( array( self::class, 'named_row' ), $rows ),
				// Different addresses over the WHOLE visit, not just the 50 rows
				// sent — the number the Addresses sort used, so the screen agrees.
				'read'    => (int) $sum['read'],
				'partial' => false,
			);
		}
		// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$more = $offset + $per_page < count( $sums );
		return array(
			'visits'     => $visits,
			'visitTotal' => count( $sums ),
			'total'      => $total,
			'perPage'    => $per_page,
			'offset'     => $offset,
			// No cursor: a sorted list pages by offset only.
			'cursor'     => null,
			'hasMore'    => $more,
			'gapSeconds' => Visits::GAP,
		) + self::log_meta();
	}

	/**
	 * Every visit's head id under the filters, newest first — the counting pass
	 * behind `visitTotal` and the numbered pager. Reads only the columns that say
	 * who and when, in chunks, so the whole retained log never sits in memory.
	 *
	 * @param string $filter_sql WHERE fragments, AND-ed.
	 * @param array  $params     Their values.
	 * @return int[]
	 */
	private static function visit_heads( $filter_sql, array $params ) {
		return self::visit_pass( $filter_sql, $params )->result()['visits'];
	}

	/**
	 * The counting pass itself: one walk over the filtered log, newest first,
	 * that leaves every visit's head id and summary in a counting-mode pager.
	 *
	 * @param string $filter_sql WHERE fragments, AND-ed.
	 * @param array  $params     Their values.
	 * @param bool   $summarize  Also keep each visit's summary — only a sorted read
	 *                           needs it, so the default walk stays light.
	 * @return Visits
	 */
	private static function visit_pass( $filter_sql, array $params, $summarize = false ) {
		global $wpdb;
		$table  = Table::name();
		$chunk  = 5000;
		$pager  = new Visits( 1, false, $summarize );
		$cols   = $summarize ? 'id, agent, ua, network, path, endpoint, hit_at' : 'id, agent, ua, network, hit_at';
		$cursor = 0;

		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived name; every value is bound via prepare().
		do {
			$sql  = $filter_sql . ( $cursor > 0 ? ' AND id < %d' : '' );
			$rows = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT $cols FROM $table WHERE $sql ORDER BY id DESC LIMIT %d",
					array_merge( $params, $cursor > 0 ? array( $cursor ) : array(), array( $chunk ) )
				),
				ARRAY_A
			);
			foreach ( $rows as $row ) {
				$pager->add( $row );
			}
			$cursor = $rows ? (int) $rows[ count( $rows ) - 1 ]['id'] : 0;
		} while ( count( $rows ) === $chunk );
		// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return $pager;
	}

	/**
	 * What every request-log answer carries besides its rows: the limits of what
	 * the log can show, and the switches that explain its blanks.
	 *
	 * @return array{retentionDays:int,autoPrune:bool,maxRows:int,verifyOn:bool,identifyOn:bool,pageViewsOn:bool}
	 */
	public static function log_meta() {
		return array(
			// So the UI can say what it cannot show. `autoPrune` decides whether
			// `retentionDays` is a deletion horizon at all, or merely the setting's value.
			'retentionDays' => self::retention_days(),
			'autoPrune'     => self::auto_prune(),
			'maxRows'       => self::max_rows(),
			// So the Status column can explain a dash HONESTLY: "nothing to check
			// here" and "checking is switched off" are different facts.
			'verifyOn'      => Guard::verification_on(),
			// Same reason: "not looked up" and "looked up, nothing to attribute" are
			// different facts, and the dash must not blur them.
			'identifyOn'    => (bool) ( new Settings() )->enabled( 'identify_bots' ),
			// ⭐ So the screen can say WHICH SITE it is describing. With page views off
			// the log covers the generated files only, and "no crawler read this
			// article" would be a conclusion drawn from a question never asked.
			'pageViewsOn'   => (bool) ( new Settings() )->enabled( 'log_page_views' ),
		);
	}

	/* ------------------------------------------------------------------ *
	 * Review queue — thin delegators to the extracted {@see ReviewQueue}.
	 * The historical Repository:: names stay so callers and tests are
	 * untouched; the suspicious-source analysis and the dismissal / re-check
	 * overlays now live in their own class.
	 * ------------------------------------------------------------------ */

	/** @see ReviewQueue::threats() */
	public static function threats( Settings $settings ) {
		return ReviewQueue::threats( $settings );
	}

	/** @see ReviewQueue::analyze_threats() */
	public static function analyze_threats( array $sources, array $recent, $now, array $opts ) {
		return ReviewQueue::analyze_threats( $sources, $recent, $now, $opts );
	}

	/** @see ReviewQueue::dismiss_key() */
	public static function dismiss_key( $ua ) {
		return ReviewQueue::dismiss_key( $ua );
	}

	/** @see ReviewQueue::dismissed_map() */
	public static function dismissed_map() {
		return ReviewQueue::dismissed_map();
	}

	/** @see ReviewQueue::dismissals() */
	public static function dismissals() {
		return ReviewQueue::dismissals();
	}

	/** @see ReviewQueue::undismiss() */
	public static function undismiss( $key ) {
		return ReviewQueue::undismiss( $key );
	}

	/** @see ReviewQueue::reverified_map() */
	public static function reverified_map() {
		return ReviewQueue::reverified_map();
	}

	/** @see ReviewQueue::record_reverify() */
	public static function record_reverify( $ua, $verdict ) {
		return ReviewQueue::record_reverify( $ua, $verdict );
	}

	/** @see ReviewQueue::dismiss() */
	public static function dismiss( $ua, $hits ) {
		return ReviewQueue::dismiss( $ua, $hits );
	}

	/** @see ReviewQueue::prune_reverified() */
	public static function prune_reverified() {
		return ReviewQueue::prune_reverified();
	}

	/** @see ReviewQueue::prune_dismissed() */
	public static function prune_dismissed() {
		return ReviewQueue::prune_dismissed();
	}

	/**
	 * Delete rows older than the (filterable) retention window. Scheduled daily.
	 */
	public static function prune() {
		// With auto-delete off, records age indefinitely — but only until trim_to_cap() drops
		// the oldest at the row ceiling. Nothing here grows without bound.
		if ( self::auto_prune() ) {
			global $wpdb;
			$table  = Table::name();
			$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::retention_days() * DAY_IN_SECONDS );
			$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE hit_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived table name; the value is bound via prepare().
		}
		// Guarantee the row cap at least daily, independent of the sampled insert path
		// (Recorder trims on ~1 insert in CAP_CHECK_ODDS). Without this, lowering the cap on a
		// quiet site does nothing until traffic returns, and with auto-delete off — where the
		// cap is the ONLY thing that collects — a table that stops receiving hits stays over
		// its ceiling indefinitely. Referrals::prune() has always done this; this one hadn't.
		self::trim_to_cap();

		// These two are bounded option maps, not the log: they expire on their own schedule
		// and must be tidied whether or not age-based pruning is on.
		self::prune_dismissed();
		self::prune_reverified();
	}

	/**
	 * Cap the table to the newest {@see MAX_ROWS} rows — a backstop to the daily,
	 * age-based {@see prune()} so an extreme-traffic day can't bank unbounded rows
	 * before the cron fires. Called opportunistically (sampled) from the insert
	 * path, so it costs nothing on the common request. Filterable; a cap of 0
	 * disables it.
	 */
	public static function trim_to_cap() {
		$max = self::max_rows();
		if ( $max < 1 ) {
			return; // Cap disabled (filter-only; the UI never offers it).
		}
		global $wpdb;
		$table = Table::name();
		// id of the (max+1)-th newest row: it and everything older is beyond the cap, so
		// removing `id <= cutoff` leaves EXACTLY the newest $max rows. (An inclusive `<`
		// here kept one row too many — caught by the integration suite.)
		$cutoff = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table ORDER BY id DESC LIMIT 1 OFFSET %d", $max ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived name; the offset is bound via prepare().
		if ( $cutoff ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE id <= %d", (int) $cutoff ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived name; the id is bound via prepare().
		}
	}

	/**
	 * Empty the log — and, with it, the "Ignore" dismissals: once the history they were
	 * judged against is gone, a stale suppression would only hide a client the owner can
	 * no longer see any reason for.
	 */
	public static function clear() {
		global $wpdb;
		$table = Table::name();
		$wpdb->query( "TRUNCATE TABLE $table" ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- admin-gated truncation of our own prefix-derived table.
		ReviewQueue::forget(); // Re-checks and dismissals judge the same history — clear them with it.
		FlaggedIps::clear(); // The captured IPs are judged against this history — clear them with it.
		ReviewBadge::forget(); // An emptied log empties the queue — the menu badge recounts.
	}
}
