<?php
/**
 * Findings — every open question this plugin can answer about a site, merged
 * into one ranked list.
 *
 * The plugin grew a finding system per feature: readiness rows, the content
 * worklist, search opportunities, the citation measurement. Each is correct and
 * each lives on its own screen, so an owner had to visit five places and add
 * the results up in their head. Worse, the dashboard's headline score can read
 * "Excellent" — configuration really can be perfect — while four of those
 * systems each hold something unread.
 *
 * The review queue is deliberately NOT a source here (his call): the nav bell
 * already carries its live count and opens the queue itself, and a row on the
 * front door was the same information twice — each copy pointing at the other.
 *
 * This class does the adding up. One list, ranked by what a finding COSTS the
 * owner rather than by which subsystem produced it: a decision only they can
 * make outranks a chore, and a chore outranks something merely worth knowing.
 *
 * Two rules make it safe to put on the front door:
 *
 *  - Every source is wrapped. A subsystem that throws (a missing table, a
 *    provider mid-migration) costs its own finding and nothing else — the screen
 *    still renders the rest. A front door that can be blanked by one bad query
 *    is worse than no front door.
 *  - Nothing here fetches, schedules or writes. It reads what the other systems
 *    have already stored, so it is safe on any admin page load.
 *
 * @package Agentimus
 */

namespace Agentimus;

defined( 'ABSPATH' ) || exit;

final class Findings {

	/** Filter tag on the assembled list. */
	const FILTER = 'agentimus_findings';

	/** Most findings returned; the tail is real but not worth a front door. */
	const MAX = 12;

	/** Evidence chips shown per finding before the rest are counted. */
	const MAX_EVIDENCE = 4;

	/** A decision only the owner can make, or a live trust problem. */
	const URGENT = 'urgent';

	/** Traffic or citability is measurably on the table. */
	const WORTH = 'worth';

	/** Worth knowing, costs nothing today. Rendered under its own divider. */
	const LATER = 'later';

	/**
	 * The owner's side is done; what happens next belongs to a search engine.
	 *
	 * This tier exists because a COUNT IN A NAV IS A PROMISE that doing the work
	 * makes it go down, and the search findings could not keep it: no edit
	 * clears "ranks 8th" — only a later report does, weeks on. So the badge said
	 * "one thing needs you" while the editor, on the very same page, said your
	 * side is done. Both were locally true and jointly a lie, and a counter you
	 * cannot work down is a counter you learn to ignore.
	 *
	 * Waiting findings are NOT hidden — they keep their row, their evidence and
	 * their date. They are simply not counted, because nobody can act on them.
	 */
	const WAITING = 'waiting';

	/**
	 * Sort weights. Explicit integers rather than an enum order, so the ranking
	 * is readable, arguable and testable in one place. Higher sorts first.
	 *
	 * The ordering claim: an impersonator is worse than a thin page because only
	 * the owner can judge it and it is happening now; a page one push from page
	 * one beats a site-wide chore because the traffic is already being earned and
	 * lost. Change these numbers to change the front door's opinion.
	 */
	const WEIGHTS = array(
		// ⭐ ABOVE config_gap. A setup gap is something the owner can fix here in
		// a minute; the edge turning an assistant away is a live trust problem
		// they can only fix in somebody else's dashboard, and until they do, none
		// of the work below it reaches the assistant it was written for.
		'edge_conflict'  => 95,
		// A key page answering an error is an outage on the pages that matter
		// most: above a setup gap, below the edge turning assistants away.
		'key_page_down'     => 93,
		'config_gap'     => 90,
		'key_page_markdown' => 85,
		'key_page_hidden'   => 65,
		'key_page_schema'   => 55,
		'near_page_one'  => 70,
		'content_issues' => 60,
		'seen_not_chosen' => 50,
		// A citation run that failed outright: the owner asked for a reading and
		// got none, and the fix (a key) is theirs to make. Above a reading never
		// asked for.
		'citation_failed' => 40,
		'never_measured' => 20,
		'edge_unenforced' => 18,
		// A demoted blocking warn: the edge is stopping an impersonation
		// campaign, not the operator ({@see Cloudflare\SpoofCheck}). Below the
		// training notice — that one at least has a lever to pull; this one
		// asks nothing of the owner at all.
		'edge_impostors'  => 16,
		// The waiting pair sort last among themselves; the tier, not the weight,
		// is what puts them in their own band at the foot of the screen.
		'near_page_one_waiting'   => 15,
		'seen_not_chosen_waiting' => 14,
	);

	/** @var Settings */
	private $settings;

	/** @var array|null Memoized readiness report — several sources read it. */
	private $readiness = null;

	/** @var array|null Memoized opportunities report — three sources read it. */
	private $opportunities = null;

	/** @var array|null Memoized score report — read by never_measured() for the Cited rung. */
	private $score_report = null;

	/**
	 * @param Settings $settings Plugin settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * The whole front-door payload.
	 *
	 * `findings` is ranked, capped and tiered. `clear` is the passing side —
	 * stated out loud, because an empty list must read as "checked", not
	 * "broken". `failed` names any source that errored, so a missing finding is
	 * visible rather than silent.
	 *
	 * @return array{findings:array<int,array>,clear:array<int,string>,failed:array<int,string>,counts:array<string,int>}
	 */
	public function all() {
		$found  = array();
		$failed = array();

		$sources = array(
			'near_page_one'   => 'near_page_one',
			'seen_not_chosen' => 'seen_not_chosen',
			'split_searches'  => 'split_searches',
			'checking_off'    => 'checking_off',
			'content_issues'  => 'content_issues',
			'config_gap'      => 'config_gaps',
			'never_measured'  => 'never_measured',
			'edge_conflicts'  => 'edge_conflicts',
			'key_pages'       => 'key_pages',
		);

		foreach ( $sources as $id => $method ) {
			try {
				$rows = $this->{$method}();
				foreach ( (array) $rows as $row ) {
					if ( is_array( $row ) && ! empty( $row['title'] ) ) {
						$found[] = $row;
					}
				}
			} catch ( \Throwable $e ) {
				// One broken subsystem costs its own finding, never the screen.
				$failed[] = $id;
			}
		}

		$by_weight = static function ( $a, $b ) {
			$wa = isset( $a['weight'] ) ? (int) $a['weight'] : 0;
			$wb = isset( $b['weight'] ) ? (int) $b['weight'] : 0;
			return $wb <=> $wa;
		};

		// The cap applies to WORK, not to status. A site with twelve open
		// findings would otherwise slice the waiting rows off the end — and the
		// waiting band is exactly what stops a done page from looking undone, so
		// losing it under load defeats the whole thing. Two rows at most reach
		// here anyway (one per search worklist), so the screen's ceiling is
		// still fixed no matter how many pages are involved.
		$waiting = array();
		$open    = array();
		foreach ( $found as $row ) {
			if ( self::WAITING === ( isset( $row['tier'] ) ? $row['tier'] : '' ) ) {
				$waiting[] = $row;
			} else {
				$open[] = $row;
			}
		}
		usort( $open, $by_weight );
		usort( $waiting, $by_weight );

		$found = array_merge( array_slice( $open, 0, self::MAX ), $waiting );

		$counts = array( self::URGENT => 0, self::WORTH => 0, self::LATER => 0, self::WAITING => 0 );
		foreach ( $found as $row ) {
			$tier = isset( $row['tier'] ) ? $row['tier'] : self::WORTH;
			if ( isset( $counts[ $tier ] ) ) {
				++$counts[ $tier ];
			}
		}

		// News, not findings — so it travels beside them rather than among them.
		// A resolution has no action, no tier and no rank; it is read once and
		// expires on its own ({@see Search\Progress::KEEP_DAYS}).
		$resolved = null;
		try {
			$resolved = $this->resolved();
		} catch ( \Throwable $e ) {
			$failed[] = 'resolved';
		}

		$payload = array(
			'findings' => array_values( $found ),
			'resolved' => $resolved,
			'clear'    => $this->clear_lines(),
			'failed'   => $failed,
			'counts'   => $counts,
		);

		/**
		 * The assembled front-door findings. Add a finding from an add-on, drop
		 * one you never want to see, or re-rank by rewriting `weight`.
		 *
		 * @param array    $payload  findings/resolved/clear/failed/counts.
		 * @param Settings $settings Plugin settings.
		 */
		$payload = apply_filters( self::FILTER, $payload, $this->settings );
		return is_array( $payload ) ? $payload : array( 'findings' => array(), 'resolved' => null, 'clear' => array(), 'failed' => array(), 'counts' => $counts );
	}

