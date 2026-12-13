<?php
/**
 * PageCache — is a full-page cache answering for this site's pages?
 *
 * The AI Traffic screen warns that readers are being missed only on evidence
 * that a cache IS there, and only while counting is server-side. Pinned here:
 * which headers are evidence, which are not, and when the site is asked.
 *
 * @package Agentimus\Tests
 */

use Agentimus\Activity\PageCache;
use Agentimus\Activity\Referrals;
use PHPUnit\Framework\TestCase;

final class PageCacheTest extends TestCase {

	protected function setUp(): void {
		_af_reset_options();
	}

	private function answer( array $headers ): array {
		return array( 'response' => array( 'code' => 200 ), 'body' => '', 'headers' => $headers );
	}

	private function settings( array $values ): void {
		update_option( 'agentimus_settings', $values );
		$enabled = new \ReflectionProperty( Referrals::class, 'enabled' );
		\_af_accessible( $enabled );
		$enabled->setValue( null, null ); // Cached per request — a test is its own request.
	}

	// ── What counts as evidence ─────────────────────────────────────────────

	public function test_cloudflare_storing_a_page_is_a_cache_even_on_a_miss() {
		// The live case, heera.it 2026-12-13: cf-cache-status MISS, max-age 4h.
		$this->assertSame( 'Cloudflare', PageCache::name_from_headers( array( 'CF-Cache-Status' => 'MISS' ) ) );
		$this->assertSame( 'Cloudflare', PageCache::name_from_headers( array( 'cf-cache-status' => 'HIT' ) ) );
	}

	public function test_cloudflare_passing_a_page_through_is_not_a_cache() {
		// Cloudflare's default for HTML: every request reaches WordPress.
		$this->assertSame( '', PageCache::name_from_headers( array( 'cf-cache-status' => 'DYNAMIC' ) ) );
		$this->assertSame( '', PageCache::name_from_headers( array( 'cf-cache-status' => 'BYPASS' ) ) );
	}

	public function test_other_caches_are_named_from_their_own_headers() {
		$this->assertSame( 'LiteSpeed Cache', PageCache::name_from_headers( array( 'x-litespeed-cache' => 'hit,private' ) ) );
		$this->assertSame( 'Kinsta', PageCache::name_from_headers( array( 'x-kinsta-cache' => 'HIT' ) ) );
		$this->assertSame( 'CloudFront', PageCache::name_from_headers( array( 'x-cache' => 'Hit from cloudfront' ) ) );
		$this->assertNotSame( '', PageCache::name_from_headers( array( 'x-fastcgi-cache' => 'EXPIRED' ) ) );
		$this->assertNotSame( '', PageCache::name_from_headers( array( 'age' => '120' ) ) );
	}

	public function test_weak_signals_are_not_evidence() {
		// "Miss from cloudfront" is also what an uncacheable page answers.
		$this->assertSame( '', PageCache::name_from_headers( array( 'x-cache' => 'Miss from cloudfront' ) ) );
		$this->assertSame( '', PageCache::name_from_headers( array( 'age' => '0' ) ) );
		$this->assertSame( '', PageCache::name_from_headers( array( 'cache-control' => 'max-age=600', 'server' => 'cloudflare' ) ) );
		$this->assertSame( '', PageCache::name_from_headers( array() ) );
	}

	// ── Looking ─────────────────────────────────────────────────────────────

	public function test_a_look_asks_the_home_page_as_is_and_remembers_the_answer() {
		$GLOBALS['_af_home']         = 'https://example.com';
		$GLOBALS['_af_http_queue'][] = $this->answer( array( 'cf-cache-status' => 'HIT' ) );

		$state = PageCache::look();

		$this->assertSame( 'https://example.com/', $GLOBALS['_af_http_last']['url'], 'No cache-busting query string.' );
		$this->assertTrue( $state['detected'] );
		$this->assertSame( 'Cloudflare', $state['by'] );
		$this->assertSame( $state, PageCache::state() );
	}

	public function test_a_failed_look_claims_nothing() {
		$GLOBALS['_af_http_queue'][] = new \WP_Error( 'http_request_failed', 'timed out' );

		$state = PageCache::look();

		$this->assertFalse( $state['detected'] );
		$this->assertGreaterThan( 0, $state['at'], 'Stamped, so the site is not asked again on every screen load.' );
	}

	public function test_a_caching_plugin_counts_when_no_header_says_so() {
		$GLOBALS['_af_http_queue'][] = $this->answer( array() );
		add_filter( 'agentimus_page_cache_plugin', '__return_true' );

		$state = PageCache::look();

		$this->assertTrue( $state['detected'] );
		$this->assertNotSame( '', $state['by'] );
	}

	public function test_the_site_is_asked_at_most_once_a_day() {
		$this->settings( array( 'enable_activity' => true, 'enable_referral_beacon' => false ) );
		$GLOBALS['_af_http_queue'] = array(
			$this->answer( array( 'cf-cache-status' => 'HIT' ) ),
			$this->answer( array() ),
		);

		PageCache::refresh_if_stale();
		PageCache::refresh_if_stale();

		$this->assertCount( 1, $GLOBALS['_af_http_queue'], 'The second call found a fresh answer and did not ask.' );
		$this->assertTrue( PageCache::state()['detected'] );
	}

	public function test_with_cdn_mode_on_nothing_is_hidden_so_nothing_is_asked_or_reported() {
		$this->settings( array( 'enable_activity' => true, 'enable_referral_beacon' => true ) );
		update_option( PageCache::OPTION, array( 'detected' => true, 'by' => 'Cloudflare', 'at' => 1 ) );
		$GLOBALS['_af_http_queue'][] = $this->answer( array( 'cf-cache-status' => 'HIT' ) );

		PageCache::refresh_if_stale();

		$this->assertCount( 1, $GLOBALS['_af_http_queue'], 'The site was not asked.' );
		$this->assertFalse( PageCache::for_report()['detected'], 'Counting in the browser survives the cache — there is no gap to warn about.' );
	}

	public function test_server_side_counting_behind_a_cache_is_reported() {
		$this->settings( array( 'enable_activity' => true, 'enable_referral_beacon' => false ) );
		update_option( PageCache::OPTION, array( 'detected' => true, 'by' => 'Cloudflare', 'at' => 1765600000 ) );

		$this->assertSame(
			array( 'detected' => true, 'by' => 'Cloudflare', 'at' => 1765600000 ),
			PageCache::for_report()
		);
	}
}
