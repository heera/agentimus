<?php
/**
 * Pages that are not for search never reach the sitemap or llms.txt:
 * WooCommerce's cart, checkout and account pages (empty containers that only
 * mean something to one shopper), and pages Yoast SEO or Rank Math marks
 * noindex — listing a URL the page itself asks search engines to skip earns a
 * Search Console error and tells agents to read a page the owner hid.
 *
 * Each case runs in its own process: Woo, Yoast and Rank Math are detected by
 * a function, a constant and a class, and none of those can be taken back.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\SitemapExclusion;
use PHPUnit\Framework\TestCase;

final class SitemapNotForSearchTest extends TestCase {

	protected function setUp(): void {
		\_af_reset_options();
		$GLOBALS['_af_get_posts_calls'] = array();
	}

	protected function tearDown(): void {
		\_af_reset_options();
	}

	/** The get_posts() calls whose args carry this meta key. */
	private function calls_for( $key ) {
		return array_values(
			array_filter(
				(array) $GLOBALS['_af_get_posts_calls'],
				static function ( $args ) use ( $key ) {
					if ( isset( $args['meta_key'] ) && $key === $args['meta_key'] ) {
						return true;
					}
					foreach ( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() as $clause ) {
						if ( is_array( $clause ) && isset( $clause['key'] ) && $key === $clause['key'] ) {
							return true;
						}
					}
					return false;
				}
			)
		);
	}

	/** With nothing installed, only the owner's ticks are read — no extra query. */
	public function test_no_shop_and_no_suite_adds_nothing() {
		$GLOBALS['_af_get_posts'] = array();
		$this->assertSame( array(), SitemapExclusion::excluded_ids() );
		$this->assertSame( array(), SitemapExclusion::not_for_search_ids() );
		$this->assertSame( array(), $this->calls_for( '_yoast_wpseo_meta-robots-noindex' ) );
		$this->assertSame( array(), $this->calls_for( 'rank_math_robots' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_cart_checkout_and_account_are_left_out() {
		eval( 'function wc_get_page_id( $page ) { $ids = array( "cart" => 11, "checkout" => 12, "myaccount" => 13, "shop" => 14 ); return isset( $ids[ $page ] ) ? $ids[ $page ] : -1; }' ); // phpcs:ignore
		\_af_reset_options();
		$GLOBALS['_af_get_posts'] = array();

		$ids = SitemapExclusion::excluded_ids();
		sort( $ids );
		$this->assertSame( array( 11, 12, 13 ), $ids, 'Cart, checkout and account go; the shop page is a real page and stays.' );
		$this->assertTrue( SitemapExclusion::is_excluded( 12 ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_page_yoast_marks_noindex_is_left_out() {
		define( 'WPSEO_VERSION', '29.0' );
		\_af_reset_options();
		// Every get_posts() answers 21: the owner ticked nothing, so 21 can only
		// arrive through the Yoast query.
		$GLOBALS['_af_get_posts'] = array( 21 );

		$this->assertContains( 21, SitemapExclusion::not_for_search_ids() );
		$calls = $this->calls_for( '_yoast_wpseo_meta-robots-noindex' );
		$this->assertCount( 1, $calls );
		$this->assertSame( '1', $calls[0]['meta_value'], 'Yoast stores 1 for noindex, 2 for index.' );
		$this->assertSame( 'ids', $calls[0]['fields'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_page_rank_math_marks_noindex_is_left_out() {
		eval( 'class RankMath {}' ); // phpcs:ignore
		\_af_reset_options();
		$GLOBALS['_af_get_posts'] = array( 31 );

		$this->assertContains( 31, SitemapExclusion::not_for_search_ids() );
		$calls = $this->calls_for( 'rank_math_robots' );
		$this->assertCount( 1, $calls );
		$clause = $calls[0]['meta_query'][0];
		$this->assertSame( 'LIKE', $clause['compare'] );
		$this->assertSame( '"noindex"', $clause['value'], 'Rank Math stores a serialized list; the quoted word matches the entry, not "noindex-x".' );
		$this->assertSame( array(), $this->calls_for( '_yoast_wpseo_meta-robots-noindex' ), 'Yoast is not active: its meta is not read.' );
	}
}