	/**
	 * The kinds of content this site checks, named the way a sentence needs them.
	 *
	 * ⭐ Read from the live scope, never written down. Any fixed phrase here is
	 * wrong on some site: "posts and pages" on a shop, "pages" the moment posts
	 * come back. Past three kinds it stops listing and says "pieces of content" —
	 * a sentence that names six content types has stopped being a sentence.
	 *
	 * Labels are used as the post type declares them (WordPress capitalises them),
	 * which is how the by-issue rows already print "3 Posts, 1 Page".
	 *
	 * @param int $n How many items — decides singular or plural.
	 * @return string
	 */
	private static function scope_noun( $n ) {
		$types = Content::check_post_types();
		if ( ! $types ) {
			return _n( 'piece of content', 'pieces of content', (int) $n, 'agentimus' );
		}
		if ( count( $types ) > 3 ) {
			return _n( 'piece of content', 'pieces of content', (int) $n, 'agentimus' );
		}

		$names = array();
		foreach ( $types as $type ) {
			$names[] = 1 === (int) $n ? Content::singular( $type ) : Content::label( $type );
		}

		// ⚠️ Two plugins can label a type identically — WooCommerce and FluentCart
		// both call theirs "Products" — and the sentence then stutters without
		// saying which is which. The vendor's name is added ONLY where the label
		// collides; on every other site this changes nothing.
		$counts = array_count_values( $names );
		foreach ( $names as $i => $name ) {
			if ( $counts[ $name ] > 1 ) {
				$source = Content::source( $types[ $i ] );
				if ( '' !== $source ) {
					$names[ $i ] = sprintf( '%1$s (%2$s)', $name, $source );
				}
			}
		}

		if ( 1 === count( $names ) ) {
			return $names[0];
		}
		$last = array_pop( $names );
		return sprintf(
			/* translators: 1: comma-separated list of content types, 2: the last one. */
			__( '%1$s and %2$s', 'agentimus' ),
			implode( ', ', $names ),
			$last
		);
	}

	/**
	 * Build one finding row.
	 *
	 * @param string $id       Stable id (also the WEIGHTS key).
	 * @param string $tier     URGENT | WORTH | LATER.
	 * @param string $title    The headline, written as a fact.
	 * @param string $why      ONE short line. Anything longer belongs in $points.
	 * @param array  $evidence Short strings the owner can check.
	 * @param array  $action   { label, tab, view?, anchor? } or null.
	 * @param array  $points   Separable facts, one clause each. A finding with
	 *                         three things to say must not say them as a
	 *                         paragraph: nobody reads a paragraph on a worklist,
	 *                         and the third fact is the one that gets skipped.
	 * @return array
	 */
	private function row( $id, $tier, $title, $why, array $evidence = array(), $action = null, array $points = array() ) {
		return array(
			'id'       => $id,
			'tier'     => $tier,
			'weight'   => isset( self::WEIGHTS[ $id ] ) ? self::WEIGHTS[ $id ] : 10,
			'title'    => $title,
			'why'      => $why,
			'points'   => array_values( array_filter( array_map( 'strval', $points ), 'strlen' ) ),
			'evidence' => self::clip_evidence( $evidence ),
			'action'   => $action,
		);
	}

	/**
	 * Trim the evidence chips, and SAY when trimming happened.
	 *
	 * A row headlined "5 clients" that then lists four names has quietly
	 * contradicted itself. The count is the claim; the chips are the proof, and
	 * proof that silently stops short reads as a miscount.
	 *
	 * @param array $evidence Short strings.
	 * @return array<int,string>
	 */
	private static function clip_evidence( array $evidence ) {
		$all  = array_values( array_map( 'strval', $evidence ) );
		$kept = array_slice( $all, 0, self::MAX_EVIDENCE );
		$rest = count( $all ) - count( $kept );
		if ( $rest > 0 ) {
			/* translators: %d: how many further items exist beyond the ones listed. */
			$kept[] = sprintf( __( '+%d more', 'agentimus' ), $rest );
		}
		return $kept;
	}

	/**
	 * Where a finding's button goes.
	 *
	 * The anchor matters as much as the tab: a button that says "Open the
	 * worklist" and lands on the top of a long screen has not opened anything —
	 * the owner still has to find the thing the finding was about.
	 *
	 * @param string $label  Button label.
	 * @param string $tab    Destination tab id.
	 * @param string $view   Optional sub-view (the Visibility screen's inner views).
	 * @param string $anchor Optional DOM id to scroll to on arrival.
	 * @return array
	 */
	private function go( $label, $tab, $view = '', $anchor = '', array $pages = array(), $open = '' ) {
		$out = array( 'label' => $label, 'tab' => $tab, 'view' => $view, 'anchor' => $anchor );
		// ⭐ A door, not a direction. Some findings are answered in a dialog, and
		// scrolling somebody to the card that holds the control — then leaving
		// them to spot a 28px gear — is a button that stops one step short of
		// what it promised. `open` names the panel to open on arrival.
		if ( '' !== (string) $open ) {
			$out['open'] = (string) $open;
		}
		// The pages this finding actually counted. A finding that says "4 pages"
		// and then hands over thirty rows has made the reader do the counting
		// again; with these, the list arrives showing exactly those four.
		if ( $pages ) {
			$out['pages'] = array_values( array_unique( array_map( 'intval', $pages ) ) );
		}
		return $out;
	}

	/* ---------------------------------------------------------------------- *
	 *  Sources
	 * ---------------------------------------------------------------------- */

	/**
	 * The search opportunity worklist, read once.
	 *
	 * Memoized for the instance's lifetime, like readiness() and score_report():
	 * near_page_one(), seen_not_chosen() and split_searches() each read it during
	 * one all() pass, and Report::opportunities() re-shapes the whole stored
	 * snapshot per call — the same answer, paid for three times.
	 *
	 * @return array
	 */
	private function opportunities() {
		if ( null === $this->opportunities ) {
			$this->opportunities = (array) Search\Report::opportunities( $this->settings );
		}
		return $this->opportunities;
	}

	/**
	 * Pages ranking just off page one. The strongest "already earning, still
	 * losing" signal a site has.
	 *
	 * @return array<int,array>
	 */
	private function near_page_one() {
		$group = $this->opportunities();
		$pages = isset( $group['almostThere'] ) ? (array) $group['almostThere'] : array();
		if ( ! $pages ) {
			return array();
		}

		$split   = $this->partition( $pages );
		$todo    = $split['todo'];
		$waiting = $split['waiting'];
		$capped  = $this->cap_note( isset( $group['counts']['almost'] ) ? $group['counts']['almost'] : 0, count( $pages ) );
		$out     = array();

		if ( $todo ) {
			$n       = count( $todo );
			$queries = 0;
			$shown   = 0;
			$clicks  = 0;
			// The PAGE totals, not a sum over `queries`: a card lists only its top
			// three searches, so summing those read "6 searches · 228 shown" over
			// two heera.it pages with 34 searches and 576 impressions.
			foreach ( $todo as $page ) {
				$queries += (int) ( isset( $page['searches'] ) ? $page['searches'] : 0 );
				$shown   += (int) ( isset( $page['impressions'] ) ? $page['impressions'] : 0 );
				$clicks  += (int) ( isset( $page['clicks'] ) ? $page['clicks'] : 0 );
			}

			$out[] = $this->row(
				'near_page_one',
				self::WORTH,
				sprintf(
					/* translators: %d: how many pages rank just below page one and still need an edit. */
					_n( '%d page is one push from page one', '%d pages are one push from page one', $n, 'agentimus' ),
					$n
				),
				__( 'Already ranking for real searches, just below the first page.', 'agentimus' ),
				array(
					sprintf( /* translators: %d: number of searches. */ _n( '%d search', '%d searches', $queries, 'agentimus' ), $queries ),
					sprintf( /* translators: %s: formatted impression count. */ __( '%s shown', 'agentimus' ), number_format_i18n( $shown ) ),
					sprintf( /* translators: %s: formatted click count. */ __( '%s visits', 'agentimus' ), number_format_i18n( $clicks ) ),
				),
				// Lands on Search Opportunities, NOT the content worklist (his
				// catch on heera.it): the worklist honestly reports "answered ·
				// nothing else to fix" for a page whose only problem is rank —
				// a dead end wearing a promise. The Opportunities card is BUILT
				// from this finding: same pages, each with its searches, the
				// what-to-do, and the exact edit links.
				$this->go(
					sprintf(
						/* translators: %d: how many pages the finding counted. */
						_n( 'Show me that page', 'Show me those %d pages', $n, 'agentimus' ),
						$n
					),
					'visibility',
					'performance',
					'ar-group-search'
				),
				array_merge( $this->near_points( $todo ), $capped )
			);
		}

		if ( $waiting ) {
			$out[] = $this->waiting_row(
				'near_page_one_waiting',
				Search\Opportunities::KIND_NEAR,
				(string) ( isset( $group['source'] ) ? $group['source'] : '' ),
				$waiting,
				sprintf(
					/* translators: %d: how many pages are finished and awaiting a report. */
					_n(
						'%d page is waiting on Google',
						'%d pages are waiting on Google',
						count( $waiting ),
						'agentimus'
					),
					count( $waiting )
				),
				__( 'Answered, titled and linked — there is no edit left to make.', 'agentimus' ),
				array_merge(
					array(
						__( 'The next report decides the rank, not another edit.', 'agentimus' ),
						__( 'You will be told here when it moves.', 'agentimus' ),
					),
					$capped
				)
			);
		}

		return $out;
	}

