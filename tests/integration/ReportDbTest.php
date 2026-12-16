<?php
/**
 * The Report collector against real data: what a window means to each kind of
 * number, and the promise that the screen and the weekly email never tell the
 * owner two different things.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Activity\Referrals;
use Agentimus\AgentAccess\Table as AccessTable;
use Agentimus\Activity\Table as ActivityTable;
use Agentimus\Digest\Data as DigestData;
use Agentimus\Report\Data as ReportData;
use Agentimus\Settings;

final class ReportDbTest extends DbTestCase {

	public function set_up(): void {
		parent::set_up();
		ActivityTable::install();
		Referrals::install();
		AccessTable::install();
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . ActivityTable::name() );
		$wpdb->query( 'TRUNCATE TABLE ' . Referrals::name() );
		$wpdb->query( 'TRUNCATE TABLE ' . AccessTable::name() );
	}

	/** One agent-access event, last active at a given GMT moment. */
	private function acted( $at, $subject ) {
		global $wpdb;
		$wpdb->insert(
			AccessTable::name(),
			array(
				'kind'     => 'ability_used',
				'user_id'  => 1,
				'cred'     => '',
				'subject'  => $subject,
				'detail'   => '',
				'hits'     => 1,
				'first_at' => $at,
				'last_at'  => $at,
				'seen'     => 1,
			)
		);
	}

	/** One recorded arrival from an AI answer, on a given GMT day. */
	private function visit( $day, $source = 'ChatGPT' ) {
		global $wpdb;
		$wpdb->insert(
			Referrals::name(),
			array(
				'day'    => $day,
				'source' => $source,
				'path'   => '/hello/',
				'hits'   => 1,
			)
		);
	}

	/** One recorded agent read, on a given GMT day. */
	private function read( $day, $agent = 'ChatGPT', $verdict = 0 ) {
		global $wpdb;
		$wpdb->insert(
			ActivityTable::name(),
			array(
				'hit_at'   => $day . ' 12:00:00',
				'endpoint' => 'llms',
				'agent'    => $agent,
				'ua'       => $agent . '/1.0',
				'verdict'  => $verdict,
			)
		);
	}

	private function report( $from, $to ) {
		return ReportData::collect( new Settings(), $from, $to );
	}

	public function test_a_single_day_counts_only_that_day() {
		$this->read( gmdate( 'Y-m-d' ) );
		$this->read( gmdate( 'Y-m-d' ) );
		$this->read( gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );

		$today = $this->report( gmdate( 'Y-m-d' ), gmdate( 'Y-m-d' ) );
		$this->assertSame( 2, $today['reads']['total'] );
		$this->assertSame( 1, $today['range']['days'] );
		$this->assertTrue( $today['range']['open'], 'a window ending today is still being written' );

		$yesterday = $this->report( gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ), gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );
		$this->assertSame( 1, $yesterday['reads']['total'] );
		$this->assertFalse( $yesterday['range']['open'], 'a window that ended is closed' );
	}

	public function test_a_span_counts_every_day_in_it() {
		for ( $i = 0; $i < 4; $i++ ) {
			$this->read( gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) );
		}
		$window = $this->report( gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ), gmdate( 'Y-m-d' ) );
		$this->assertSame( 4, $window['reads']['total'] );
		$this->assertSame( 4, $window['range']['days'] );
	}

	/** Dates the wrong way round are a slip, not an empty window. */
	public function test_a_reversed_window_is_read_forwards() {
		$this->read( gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );
		$window = $this->report( gmdate( 'Y-m-d' ), gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );
		$this->assertSame( 1, $window['reads']['total'] );
	}

	/** The window before this one, same length — what "up from" compares to. */
	public function test_the_window_before_is_counted_for_comparison() {
		$this->read( gmdate( 'Y-m-d' ) );
		$this->read( gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );
		$this->read( gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );

		$today = $this->report( gmdate( 'Y-m-d' ), gmdate( 'Y-m-d' ) );
		$this->assertSame( 1, $today['reads']['total'] );
		$this->assertSame( 2, $today['reads']['prev'], 'yesterday, for the comparison' );
	}

	/**
	 * ⭐ THE PIN. The email and the screen must read the same producers: for the
	 * digest's own window, both must report the same number of reads. If this
	 * ever fails, one of the two has started counting on its own.
	 */
	public function test_the_screen_and_the_weekly_email_count_the_same_week() {
		for ( $i = 1; $i <= 7; $i++ ) {
			$this->read( gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) );
		}

		$digest = DigestData::collect( new Settings(), null );
		$screen = $this->report(
			gmdate( 'Y-m-d', time() - 7 * DAY_IN_SECONDS ),
			gmdate( 'Y-m-d', time() - DAY_IN_SECONDS )
		);

		$this->assertSame( $digest['agents']['total'], $screen['reads']['total'], 'the email and the screen must count one thing once' );
	}

	/**
	 * The site's own calls (cron, site health) are not AI reads: the Request Log
	 * hides them, so neither the Report nor the weekly email may count them.
	 * Another WordPress site's call is somebody else and still counts.
	 */
	public function test_the_sites_own_calls_are_not_counted_as_reads() {
		global $wpdb;
		$yesterday = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
		$before    = gmdate( 'Y-m-d', time() - 2 * DAY_IN_SECONDS );
		foreach ( array( $yesterday, $before ) as $day ) {
			$this->read( $day );
			foreach ( array( home_url(), home_url(), 'https://someone-else.example' ) as $home ) {
				$wpdb->insert(
					ActivityTable::name(),
					array(
						'hit_at'   => $day . ' 12:00:00',
						'endpoint' => 'markdown',
						'agent'    => 'WordPress',
						'ua'       => 'WordPress/7.2; ' . $home,
						'verdict'  => 0,
					)
				);
			}
		}

		$screen = $this->report( $yesterday, $yesterday );
		$this->assertSame( 2, $screen['reads']['total'] );
		$this->assertSame( 2, $screen['reads']['prev'], 'the comparison leaves them out too' );
		$this->assertSame( 2, array_sum( array_column( $screen['reads']['byClient'], 'hits' ) ), 'and so do the rows' );

		$digest = DigestData::collect( new Settings(), null );
		$this->assertSame( 4, $digest['agents']['total'] );
		$this->assertSame( 4, array_sum( array_column( $digest['agents']['by_client'], 'hits' ) ) );
	}

	/** Each block says which kind of number it is — the screen's whole honesty. */
	public function test_every_block_declares_how_fresh_it_can_be() {
		$window = $this->report( gmdate( 'Y-m-d' ), gmdate( 'Y-m-d' ) );

		$this->assertSame( 'live', $window['reads']['freshness'] );
		$this->assertSame( 'live', $window['visits']['freshness'] );
		$this->assertSame( 'live', $window['access']['freshness'] );
		$this->assertSame( 'lagging', $window['search']['freshness'] );
		$this->assertSame( 'lagging', $window['citations']['freshness'] );
		$this->assertSame( 'state', $window['score']['freshness'] );
		$this->assertSame( 'state', $window['nudge']['freshness'] );
	}

	/** An engine nobody connected contributes nothing rather than a row of zeros. */
	public function test_search_lists_only_connected_engines() {
		$this->assertSame( array(), $this->report( gmdate( 'Y-m-d' ), gmdate( 'Y-m-d' ) )['search']['engines'] );
	}

	/** Citations off is a state the block names, not an empty result. */
	public function test_citations_say_when_the_feature_is_off() {
		$citations = $this->report( gmdate( 'Y-m-d' ), gmdate( 'Y-m-d' ) )['citations'];
		$this->assertFalse( $citations['enabled'] );
		$this->assertSame( 0, $citations['runs'] );
	}

	/** One read at a given moment, rather than at noon. */
	private function read_at( $timestamp ) {
		global $wpdb;
		$wpdb->insert(
			ActivityTable::name(),
			array(
				'hit_at'   => gmdate( 'Y-m-d H:i:s', $timestamp ),
				'endpoint' => 'llms',
				'agent'    => 'ChatGPT',
				'ua'       => 'ChatGPT/1.0',
				'verdict'  => 0,
			)
		);
	}

	/**
	 * ⛔⛔ TODAY IS THE SITE'S DAY (Settings → General), his ruling 2026-12-17.
	 *
	 * This used to pin the GMT day, because visits from AI were filed under it
	 * and one screen must not mix two clocks. They are filed under the site's
	 * day now, so everything moved together. The two reads sit either side of
	 * the site's midnight, inside one GMT day: a GMT count cannot split them.
	 */
	public function test_today_is_the_sites_day_on_a_site_hours_ahead_of_gmt() {
		update_option( 'timezone_string', 'Asia/Dhaka' ); // +06:00
		$midnight = new \DateTimeImmutable( 'today', new \DateTimeZone( 'Asia/Dhaka' ) );
		$this->read_at( $midnight->getTimestamp() - 1 );
		$this->read_at( $midnight->getTimestamp() );

		$today = ReportData::today( new Settings() );
		$this->assertSame( $midnight->format( 'Y-m-d' ), $today['range']['from'], 'the window is the site\'s day' );
		$this->assertSame( 1, $today['reads']['total'], 'and it holds only the read from that day' );
		$this->assertSame( 1, $today['reads']['prev'], 'the other one was yesterday' );

		delete_option( 'timezone_string' );
	}

	/**
	 * ⛔⛔ A WINDOW CANNOT RUN PAST TODAY — and the reason is not tidiness.
	 *
	 * The producers disagree about a day in the future: the activity store
	 * answers zero, and the referral store clamps the range it is handed and
	 * answers with TODAY's rows. On his site a browser six hours ahead asked
	 * for a GMT day that had not started, and one screen reported "no crawler
	 * fetched anything" beside "1 visit an AI assistant sent you" — the same
	 * card, two different days. 2026-08-25.
	 */
	public function test_a_window_cannot_run_past_today_so_every_block_reads_one_window() {
		$this->read( gmdate( 'Y-m-d' ) );
		$this->visit( gmdate( 'Y-m-d' ) );

		$tomorrow = gmdate( 'Y-m-d', time() + DAY_IN_SECONDS );
		$window   = $this->report( $tomorrow, $tomorrow );

		$this->assertSame( gmdate( 'Y-m-d' ), $window['range']['to'], 'the window it actually read is today' );
		$this->assertSame( 1, $window['reads']['total'] );
		$this->assertSame( 1, $window['visits']['total'], 'reads and visits must answer the same days' );
	}

	/** The answer carries the day the server calls today, whatever was asked. */
	public function test_the_answer_names_the_servers_today_even_for_an_old_window() {
		$old    = gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
		$window = $this->report( $old, $old );

		$this->assertSame( gmdate( 'Y-m-d' ), $window['range']['today'], 'the presets count back from this, not from the window' );
		$this->assertSame( $old, $window['range']['to'] );
	}

	/**
	 * The label names the site's day it reports on, on a site behind GMT too —
	 * where a day-off-by-one would show, since `date_i18n()` re-reads a passed
	 * timestamp as local wall-clock. Named the UTC day until his ruling of
	 * 2026-12-17.
	 */
	public function test_the_label_names_the_sites_day_on_a_site_behind_gmt() {
		update_option( 'timezone_string', 'America/Los_Angeles' ); // -08:00, -07:00 in summer.
		update_option( 'date_format', 'Y-m-d' );
		$midnight = new \DateTimeImmutable( 'today', new \DateTimeZone( 'America/Los_Angeles' ) );
		$this->read_at( $midnight->getTimestamp() - 1 );
		$this->read_at( $midnight->getTimestamp() );

		$window = ReportData::today( new Settings() );
		$this->assertSame( $midnight->format( 'Y-m-d' ), $window['range']['label'] );
		$this->assertSame( 1, $window['reads']['total'], 'the day it names is the day it counted' );

		delete_option( 'timezone_string' );
		update_option( 'date_format', 'F j, Y' );
	}

	/** Today's helper is the same collector, aimed at today. */
	public function test_today_is_the_same_read_as_a_one_day_window() {
		$this->read( gmdate( 'Y-m-d' ) );
		$this->assertSame(
			ReportData::today( new Settings() )['reads']['total'],
			$this->report( gmdate( 'Y-m-d' ), gmdate( 'Y-m-d' ) )['reads']['total']
		);
	}

	/**
	 * The actions block names what acted, not only how many: the newest few
	 * of exactly the rows its count counted — never one from outside the window.
	 */
	public function test_the_actions_block_names_the_newest_events_in_the_window() {
		$day  = gmdate( 'Y-m-d', time() - 2 * DAY_IN_SECONDS );
		$prev = gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS );
		$this->acted( $day . ' 09:00:00', 'agentimus/read-findings' );
		$this->acted( $day . ' 15:00:00', 'agentimus/read-readiness' );
		$this->acted( $prev . ' 23:00:00', 'agentimus/read-content' );

		$access = $this->report( $day, $day )['access'];

		$this->assertSame( 2, $access['events'] );
		$this->assertSame(
			array( 'agentimus/read-readiness', 'agentimus/read-findings' ),
			array_column( $access['latest'], 'subject' ),
			'Newest first, and the day before stays out.'
		);
	}

	/**
	 * ⭐ THE SLICE IS A SLICE. The dashboard's Today line polls `live()` every
	 * 15 seconds instead of the full report, and the whole point of the card is
	 * that it cannot disagree with the Report screen — so for one window the
	 * live blocks must be the SAME blocks, value for value. The day this
	 * diverges, the line has quietly become a second collector.
	 */
	public function test_the_live_slice_reports_exactly_what_the_full_report_does() {
		$this->read( gmdate( 'Y-m-d' ) );
		$this->read( gmdate( 'Y-m-d' ), 'PerplexityBot' );
		$this->visit( gmdate( 'Y-m-d' ) );
		$this->read( gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );

		$full = $this->report( gmdate( 'Y-m-d' ), gmdate( 'Y-m-d' ) );
		$live = ReportData::live( gmdate( 'Y-m-d' ), gmdate( 'Y-m-d' ) );

		foreach ( array( 'range', 'reads', 'visits', 'impostors', 'access' ) as $block ) {
			$this->assertSame( $full[ $block ], $live[ $block ], "the $block block must be one block, not two" );
		}
	}

	/**
	 * ⛔ And it carries nothing it cannot answer cheaply. The score re-runs the
	 * whole readiness report and search/citations read two more stores — work a
	 * 15-second poll must not do, for figures that cannot move between ticks.
	 */
	public function test_the_live_slice_leaves_out_the_blocks_it_does_not_show() {
		$live = ReportData::live( gmdate( 'Y-m-d' ), gmdate( 'Y-m-d' ) );

		foreach ( array( 'score', 'nudge', 'search', 'citations', 'robots' ) as $block ) {
			$this->assertArrayNotHasKey( $block, $live );
		}
	}

	/** The clamp is the shared window's, so the slice cannot read a future day either. */
	public function test_the_live_slice_clamps_a_future_window_the_same_way() {
		$this->read( gmdate( 'Y-m-d' ) );
		$this->visit( gmdate( 'Y-m-d' ) );

		$tomorrow = gmdate( 'Y-m-d', time() + DAY_IN_SECONDS );
		$live     = ReportData::live( $tomorrow, $tomorrow );

		$this->assertSame( gmdate( 'Y-m-d' ), $live['range']['to'] );
		$this->assertSame( 1, $live['reads']['total'] );
		$this->assertSame( 1, $live['visits']['total'] );
	}
}
