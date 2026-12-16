<?php
/**
 * Every day this plugin counts starts at the site's own midnight
 * (Settings → General → Timezone), on every screen — his ruling, 12-17.
 *
 * ⭐ Each case puts one request a second before the site's midnight and one at
 * it. On a +06:00 site both fall inside ONE UTC day, so a screen still counting
 * UTC days cannot tell them apart, whatever the hour the suite runs at.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Activity\Referrals;
use Agentimus\Activity\Repository;
use Agentimus\Activity\Table as HitTable;
use Agentimus\Digest\Data as DigestData;
use Agentimus\PostTraffic;
use Agentimus\Report\Data as ReportData;
use Agentimus\Settings;
use Agentimus\SiteDay;

final class SiteTimezoneDbTest extends DbTestCase {

	/** @var int The post both requests read. */
	private $post_id = 0;

	public function set_up(): void {
		parent::set_up();
		delete_option( HitTable::VERSION_OPTION );
		HitTable::install();
		delete_option( Referrals::VERSION_OPTION );
		Referrals::install();
		$this->reset();
		update_option( Settings::OPTION, array( 'enable_activity' => true, 'log_page_views' => true ) );
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 6 ); // A plain offset, as heera.it has it.
		$this->post_id = (int) self::factory()->post->create( array( 'post_status' => 'publish' ) );
	}

	public function tear_down(): void {
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 0 );
		$this->reset();
		parent::tear_down();
	}

	private function reset() {
		global $wpdb;
		foreach ( array( HitTable::name(), Referrals::name() ) as $table ) {
			$wpdb->query( "DELETE FROM $table" ); // phpcs:ignore WordPress.DB
		}
		delete_option( PostTraffic::BACKFILL_OPTION );
	}

	/** The site's day, worked out here and not by the code under test. */
	private function day( $ago = 0 ) {
		return gmdate( 'Y-m-d', time() + 6 * HOUR_IN_SECONDS - $ago * DAY_IN_SECONDS );
	}

	/** The moment that day starts, as a Unix time. */
	private function midnight( $ago = 0 ) {
		return strtotime( $this->day( $ago ) . ' 00:00:00 +0600' );
	}

	private function read( $at, $ua = 'GPTBot/1.0', $agent = 'GPTBot' ) {
		global $wpdb;
		$wpdb->insert(
			HitTable::name(),
			array(
				'hit_at'   => gmdate( 'Y-m-d H:i:s', $at ),
				'endpoint' => 'page',
				'agent'    => $agent,
				'ua'       => $ua,
				'path'     => '/a-post/',
				'post_id'  => $this->post_id,
				'verdict'  => 0,
			)
		);
	}

	/** One read in the last second of yesterday, two from the first second of today. */
	private function around_midnight() {
		$this->read( $this->midnight() - 1 );
		$this->read( $this->midnight() );
		$this->read( $this->midnight() );
	}

	public function test_the_dashboard_counts_the_sites_day() {
		$this->around_midnight();
		$stats = Repository::stats( new Settings() );

		$this->assertSame( $this->day(), $stats['today'] );
		$this->assertSame( 2, $stats['totals']['today'] );
		$this->assertSame( 3, $stats['totals']['month'] );
		$daily = array_column( $stats['daily'], 'hits', 'date' );
		$this->assertSame( 2, $daily[ $this->day() ] );
		$this->assertSame( 1, $daily[ $this->day( 1 ) ] );
	}

	/** The number on a bar and the list it opens are the same requests. */
	public function test_an_opened_day_lists_what_its_bar_counted() {
		$this->around_midnight();

		$this->assertSame( 2, Repository::day_requests( $this->day() )['total'] );
		$this->assertSame( 1, Repository::day_requests( $this->day( 1 ) )['total'] );
	}

	public function test_the_request_log_filters_by_the_sites_day() {
		$this->around_midnight();
		$today     = array( 'from' => $this->day(), 'to' => $this->day() );
		$yesterday = array( 'from' => $this->day( 1 ), 'to' => $this->day( 1 ) );

		$this->assertSame( 2, Repository::log( $today )['total'] );
		$this->assertSame( 1, Repository::log( $yesterday )['total'] );
		$this->assertSame( 2, PostTraffic::pages( $today )['pages'][0]['bots'] );
		$this->assertSame( 1, PostTraffic::pages( $yesterday )['pages'][0]['bots'] );
	}

	public function test_a_pages_own_chart_uses_the_sites_days() {
		$this->around_midnight();
		$daily = array_column( PostTraffic::for_post( $this->post_id )['daily'], 'bots', 'date' );

		$this->assertSame( 2, $daily[ $this->day() ] );
		$this->assertSame( 1, $daily[ $this->day( 1 ) ] );
	}

	public function test_the_report_and_the_weekly_email_use_the_sites_days() {
		$this->around_midnight();
		$report = ReportData::today( new Settings() );

		$this->assertSame( $this->day(), $report['range']['from'] );
		$this->assertSame( $this->day(), $report['range']['today'] );
		$this->assertSame( 2, $report['reads']['total'] );
		$this->assertSame( 1, $report['reads']['prev'] );

		$digest = DigestData::collect( new Settings(), null );
		$this->assertSame( 1, $digest['agents']['total'], 'the email ends with yesterday, on the same clock' );
	}

	public function test_a_visit_from_ai_is_filed_under_the_sites_day() {
		global $wpdb;
		$increment = new \ReflectionMethod( Referrals::class, 'increment' );
		\_af_accessible( $increment );
		$increment->invoke( null, 'ChatGPT', '/a-post/', $this->post_id );

		$this->assertSame( $this->day(), $wpdb->get_var( 'SELECT day FROM ' . Referrals::name() ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( 1, ReportData::today( new Settings() )['visits']['total'] );
		$this->assertSame( 1, Referrals::summary( 30 )['totals']['today'] );
	}

	/** A clock change makes a 25-hour day, and each side keeps its own offset. */
	public function test_days_follow_daylight_saving() {
		global $wpdb;
		update_option( 'timezone_string', 'America/New_York' );

		// 1 November 2026: 00:00 is still -04:00, 2 November is -05:00.
		$this->assertSame( '2026-11-01 04:00:00', SiteDay::start( '2026-11-01' ) );
		$this->assertSame( '2026-11-02 05:00:00', SiteDay::end( '2026-11-01' ) );
		$this->assertSame( '2026-11-01', SiteDay::of( '2026-11-02 04:59:59' ) );

		foreach ( array( '2026-11-01 03:59:59', '2026-11-01 04:00:00', '2026-11-02 04:59:59', '2026-11-02 05:00:00' ) as $at ) {
			$this->read( strtotime( $at . ' UTC' ) );
		}
		$sql  = SiteDay::sql( 'hit_at', SiteDay::start( '2026-10-25' ) );
		$days = $wpdb->get_results( "SELECT $sql AS d, COUNT(*) AS n FROM " . HitTable::name() . " GROUP BY $sql ORDER BY d", ARRAY_A ); // phpcs:ignore WordPress.DB

		$this->assertSame( array( '2026-10-31' => '1', '2026-11-01' => '2', '2026-11-02' => '1' ), array_column( $days, 'n', 'd' ) );
	}

	/** The dashboard leaves out the site's own calls, as the Request Log and the Report do. */
	public function test_the_dashboard_leaves_out_the_sites_own_calls() {
		$at = $this->midnight();
		$this->read( $at );
		$this->read( $at, 'WordPress/7.2; ' . home_url(), 'WordPress' );
		$this->read( $at, 'WordPress/7.2; ' . home_url(), 'WordPress' );
		$stats = Repository::stats( new Settings() );

		foreach ( array( 'today', 'week', 'month', 'pages', 'agents' ) as $key ) {
			$this->assertSame( 1, $stats['totals'][ $key ], $key );
		}
		$this->assertSame( array( 'GPTBot' ), array_column( $stats['byAgent'], 'label' ) );
		$this->assertSame( 1, $stats['byEndpoint'][0]['hits'] );
		$this->assertSame( array( 'GPTBot' ), array_column( $stats['recent'], 'agent' ) );
		$last = end( $stats['daily'] );
		$this->assertSame( 1, $last['hits'] );
		$this->assertSame( 1, $last['clientCount'] );
		$this->assertSame( 1, $last['endpoints'][0]['hits'] );
		$this->assertSame( 1, Repository::day_requests( $this->day() )['total'] );
	}

	/** Midnight on the site, as a plain-offset zone whose date is never UTC's right now. */
	private function far_from_utc() {
		update_option( 'gmt_offset', (int) gmdate( 'G' ) >= 12 ? 12 : -12 );
		update_option( 'date_format', 'Y-m-d' );
		return gmdate( 'Y-m-d', time() + (int) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
	}

	public function test_findings_date_a_problem_by_the_sites_day() {
		$today = $this->far_from_utc();
		$this->assertNotSame( gmdate( 'Y-m-d' ), $today, 'FIXTURE: the two clocks must be on different dates.' );
		update_option( \Agentimus\KeyPages::OPTION, array( 'at' => time(), 'pages' => array(
			'p1' => array( 'post' => 1, 'url' => home_url( '/a/' ), 'title' => 'A', 'page' => 500, 'breaks' => array( \Agentimus\KeyPages::PAGE => time() ) ),
		) ) );
		$findings = new \Agentimus\Findings( new Settings() );

		$broken = new \ReflectionMethod( $findings, 'key_pages' );
		\_af_accessible( $broken );
		$rows = $broken->invoke( $findings );
		$this->assertContains( 'Since ' . $today, $rows[0]['evidence'] );

		// The other dated row: a page waiting on an engine.
		$source = file_get_contents( AGENTIMUS_DIR . 'inc/Findings.php' );
		$this->assertStringNotContainsString( 'date_i18n(', $source, 'date_i18n() prints a real moment as its GMT date' );
	}

	public function test_the_stale_analytics_note_dates_its_fetch_by_the_sites_day() {
		update_option( 'date_format', 'Y-m-d' );
		$text = new \ReflectionMethod( \Agentimus\Audience::class, 'stale_text' );
		\_af_accessible( $text );
		$out = $text->invoke( null, array(
			'fetched' => strtotime( '2026-08-07 19:00:00 UTC' ), // 01:00 on the 8th at +06:00.
			'start'   => '2026-07-10',
			'end'     => '2026-08-06',
			'window'  => 30,
		) );

		$this->assertStringContainsString( 'last updated 2026-08-08', $out );
		$this->assertStringContainsString( '2026-07-10 to 2026-08-06', $out, 'named days never move' );
	}

	public function test_a_cloudflare_block_starts_on_the_sites_day() {
		global $wpdb;
		\Agentimus\Cloudflare\Table::install();
		$wpdb->query( 'DELETE FROM ' . \Agentimus\Cloudflare\Table::name() ); // phpcs:ignore WordPress.DB
		$store = new \Agentimus\Cloudflare\Settings();
		$store->connect( 'cf-token', 'zone1', 'example.org' );

		foreach ( array( 6, -5 ) as $offset ) {
			update_option( 'gmt_offset', $offset );
			update_option( 'date_format', 'Y-m-d' );
			$day      = gmdate( 'Y-m-d', time() + $offset * HOUR_IN_SECONDS - 2 * DAY_IN_SECONDS );
			$midnight = strtotime( $day . ' 00:00:00 UTC' ) - $offset * HOUR_IN_SECONDS;
			$row      = static function ( $at, $blocked ) {
				return array( 'hour_at' => gmdate( 'Y-m-d H:00:00', $at ), 'ua' => 'oai-searchbot', 'requests' => 100, 'cached' => 0, 'origin' => 100 - $blocked, 'blocked' => $blocked, 'probes' => 0, 'served' => 100 - $blocked, 'bytes' => 0 );
			};
			$wpdb->query( 'DELETE FROM ' . \Agentimus\Cloudflare\Table::name() ); // phpcs:ignore WordPress.DB
			// Let through until the site's midnight, refused from then on.
			\Agentimus\Cloudflare\Table::upsert( array( $row( $midnight - HOUR_IN_SECONDS, 0 ), $row( $midnight, 100 ), $row( $midnight + DAY_IN_SECONDS, 100 ), $row( time() - HOUR_IN_SECONDS, 100 ) ) );

			$view = \Agentimus\Cloudflare\Summary::build( $store, new Settings(), 7 );
			$text = array_column( $view['conflicts'], 'sinceText', 'id' );
			$this->assertSame( 'Started ' . $day, $text['edge-blocks-openai'] ?? '(no such conflict)', "offset $offset" );
		}

		$store->disconnect();
		$wpdb->query( 'DELETE FROM ' . \Agentimus\Cloudflare\Table::name() ); // phpcs:ignore WordPress.DB
	}
}