	/**
	 * Searches that several pages are splitting. The engine sends one search
	 * to one page at a time, so competing pages take turns — and every turn a
	 * weaker page takes is a click the strong one loses. One row per SET OF
	 * PAGES, heaviest first, capped so the list names the worst rather than all.
	 *
	 * ⭐ Grouped by the pages, not the search. On heera.it (2026-11-26) the same
	 * two pages split "winter perfume" and "winter perfumes", and the front door
	 * showed two identical rows with one fix. The detector still never merges
	 * word forms ({@see Search\Collisions::build()}): each search listed here
	 * was reported by the engine on its own, and the row only says the same
	 * pages are behind them.
	 *
	 * @return array<int,array>
	 */
	private function split_searches() {
		$group      = $this->opportunities();
		$collisions = isset( $group['collisions'] ) ? (array) $group['collisions'] : array();
		if ( ! $collisions ) {
			return array();
		}

		$out = array();
		foreach ( array_slice( self::group_splits( $collisions ), 0, 3 ) as $i => $split ) {
			$n        = $split['pages'];
			$searches = $split['searches'];
			$evidence = array();
			foreach ( $searches as $collision ) {
				$evidence[] = sprintf(
					/* translators: 1: the search query, 2: formatted impression count, 3: formatted click count. */
					__( '"%1$s" · %2$s shown · %3$s clicks', 'agentimus' ),
					(string) $collision['query'],
					number_format_i18n( (int) $collision['shown'] ),
					number_format_i18n( (int) $collision['clicks'] )
				);
			}
			// The position chip always shows, so the searches get what is left
			// of the cap — and "+N more" takes a slot of its own when needed.
			if ( count( $evidence ) > self::MAX_EVIDENCE - 1 ) {
				$evidence = array_slice( $evidence, 0, self::MAX_EVIDENCE - 2 );
			}
			if ( count( $searches ) > count( $evidence ) ) {
				/* translators: %d: how many further searches the same pages split. */
				$evidence[] = sprintf( __( '+%d more', 'agentimus' ), count( $searches ) - count( $evidence ) );
			}
			$evidence[] = sprintf(
				/* translators: 1: best average position, 2: worst average position. */
				__( 'best position #%1$s · worst #%2$s', 'agentimus' ),
				number_format_i18n( $split['best'], 1 ),
				number_format_i18n( $split['worst'], 1 )
			);

			$out[] = $this->row(
				'split_search_' . $i,
				self::WORTH,
				1 === count( $searches )
					? sprintf(
						/* translators: %d: how many pages appear for the same search. */
						__( '%d pages are splitting one search', 'agentimus' ),
						$n
					)
					: sprintf(
						/* translators: 1: how many pages, 2: how many searches they split. */
						__( '%1$d pages are splitting %2$d searches', 'agentimus' ),
						$n,
						count( $searches )
					),
				// ⛔ NOT "none of them wins the click" — the card this row opens
				// crowns a winner, by clicks then position, and states the rule.
				// A front door contradicting the screen behind it teaches an
				// owner to trust neither.
				__( 'The engine shows one of them at a time, so they take turns — and the weaker turns cost clicks.', 'agentimus' ),
				$evidence,
				$this->go(
					sprintf(
						/* translators: %d: how many pages compete for the search. */
						__( 'Show me those %d pages', 'agentimus' ),
						$n
					),
					'visibility',
					'performance',
					'ar-collisions'
				),
				array(
					__( 'The clicks divide, so each ranks lower than one page would.', 'agentimus' ),
					__( 'Keep one page as the answer; point the others at it, or set them apart. If the pages are meant to be different, say so on the card.', 'agentimus' ),
				)
			);
		}
		return $out;
	}

	/**
	 * Collisions grouped by the exact set of competing pages, in the order the
	 * heaviest search of each set first appears (the detector ranks heaviest
	 * first, so the ranking survives). A set is keyed by page URL; two sets that
	 * share only some pages stay apart, because their fix is not the same.
	 *
	 * @param array $collisions {@see Search\Collisions::build()} rows.
	 * @return array<int,array{pages:int,best:float,worst:float,searches:array}>
	 */
	private static function group_splits( array $collisions ) {
		$sets = array();
		foreach ( $collisions as $collision ) {
			$urls = array();
			foreach ( (array) $collision['pages'] as $page ) {
				$urls[] = isset( $page['url'] ) ? (string) $page['url'] : '';
			}
			sort( $urls );
			$key = implode( "\n", $urls );
			if ( ! isset( $sets[ $key ] ) ) {
				$sets[ $key ] = array(
					'pages'    => count( $urls ),
					'best'     => (float) $collision['best'],
					'worst'    => (float) $collision['worst'],
					'searches' => array(),
				);
			}
			$sets[ $key ]['best']       = min( $sets[ $key ]['best'], (float) $collision['best'] );
			$sets[ $key ]['worst']      = max( $sets[ $key ]['worst'], (float) $collision['worst'] );
			$sets[ $key ]['searches'][] = $collision;
		}
		return array_values( $sets );
	}

	/**
	 * Pages already on page one that people scroll past — judged against this
	 * site's own median click rate, never an industry benchmark.
	 *
	 * @return array<int,array>
	 */
	private function seen_not_chosen() {
		$group = $this->opportunities();
		$pages = isset( $group['seenNotClicked'] ) ? (array) $group['seenNotClicked'] : array();
		if ( ! $pages ) {
			return array();
		}

		$split = $this->partition( $pages );
		$capped = $this->cap_note( isset( $group['counts']['seen'] ) ? $group['counts']['seen'] : 0, count( $pages ) );
		$out     = array();

		if ( $split['todo'] ) {
			$n        = count( $split['todo'] );
			$evidence = array();
			foreach ( $split['todo'] as $page ) {
				foreach ( (array) ( isset( $page['queries'] ) ? $page['queries'] : array() ) as $q ) {
					$evidence[] = sprintf( '“%s” · #%s', (string) $q['query'], number_format_i18n( (float) $q['position'], 1 ) );
					break;
				}
			}

			$out[] = $this->row(
				'seen_not_chosen',
				self::WORTH,
				sprintf(
					/* translators: %d: how many page-one pages are rarely clicked. */
					_n( '%d page is seen and not chosen', '%d pages are seen and not chosen', $n, 'agentimus' ),
					$n
				),
				__( 'On page one, and people scroll past.', 'agentimus' ),
				$evidence,
				// Same landing as near_page_one, same reason: the fix for a
				// passed-over page-one result is its title and description,
				// and the card holding those instructions is Opportunities.
				$this->go(
					sprintf(
						/* translators: %d: how many pages the finding counted. */
						_n( 'Show me that page', 'Show me those %d pages', $n, 'agentimus' ),
						$n
					),
					'visibility',
					'performance',
					'ar-group-search'
				),
				array_merge(
					array(
						__( 'Nothing is wrong with the page itself.', 'agentimus' ),
						__( 'The title and description are what they read before deciding.', 'agentimus' ),
					),
					$capped
				)
			);
		}

		if ( $split['waiting'] ) {
			$out[] = $this->waiting_row(
				'seen_not_chosen_waiting',
				Search\Opportunities::KIND_SEEN,
				(string) ( isset( $group['source'] ) ? $group['source'] : '' ),
				$split['waiting'],
				sprintf(
					/* translators: %d: how many rewritten pages await a report. */
					_n(
						'%d page is waiting on searchers',
						'%d pages are waiting on searchers',
						count( $split['waiting'] ),
						'agentimus'
					),
					count( $split['waiting'] )
				),
				__( 'The title and description are both written — the pair they read before deciding.', 'agentimus' ),
				array_merge(
					array(
						__( 'Whether people click is theirs to decide, not yours.', 'agentimus' ),
						__( 'You will be told here when the click rate moves.', 'agentimus' ),
					),
					$capped
				)
			);
		}

		return $out;
	}

