<?php
/**
 * Pages left out of the sitemap — the editor tick, the theme filter, and core's
 * sitemap honouring the same list.
 *
 * ⚠️ THE CASE THIS PINS: heera.it's /terms is a published page that the theme
 * redirects to a drawer on the home page. The sitemap listed it, so Search
 * Console reported "Page with redirect", and there was no way to leave it out.
 *
 * ⛔ Real WordPress and real posts: the sitemap is built from WP_Query, and a
 * fixture with one post per state is the only way the absence of a URL proves
 * anything ([[green-on-empty-fixture-proves-nothing]]).
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\SitemapExclusion;
use Agentimus\Sitemap;

final class SitemapExclusionDbTest extends DbTestCase {

	/** @var int A page that stays in the sitemap. */
	private $kept = 0;

	/** @var int A page the owner leaves out (like heera.it's /terms). */
	private $left_out = 0;

	public function set_up(): void {
		parent::set_up();

		$this->kept     = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_name'   => 'kept-page',
			)
		);
		$this->left_out = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_name'   => 'terms',
			)
		);
		\Agentimus\Cache::flush();
	}

	public function tear_down(): void {
		remove_all_filters( SitemapExclusion::FILTER );
		parent::tear_down();
	}

	/** A page's address exactly as the sitemap writes it. */
	private function url( $id ) {
		return '<loc>' . esc_url( get_permalink( $id ) ) . '</loc>';
	}

	/** The page sub-sitemap as a crawler would read it. */
	private function page_sitemap() {
		return Sitemap::body( '/agentimus-sitemap-page-1.xml' );
	}

	/** Ticked in the editor: gone from our sitemap; the other page stays. */
	public function test_a_ticked_page_is_left_out_of_the_sitemap() {
		$this->assertStringContainsString( $this->url( $this->left_out ), $this->page_sitemap(), 'Before the tick the page is listed — otherwise the test proves nothing.' );

		update_post_meta( $this->left_out, SitemapExclusion::META, '1' );

		$xml = $this->page_sitemap();
		$this->assertStringNotContainsString( $this->url( $this->left_out ), $xml );
		$this->assertStringContainsString( $this->url( $this->kept ), $xml );
	}

	/** A theme hands over an ID through the filter: left out without a tick. */
	public function test_a_theme_can_leave_a_page_out_through_the_filter() {
		$left_out = $this->left_out;
		add_filter(
			SitemapExclusion::FILTER,
			static function ( $ids ) use ( $left_out ) {
				$ids[] = $left_out;
				return $ids;
			}
		);
		\Agentimus\Cache::flush();

		$xml = $this->page_sitemap();
		$this->assertStringNotContainsString( $this->url( $this->left_out ), $xml );
		$this->assertStringContainsString( $this->url( $this->kept ), $xml );
		$this->assertTrue( SitemapExclusion::is_excluded( $this->left_out ) );
	}

	/** A meta write outside the classic save (REST, an agent) still reaches a
	 * sitemap that was already built and cached. */
	public function test_a_tick_clears_the_cached_sitemap() {
		$this->assertStringContainsString( $this->url( $this->left_out ), $this->page_sitemap() ); // Builds and caches it.

		update_post_meta( $this->left_out, SitemapExclusion::META, '1' );

		$this->assertStringNotContainsString( $this->url( $this->left_out ), $this->page_sitemap() );
	}

	/** Leaving pages out never declares a sub-sitemap page that comes back empty. */
	public function test_pagination_counts_only_listed_pages() {
		$pages = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'fields'      => 'ids',
				'numberposts' => -1,
			)
		);
		$this->assertContains( $this->left_out, $pages );
		foreach ( $pages as $id ) {
			update_post_meta( $id, SitemapExclusion::META, '1' );
		}

		$this->assertStringNotContainsString( 'agentimus-sitemap-page-1.xml', Sitemap::body( Sitemap::PATH ) );
		$this->assertSame( '', $this->page_sitemap() );
	}

	/** When WordPress core serves the sitemap, its query skips the same posts. */
	public function test_core_sitemap_query_skips_the_same_posts() {
		update_post_meta( $this->left_out, SitemapExclusion::META, '1' );

		$args = apply_filters( 'wp_sitemaps_posts_query_args', array( 'post__not_in' => array( 99999 ) ), 'page' );

		$this->assertContains( $this->left_out, $args['post__not_in'] );
		$this->assertContains( 99999, $args['post__not_in'], 'Core\'s own exclusions are kept.' );
		$this->assertNotContains( $this->kept, $args['post__not_in'] );
	}

	/** Unticking puts the page back. */
	public function test_unticking_puts_the_page_back() {
		update_post_meta( $this->left_out, SitemapExclusion::META, '1' );
		$this->assertStringNotContainsString( $this->url( $this->left_out ), $this->page_sitemap() );

		delete_post_meta( $this->left_out, SitemapExclusion::META );

		$this->assertStringContainsString( $this->url( $this->left_out ), $this->page_sitemap() );
	}
}
