<?php
/**
 * The Request Log keeps each request's Accept header, so the owner can see
 * which clients ask for markdown — and whether they would win the page-URL
 * negotiation if the site turned it on.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Activity\Recorder;
use Agentimus\Activity\Repository;
use Agentimus\Activity\Table;

final class RecorderAcceptDbTest extends DbTestCase {

	public function set_up(): void {
		parent::set_up();
		Table::install();
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . Table::name() ); // phpcs:ignore WordPress.DB
		update_option( 'agentimus_settings', array( 'enable_activity' => true ) );
		$_SERVER['HTTP_USER_AGENT'] = 'AcmeAgent/1.0 (+https://agents.acme.example)';
		$this->reset_buckets();
	}

	public function tear_down(): void {
		unset( $_SERVER['HTTP_USER_AGENT'], $_SERVER['HTTP_ACCEPT'] );
		$this->reset_buckets();
		parent::tear_down();
	}

	/** The flood buckets are shared and outlive a test; a stale one would sample us away. */
	private function reset_buckets(): void {
		$win = (int) floor( time() / Recorder::FLOOD_WINDOW );
		foreach ( array( 'a', 'u' ) as $bucket ) {
			delete_transient( Recorder::RATE_PREFIX . md5( $bucket ) . '_' . $win );
		}
	}

	/** Record one hit with the given Accept header and read it back through the log. */
	private function logged_with( $accept ) {
		if ( null === $accept ) {
			unset( $_SERVER['HTTP_ACCEPT'] );
		} else {
			$_SERVER['HTTP_ACCEPT'] = $accept;
		}
		Recorder::record( 'markdown' );
		$log = Repository::log();
		$this->assertCount( 1, $log['rows'] );
		return $log['rows'][0];
	}

	public function test_a_client_that_ranks_markdown_first_is_logged_as_preferring_it() {
		$row = $this->logged_with( 'text/markdown, text/html;q=0.9, */*;q=0.8' );

		$this->assertSame( 'text/markdown, text/html;q=0.9, */*;q=0.8', $row['accept'] );
		$this->assertTrue( $row['asksMarkdown'] );
		$this->assertTrue( $row['prefersMarkdown'] );
	}

	public function test_a_client_that_takes_either_is_logged_as_asking_but_not_preferring() {
		$row = $this->logged_with( 'text/markdown, text/html' );

		$this->assertTrue( $row['asksMarkdown'] );
		$this->assertFalse( $row['prefersMarkdown'] );
	}

	public function test_a_browser_accept_is_kept_and_asks_for_nothing() {
		$row = $this->logged_with( 'text/html,application/xhtml+xml,*/*;q=0.8' );

		$this->assertSame( 'text/html,application/xhtml+xml,*/*;q=0.8', $row['accept'] );
		$this->assertFalse( $row['asksMarkdown'] );
	}

	public function test_no_accept_header_is_kept_as_empty() {
		$row = $this->logged_with( null );

		$this->assertSame( '', $row['accept'] );
		$this->assertFalse( $row['asksMarkdown'] );
	}
}