	/**
	 * What the near-page-one pages still owe, by name and count.
	 *
	 * ⛔ The fixed pair this replaced — "use the words in the title, answer in
	 * one paragraph" — was read on heera.it over two pages that had done both
	 * and lacked only a link from another post: advice for finished work, and
	 * the one edit left never named. Each card now says what is missing
	 * ({@see Search\Standing::near_gaps()}); this counts it.
	 *
	 * A card the check could not read (`missing` null) keeps the general advice,
	 * since nothing is known about which part it lacks.
	 *
	 * @param array $todo The cards still asking for work.
	 * @return string[]
	 */
	private function near_points( array $todo ) {
		$count   = array(
			Search\Standing::GAP_ANSWER => 0,
			Search\Standing::GAP_TITLE  => 0,
			Search\Standing::GAP_LINK   => 0,
		);
		$unknown = false;
		foreach ( $todo as $page ) {
			if ( ! isset( $page['missing'] ) || ! is_array( $page['missing'] ) ) {
				$unknown = true;
				continue;
			}
			foreach ( $page['missing'] as $gap ) {
				if ( isset( $count[ $gap ] ) ) {
					++$count[ $gap ];
				}
			}
		}

		$points = array();
		if ( $count[ Search\Standing::GAP_TITLE ] ) {
			$n        = $count[ Search\Standing::GAP_TITLE ];
			$points[] = sprintf(
				/* translators: %d: how many pages lack searched words in their title. */
				_n( '%d is missing searched words from the title people see.', '%d are missing searched words from the title people see.', $n, 'agentimus' ),
				$n
			);
		}
		if ( $count[ Search\Standing::GAP_ANSWER ] ) {
			$n        = $count[ Search\Standing::GAP_ANSWER ];
			$points[] = sprintf(
				/* translators: %d: how many pages do not answer their search in one paragraph. */
				_n( '%d does not answer its search in one paragraph yet.', '%d do not answer their search in one paragraph yet.', $n, 'agentimus' ),
				$n
			);
		}
		if ( $count[ Search\Standing::GAP_LINK ] ) {
			$n        = $count[ Search\Standing::GAP_LINK ];
			$points[] = sprintf(
				/* translators: %d: how many pages no other post links to. */
				_n( '%d has no link from your other posts — link to it from a related one.', '%d have no link from your other posts — link to each from a related one.', $n, 'agentimus' ),
				$n
			);
		}
		if ( $unknown || ! $points ) {
			$points[] = __( 'Use the words people typed in the title they see.', 'agentimus' );
			$points[] = __( 'Answer the question directly in one paragraph.', 'agentimus' );
		}
		return $points;
	}

	/**
	 * Split one worklist group into the pages that still need an edit and the
	 * pages whose owner-side work is finished.
	 *
	 * The test is {@see \Agentimus\Focus}'s, not a second opinion written here —
	 * the editor panel tells an owner "your side is done" about a specific page,
	 * and the front door has to agree with it about that same page or one of
	 * them is lying.
	 *
	 * A page with no post behind it (a homepage, an archive) can never be judged
	 * done: there is no content to measure and no title field to read. It stays
	 * on the actionable side, because "we cannot tell" must never be shown as
	 * "nothing left to do".
	 *
	 * @param array  $pages Wire cards from {@see Search\Report::opportunities()}.
	 * @param string $kind  Search\Opportunities::KIND_NEAR or ::KIND_SEEN.
	 * @return array{todo:array<int,array>,waiting:array<int,array>}
	 */
	private function partition( array $pages ) {
		// The verdict rides on the card already — Search\Report marks it when it
		// shapes the worklist, so the agent's copy and this one cannot disagree.
		// Asking Standing a second time here would be the same question, answered
		// twice, with two chances to drift.
		$todo    = array();
		$waiting = array();
		foreach ( $pages as $page ) {
			if ( ! empty( $page['waiting'] ) ) {
				$waiting[] = $page;
			} else {
				$todo[] = $page;
			}
		}
		return array( 'todo' => $todo, 'waiting' => $waiting );
	}

	/**
	 * The clause a CAPPED worklist owes its reader.
	 *
	 * The opportunities report ships the six biggest pages per group and states
	 * the true total separately. Without this line a site with sixty qualifying
	 * pages is told "6 pages are one push from page one" — a number that is not
	 * wrong so much as silently partial, and the reader has no way to know the
	 * difference. A cap that does not announce itself reads as completeness.
	 *
	 * @param int $total  How many pages really qualify.
	 * @param int $judged How many the report actually sent.
	 * @return array<int,string> One point, or none when nothing was hidden.
	 */
	private function cap_note( $total, $judged ) {
		if ( (int) $total <= (int) $judged ) {
			return array();
		}
		return array(
			sprintf(
				/* translators: 1: pages judged, 2: pages that qualify in total. */
				__( 'Judged on the %1$s biggest of %2$s pages that qualify.', 'agentimus' ),
				number_format_i18n( (int) $judged ),
				number_format_i18n( (int) $total )
			),
		);
	}

	/**
	 * One waiting row: same shape as any finding, minus the promise of work.
	 *
	 * It keeps an action — the owner should still be able to SEE the page it is
	 * about — but the label says look, not fix. Handing someone a button marked
	 * "Show me those 2 pages" for work that does not exist is the contradiction
	 * this tier was built to remove, one level down.
	 *
	 * @param string $id     Row id (also the WEIGHTS key).
	 * @param string $kind   Search\Opportunities::KIND_NEAR or ::KIND_SEEN.
	 * @param string $source Which engine's report these pages are waiting on —
	 *                       passed in, because the group this row was built from
	 *                       already resolved it. A row builder that re-resolves
	 *                       the active source can answer differently from the
	 *                       list it belongs to.
	 * @param array  $pages  The finished cards.
	 * @param string $title  Headline.
	 * @param string $why    One line.
	 * @param array  $points Separable facts.
	 * @return array
	 */
	private function waiting_row( $id, $kind, $source, array $pages, $title, $why, array $points ) {
		$evidence = array();
		foreach ( $pages as $page ) {
			$page_id = (int) ( isset( $page['postId'] ) ? $page['postId'] : 0 );
			$name    = (string) ( isset( $page['title'] ) ? $page['title'] : '' );
			$since   = '' !== $source
				? Search\Progress::since( $source, $kind, $page_id, (string) ( isset( $page['url'] ) ? $page['url'] : '' ) )
				: 0;
			// The date is only shown when a poll actually recorded one. A page
			// that has been waiting since before this ledger existed has no
			// honest "since", and inventing today's date would restart a clock
			// that has been running for weeks.
			$evidence[] = $since > 0
				? sprintf(
					// ⛔ Says what it dates. A bare "· since" under "waiting on
					// Google" read as waiting since then, for pages whose last edit
					// went in that same day (heera.it, 1.53.2).
					/* translators: 1: page title, 2: the date it joined the worklist. */
					__( '%1$s · on the list since %2$s', 'agentimus' ),
					$name,
					date_i18n( (string) get_option( 'date_format' ), $since )
				)
				: $name;
		}

		$row = $this->row(
			$id,
			self::WAITING,
			$title,
			$why,
			$evidence,
			// No page list. `pages` sets a filter on the CONTENT WORKLIST, and this
			// button opens the Opportunities card instead — so the ids narrowed a
			// list the owner never asked to see, and the filter was still there
			// when they came back to Findings, showing one row saying "nothing
			// else to fix". Only a finding that actually lands on the worklist
			// hands it pages.
			$this->go(
				_n( 'Look at that page', 'Look at those pages', count( $pages ), 'agentimus' ),
				'visibility',
				'performance',
				'ar-group-search'
			),
			$points
		);
		return $row;
	}

