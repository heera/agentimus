<?php
/**
 * Audience — the people/machines split.
 *
 * The claims worth locking down are not arithmetic, they are honesty claims:
 * that the two halves are never summed into one meaningless total, and that a
 * half which is EMPTY because nothing is switched on says so instead of
 * reporting a confident zero.
 *
 * @package Agentimus
 */

use PHPUnit\Framework\TestCase;
use Agentimus\Audience;

final class AudienceTest extends TestCase {

	/** A stats payload shaped like Activity\Repository::stats(). */
	private function stats( array $over = array() ) {
		return array_merge(
			array(
				'enabled'   => true,
				'window'    => 30,
				'totals'    => array( 'today' => 2, 'week' => 19, 'month' => 166, 'agents' => 18 ),
				'threats'   => array( 'counts' => array( 'new' => 1, 'heavy' => 0, 'spoof' => 3 ) ),
				'referrals' => array(
					'enabled'     => true,
					'sourceCount' => 4,
					'totals'      => array( 'today' => 1, 'window' => 59 ),
					'bySource'    => array(
						array( 'source' => 'ChatGPT', 'hits' => 40 ),
						array( 'source' => 'Perplexity', 'hits' => 12 ),
						array( 'source' => 'Claude', 'hits' => 5 ),
						array( 'source' => 'Copilot', 'hits' => 2 ),
					),
				),
			),
			$over
		);
	}

	public function test_the_two_halves_are_never_added_together() {
		$out = Audience::from_stats( $this->stats() );

		$this->assertSame( 166, $out['machines']['fetches'] );
		$this->assertSame( 59, $out['people']['ai']['visits'] );
		// A fetch is not a visit. Nothing in the payload may offer their sum.
		$this->assertArrayNotHasKey( 'total', $out );
		$this->assertNotContains( 225, array_map( 'intval', array_filter( $out['people'], 'is_numeric' ) ) );
	}

	public function test_people_arrived_counts_search_clicks_plus_readers_ai_sent() {
		$out = Audience::from_stats( $this->stats() );
		// No search source is connected in the test environment, so `arrived` is
		// the referral half alone — and that is the point: it is a SUM OF PEOPLE,
		// never people plus machines.
		$this->assertSame( $out['people']['search']['clicks'] + 59, $out['people']['arrived'] );
	}

	public function test_an_unconnected_search_source_reads_as_empty_not_zero() {
		$out  = Audience::from_stats( $this->stats() );
		$keys = array_column( $out['limits'], 'key' );

		$this->assertFalse( $out['people']['search']['connected'] );
		$this->assertContains( 'search-missing', $keys, 'an empty half has to say WHY it is empty' );
		$this->assertNotContains( 'search-blended', $keys );
	}

	public function test_logging_off_says_so_rather_than_reporting_no_machines() {
		$out  = Audience::from_stats( $this->stats( array( 'enabled' => false ) ) );
		$keys = array_column( $out['limits'], 'key' );

		$this->assertFalse( $out['machines']['enabled'] );
		$this->assertContains( 'machines-off', $keys );
		$this->assertNotContains( 'machines-endpoints', $keys );
	}

	/**
	 * The endpoint limit is the one an owner is most likely to misread — "166
	 * fetches" looks like page reads. It must be stated whenever logging is on.
	 */
	public function test_the_endpoint_limit_is_stated_whenever_machines_are_counted() {
		$out = Audience::from_stats( $this->stats() );
		$this->assertContains( 'machines-endpoints', array_column( $out['limits'], 'key' ) );
	}

	/**
	 * With page reads recorded, the count holds pages too, so "agent files only" is
	 * false. Caught on heera.it 10-27: 11,456 fetches beside that line, with page
	 * views on — most of them page reads.
	 */
	public function test_with_page_reads_recorded_the_limit_says_pages_are_counted() {
		$out    = Audience::from_stats( $this->stats( array( 'pageViews' => true ) ) );
		$limits = array_column( $out['limits'], 'text', 'key' );
		$this->assertArrayNotHasKey( 'machines-endpoints', $limits );
		$this->assertArrayHasKey( 'machines-pages', $limits );
		$this->assertStringContainsString( 'pages', $limits['machines-pages'] );
	}

