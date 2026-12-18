<?php
/**
 * save_post fires for autosaves, revisions and auto-drafts too. None of them
 * changes what a reader or agent sees, so none may drop the generated caches —
 * the editor autosaves every minute, and each drop rebuilds llms-full.txt.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\Cache;
use PHPUnit\Framework\TestCase;

final class CacheSaveFlushTest extends TestCase {

	protected function setUp(): void {
		\_af_reset_options();
		$GLOBALS['_af_transients'][ Cache::LLMS_TXT ] = 'cached';
	}

	protected function tearDown(): void {
		\_af_reset_options();
	}

	private function post( $id, $type, $status, $parent = 0 ) {
		return (object) array(
			'ID'          => $id,
			'post_type'   => $type,
			'post_status' => $status,
			'post_parent' => $parent,
			'post_name'   => 'revision' === $type ? $parent . '-autosave-v1' : 'p' . $id,
		);
	}

	private function still_cached() {
		return array_key_exists( Cache::LLMS_TXT, $GLOBALS['_af_transients'] );
	}

	public function test_a_real_save_flushes() {
		Cache::flush_on_save( 5, $this->post( 5, 'post', 'publish' ) );
		$this->assertFalse( $this->still_cached() );
	}

	public function test_a_revision_does_not_flush() {
		Cache::flush_on_save( 9, $this->post( 9, 'revision', 'inherit', 5 ) );
		$this->assertTrue( $this->still_cached() );
	}

	public function test_an_autosave_revision_does_not_flush() {
		Cache::flush_on_save( 10, $this->post( 10, 'revision', 'inherit', 5 ) );
		$this->assertTrue( $this->still_cached() );
	}

	public function test_an_auto_draft_does_not_flush() {
		Cache::flush_on_save( 11, $this->post( 11, 'post', 'auto-draft' ) );
		$this->assertTrue( $this->still_cached() );
	}

	/**
	 * An autosave of a draft writes the post itself, under DOING_AUTOSAVE.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_save_during_autosave_does_not_flush() {
		define( 'DOING_AUTOSAVE', true );
		\_af_reset_options();
		$GLOBALS['_af_transients'][ Cache::LLMS_TXT ] = 'cached';
		Cache::flush_on_save( 5, $this->post( 5, 'post', 'draft' ) );
		$this->assertTrue( $this->still_cached() );
	}

	/** The hook is wired to the guarded handler, never straight to flush(). */
	public function test_save_post_is_hooked_to_the_guarded_handler() {
		$src = (string) file_get_contents( dirname( __DIR__ ) . '/inc/Cache.php' );
		$this->assertMatchesRegularExpression( "/add_action\\(\\s*'save_post',\\s*array\\(\\s*__CLASS__,\\s*'flush_on_save'\\s*\\)/", $src );
	}
}
