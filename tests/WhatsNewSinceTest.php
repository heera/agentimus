<?php
/**
 * Admin::whats_new_since() — which releases' rows the What's New card shows.
 * A site that skipped a release must still hear its news: the card shows every
 * release newer than the one the owner last closed it on, newest first, and
 * stops before the card turns into a wall of rows.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\Admin;
use PHPUnit\Framework\TestCase;

final class WhatsNewSinceTest extends TestCase {

	/** Newest first, as Admin keeps them. */
	private function releases() {
		$rows = static function ( $n, $v ) {
			$out = array();
			for ( $i = 1; $i <= $n; $i++ ) {
				$out[] = array( 'title' => "$v row $i", 'text' => '' );
			}
			return $out;
		};
		return array(
			array( 'version' => '1.62.0', 'items' => $rows( 3, '1.62.0' ) ),
			array( 'version' => '1.61.0', 'items' => $rows( 2, '1.61.0' ) ),
			array( 'version' => '1.60.0', 'items' => $rows( 2, '1.60.0' ) ),
			array( 'version' => '1.59.1', 'items' => $rows( 3, '1.59.1' ) ),
		);
	}

	private function versions( array $out ) {
		return array_column( $out['releases'], 'version' );
	}

	public function test_up_to_date_owner_sees_only_the_newest_release() {
		$out = Admin::whats_new_since( '1.61.0', $this->releases(), 6 );
		$this->assertSame( array( '1.62.0' ), $this->versions( $out ) );
		$this->assertSame( 0, $out['more'] );
	}

	public function test_a_skipped_release_is_not_lost() {
		$out = Admin::whats_new_since( '1.60.0', $this->releases(), 6 );
		$this->assertSame( array( '1.62.0', '1.61.0' ), $this->versions( $out ), 'newest first' );
		$this->assertSame( 0, $out['more'] );
	}

	public function test_the_cap_stops_before_a_release_that_does_not_fit() {
		// 3 + 2 = 5 rows fit in 6; 1.60.0's 2 more would make 7.
		$out = Admin::whats_new_since( '1.59.0', $this->releases(), 6 );
		$this->assertSame( array( '1.62.0', '1.61.0' ), $this->versions( $out ) );
		$this->assertSame( 2, $out['more'], 'the two left out are counted, not hidden' );
	}

	public function test_the_newest_release_shows_whole_even_past_the_cap() {
		$out = Admin::whats_new_since( '1.61.0', $this->releases(), 2 );
		$this->assertSame( array( '1.62.0' ), $this->versions( $out ) );
		$this->assertCount( 3, $out['releases'][0]['items'] );
	}

	public function test_a_quiet_patch_after_the_news_keeps_it_closed() {
		$out = Admin::whats_new_since( '1.62.1', $this->releases(), 6 );
		$this->assertSame( array(), $out['releases'] );
	}

	public function test_never_closed_shows_the_newest_release_only() {
		$out = Admin::whats_new_since( '', $this->releases(), 6 );
		$this->assertSame( array( '1.62.0' ), $this->versions( $out ) );
		$this->assertSame( 0, $out['more'] );
	}

	/**
	 * ⭐ Against the REAL rows, not the fixture: most sites update in one jump,
	 * so an owner who closed the card two releases back must hear BOTH newest
	 * releases. A small release whose rows push the big one past the cap hides
	 * the news people most need behind a "one earlier release" line (1.64.1's
	 * first card, two rows on top of 1.64.0's five).
	 */
	public function test_a_jump_over_the_last_release_still_hears_it() {
		$real = Admin::whats_new_releases();
		$out  = Admin::whats_new_since( $real[2]['version'], $real, Admin::WHATS_NEW_MAX_ROWS );

		$this->assertSame( array( $real[0]['version'], $real[1]['version'] ), $this->versions( $out ) );
		$this->assertSame( 0, $out['more'] );
	}
}