	/** Without page reads the old line stands: only agent files are counted. */
	public function test_without_page_reads_the_limit_still_says_agent_files_only() {
		$out  = Audience::from_stats( $this->stats( array( 'pageViews' => false ) ) );
		$keys = array_column( $out['limits'], 'key' );
		$this->assertContains( 'machines-endpoints', $keys );
		$this->assertNotContains( 'machines-pages', $keys );
	}

	/**
	 * The card's split, from the log's own count. Caught on heera.it 10-30: 12,133
	 * "fetched your agent files" above a Requests screen of tag archives and posts.
	 */
	public function test_the_machine_count_splits_into_pages_and_agent_files() {
		$out = Audience::from_stats(
			$this->stats(
				array(
					'pageViews' => true,
					'totals'    => array( 'month' => 166, 'pages' => 120 ),
				)
			)
		);
		$this->assertSame( 166, $out['machines']['fetches'], 'the headline number does not move' );
		$this->assertSame( 120, $out['machines']['pages'] );
		$this->assertSame( 46, $out['machines']['files'] );
		$this->assertTrue( $out['machines']['pagesCounted'] );
	}

	/** With page reads never recorded, every request is an agent file. */
	public function test_without_page_reads_every_request_is_an_agent_file() {
		$out = Audience::from_stats( $this->stats( array( 'pageViews' => false ) ) );
		$this->assertSame( 0, $out['machines']['pages'] );
		$this->assertSame( 166, $out['machines']['files'] );
		$this->assertFalse( $out['machines']['pagesCounted'] );
	}

	/**
	 * Page reads switched off today leave the last 30 days' page reads in the count.
	 * Following the setting alone would call them "agent files only".
	 */
	public function test_page_reads_still_in_the_window_count_after_the_switch_goes_off() {
		$out  = Audience::from_stats(
			$this->stats(
				array(
					'pageViews' => false,
					'totals'    => array( 'month' => 166, 'pages' => 120 ),
				)
			)
		);
		$keys = array_column( $out['limits'], 'key' );
		$this->assertTrue( $out['machines']['pagesCounted'] );
		$this->assertContains( 'machines-pages', $keys );
		$this->assertNotContains( 'machines-endpoints', $keys );
	}

	/**
	 * ⭐⭐ ONE SOURCE. The impostor figure is READ from the same totals array as
	 * fetches/today/agents — the log, one window, one query moment — and is never
	 * recomputed here.
	 *
	 * ⛔ THIS REPLACES TWO TESTS THAT PINNED THE BUG. They asserted the count came
	 * from the REVIEW QUEUE's tally, and failing that, from counting 'spoofed'
	 * rows in the queue's capped `sources` list. Both were faithful to the code
	 * and both were wrong about the world: the queue holds what still needs a
	 * DECISION, so a dismissed impostor left it and the headline fell back to
	 * zero. On heera.it, 2026-08-21, the log held 11 forgeries inside the card's
	 * own 30-day window while the card read "0 caught faking an identity" — a
	 * false all-clear on a security number, found by him remembering the
	 * notifications it contradicted.
	 */
	public function test_impostors_are_read_from_the_totals_not_recounted() {
		$out = Audience::from_stats( $this->stats( array( 'totals' => array( 'impostors' => 11 ) ) ) );
		$this->assertSame( 11, $out['machines']['impostors'] );
	}

	/**
	 * ⛔ And the queue can never speak for it again. A payload whose queue says
	 * one thing and whose totals say another must report the TOTALS — this is the
	 * exact shape that shipped the zero.
	 */
	public function test_the_review_queue_cannot_override_the_logged_count() {
		$out = Audience::from_stats(
			$this->stats(
				array(
					'totals'  => array( 'impostors' => 11 ),
					'threats' => array(
						'counts'  => array( 'spoof' => 0 ),
						'sources' => array( array( 'verdict' => 'heavy' ) ),
					),
				)
			)
		);
		$this->assertSame( 11, $out['machines']['impostors'] );
	}

