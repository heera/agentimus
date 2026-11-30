<?php
/**
 * ListMetaBox — the editor's List tab and its REST routes.
 *
 * Who may use it (someone who can edit the post, and only while JSON-LD is on:
 * off means off everywhere), what the panel is told (the suggestion, every
 * heading, the saved list checked against the page, whether an SEO plugin will
 * keep it off the live page), and that a save records the person who made it.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\ItemList;
use Agentimus\ListMetaBox;
use Agentimus\Settings;
use PHPUnit\Framework\TestCase;

final class ListMetaBoxTest extends TestCase {

	protected function setUp(): void {
		\_af_reset_options();
		$GLOBALS['_af_posts'][11] = new \WP_Post(
			array(
				'ID'           => 11,
				'post_type'    => 'post',
				'post_title'   => 'Winter Picks',
				'post_content' => '<h2>Why</h2><p>a</p><h2>My picks</h2>'
					. '<h3><a href="https://example.org/1">Oud Wood</a></h3><p>b</p>'
					. '<h3><a href="https://example.org/2">Layton</a></h3><p>c</p>'
					. '<h3><a href="https://example.org/3">Hawas</a></h3><p>d</p>',
			)
		);
		$GLOBALS['_af_current_user_id'] = 1;
	}

	protected function tearDown(): void {
		\_af_reset_options();
	}

	private function box(): ListMetaBox {
		return new ListMetaBox( new Settings() );
	}

	private function request( array $params ): \WP_REST_Request {
		$r = new \WP_REST_Request( 'POST', '/agentimus/v1/list-items' );
		foreach ( $params as $k => $v ) {
			$r->set_param( $k, $v );
		}
		return $r;
	}

	private function items(): array {
		return array(
			array( 'name' => 'Oud Wood', 'anchor' => 'oud-wood', 'link' => 'https://example.org/1' ),
			array( 'name' => 'Layton', 'anchor' => 'layton', 'link' => 'https://example.org/2' ),
		);
	}

	/* -- Who may use it ---------------------------------------------------- */

	public function test_only_someone_who_can_edit_the_post_may_use_it() {
		$this->assertTrue( $this->box()->can( $this->request( array( 'post' => 11 ) ) ) );

		$GLOBALS['_af_user_can'] = false;
		$this->assertFalse( $this->box()->can( $this->request( array( 'post' => 11 ) ) ) );
	}

	public function test_with_json_ld_switched_off_the_routes_refuse() {
		update_option( Settings::OPTION, array( 'enable_schema' => false ) );
		$this->assertFalse( $this->box()->is_enabled() );
		$this->assertFalse( $this->box()->can( $this->request( array( 'post' => 11 ) ) ) );
	}

	/* -- What the panel is told --------------------------------------------- */

	public function test_the_panel_gets_the_suggestion_and_every_heading() {
		$state = $this->box()->rest_state( $this->request( array( 'post' => 11 ) ) );

		$this->assertSame( 'strong', $state['suggestion']['strength'] );
		$this->assertCount( 5, $state['headings'] );
		// The suggested items are flagged among all the headings, so a wrong
		// guess is one untick and a missed item is one tick.
		$this->assertSame( array( false, false, true, true, true ), array_column( $state['headings'], 'suggested' ) );
		$this->assertSame( 'Oud Wood', $state['headings'][2]['name'] );
		$this->assertNull( $state['saved'] );
		$this->assertSame( ItemList::types(), $state['types'] );
		$this->assertFalse( $state['stands_down'] );
	}

	public function test_a_saved_list_comes_back_checked_against_the_page() {
		ItemList::save( 11, array( 'type' => 'Thing', 'items' => array_merge( $this->items(), array( array( 'name' => 'Gone', 'anchor' => '', 'link' => '' ) ) ) ), array( 'kind' => 'person', 'name' => 'Sam' ) );
		$state = $this->box()->rest_state( $this->request( array( 'post' => 11 ) ) );

		$this->assertSame( array( true, true, false ), array_column( $state['saved']['items'], 'found' ) );
		$this->assertSame( 'Sam', $state['saved']['by']['name'] );
		$this->assertNotSame( '', $state['saved']['when'] );
	}

	public function test_content_that_is_not_covered_is_not_found() {
		$GLOBALS['_af_posts'][11]->post_type = 'nav_menu_item';
		$state = $this->box()->rest_state( $this->request( array( 'post' => 11 ) ) );
		$this->assertInstanceOf( \WP_Error::class, $state );
		$this->assertSame( 404, $state->get_error_data()['status'] );
	}

	/* -- Saving and removing --------------------------------------------- */

	public function test_a_save_records_the_person_who_made_it() {
		$res = $this->box()->rest_save( $this->request( array( 'post' => 11, 'type' => 'Thing', 'items' => $this->items() ) ) );

		$this->assertSame( array( 'Oud Wood', 'Layton' ), array_column( $res['saved']['items'], 'name' ) );
		$saved = ItemList::get( 11 );
		$this->assertSame( 'person', $saved['by']['kind'] );
		$this->assertSame( 1, $saved['by']['user_id'] );
	}

	public function test_a_save_hands_back_the_new_json_ld_so_the_preview_can_refresh() {
		// The JSON-LD box under the list is drawn when the page loads. Without the
		// new graph in the reply it would keep showing the old one after a save.
		$GLOBALS['_af_posts'][11]->post_status   = 'publish';
		$GLOBALS['_af_posts'][11]->post_password = '';
		$this->assertStringNotContainsString( 'ItemList', $this->box()->rest_state( $this->request( array( 'post' => 11 ) ) )['schema_json'] );

		$res = $this->box()->rest_save( $this->request( array( 'post' => 11, 'type' => 'Thing', 'items' => $this->items() ) ) );
		$this->assertStringContainsString( '"@type": "ItemList"', $res['schema_json'] );

		$res = $this->box()->rest_remove( $this->request( array( 'post' => 11 ) ) );
		$this->assertStringNotContainsString( 'ItemList', $res['schema_json'] );
	}

	public function test_a_save_with_too_few_items_is_refused_and_changes_nothing() {
		$res = $this->box()->rest_save( $this->request( array( 'post' => 11, 'type' => 'Thing', 'items' => array_slice( $this->items(), 0, 1 ) ) ) );

		$this->assertInstanceOf( \WP_Error::class, $res );
		$this->assertSame( 400, $res->get_error_data()['status'] );
		$this->assertNull( ItemList::get( 11 ) );
	}

	public function test_a_save_that_is_not_a_list_of_items_is_refused() {
		$res = $this->box()->rest_save( $this->request( array( 'post' => 11, 'type' => 'Thing', 'items' => 'Oud Wood, Layton' ) ) );
		$this->assertInstanceOf( \WP_Error::class, $res );
	}

	public function test_remove_forgets_the_list() {
		ItemList::save( 11, array( 'type' => 'Thing', 'items' => $this->items() ), array( 'kind' => 'person', 'name' => 'Sam' ) );
		$res = $this->box()->rest_remove( $this->request( array( 'post' => 11 ) ) );

		$this->assertNull( $res['saved'] );
		$this->assertNull( ItemList::get( 11 ) );
	}
}
