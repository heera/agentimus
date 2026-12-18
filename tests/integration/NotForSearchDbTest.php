<?php
/**
 * Pages that are not for search ({@see SitemapExclusion::not_for_search_ids()})
 * leave the sitemap AND llms.txt — one list, read by both. Woo/Yoast/Rank Math
 * detection is pinned in the unit suite (each needs a constant, function or
 * class that cannot be taken back); here the shared seam is driven through its
 * filter on real posts, and an inactive suite's leftover meta is shown to do
 * nothing.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Content;
use Agentimus\Sitemap;

final class NotForSearchDbTest extends DbTestCase {

	/** @var int */
	private $kept = 0;

	/** @var int */
	private $hidden = 0;

	public function set_up(): void {
		parent::set_up();
		$this->kept   = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'about-us' ) );
		$this->hidden = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'cart' ) );
		\Agentimus\Cache::flush();
	}

	public function tear_down(): void {
		remove_all_filters( 'agentimus_not_for_search_ids' );
		parent::tear_down();
	}

	private function hide() {
		$hidden = $this->hidden;
		add_filter(
			'agentimus_not_for_search_ids',
			static function ( $ids ) use ( $hidden ) {
				$ids[] = $hidden;
				return $ids;
			}
		);
		\Agentimus\Cache::flush();
	}

	private function page_ids() {
		return array_map( 'intval', wp_list_pluck( Content::query( 'page', 50 ), 'ID' ) );
	}

	private function loc( $id ) {
		return '<loc>' . esc_url( get_permalink( $id ) ) . '</loc>';
	}

	public function test_llms_txt_listing_skips_a_page_not_for_search() {
		$this->assertContains( $this->hidden, $this->page_ids(), 'Listed before — otherwise the test proves nothing.' );
		$this->hide();
		$this->assertNotContains( $this->hidden, $this->page_ids() );
		$this->assertContains( $this->kept, $this->page_ids() );
	}

	public function test_posts_listing_skips_a_post_not_for_search() {
		$post = self::factory()->post->create( array( 'post_type' => 'post', 'post_status' => 'publish' ) );
		add_filter(
			'agentimus_not_for_search_ids',
			static function ( $ids ) use ( $post ) {
				$ids[] = $post;
				return $ids;
			}
		);
		$this->assertNotContains( $post, array_map( 'intval', wp_list_pluck( Content::query( 'post', 50 ), 'ID' ) ) );
	}

	public function test_sitemap_skips_a_page_not_for_search() {
		$this->assertStringContainsString( $this->loc( $this->hidden ), Sitemap::body( '/agentimus-sitemap-page-1.xml' ) );
		$this->hide();
		$xml = Sitemap::body( '/agentimus-sitemap-page-1.xml' );
		$this->assertStringNotContainsString( $this->loc( $this->hidden ), $xml );
		$this->assertStringContainsString( $this->loc( $this->kept ), $xml );
	}

	/** Yoast's meta outlives Yoast; with Yoast off the page prints no noindex. */
	public function test_an_inactive_suites_noindex_meta_does_nothing() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			$this->markTestSkipped( 'Yoast is active in this run.' );
		}
		update_post_meta( $this->hidden, '_yoast_wpseo_meta-robots-noindex', '1' );
		\Agentimus\Cache::flush();
		$this->assertContains( $this->hidden, $this->page_ids() );
	}
}