	/** An absent figure reports zero rather than inventing one. */
	/**
	 * Per client, who was really there — the Dashboard's Top Clients split, so an
	 * agent can say "GPTBot: 1,265 claimed, 900 verified, 12 spoofed" too.
	 */
	public function test_each_client_carries_who_was_really_there() {
		$out = Audience::from_stats(
			$this->stats(
				array(
					'byAgent' => array(
						array( 'label' => 'GPTBot', 'hits' => 4, 'trend' => 10, 'earlier' => 1, 'recent' => 3, 'verified' => 2, 'unchecked' => 1, 'spoofed' => 2, 'spoofedRefused' => 1 ),
						array( 'label' => 'Bytespider', 'hits' => 1, 'trend' => null, 'earlier' => 0, 'recent' => 1, 'verified' => 0, 'unchecked' => 1, 'spoofed' => 0, 'spoofedRefused' => 0 ),
					),
				)
			)
		);

		$this->assertSame(
			array(
				array( 'name' => 'GPTBot', 'requests' => 4, 'verified' => 2, 'unchecked' => 1, 'spoofed' => 2, 'spoofedRefused' => 1 ),
				array( 'name' => 'Bytespider', 'requests' => 1, 'verified' => 0, 'unchecked' => 1, 'spoofed' => 0, 'spoofedRefused' => 0 ),
			),
			$out['machines']['clients']
		);
	}

	public function test_no_client_rows_is_an_empty_list() {
		$out = Audience::from_stats( $this->stats() );
		$this->assertSame( array(), $out['machines']['clients'] );
	}

	public function test_a_missing_impostor_total_reads_zero() {
		$out = Audience::from_stats( $this->stats() );
		$this->assertSame( 0, $out['machines']['impostors'] );
	}

	/**
	 * The payload carries the list the Readers screen needs; the dashboard card
	 * slices its own one-liner out of it. One payload, two appetites.
	 */
	public function test_the_ai_leaderboard_is_capped_and_ordered() {
		$out = Audience::from_stats( $this->stats() );

		$this->assertCount( 4, $out['people']['ai']['top'], 'all four fixture sources fit under the cap of 6' );
		$this->assertSame( 'ChatGPT', $out['people']['ai']['top'][0]['source'] );
		$this->assertSame( 'Copilot', $out['people']['ai']['top'][3]['source'], 'ordering survives' );
		// …and the honest count of sources is the full one, not the slice.
		$this->assertSame( 4, $out['people']['ai']['sources'] );
	}

	/* -- the analytics half ---------------------------------------------- */

	/**
	 * The headline claim. Without GA4 the People number is two named routes, and
	 * the card has to admit that in the one place someone reads it.
	 */
	public function test_without_analytics_people_is_partial_and_says_so() {
		$out  = Audience::from_stats( $this->stats() );
		$keys = array_column( $out['limits'], 'key' );

		$this->assertFalse( $out['people']['whole'] );
		$this->assertFalse( $out['people']['all']['connected'] );
		$this->assertSame( $out['people']['search']['clicks'] + 59, $out['people']['arrived'] );
		$this->assertContains( 'people-partial', $keys );
		$this->assertNotContains( 'people-sampled', $keys );
	}

	/**
	 * With GA4 the headline becomes everyone, and the two routes become shares of
	 * it — never added on top, which would double-count every reader search sent.
	 */
	public function test_with_analytics_people_is_everyone_and_the_routes_are_shares() {
		// No Search Console property on purpose: the two grants are independent,
		// and this test is about the analytics one standing on its own.
		update_option( 'agentimus_google', array( 'sa_json' => 'x', 'ga4_property' => '12345' ) );
		update_option(
			'agentimus_google_ga4',
			array( 'totals' => array( 'users' => 1200, 'sessions' => 1500, 'views' => 3000 ), 'window' => 30, 'fetched' => time() )
		);

		$out  = Audience::from_stats( $this->stats() );
		$keys = array_column( $out['limits'], 'key' );

		$this->assertTrue( $out['people']['whole'] );
		$this->assertSame( 1200, $out['people']['arrived'], 'the headline is PEOPLE, not sessions or views' );
		$this->assertSame( 59, $out['people']['ai']['visits'], 'the AI share survives as a share' );
		$this->assertContains( 'people-sampled', $keys );
		$this->assertNotContains( 'people-partial', $keys );

		delete_option( 'agentimus_google' );
		delete_option( 'agentimus_google_ga4' );
	}