	/**
	 * The engine's own good news, as ONE row.
	 *
	 * Read straight from the ledger and never recomputed here: a resolution is a
	 * fact about two polls, and the only place that can compare them is the one
	 * that saw both ({@see Search\Progress}).
	 *
	 * ONE row, whatever the site's size — the boundary law. A busy site can
	 * resolve a dozen pages in a week, and a dozen green lines stacked above the
	 * work would push the actual findings off the first screen: the reward for
	 * doing well would be losing sight of what is left. So a single win keeps its
	 * whole sentence, and several become a count with the moves as evidence,
	 * clipped by the same rule every other finding's evidence follows.
	 *
	 * @return array|null The row, or null when there is no news.
	 */
	private function resolved() {
		$wins = array();
		// ⚠️ The scope is applied on the way OUT as well as on the way in. The
		// tracker only records pages in scope, but a page can go out of scope
		// after its baseline was taken — and a win announced for a page the owner
		// has since switched off is the same contradiction one step later.
		$checked = Content::check_post_types();
		foreach ( Search\Progress::resolved() as $win ) {
			$id    = (int) $win['page_id'];
			if ( $id > 0 ) {
				$type = get_post_type( $id );
				if ( $type && ! in_array( (string) $type, $checked, true ) ) {
					continue;
				}
			}
			$title = $id > 0
				? Worklist::decode_title( get_the_title( $id ) )
				: Search\Pages::title( 0, (string) $win['page_url'] );
			if ( '' === trim( $title ) ) {
				continue; // A win we cannot name is not a win anyone can read.
			}
			$win['name'] = $title;
			$wins[]      = $win;
		}
		if ( ! $wins ) {
			return null;
		}

		// One win says the whole thing. Nothing is gained by turning a single
		// sentence into a headline plus one chip that repeats it.
		if ( 1 === count( $wins ) ) {
			return array(
				'id'       => 'resolved',
				'title'    => self::win_sentence( $wins[0] ),
				'evidence' => array(),
				'at'       => (int) $wins[0]['at'],
			);
		}

		$moves  = array();
		$newest = 0;
		foreach ( $wins as $win ) {
			$moves[] = sprintf( '%s · %s', self::clip_name( $win['name'] ), self::win_move( $win ) );
			$newest  = max( $newest, (int) $win['at'] );
		}

		return array(
			'id'       => 'resolved',
			'title'    => sprintf(
				/* translators: %s: how many pages improved. */
				__( '%s pages improved', 'agentimus' ),
				number_format_i18n( count( $wins ) )
			),
			'evidence' => self::clip_evidence( $moves ),
			'at'       => $newest,
		);
	}

	/**
	 * One win as a whole sentence, for the case where it is the only news.
	 *
	 * @param array $win A ledger resolution, with `name` resolved.
	 * @return string
	 */
	private static function win_sentence( array $win ) {
		if ( Search\Opportunities::KIND_SEEN === (string) $win['kind'] ) {
			return sprintf(
				/* translators: 1: page title, 2: new click rate, 3: previous click rate. */
				__( '%1$s is being clicked now — %2$s%% of the time, up from %3$s%%.', 'agentimus' ),
				$win['name'],
				number_format_i18n( (float) $win['to'], 1 ),
				number_format_i18n( (float) $win['from'], 1 )
			);
		}
		return sprintf(
			/* translators: 1: page title, 2: new place in results, 3: previous place. */
			__( '%1$s is %2$s in results now — it was %3$s. That is page one.', 'agentimus' ),
			$win['name'],
			Focus::ordinal( (int) max( 1, round( (float) $win['to'] ) ) ),
			Focus::ordinal( (int) max( 1, round( (float) $win['from'] ) ) )
		);
	}

	/**
	 * The same win as a bare move, for a chip beside its page's name.
	 *
	 * @param array $win A ledger resolution.
	 * @return string
	 */
	private static function win_move( array $win ) {
		if ( Search\Opportunities::KIND_SEEN === (string) $win['kind'] ) {
			return sprintf(
				'%1$s%% → %2$s%%',
				number_format_i18n( (float) $win['from'], 1 ),
				number_format_i18n( (float) $win['to'], 1 )
			);
		}
		return sprintf(
			'%1$s → %2$s',
			Focus::ordinal( (int) max( 1, round( (float) $win['from'] ) ) ),
			Focus::ordinal( (int) max( 1, round( (float) $win['to'] ) ) )
		);
	}

	/**
	 * A page title short enough to sit in a chip.
	 *
	 * Post titles have no length limit, and one long one turns a row of chips into
	 * a paragraph — the boundary law fails by the WIDTH of the data as readily as
	 * by its count.
	 *
	 * @param string $name Page title.
	 * @return string
	 */
	private static function clip_name( $name ) {
		$name = trim( (string) $name );
		return function_exists( 'mb_strimwidth' ) ? mb_strimwidth( $name, 0, 40, '…' ) : $name;
	}

	/**
	 * The readiness report, computed once per request.
	 *
	 * @return array
	 */
	private function readiness() {
		if ( null === $this->readiness ) {
			$this->readiness = (array) ( new Readiness( $this->settings ) )->report();
		}
		return $this->readiness;
	}

	/**
	 * The score report, which carries the content worklist.
	 *
	 * @return array
	 */
	private function score_report() {
		if ( null === $this->score_report ) {
			$this->score_report = (array) ( new Score( $this->settings ) )->report( $this->readiness() );
		}
		return $this->score_report;
	}

	/**
	 * The content worklist, summarised as one finding. The individual rows
	 * belong on Your Content; the front door only needs to say how much there
	 * is and what kind of work it is.
	 *
	 * ⭐ It counts the WORKLIST now, not a sample of its own. It used to read
	 * Score's optimize sample — the 25 most recently modified posts, graded on
	 * content flags only — while the Worth Fixing chip counted every published
	 * item and included pages that do not answer their search. On a site whose
	 * recent 25 are clean the front door therefore said "Nothing needs your
	 * attention right now" directly above a list of thirty-six rows.
	 *
	 * Both numbers were true of what they measured, which is exactly the
	 * problem: an owner cannot be asked to hold two populations in their head
	 * to reconcile one screen. One count, read by both.
	 *
	 * @return array<int,array>
	 */
	/**
	 * The owner has switched every content type off.
	 *
	 * ⚠️ This row exists because of what happens WITHOUT it. `content_issues()`
	 * reads the live scope, so with nothing checked it returns nothing and the
	 * worklist finding simply disappears — while the Readiness card next door
	 * goes on showing the same pages from the last reading, because the score is
	 * deliberately held at its last known value so switching checking off cannot
	 * raise it. Two surfaces, one subject, opposite answers.
	 *
	 * ⛔ It does NOT re-list the old findings here. A to-do list that cannot be
	 * refreshed is worse than an honest gap: the pages may have been fixed, and
	 * nothing is watching them. One row, saying the one true thing, with the way
	 * to undo it.
	 *
	 * @return array<int,array>
	 */
	private function checking_off() {
		// Only when the site HAS content it could check. A site with no eligible
		// content types is not a site that switched anything off.
		if ( ! Content::checkable() || Content::check_post_types() ) {
			return array();
		}

		return array(
			$this->row(
				'checking_off',
				self::LATER,
				__( 'Nothing about your content is being checked', 'agentimus' ),
				__( 'Every kind of content is switched off, so no page is being read.', 'agentimus' ),
				array( __( 'Your Content · nothing selected', 'agentimus' ) ),
				$this->go( __( 'Choose what to check', 'agentimus' ), 'findings', '', 'ar-work', array(), 'checkScope' ),
				array(
					__( 'Your grades are kept — switch a type back on and its rows come straight back.', 'agentimus' ),
					__( 'Until then, anything about your pages here is from the last reading.', 'agentimus' ),
				)
			),
		);
	}

