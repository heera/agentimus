<?php
/**
 * The nightly key-page check finishes, and Page Insight reads its list cheaply.
 *
 * ⭐ Saved page by page, inside a time budget. The check asks the site for up
 * to 31 pages, several requests each, and saved only at the end: a PHP time
 * limit killed it and nothing was kept. Pages it had no time for are looked
 * at by a follow-up run a few minutes later.
 *
 * ⭐ The list is worked out once, not on every Page Insight open: it scans the
 * request log.
 *
 * @package Agentimus\Tests
 */

namespace {
	if ( ! function_exists( 'esc_sql' ) ) {
		function esc_sql( $s ) { return addslashes( (string) $s ); }
	}
}

namespace Agentimus\Tests {

	use Agentimus\KeyPages;
	use PHPUnit\Framework\TestCase;

	final class KeyPagesRunTest extends TestCase {

		protected function setUp(): void {
			unset( $GLOBALS['_af_options'][ KeyPages::OPTION ], $GLOBALS['_af_options'][ KeyPages::PINS ] );
			$GLOBALS['_af_cron_events'] = array();
		}

		protected function tearDown(): void {
			unset(
				$GLOBALS['_af_options'][ KeyPages::OPTION ],
				$GLOBALS['_af_options'][ KeyPages::PINS ],
				$GLOBALS['_af_options']['agentimus_post_traffic_backfill'],
				$GLOBALS['_af_cron_events'],
				$GLOBALS['_af_transients_on'],
				$GLOBALS['wpdb']
			);
			$GLOBALS['_af_transients'] = array();
			remove_all_filters( 'agentimus_key_pages_budget' );
		}

		private function targets( $n ) {
			$out = array();
			for ( $i = 1; $i <= $n; $i++ ) {
				$out[ "p$i" ] = array( 'post' => $i, 'url' => "https://example.com/p$i/", 'md' => '', 'title' => "P$i", 'why' => 'busy' );
			}
			return $out;
		}

		private function healthy() {
			return array( 'page' => 200, 'offsite' => false, 'md' => 0, 'schema' => true, 'noindex' => false, 'blocked' => array() );
		}

		public function test_out_of_time_it_keeps_what_it_saw_and_finishes_in_a_follow_up() {
			add_filter( 'agentimus_key_pages_budget', static function () { return 0; } );
			$asked   = array();
			$observe = function ( array $t ) use ( &$asked ) {
				$asked[] = $t['url'];
				return $this->healthy();
			};
			$targets = $this->targets( 3 );

			KeyPages::check( $targets, $observe );
			$this->assertSame( array( 'https://example.com/p1/' ), $asked, 'one page fits a spent budget — never none' );
			$this->assertSame( array( 'p1' ), array_keys( KeyPages::state()['pages'] ), 'saved before the run stopped' );
			$this->assertCount( 1, $GLOBALS['_af_cron_events'], 'a follow-up run is booked' );
			$this->assertSame( KeyPages::CRON, $GLOBALS['_af_cron_events'][0]['hook'] );
			$this->assertTrue( $GLOBALS['_af_cron_events'][0]['single'] );

			KeyPages::check( $targets, $observe );
			KeyPages::check( $targets, $observe );
			$this->assertSame(
				array( 'https://example.com/p1/', 'https://example.com/p2/', 'https://example.com/p3/' ),
				$asked,
				'each page looked at once: the follow-ups pick up where the last run stopped'
			);
			$this->assertSame( array( 'p1', 'p2', 'p3' ), array_keys( KeyPages::state()['pages'] ) );
			$this->assertCount( 2, $GLOBALS['_af_cron_events'], 'nothing more is booked once every page is done' );

			// The next night starts over.
			KeyPages::check( $targets, $observe );
			$this->assertSame( 'https://example.com/p1/', end( $asked ) );
		}

		public function test_with_time_to_spare_every_page_is_looked_at_in_one_run() {
			$asked   = 0;
			$observe = function () use ( &$asked ) {
				++$asked;
				return $this->healthy();
			};
			KeyPages::check( $this->targets( 4 ), $observe );
			$this->assertSame( 4, $asked );
			$this->assertSame( array(), $GLOBALS['_af_cron_events'] );
		}

		public function test_a_page_no_longer_watched_is_dropped_when_the_round_completes() {
			$GLOBALS['_af_options'][ KeyPages::OPTION ] = array(
				'at'    => 1,
				'pages' => array( 'p9' => array( 'post' => 9, 'breaks' => array( KeyPages::PAGE => 1 ) ) ),
			);
			KeyPages::check( $this->targets( 2 ), function () { return $this->healthy(); } );
			$this->assertSame( array( 'p1', 'p2' ), array_keys( KeyPages::state()['pages'] ) );
		}

		/** A request log with no traffic, counting the scans asked of it. */
		private function empty_log() {
			$GLOBALS['wpdb'] = new class() {
				public $prefix     = 'wp_';
				public $last_error = '';
				public $scans      = 0;
				public function prepare( $sql, ...$args ) { return $sql; }
				public function get_results( $sql, $output = null ) {
					++$this->scans;
					return array();
				}
				public function get_var( $sql ) { return 0; }
				public function get_col( $sql ) { return array(); }
				public function query( $sql ) { return 0; }
			};
			// Matching older rows to posts is done; only the page scan is left.
			$GLOBALS['_af_options']['agentimus_post_traffic_backfill'] = array( 'blog' => 'done', 'hits' => 'done', 'referrals' => 'done' );
		}

		public function test_page_insight_works_the_list_out_once() {
			$GLOBALS['_af_transients_on'] = true;
			$this->empty_log();

			$first = KeyPages::for_post( 5 );
			$scans = $GLOBALS['wpdb']->scans;
			$this->assertGreaterThan( 0, $scans, 'the first open works the list out' );

			$this->assertSame( $first, KeyPages::for_post( 5 ) );
			$this->assertSame( $scans, $GLOBALS['wpdb']->scans, 'the second open reads the list it kept' );
		}
	}
}