	/** Connected but never successfully fetched must not read as a dead site. */
	public function test_connected_analytics_with_no_snapshot_is_not_a_confident_zero() {
		update_option( 'agentimus_google', array( 'sa_json' => 'x', 'ga4_property' => '12345' ) );
		delete_option( 'agentimus_google_ga4' );

		$out = Audience::from_stats( $this->stats() );

		$this->assertFalse( $out['people']['all']['connected'], 'no snapshot = not yet answering, not zero people' );
		$this->assertContains( 'people-partial', array_column( $out['limits'], 'key' ) );

		delete_option( 'agentimus_google' );
	}

	/** A number that stopped moving has to say so — silence looks like a flat week. */
	public function test_a_stale_analytics_snapshot_announces_itself() {
		update_option( 'agentimus_google', array( 'sa_json' => 'x', 'ga4_property' => '12345' ) );
		update_option(
			'agentimus_google_ga4',
			array( 'totals' => array( 'users' => 10, 'sessions' => 12, 'views' => 20 ), 'window' => 30, 'fetched' => time() - 5 * DAY_IN_SECONDS )
		);

		$out = Audience::from_stats( $this->stats() );

		$this->assertTrue( $out['people']['all']['stale'] );
		$this->assertContains( 'people-stale', array_column( $out['limits'], 'key' ) );

		delete_option( 'agentimus_google' );
		delete_option( 'agentimus_google_ga4' );
	}

	/**
	 * …and says WHICH days it is. "Over two days old" under a "Last 30 days"
	 * tag was all wpftest said of a snapshot from July 10 – August 8, read in
	 * late October: the owner took 2½-month-old test numbers for this month's.
	 */
	public function test_a_stale_snapshot_names_the_days_it_covers() {
		update_option( 'agentimus_google', array( 'sa_json' => 'x', 'ga4_property' => '12345' ) );
		update_option(
			'agentimus_google_ga4',
			array(
				'totals'  => array( 'users' => 10, 'sessions' => 12, 'views' => 20 ),
				'window'  => 30,
				'start'   => '2026-07-10',
				'end'     => '2026-08-08',
				'fetched' => time() - 75 * DAY_IN_SECONDS,
			)
		);

		$out = Audience::from_stats( $this->stats() );
		$all = $out['people']['all'];

		$this->assertSame( '2026-07-10', $all['start'] );
		$this->assertSame( '2026-08-08', $all['end'] );
		$limit = array_values( array_filter( $out['limits'], function ( $l ) {
			return 'people-stale' === $l['key'];
		} ) );
		$this->assertStringContainsString( 'July 10, 2026', $limit[0]['text'] );
		$this->assertStringContainsString( 'August 8, 2026', $limit[0]['text'] );
		$this->assertStringContainsString( 'not the last 30 days', $limit[0]['text'] );

		delete_option( 'agentimus_google' );
		delete_option( 'agentimus_google_ga4' );
	}

	public function test_a_referral_free_site_still_returns_a_whole_shape() {
		$out = Audience::from_stats( array( 'enabled' => true, 'window' => 7, 'totals' => array() ) );

		$this->assertSame( 7, $out['window'] );
		$this->assertSame( 0, $out['people']['ai']['visits'] );
		$this->assertSame( 0, $out['machines']['fetches'] );
		$this->assertIsArray( $out['limits'] );
	}

	/* -- the GA4 pending state ---------------------------------------------- */