	private function content_issues() {
		$tally = ( new Worklist( $this->settings ) )->tally();

		$n = (int) $tally['fixable'];
		if ( $n < 1 ) {
			return array();
		}

		// The bucket in its own terms, and only the halves that exist — a chip
		// reading "0 do not answer their search" teaches nothing and makes the
		// finding look padded.
		$evidence = array();
		if ( $tally['flagged'] > 0 ) {
			$evidence[] = sprintf(
				/* translators: %s: how many posts and pages have content issues to edit. */
				_n( '%s needs an edit', '%s need an edit', (int) $tally['flagged'], 'agentimus' ),
				number_format_i18n( (int) $tally['flagged'] )
			);
		}
		if ( $tally['unanswered'] > 0 ) {
			$evidence[] = sprintf(
				/* translators: %s: how many posts and pages do not answer the search they are found for. */
				_n( '%s does not answer its search', '%s do not answer their search', (int) $tally['unanswered'], 'agentimus' ),
				number_format_i18n( (int) $tally['unanswered'] )
			);
		}

		$points = array(
			__( 'Each one is a small edit, or a passage that answers the search.', 'agentimus' ),
			__( 'Set aside anything that is not meant to be quoted.', 'agentimus' ),
		);
		if ( $tally['grading'] > 0 ) {
			// ⚠️ Said out loud, in the finding's own voice: a count taken over
			// part of the site is a different claim from the finished one, and
			// the number WILL move when the sweep catches up.
			$points[] = sprintf(
				/* translators: %s: how many published items have not been read yet. */
				_n(
					'Still reading your content — %s item has not been looked at yet, so this number may move.',
					'Still reading your content — %s items have not been looked at yet, so this number may move.',
					(int) $tally['grading'],
					'agentimus'
				),
				number_format_i18n( (int) $tally['grading'] )
			);
		}
		// ⚠️ THE OTHER HALF OF THE SAME HONESTY, and the one that was missing.
		// `grading` is content nobody has read; this is content read under an
		// older set of checks and queued to be read again — on his site the
		// evening this shipped, 49 of 89. Both make the number above a moving
		// one, and only one of them was saying so.
		if ( $tally['rechecking'] > 0 ) {
			$points[] = sprintf(
				/* translators: %s: how many pages are being read again. */
				_n(
					'Reading %s page again after a change, so this number may move.',
					'Reading %s pages again after a change, so this number may move.',
					(int) $tally['rechecking'],
					'agentimus'
				),
				number_format_i18n( (int) $tally['rechecking'] )
			);
		}

		return array(
			$this->row(
				'content_issues',
				self::WORTH,
				sprintf(
					// The chip on Your Content says "Worth Fixing" over this exact
					// number. Same words for the same count, deliberately: the two
					// screens disagreeing about how much work there is was the
					// whole fault.
					//
					// ⚠️ The NOUN is the checked scope, never the words "posts and
					// pages". That pair was hardcoded here, so a site that had
					// switched Posts off was told how many "posts and pages" needed
					// fixing over a count containing no posts at all — the same
					// fault as the all-clear on the Readiness card, in its twin.
					/* translators: 1: how many items are worth fixing, 2: the kinds of content checked, e.g. "Pages" or "Posts and Products". */
					_n( '%1$s %2$s is worth fixing', '%1$s %2$s are worth fixing', $n, 'agentimus' ),
					number_format_i18n( $n ),
					self::scope_noun( $n )
				),
				__( 'Either the page needs an edit, or it does not answer the search it is found for.', 'agentimus' ),
				$evidence,
				// No page handover. This finding counts the WHOLE list, and the
				// list's own Worth Fixing tab already holds exactly these rows —
				// handing over a subset would put a shorter list under a longer
				// number, which is the fault one level down.
				$this->go( __( 'Look at my content', 'agentimus' ), 'findings', '', 'ar-work' ),
				$points
			),
		);
	}

	/**
	 * Configuration checks that are failing. One finding per failing check, so
	 * each keeps its own fix and its own jump-to-the-field action — these are the
	 * findings with an exact remedy, and flattening them would lose it.
	 *
	 * @return array<int,array>
	 */
	/**
	 * A readiness check's call-to-action, translated into a finding's.
	 *
	 * The two subsystems name the same field differently — Readiness calls an
	 * outward destination `href` (its own panel renders `c.action.href`), and a
	 * finding's action carries `url`, which is what the front door opens in a new
	 * tab. Reading only `url` here meant all fifteen `link()` checks arrived with
	 * no destination and fell through to the `tab` default: "View llms.txt" put
	 * you on Settings. `href` wins, `url` is accepted, and a check that has a
	 * destination is not given a tab it never asked for.
	 *
	 * @param array|null $action The check's action, if it has one.
	 * @return array|null A finding action, or null when there is nothing to do.
	 */
	public static function check_action( $action ) {
		if ( ! is_array( $action ) || empty( $action['label'] ) ) {
			return null;
		}
		$url = '';
		foreach ( array( 'href', 'url' ) as $key ) {
			if ( '' === $url && ! empty( $action[ $key ] ) ) {
				$url = (string) $action[ $key ];
			}
		}
		return array(
			'label'  => (string) $action['label'],
			'tab'    => '' !== $url ? '' : ( isset( $action['tab'] ) ? (string) $action['tab'] : 'settings' ),
			'view'   => '',
			'anchor' => isset( $action['anchor'] ) ? (string) $action['anchor'] : '',
			'url'    => $url,
		);
	}

	private function config_gaps() {
		$out = array();
		foreach ( (array) $this->readiness() as $check ) {
			// 'off' sits with 'pass' here: an off row is a switched-off feature's
			// informational shadow, and the feature's own warn row is already in
			// this loop — one switch must never surface as two findings.
			if ( ! is_array( $check ) || ! isset( $check['status'] ) || 'pass' === $check['status'] || 'off' === $check['status'] ) {
				continue;
			}
			// One home, two views (12-06): Findings says the problem in the
			// check's own short line; the long fix text lives on Readiness, and
			// `details` opens that exact check. Two full copies drift apart.
			$why = '' !== (string) ( isset( $check['detail'] ) ? $check['detail'] : '' )
				? (string) $check['detail']
				: (string) ( isset( $check['fix'] ) ? $check['fix'] : '' );

			$row          = $this->row(
				'config_gap',
				'fail' === $check['status'] ? self::URGENT : self::WORTH,
				(string) $check['label'],
				$why,
				array(),
				self::check_action( isset( $check['action'] ) ? $check['action'] : null )
			);
			$row['check'] = (string) $check['id'];
			$row['details'] = array(
				'tab'    => 'readiness',
				'anchor' => 'ar-check-' . (string) $check['id'],
			);
			// A hard failure outranks a warning within the config band.
			$row['weight'] = self::WEIGHTS['config_gap'] - ( 'fail' === $check['status'] ? 0 : 5 );
			$out[]         = $row;
		}
		return $out;
	}

