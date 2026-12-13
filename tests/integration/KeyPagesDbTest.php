<?php
/**
 * The nightly key-page check's list, as Page Insight reads it.
 *
 * ⭐ "Watched" means ON TONIGHT'S LIST. Before the first run a busy page read
 * "not checked every night" on heera.it (2026-12-14) — true of the past,
 * wrong about the promise.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Activity\Referrals;
use Agentimus\Activity\Table as HitTable;
use Agentimus\KeyPages;

final class KeyPagesDbTest extends DbTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( HitTable::VERSION_OPTION );
		HitTable::install();
		delete_option( Referrals::VERSION_OPTION );
		Referrals::install();
		delete_option( KeyPages::OPTION );
		delete_option( KeyPages::PINS );
	}

	private function post( $title ) {
		return (int) self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => $title ) );
	}

	private function read( $post_id, $n ) {
		global $wpdb;
		for ( $i = 0; $i < $n; $i++ ) {
			$wpdb->insert(
				HitTable::name(),
				array( 'endpoint' => 'page', 'agent' => 'GPTBot', 'ua' => 'GPTBot/1.0', 'post_id' => $post_id, 'path' => '/p/', 'hit_at' => gmdate( 'Y-m-d H:i:s' ) ),
				array( '%s', '%s', '%s', '%d', '%s', '%s' )
			);
		}
	}

	public function test_a_busy_page_is_on_the_list_before_the_first_run() {
		$busy = $this->post( 'Busy' );
		$this->read( $busy, 5 );

		$w = KeyPages::for_post( $busy );
		$this->assertTrue( $w['watched'] );
		$this->assertSame( 'busy', $w['why'] );
		$this->assertSame( 0, $w['at'], 'not looked at yet — the screen says the first check runs tonight' );
	}

	public function test_a_pinned_page_is_on_the_list_and_unpinning_takes_it_off() {
		$quiet = $this->post( 'Quiet' );
		$this->assertFalse( KeyPages::for_post( $quiet )['watched'] );

		$this->assertTrue( KeyPages::set_pin( $quiet, true ) );
		$w = KeyPages::for_post( $quiet );
		$this->assertTrue( $w['pinned'] );
		$this->assertTrue( $w['watched'] );
		$this->assertSame( 'pinned', $w['why'] );

		KeyPages::set_pin( $quiet, false );
		$this->assertFalse( KeyPages::for_post( $quiet )['watched'] );
	}

	public function test_the_list_starts_with_the_homepage_and_skips_drafts() {
		$draft = (int) self::factory()->post->create( array( 'post_status' => 'draft', 'post_title' => 'Draft' ) );
		KeyPages::set_pin( $draft, true );
		$keys = array_keys( KeyPages::targets() );
		$this->assertSame( 'home', $keys[0] );
		$this->assertNotContains( 'p' . $draft, $keys );
	}

	public function test_pins_stop_at_the_cap() {
		for ( $i = 0; $i < KeyPages::PIN_MAX; $i++ ) {
			$this->assertTrue( KeyPages::set_pin( $this->post( "P$i" ), true ) );
		}
		$this->assertInstanceOf( \WP_Error::class, KeyPages::set_pin( $this->post( 'One too many' ), true ) );
	}
}