	/**
	 * Connected in Settings but never polled must be its OWN state: `pending`
	 * true, carrying any recorded failure — so the screen can offer a fetch
	 * button instead of telling the owner to connect a thing they just
	 * connected (the exact words heera.it showed the day this was found).
	 */
	public function test_connected_but_never_polled_says_pending_not_connect_it() {
		$GLOBALS['_af_options']['agentimus_google'] = array(
			'sa_json'      => 'ciphertext',
			'ga4_property' => '382790047',
			'ga4_error'    => 'User does not have sufficient permissions for this property.',
		);
		try {
			$out = Audience::from_stats( $this->stats() );
			$all = $out['people']['all'];

			$this->assertFalse( $all['connected'], 'no usable numbers yet — connected stays false for every consumer' );
			$this->assertTrue( $all['pending'] );
			$this->assertSame( 'User does not have sufficient permissions for this property.', $all['error'] );
		} finally {
			unset( $GLOBALS['_af_options']['agentimus_google'] );
		}
	}

	public function test_not_connected_at_all_is_not_pending() {
		$out = Audience::from_stats( $this->stats() );

		$this->assertFalse( $out['people']['all']['connected'] );
		$this->assertFalse( $out['people']['all']['pending'], 'nothing to fetch — the screen shows the connect pointer' );
	}

	/* -- the Bing sampling caveat ------------------------------------------- */

	/**
	 * Make Bing the one source that answers, with a $wpdb thin enough to say
	 * "yes, there are rows" and nothing else.
	 *
	 * @return void
	 */
	private function connect_bing_only() {
		$GLOBALS['_af_options']['agentimus_bing'] = array(
			'api_key'  => 'ciphertext',
			'site_url' => 'https://example.com/',
		);
		$GLOBALS['_af_options']['agentimus_google'] = array();

		$GLOBALS['wpdb'] = new class() {
			public $prefix = 'wp_';
			public $posts  = 'wp_posts'; // Asks::waiting() counts published pages against the ledger.
			public function prepare( $sql, ...$args ) {
				return $sql;
			}
			public function get_var( $sql ) {
				// has_rows(): Bing has data, Google does not.
				return false !== strpos( $sql, 'bing' ) || false === strpos( $sql, 'google' ) ? 1 : null;
			}
			public function get_row( $sql, $output = null ) {
				return array( 'clicks' => 12, 'impressions' => 400, 'rows_held' => 30, 'range_start' => '2026-07-01', 'range_end' => '2026-07-30' );
			}
		};
	}

	private function forget_bing() {
		unset( $GLOBALS['_af_options']['agentimus_bing'], $GLOBALS['_af_options']['agentimus_google'], $GLOBALS['wpdb'] );
	}

	/**
	 * The whole point of this pair. Bing answers about one page per request, so
	 * its page-level detail fills in over several days — and a card showing
	 * page-level numbers while that is still happening has to say so, or a
	 * half-finished picture reads as the finished one.
	 *
	 * ⚠️ This test used to assert a note reading "Bing names pages for your 10
	 * busiest only", which was true while the poll re-asked the same ten pages
	 * every day and erased the rest. The rotation replaced that, so the old
	 * caveat became false — and a caveat that has stopped being true is worse
	 * than no caveat at all.
	 */
	public function test_a_bing_only_site_says_its_page_figures_are_still_filling_in() {
		$this->connect_bing_only();
		try {
			$out  = Audience::from_stats( $this->stats() );
			$keys = array_column( $out['limits'], 'key' );

			$this->assertContains( 'search-filling', $keys );
			$this->assertNotContains( 'search-sampled', $keys, 'Bing is no longer a fixed sample of the busiest pages.' );
			// No fixed cap any more: every page gets its turn.
			$this->assertSame( 0, $out['people']['search']['pageCap'] );
			// And it names the engine, so "from search" can never quietly mean
			// something narrower than the reader assumes.
			$this->assertSame( 'Bing', $out['people']['search']['source'] );
		} finally {
			$this->forget_bing();
		}
	}

	/**
	 * The negative half, and the one that would actually regress: Google reports
	 * every page it knows about in one go, so the caveat must NOT appear and
	 * worry an owner about a limit their source does not have.
	 */
	public function test_a_site_whose_source_waits_for_nothing_says_nothing_about_it() {
		$out  = Audience::from_stats( $this->stats() );
		$keys = array_column( $out['limits'], 'key' );

		$this->assertNotContains( 'search-filling', $keys );
		$this->assertNotContains( 'search-sampled', $keys );
		$this->assertSame( 0, $out['people']['search']['pageCap'] );
	}
}