	/**
	 * Citation measurement never run. Everything else this plugin reports is
	 * about being ready to be cited; this is the only reading that says whether
	 * it worked, so its absence is worth one quiet line.
	 *
	 * @return array<int,array>
	 */
	private function never_measured() {
		$report = $this->score_report();

		// ⛔ SWITCHED OFF IS AN ANSWER. Citation checks are opt-in, and this row
		// asked a site that had them off to go and set them up — for ever, with
		// no way to say no.
		//
		// ⚠️ This replaced two cleverer gates, and the simpler rule is the right
		// one. The first waited for the readiness rungs to be clear, on the
		// theory that "have you measured?" is premature on a half-configured
		// site. The second remembered the moment somebody switched the feature
		// off. Both missed the case that actually matters: an owner who turned it
		// off BEFORE either gate existed has no recorded transition and no
		// perfect readiness score, so both gates let the nag through — which is
		// every site that had already made the decision.
		//
		// Read the current value and the ambiguity stops mattering: whether they
		// declined or never looked, they are not asking for this. The feature
		// introduces itself on the Visibility screen, in onboarding and on the
		// About page — a front-door row is not what makes it discoverable, it is
		// only what makes it unavoidable.
		//
		// What is left is a finding that means exactly what its title says: the
		// checks are ON and no reading has ever been taken.
		if ( ! $this->settings->get( 'enable_visibility', false ) ) {
			return array();
		}

		// The Cited rung is only BUILT when citation tracking is switched on, so
		// "no rung" and "rung with no score" are both "never measured" — and the
		// first is the more common one. Keying off the rung's presence made this
		// finding disappear in exactly the case it exists to describe.
		foreach ( (array) ( isset( $report['rungs'] ) ? $report['rungs'] : array() ) as $rung ) {
			if ( ! is_array( $rung ) || 'cited' !== ( isset( $rung['key'] ) ? $rung['key'] : '' ) ) {
				continue;
			}
			if ( null !== ( isset( $rung['score'] ) ? $rung['score'] : null ) ) {
				return array(); // Measured. Nothing to say.
			}
			// ⚠️ A run whose every check failed HAS been run. This said "You have
			// never measured…" while the Citations tab showed that very run
			// (review 12-06). Same fact, one story: it failed, here is the fix.
			if ( 'failed' === ( isset( $rung['state'] ) ? $rung['state'] : '' ) ) {
				return array(
					$this->row(
						'citation_failed',
						self::WORTH,
						__( 'Your last citation check failed', 'agentimus' ),
						__( 'Every question in the last run came back with an error, so there is no reading yet.', 'agentimus' ),
						array(),
						$this->go( __( 'Check the AI keys', 'agentimus' ), 'visibility', 'settings' ),
						array(
							__( 'Usually an AI key that was refused or ran out of credit.', 'agentimus' ),
						)
					),
				);
			}
		}

		return array(
			$this->row(
				'never_measured',
				self::LATER,
				__( 'You have never measured whether AI assistants cite you', 'agentimus' ),
				__( 'The one reading that says whether any of this worked.', 'agentimus' ),
				array( __( 'Mentioned · no reading yet', 'agentimus' ) ),
				$this->go( __( 'Set up citation checks', 'agentimus' ), 'visibility', 'settings' ),
				array(
					__( 'Everything else here is about being READY to be cited.', 'agentimus' ),
					__( 'Runs on your own AI keys — nothing is sent anywhere else.', 'agentimus' ),
				)
			),
		);
	}

	/**
	 * What is demonstrably fine, said out loud. Silence is not reassurance: a
	 * screen with no findings must read as "checked", not "not working".
	 *
	 * @return array<int,string>
	 */
	/**
	 * Name the one page a button opens: Page Insight shows that page on arrival.
	 *
	 * @param array $action  A go() result.
	 * @param int   $post_id The page.
	 * @return array
	 */
	private static function on_page( array $action, $post_id ) {
		$action['post'] = (int) $post_id;
		return $action;
	}

	/**
	 * Where a key-page finding's button goes: that page's Insight, or the
	 * homepage itself when the homepage is not a page of its own.
	 *
	 * @param array $p One break, from KeyPages::breaks().
	 * @return array
	 */
	private function key_page_action( array $p ) {
		$id = (int) $p['post'];
		if ( $id <= 0 ) {
			return array( 'label' => __( 'Open the homepage', 'agentimus' ), 'url' => (string) $p['url'] );
		}
		return self::on_page( $this->go( __( 'Open Page Insight', 'agentimus' ), 'page' ), $id );
	}

	/**
	 * The nightly key-page check's open breaks: one row per kind, every page in it.
	 *
	 * ⭐ The row's `check` names the kind AND the pages, so a second page breaking
	 * the same way is news to the owner's services, not swallowed by the first.
	 *
	 * @return array
	 */
	private function key_pages() {
		$rows   = array();
		$format = (string) get_option( 'date_format' );
		foreach ( KeyPages::breaks() as $kind => $pages ) {
			if ( ! $pages ) {
				continue;
			}
			$n        = count( $pages );
			$evidence = array();
			$ids      = array();
			$since    = PHP_INT_MAX;
			foreach ( $pages as $p ) {
				$ids[] = (int) $p['post'];
				$since = min( $since, (int) $p['since'] );
				$name  = '' !== $p['title'] ? self::clip_name( $p['title'] ) : (string) wp_parse_url( $p['url'], PHP_URL_PATH );
				if ( KeyPages::PAGE === $kind && $p['page'] > 0 ) {
					/* translators: 1: page title, 2: HTTP status code. */
					$name = sprintf( __( '%1$s · %2$d', 'agentimus' ), $name, $p['page'] );
				} elseif ( KeyPages::MARKDOWN === $kind && $p['md'] > 0 ) {
					/* translators: 1: page title, 2: HTTP status code. */
					$name = sprintf( __( '%1$s · %2$d', 'agentimus' ), $name, $p['md'] );
				} elseif ( KeyPages::HIDDEN === $kind ) {
					$what = $p['blocked'];
					if ( $p['noindex'] ) {
						array_unshift( $what, 'noindex' );
					}
					if ( $what ) {
						/* translators: 1: page title, 2: what hides it, e.g. "noindex, Bingbot". */
						$name = sprintf( __( '%1$s · %2$s', 'agentimus' ), $name, implode( ', ', $what ) );
					}
				}
				$evidence[] = $name;
			}
			$evidence[] = sprintf(
				/* translators: %s: date the problem was first seen. */
				__( 'Since %s', 'agentimus' ),
				date_i18n( '' !== $format ? $format : 'F j, Y', $since )
			);

			$action = $this->key_page_action( $pages[0] );

			switch ( $kind ) {
				case KeyPages::PAGE:
					$row = $this->row(
						'key_page_down',
						self::URGENT,
						/* translators: %d: number of key pages. */
						sprintf( _n( '%d key page answers an error', '%d key pages answer an error', $n, 'agentimus' ), $n ),
						__( 'AI assistants and search crawlers get an error instead of the page.', 'agentimus' ),
						$evidence,
						$action,
						array( __( 'Found by the nightly check. It clears itself once the page answers again.', 'agentimus' ) )
					);
					break;
				case KeyPages::MARKDOWN:
					$row = $this->row(
						'key_page_markdown',
						self::URGENT,
						/* translators: %d: number of key pages. */
						sprintf( _n( 'The Markdown copy of %d key page fails', 'The Markdown copies of %d key pages fail', $n, 'agentimus' ), $n ),
						__( 'Agents that read the Markdown copy get an error instead.', 'agentimus' ),
						$evidence,
						$action,
						array( __( 'Found by the nightly check. It clears itself once the copy answers again.', 'agentimus' ) )
					);
					break;
				case KeyPages::SCHEMA:
					$row = $this->row(
						'key_page_schema',
						self::WORTH,
						/* translators: %d: number of key pages. */
						sprintf( _n( '%d key page lost its structured data', '%d key pages lost their structured data', $n, 'agentimus' ), $n ),
						__( 'The JSON-LD that was on the page at the last check is gone.', 'agentimus' ),
						$evidence,
						$action,
						array( __( 'If you removed it on purpose, this counts as normal after 14 days.', 'agentimus' ) )
					);
					break;
				case KeyPages::HIDDEN:
					$row = $this->row(
						'key_page_hidden',
						self::WORTH,
						/* translators: %d: number of key pages. */
						sprintf( _n( '%d key page is now hidden from AI search', '%d key pages are now hidden from AI search', $n, 'agentimus' ), $n ),
						__( 'A noindex appeared, or robots.txt now blocks a crawler that sends readers.', 'agentimus' ),
						$evidence,
						$action,
						array( __( 'If you did this on purpose, this counts as normal after 14 days.', 'agentimus' ) )
					);
					break;
				default:
					continue 2;
			}
			sort( $ids );
			$row['check'] = $kind . ':' . implode( ',', $ids );
			$rows[]       = $row;
		}
		return $rows;
	}

