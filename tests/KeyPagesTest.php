<?php
/**
 * KeyPages — the nightly key-page check's rules (his rulings, 2026-12-14).
 *
 * Failures (an error page, a broken Markdown copy) count from the first look
 * and clear when the page works. Changes (lost JSON-LD, a noindex or robots
 * block that appeared) can be on purpose: first look remembers silently, and a
 * change still standing after 14 days becomes the new normal. An answer nobody
 * got is never "broken" and never "fixed".
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\KeyPages;
use PHPUnit\Framework\TestCase;

final class KeyPagesTest extends TestCase {

	const T = 1800000000;

	private function seen( array $over = array() ) {
		return array_merge(
			array( 'page' => 200, 'offsite' => false, 'md' => 200, 'schema' => true, 'noindex' => false, 'blocked' => array() ),
			$over
		);
	}

	/* -- Failures ------------------------------------------------------------ */

	public function test_a_healthy_page_has_no_breaks() {
		$r = KeyPages::evaluate( null, $this->seen(), self::T );
		$this->assertSame( array(), $r['breaks'] );
	}

	public function test_an_error_page_breaks_from_the_first_look() {
		$r = KeyPages::evaluate( null, $this->seen( array( 'page' => 500, 'schema' => null, 'noindex' => null ) ), self::T );
		$this->assertSame( array( KeyPages::PAGE => self::T ), $r['breaks'] );
	}

	public function test_a_redirect_off_the_site_is_a_break() {
		$r = KeyPages::evaluate( null, $this->seen( array( 'offsite' => true ) ), self::T );
		$this->assertArrayHasKey( KeyPages::PAGE, $r['breaks'] );
	}

	public function test_a_break_keeps_the_day_it_started() {
		$first  = KeyPages::evaluate( null, $this->seen( array( 'page' => 404 ) ), self::T );
		$second = KeyPages::evaluate( $first, $this->seen( array( 'page' => 404 ) ), self::T + DAY_IN_SECONDS );
		$this->assertSame( self::T, $second['breaks'][ KeyPages::PAGE ] );
	}

	public function test_a_fixed_page_clears_at_once() {
		$first  = KeyPages::evaluate( null, $this->seen( array( 'page' => 404 ) ), self::T );
		$second = KeyPages::evaluate( $first, $this->seen(), self::T + DAY_IN_SECONDS );
		$this->assertSame( array(), $second['breaks'] );
	}

	public function test_no_answer_is_neither_broken_nor_fixed() {
		$healthy = KeyPages::evaluate( null, $this->seen(), self::T );
		$silent  = KeyPages::evaluate( $healthy, $this->seen( array( 'page' => 0, 'md' => 0, 'schema' => null, 'noindex' => null ) ), self::T + DAY_IN_SECONDS );
		$this->assertSame( array(), $silent['breaks'], 'no answer must not open a break' );

		$broken = KeyPages::evaluate( null, $this->seen( array( 'page' => 503 ) ), self::T );
		$silent = KeyPages::evaluate( $broken, $this->seen( array( 'page' => 0, 'md' => 0, 'schema' => null, 'noindex' => null ) ), self::T + DAY_IN_SECONDS );
		$this->assertSame( array( KeyPages::PAGE => self::T ), $silent['breaks'], 'no answer must not close a break either' );
	}

	public function test_a_failing_markdown_copy_breaks() {
		$r = KeyPages::evaluate( null, $this->seen( array( 'md' => 404 ) ), self::T );
		$this->assertSame( array( KeyPages::MARKDOWN => self::T ), $r['breaks'] );
	}

	public function test_a_page_with_no_markdown_copy_is_not_judged_on_one() {
		// observe() reports md = 0 when no copy should exist.
		$r = KeyPages::evaluate( null, $this->seen( array( 'md' => 0 ) ), self::T );
		$this->assertSame( array(), $r['breaks'] );
	}

	/* -- JSON-LD ------------------------------------------------------------- */

	public function test_a_page_that_never_had_json_ld_did_not_lose_it() {
		$first  = KeyPages::evaluate( null, $this->seen( array( 'schema' => false ) ), self::T );
		$second = KeyPages::evaluate( $first, $this->seen( array( 'schema' => false ) ), self::T + DAY_IN_SECONDS );
		$this->assertSame( array(), $second['breaks'] );
	}

	public function test_json_ld_that_disappears_is_a_break_until_it_returns() {
		$had  = KeyPages::evaluate( null, $this->seen(), self::T );
		$lost = KeyPages::evaluate( $had, $this->seen( array( 'schema' => false ) ), self::T + DAY_IN_SECONDS );
		$this->assertArrayHasKey( KeyPages::SCHEMA, $lost['breaks'] );

		$back = KeyPages::evaluate( $lost, $this->seen(), self::T + 2 * DAY_IN_SECONDS );
		$this->assertSame( array(), $back['breaks'] );
	}

	public function test_json_ld_gone_for_fourteen_days_becomes_normal() {
		$had  = KeyPages::evaluate( null, $this->seen(), self::T );
		$lost = KeyPages::evaluate( $had, $this->seen( array( 'schema' => false ) ), self::T + DAY_IN_SECONDS );
		$late = KeyPages::evaluate( $lost, $this->seen( array( 'schema' => false ) ), self::T + DAY_IN_SECONDS + KeyPages::ACCEPT_AFTER );
		$this->assertSame( array(), $late['breaks'] );
		$next = KeyPages::evaluate( $late, $this->seen( array( 'schema' => false ) ), self::T + 2 * DAY_IN_SECONDS + KeyPages::ACCEPT_AFTER );
		$this->assertSame( array(), $next['breaks'], 'once accepted, it stays quiet' );
	}

	/* -- Hidden from readers' crawlers --------------------------------------- */

	public function test_a_noindex_there_from_the_first_look_is_not_news() {
		$first  = KeyPages::evaluate( null, $this->seen( array( 'noindex' => true ) ), self::T );
		$second = KeyPages::evaluate( $first, $this->seen( array( 'noindex' => true ) ), self::T + DAY_IN_SECONDS );
		$this->assertSame( array(), $second['breaks'] );
	}

	public function test_a_noindex_that_appears_hides_the_page() {
		$first  = KeyPages::evaluate( null, $this->seen(), self::T );
		$second = KeyPages::evaluate( $first, $this->seen( array( 'noindex' => true ) ), self::T + DAY_IN_SECONDS );
		$this->assertArrayHasKey( KeyPages::HIDDEN, $second['breaks'] );
	}

	public function test_a_new_robots_block_hides_the_page_then_ages_into_normal() {
		$first  = KeyPages::evaluate( null, $this->seen(), self::T );
		$block  = KeyPages::evaluate( $first, $this->seen( array( 'blocked' => array( 'Bingbot' ) ) ), self::T + DAY_IN_SECONDS );
		$this->assertArrayHasKey( KeyPages::HIDDEN, $block['breaks'] );

		$late = KeyPages::evaluate( $block, $this->seen( array( 'blocked' => array( 'Bingbot' ) ) ), self::T + DAY_IN_SECONDS + KeyPages::ACCEPT_AFTER );
		$this->assertSame( array(), $late['breaks'] );
	}

	public function test_a_block_lifted_then_added_again_is_news_again() {
		$first  = KeyPages::evaluate( null, $this->seen( array( 'blocked' => array( 'Bingbot' ) ) ), self::T );
		$lifted = KeyPages::evaluate( $first, $this->seen(), self::T + DAY_IN_SECONDS );
		$again  = KeyPages::evaluate( $lifted, $this->seen( array( 'blocked' => array( 'Bingbot' ) ) ), self::T + 2 * DAY_IN_SECONDS );
		$this->assertArrayHasKey( KeyPages::HIDDEN, $again['breaks'] );
	}

	/* -- Reading a page ------------------------------------------------------ */

	public function test_json_ld_is_found_in_its_script_tag() {
		$this->assertTrue( KeyPages::has_schema( '<head><script type="application/ld+json">{}</script></head>' ) );
		$this->assertTrue( KeyPages::has_schema( "<script class='x' type='application/ld+json'>{}</script>" ) );
		$this->assertFalse( KeyPages::has_schema( '<script type="text/javascript">var a = "application/ld+json";</script>' ) );
	}

	public function test_noindex_is_read_from_meta_and_header() {
		$this->assertTrue( KeyPages::has_noindex( '<meta name="robots" content="noindex, follow">' ) );
		$this->assertTrue( KeyPages::has_noindex( '<meta content="none" name="googlebot">' ) );
		$this->assertFalse( KeyPages::has_noindex( '<meta name="robots" content="index, follow, max-image-preview:large">' ) );
		$this->assertFalse( KeyPages::has_noindex( '<meta name="description" content="how to noindex a page">' ) );
		$this->assertTrue( KeyPages::has_noindex( '', 'noindex' ) );
		$this->assertTrue( KeyPages::has_noindex( '', 'bingbot: noindex' ) );
		$this->assertFalse( KeyPages::has_noindex( '', 'otherbot: noindex, nofollow' ), 'aimed at another crawler' );
		$this->assertFalse( KeyPages::has_noindex( '', 'noai, noimageai' ) );
	}

	public function test_robots_blocks_follow_rfc_9309() {
		$robots = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n\nUser-agent: GPTBot\nDisallow: /\n\nUser-agent: Bingbot\nUser-agent: PerplexityBot\nDisallow: /private\nAllow: /private/open\n";

		$this->assertFalse( KeyPages::robots_blocks( $robots, 'Googlebot', '/hello/' ) );
		$this->assertTrue( KeyPages::robots_blocks( $robots, 'Googlebot', '/wp-admin/x' ) );
		$this->assertFalse( KeyPages::robots_blocks( $robots, 'Googlebot', '/wp-admin/admin-ajax.php' ), 'longer allow wins' );
		// A group naming the crawler replaces the * group entirely.
		$this->assertFalse( KeyPages::robots_blocks( $robots, 'Bingbot', '/wp-admin/x' ) );
		$this->assertTrue( KeyPages::robots_blocks( $robots, 'PerplexityBot', '/private/page' ) );
		$this->assertFalse( KeyPages::robots_blocks( $robots, 'bingbot', '/private/open/a' ), 'case-insensitive, longest match' );
		$this->assertFalse( KeyPages::robots_blocks( "User-agent: *\nDisallow:\n", 'Bingbot', '/' ), 'empty Disallow allows all' );
		$this->assertTrue( KeyPages::robots_blocks( "User-agent: *\nDisallow: /*.pdf$\n", 'Bingbot', '/a/b.pdf' ) );
		$this->assertFalse( KeyPages::robots_blocks( "User-agent: *\nDisallow: /*.pdf$\n", 'Bingbot', '/a/b.pdf.html' ) );
	}
}
