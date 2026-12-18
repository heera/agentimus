<?php
/**
 * Sales from AI read from WooCommerce orders: one page's real totals, and the
 * landing-page lookup spent only on orders AI sent.
 *
 * @package Agentimus\Tests
 */

namespace Automattic\WooCommerce\Internal\Orders {
	if ( ! class_exists( OrderAttributionController::class ) ) {
		// Order Attribution's presence is all AiSales asks of it.
		class OrderAttributionController {}
	}
}

namespace {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		/** The orders the test set, newest first, like the real query. */
		function wc_get_orders( $args ) {
			return isset( $GLOBALS['_af_wc_orders'] ) ? $GLOBALS['_af_wc_orders'] : array();
		}
	}
}

namespace Agentimus\Tests {

	use Agentimus\Commerce\AiSales;
	use Agentimus\Search\Pages;
	use PHPUnit\Framework\TestCase;

	/** url_to_postid()'s map in the bootstrap, counting every lookup. */
	final class CountingUrlMap implements \ArrayAccess {
		public $map;
		public $asked = array();
		public function __construct( array $map ) { $this->map = $map; }
		#[\ReturnTypeWillChange]
		public function offsetExists( $k ) { $this->asked[] = $k; return isset( $this->map[ $k ] ); }
		#[\ReturnTypeWillChange]
		public function offsetGet( $k ) { return $this->map[ $k ]; }
		#[\ReturnTypeWillChange]
		public function offsetSet( $k, $v ) { $this->map[ $k ] = $v; }
		#[\ReturnTypeWillChange]
		public function offsetUnset( $k ) { unset( $this->map[ $k ] ); }
	}

	final class AiSalesWooTest extends TestCase {

		protected function setUp(): void {
			Pages::reset();
			$GLOBALS['_af_options']['woocommerce_feature_order_attribution_enabled'] = 'yes';
		}

		protected function tearDown(): void {
			unset( $GLOBALS['_af_wc_orders'], $GLOBALS['_af_url_to_postid'], $GLOBALS['_af_options']['woocommerce_feature_order_attribution_enabled'] );
			Pages::reset();
		}

		private function order( $referrer, $entry, $total ) {
			return new class( $referrer, $entry, $total ) {
				private $m;
				private $total;
				public function __construct( $referrer, $entry, $total ) {
					$this->m     = array(
						'_wc_order_attribution_referrer'      => $referrer,
						'_wc_order_attribution_utm_source'    => '',
						'_wc_order_attribution_session_entry' => $entry,
					);
					$this->total = $total;
				}
				public function get_meta( $k ) { return isset( $this->m[ $k ] ) ? $this->m[ $k ] : ''; }
				public function get_total() { return $this->total; }
				public function get_total_refunded() { return 0; }
				public function get_currency() { return 'USD'; }
			};
		}

		public function test_a_page_ranked_below_the_top_ten_still_gets_its_totals() {
			$orders = array();
			$map    = array();
			for ( $i = 1; $i <= 12; $i++ ) {
				$url         = "https://shop.test/p{$i}/";
				$map[ $url ] = 100 + $i;
				// Page 12 earns the least, so it ranks twelfth.
				$orders[] = $this->order( 'https://chatgpt.com/', $url, 200 - $i * 10 );
			}
			$orders[] = $this->order( 'https://chatgpt.com/', 'https://shop.test/p12/', 5 );
			$GLOBALS['_af_wc_orders']    = $orders;
			$GLOBALS['_af_url_to_postid'] = $map;

			$summary = AiSales::summary( '2026-12-01', '2026-12-07' );
			$this->assertCount( 10, $summary['byPage'], 'the summary still lists the top ten' );
			$this->assertSame(
				array( 'available', 'stores', 'from', 'to', 'capped', 'totals', 'bySource', 'byPage', 'fromAi' ),
				array_keys( $summary ),
				'the summary keeps its shape'
			);

			$mine = AiSales::for_post( 112, '2026-12-01', '2026-12-07' );
			$this->assertTrue( $mine['available'] );
			$this->assertSame( array( array( 'currency' => 'USD', 'revenue' => 85.0, 'orders' => 2 ) ), $mine['totals'] );
		}

		public function test_the_landing_page_is_looked_up_only_for_orders_ai_sent_and_once_per_page() {
			$GLOBALS['_af_wc_orders'] = array(
				$this->order( 'https://www.google.com/', 'https://shop.test/from-google/', 50 ),
				$this->order( '', 'https://shop.test/typed/', 30 ),
				$this->order( 'https://chatgpt.com/', 'https://shop.test/hat/?utm_source=chatgpt.com', 40 ),
				$this->order( 'https://www.perplexity.ai/', 'https://shop.test/hat/?ref=x#top', 20 ),
			);
			$urls = new CountingUrlMap( array( 'https://shop.test/hat/' => 7 ) );
			$GLOBALS['_af_url_to_postid'] = $urls;

			$summary = AiSales::summary( '2026-12-01', '2026-12-07' );

			$this->assertSame( array( 'https://shop.test/hat/' ), $urls->asked, 'one lookup, for the page AI sent buyers to' );
			$this->assertSame( 2, $summary['fromAi'] );
			$this->assertSame( array( array( 'postId' => 7, 'currency' => 'USD', 'revenue' => 60.0, 'orders' => 2, 'title' => '' ) ), $summary['byPage'] );
		}

		public function test_a_plain_permalink_landing_page_keeps_the_query_that_names_the_post() {
			$GLOBALS['_af_wc_orders'] = array(
				$this->order( 'https://chatgpt.com/', 'https://shop.test/?p=9&utm_source=chatgpt.com', 40 ),
			);
			$GLOBALS['_af_url_to_postid'] = array( 'https://shop.test/?p=9' => 9 );

			$summary = AiSales::summary( '2026-12-01', '2026-12-07' );
			$this->assertSame( 9, $summary['byPage'][0]['postId'] );
		}
	}
}