	/**
	 * What the EDGE is doing to AI crawlers, when that contradicts what the owner
	 * declared — the conflicts the "At Cloudflare" panel already detects.
	 *
	 * ⛔⛔ WHY THIS IS A FINDING AT ALL. These lived only on the Request Log, so
	 * an owner learned about them by walking onto that screen — his catch,
	 * 2026-08-28, after Cloudflare had been turning away 95% of OpenAI's crawler
	 * for two days and letting training crawlers through for weeks, while the
	 * front door said nothing needed attention. Findings exists precisely because
	 * "each is correct and each lives on its own screen"; this was the sixth
	 * orphan.
	 *
	 * ⚠️ The review queue is deliberately NOT a source here — his call — because
	 * the nav bell already carries its count, and a row on the front door was the
	 * same information twice. That reasoning is exactly why these belong: they
	 * have no counter anywhere.
	 *
	 * ⭐ COLLAPSED CARDS STILL COUNT — his reversal, 2026-08-29, superseding the
	 * first cut's "visible conflicts only". A pin on the Request Log can no
	 * longer be hidden at all, only FOLDED to a slim one-line row (the stored
	 * "dismissed" ids now mean collapsed): folding tidies that screen, it does
	 * not end the conflict, and a finding that vanished with the card let one
	 * screen's tidiness silently clear the front door's most urgent row. Only
	 * the edge changing (or the site's own policy changing) ends these — the
	 * same rule the Integrations warnings ledger has always stated for itself.
	 * Collapsed or open, this row's "See what the edge did" lands on the card.
	 *
	 * Safe on an admin page load, which is this class's rule: Summary reads the
	 * stored hourly rows and stored settings, Conflicts::detect() is pure, and
	 * the only write is a first-seen stamp that fires when the set of live
	 * conflicts changes.
	 *
	 * @return array<int,array>
	 */
	private function edge_conflicts() {
		if ( ! class_exists( '\\Agentimus\\Cloudflare\\Settings' ) ) {
			return array();
		}
		$store = new Cloudflare\Settings();
		if ( ! $store->connected() ) {
			return array(); // No zone connected: the edge is not ours to report on.
		}

		$summary = Cloudflare\Summary::build( $store, $this->settings, 7 );
		$rows    = array();
		// Open pins first, then the collapsed ones — one list, because a fold
		// changes how the log DRAWS a conflict, never whether it is happening.
		$active  = array_merge(
			(array) ( isset( $summary['conflicts'] ) ? $summary['conflicts'] : array() ),
			(array) ( isset( $summary['hiddenConflicts'] ) ? $summary['hiddenConflicts'] : array() )
		);
		foreach ( $active as $c ) {
			if ( ! is_array( $c ) || empty( $c['title'] ) ) {
				continue;
			}
			$warn   = 'warn' === (string) ( isset( $c['level'] ) ? $c['level'] : '' );
			$counts = (array) ( isset( $c['counts'] ) ? $c['counts'] : array() );
			// ⛔ AN INFO CONFLICT IS NOT ALWAYS THE TRAINING NOTICE. This branch
			// was written when it was, and the day the spoof check first demoted a
			// blocking warn ({@see Cloudflare\SpoofCheck}), the impostor row came
			// out wearing "you asked AI companies not to train" — the training
			// notice's copy under an impersonation title, on his live site. The
			// kind is in the id, not the level.
			$impostor = ! $warn && 0 === strpos( (string) ( isset( $c['id'] ) ? $c['id'] : '' ), 'edge-blocks-' );

			// ⭐ The evidence chip carries the two things the card's prose spends a
			// paragraph on: how much, and since when.
			$evidence = array();
			if ( $warn && isset( $counts['blocked'], $counts['requests'] ) ) {
				$evidence[] = sprintf(
					/* translators: 1: requests turned away, 2: requests attempted. */
					__( '%1$s of %2$s turned away', 'agentimus' ),
					number_format_i18n( (int) $counts['blocked'] ),
					number_format_i18n( (int) $counts['requests'] )
				);
			} elseif ( $impostor && ! empty( $c['checked']['spoofed'] ) ) {
				// ⛔ REQUESTS, NOT IMPOSTORS. `spoofed` counts blocked requests
				// proven to come from outside the operator's addresses — a handful
				// of machines can send hundreds. On heera.it (2026-09-23) the old
				// chip called one request "1 … impostors": wrong in number and noun.
				$evidence[] = sprintf(
					/* translators: %s: how many blocked requests were proven to come from someone else. */
					_n( '%s request proven fake', '%s requests proven fake', (int) $c['checked']['spoofed'], 'agentimus' ),
					number_format_i18n( (int) $c['checked']['spoofed'] )
				);
			} elseif ( ! $impostor && ! empty( $counts['passed'] ) ) {
				$evidence[] = sprintf(
					/* translators: %s: requests let through. */
					__( '%s let through', 'agentimus' ),
					number_format_i18n( (int) $counts['passed'] )
				);
			}
			// ⛔ Built ONCE, by Summary — the date AND the word in front of it.
			// Two renderings of one timestamp is how the card and this row ended up
			// naming different days; two wordings would be how they end up making
			// different claims about the same fact.
			$since_text = (string) ( isset( $c['sinceText'] ) ? $c['sinceText'] : '' );
			if ( '' !== $since_text ) {
				$evidence[] = $since_text;
			}

			$action = $this->go( __( 'See what the edge did', 'agentimus' ), 'log', '', 'ar-edge-pins' );
			if ( $warn ) {
				$id     = 'edge_conflict';
				$why    = __( 'Your site welcomes AI reading, but your CDN is turning it away before the request reaches you.', 'agentimus' );
				$points = array(
					__( 'Only you can settle this, and only at Cloudflare.', 'agentimus' ),
					__( 'Allowing it there, or accepting that they cannot read the site, both end it.', 'agentimus' ),
				);
			} elseif ( $impostor ) {
				$id     = 'edge_impostors';
				$why    = __( 'What the edge is blocking only wears that company’s name — none of the checked traffic came from the company’s own addresses.', 'agentimus' );
				$points = array(
					__( 'Nothing needs allowing — the real crawler is not being kept out.', 'agentimus' ),
					__( 'If verified traffic starts being refused, this becomes a warning again by itself.', 'agentimus' ),
				);
			} else {
				$id     = 'edge_unenforced';
				$why    = __( 'You asked AI companies not to train on your content. Your CDN is the only thing that can enforce it, and it is not.', 'agentimus' );
				$points = array(
					__( 'Nothing is broken — a wish you expressed is simply not being enforced.', 'agentimus' ),
					__( 'Polite crawlers obey the request; the rest ignore it.', 'agentimus' ),
				);
			}
			$rows[] = $this->row(
				$id,
				$warn ? self::URGENT : self::LATER,
				(string) $c['title'],
				$why,
				$evidence,
				$action,
				$points
			);
		}
		return $rows;
	}

	private function clear_lines() {
		$lines = array();
		try {
			$pass  = 0;
			$total = 0;
			foreach ( (array) $this->readiness() as $check ) {
				if ( ! is_array( $check ) || ! isset( $check['status'] ) ) {
					continue;
				}
				// An 'off' row is not a check that can pass — leaving it in the
				// total would silence "all N setup checks pass" on a site whose
				// only non-pass rows are switched-off features' shadows.
				if ( 'off' === $check['status'] ) {
					continue;
				}
				++$total;
				if ( 'pass' === $check['status'] ) {
					++$pass;
				}
			}
			if ( $total > 0 && $pass === $total ) {
				// ⛔⛔ IT CLAIMS ONLY WHAT IT MEASURED. This used to read "Nothing is
				// blocking AI assistants — all N setup checks pass", and on his site
				// on 2026-08-28 that sentence sat on the front door while Cloudflare
				// turned away 3,289 of 3,466 requests from OpenAI's crawler. Every
				// setup check really did pass: the configuration was perfect and the
				// assistant still got an error, because what blocks an assistant is
				// not only what this plugin configures. A clear line that a card two
				// screens away can contradict is worth less than one that never
				// overstates — and a false all-clear is worse than no line at all,
				// because it stops the owner looking. The edge conflict now arrives
				// as an urgent finding directly above this ({@see edge_conflicts}),
				// so the bad news has a place to be said properly.
				$lines[] = sprintf(
					/* translators: %s: number of configuration checks, all passing. */
					__( 'All %s setup checks pass.', 'agentimus' ),
					number_format_i18n( $total )
				);
			}
		} catch ( \Throwable $e ) {
			return $lines;
		}
		return $lines;
	}
}
