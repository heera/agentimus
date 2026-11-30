<?php
/**
 * find-content: how an agent finds a PUBLISHED post's id.
 *
 * Found by a real agent on heera.it, 2026-11-30: asked to save the lists on five
 * posts by title, it had no tool that could turn a title into an id. list-content
 * lists only what is NOT live (its 1.56 design), so the agent fell back on the
 * site's public search. Every tool that takes a post id needs this first.
 *
 * The rules: published content of the covered types only (nothing a visitor
 * could not already see), password-protected posts left out like everywhere
 * else in Agentimus, and a READ: it works at the Read level, writes off.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Abilities\ContentFind;
use Agentimus\Settings;

final class FindContentDbTest extends DbTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		// The Read level: the MCP server on, agent writes OFF.
		$settings = new Settings();
		$all      = $settings->stored();
		$all['enable_mcp_server']   = true;
		$all['enable_agent_writes'] = false;
		$settings->update( $all );
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function find( array $input ) {
		return ( new ContentFind() )->read( $input );
	}

	private function post( $title, array $extra = array() ) {
		return (int) self::factory()->post->create(
			array_merge(
				array(
					'post_title'  => $title,
					'post_status' => 'publish',
				),
				$extra
			)
		);
	}

	public function test_a_published_post_is_found_by_words_in_its_title() {
		$id  = $this->post( 'Premium Winter Perfumes For Bangladeshi Weather' );
		$this->post( 'Something Else Entirely' );

		$out = $this->find( array( 'search' => 'winter perfumes' ) );

		$this->assertSame( array( $id ), array_column( $out['items'], 'id' ) );
		$item = $out['items'][0];
		$this->assertSame( 'Premium Winter Perfumes For Bangladeshi Weather', $item['title'] );
		$this->assertSame( get_permalink( $id ), $item['url'] );
		$this->assertSame( 'post', $item['type'] );
		$this->assertNotSame( '', $item['published'] );
		$this->assertSame( 1, $out['total'] );
	}

	public function test_only_live_content_is_listed() {
		$live = $this->post( 'Winter List' );
		foreach ( array( 'draft', 'pending', 'private', 'trash' ) as $status ) {
			$this->post( 'Winter List ' . $status, array( 'post_status' => $status ) );
		}
		$this->post( 'Winter List future', array( 'post_status' => 'future', 'post_date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) );

		$this->assertSame( array( $live ), array_column( $this->find( array( 'search' => 'winter list' ) )['items'], 'id' ) );
	}

	public function test_a_password_protected_post_is_left_out() {
		$open = $this->post( 'Winter Notes' );
		$this->post( 'Winter Notes Locked', array( 'post_password' => 'secret' ) );

		$this->assertSame( array( $open ), array_column( $this->find( array( 'search' => 'winter notes' ) )['items'], 'id' ) );
	}

	public function test_a_type_filter_and_only_the_types_agentimus_covers() {
		$page = $this->post( 'Winter Page', array( 'post_type' => 'page' ) );
		$this->post( 'Winter Post' );

		$this->assertSame( array( $page ), array_column( $this->find( array( 'search' => 'winter', 'type' => 'page' ) )['items'], 'id' ) );

		$refused = $this->find( array( 'type' => 'nav_menu_item' ) );
		$this->assertWPError( $refused );
		$this->assertSame( 400, $refused->get_error_data()['status'] );
	}

	public function test_with_no_words_the_newest_comes_first_and_pages_add_up() {
		$old = $this->post( 'Older', array( 'post_date' => '2020-01-01 10:00:00' ) );
		$new = $this->post( 'Newer', array( 'post_date' => '2026-01-01 10:00:00' ) );

		$out = $this->find( array( 'per' => 1 ) );
		$this->assertSame( array( $new ), array_column( $out['items'], 'id' ) );
		$this->assertSame( 2, $out['total'] );
		$this->assertSame( 2, $out['pages'] );
		$this->assertSame( array( $old ), array_column( $this->find( array( 'per' => 1, 'page' => 2 ) )['items'], 'id' ) );
	}

	public function test_a_user_who_cannot_edit_that_type_is_refused() {
		$this->post( 'Winter Post' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$refused = $this->find( array( 'search' => 'winter' ) );
		$this->assertWPError( $refused );
		$this->assertSame( 403, $refused->get_error_data()['status'] );
	}
}
