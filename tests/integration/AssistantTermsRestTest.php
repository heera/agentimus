<?php
/**
 * POST /agentimus/v1/assistant/terms — the tag and category names the writer
 * suggested, answered as term ids the block editor can put on the open post.
 *
 * The rules are wp-admin's own. What the author cannot use is DROPPED, never
 * refused: the names were the assistant's suggestion, so a refusal would fail a
 * whole draft over a category nobody asked for.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Settings;

final class AssistantTermsRestTest extends RestTestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION, array() ), array( 'enable_agent_writes' => true ) ) );
	}

	private function terms( $type, array $tags, array $categories ) {
		$request = new \WP_REST_Request( 'POST', '/agentimus/v1/assistant/terms' );
		$request->set_param( 'type', $type );
		$request->set_param( 'tags', $tags );
		$request->set_param( 'categories', $categories );
		return rest_do_request( $request );
	}

	public function test_a_subscriber_is_denied() {
		wp_set_current_user( $this->subscriber );
		$this->assertContains( $this->terms( 'post', array( 'Tea' ), array() )->get_status(), array( 401, 403 ) );
	}

	public function test_it_is_refused_while_writing_is_switched_off() {
		update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION, array() ), array( 'enable_agent_writes' => false ) ) );
		wp_set_current_user( $this->admin );
		$resp = $this->terms( 'post', array( 'Tea' ), array() );
		$this->assertSame( 403, $resp->get_status() );
		$this->assertFalse( term_exists( 'Tea', 'post_tag' ) ? true : false, 'Nothing was created.' );
	}

	public function test_an_admin_gets_existing_terms_found_and_missing_ones_created() {
		$tag = self::factory()->tag->create( array( 'name' => 'Green Tea' ) );
		$cat = self::factory()->category->create( array( 'name' => 'Drinks' ) );
		wp_set_current_user( $this->admin );

		$resp = $this->terms( 'post', array( 'Green Tea', 'Oolong' ), array( 'Drinks', 'Brewing' ) );
		$this->assertSame( 200, $resp->get_status() );
		$data = $resp->get_data();

		$oolong  = get_term_by( 'name', 'Oolong', 'post_tag' );
		$brewing = get_term_by( 'name', 'Brewing', 'category' );
		$this->assertNotFalse( $oolong, 'A missing tag is created.' );
		$this->assertNotFalse( $brewing, 'A missing category is created for someone who may manage categories.' );
		$this->assertSame( array( $tag, (int) $oolong->term_id ), $data['tags'] );
		$this->assertSame( array( $cat, (int) $brewing->term_id ), $data['categories'] );
	}

	public function test_an_author_keeps_existing_categories_and_loses_only_the_ones_they_may_not_create() {
		$cat    = self::factory()->category->create( array( 'name' => 'Drinks' ) );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );

		$resp = $this->terms( 'post', array( 'Oolong' ), array( 'Drinks', 'Brewing' ) );
		$this->assertSame( 200, $resp->get_status() );
		$data = $resp->get_data();

		$this->assertSame( array( $cat ), $data['categories'], 'The category that exists is kept; the new one is dropped.' );
		$this->assertFalse( get_term_by( 'name', 'Brewing', 'category' ), 'An author cannot create a category through this door.' );
		$this->assertCount( 1, $data['tags'], 'A tag is created by anyone who may assign tags, as in the tags box.' );
	}

	/**
	 * His ruling, 2026-12-13: a generated article must not add tags or categories
	 * to the site before the author saves it. Asked to HOLD, the route ticks what
	 * exists and only names what it would create.
	 */
	public function test_asked_to_hold_it_finds_what_exists_and_creates_nothing() {
		$tag = self::factory()->tag->create( array( 'name' => 'Green Tea' ) );
		$cat = self::factory()->category->create( array( 'name' => 'Drinks' ) );
		wp_set_current_user( $this->admin );

		$request = new \WP_REST_Request( 'POST', '/agentimus/v1/assistant/terms' );
		$request->set_param( 'type', 'post' );
		$request->set_param( 'tags', array( 'Green Tea', 'Oolong' ) );
		$request->set_param( 'categories', array( 'Drinks', 'Brewing' ) );
		$request->set_param( 'hold', true );
		$data = rest_do_request( $request )->get_data();

		$this->assertSame( array( $tag ), $data['tags'] );
		$this->assertSame( array( $cat ), $data['categories'] );
		$this->assertSame( array( 'tags' => array( 'Oolong' ), 'categories' => array( 'Brewing' ) ), $data['pending'] );
		$this->assertFalse( get_term_by( 'name', 'Oolong', 'post_tag' ), 'No tag was created.' );
		$this->assertFalse( get_term_by( 'name', 'Brewing', 'category' ), 'No category was created.' );
	}

	public function test_held_names_are_only_the_ones_this_person_could_create() {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );

		$request = new \WP_REST_Request( 'POST', '/agentimus/v1/assistant/terms' );
		$request->set_param( 'type', 'post' );
		$request->set_param( 'tags', array( 'Oolong' ) );
		$request->set_param( 'categories', array( 'Brewing' ) );
		$request->set_param( 'hold', true );
		$data = rest_do_request( $request )->get_data();

		$this->assertSame( array( 'tags' => array( 'Oolong' ), 'categories' => array() ), $data['pending'], 'A category an author may not create is never promised for later.' );
	}

	public function test_a_page_gets_no_terms_and_none_are_created() {
		wp_set_current_user( $this->admin );
		$data = $this->terms( 'page', array( 'Oolong' ), array( 'Brewing' ) )->get_data();
		$this->assertSame( array( 'tags' => array(), 'categories' => array() ), $data );
		$this->assertFalse( get_term_by( 'name', 'Oolong', 'post_tag' ) );
	}
}
