<?php
/**
 * keep-pages-apart: a group of pages the owner marked different on purpose.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Abilities\Registrar;
use Agentimus\Abilities\Triage;
use Agentimus\Settings;

/**
 * Keeping pages apart on purpose: a split search between exactly those pages
 * stops being a finding. Locks the save rules — same-site addresses only, two
 * different pages at least, order-free, read back, always undoable — and that
 * the owner's screen and an agent go through the same code.
 */
final class KeepPagesApartDbTest extends DbTestCase {

	/** @var Settings */
	private $settings;

	/** @var string[] */
	private $pages;

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->settings = new Settings();
		$this->pages    = array(
			get_permalink( self::factory()->post->create( array( 'post_title' => 'Budget Winter List' ) ) ),
			get_permalink( self::factory()->post->create( array( 'post_title' => 'Premium Winter List' ) ) ),
		);
	}

	private function triage() {
		return new Triage( $this->settings );
	}

	private function stored() {
		return (array) $this->settings->stored()['search_kept_apart'];
	}

	public function test_pages_are_kept_apart_and_it_can_be_undone() {
		$out = $this->triage()->keep_pages_apart( $this->pages, true );

		$this->assertIsArray( $out );
		$this->assertTrue( $out['apart'] );
		$this->assertTrue( $out['changed'] );
		$this->assertCount( 1, $this->stored() );
		$this->assertSame( array( 'Budget Winter List', 'Premium Winter List' ), array_column( $out['keptApart'][0]['pages'], 'title' ) );

		$back = $this->triage()->keep_pages_apart( array_reverse( $this->pages ), false );

		$this->assertFalse( $back['apart'] );
		$this->assertTrue( $back['changed'], 'Undo matches the group whatever order the pages come in.' );
		$this->assertSame( array(), $this->stored() );
	}

	public function test_asking_for_the_state_it_is_in_writes_nothing() {
		$this->triage()->keep_pages_apart( $this->pages, true );
		$again = $this->triage()->keep_pages_apart( $this->pages, true );

		$this->assertFalse( $again['changed'] );
		$this->assertCount( 1, $this->stored() );
	}

	public function test_another_sites_address_is_refused() {
		$out = $this->triage()->keep_pages_apart( array( $this->pages[0], 'https://elsewhere.test/page/' ), true );

		$this->assertWPError( $out );
		$this->assertSame( 'agentimus_bad_url', $out->get_error_code() );
		$this->assertSame( array(), $this->stored() );
	}

	public function test_one_page_is_refused() {
		$out = $this->triage()->keep_pages_apart( array( $this->pages[0], $this->pages[0] ), true );

		$this->assertWPError( $out );
		$this->assertSame( 'agentimus_need_two_pages', $out->get_error_code() );
	}

	public function test_the_save_drops_a_stored_entry_from_another_site() {
		$all                      = $this->settings->stored();
		$all['search_kept_apart'] = array( $this->pages[0] . "\nhttps://elsewhere.test/page" );
		$this->settings->update( $all );

		$this->assertSame( array(), $this->stored() );
	}

	/** ⭐ The owner's screen goes through the same code, so the two can't drift. */
	public function test_the_owners_route_still_works() {
		$request = new \WP_REST_Request( 'POST', '/agentimus/v1/search/apart' );
		$request->set_param( 'urls', $this->pages );
		$request->set_param( 'apart', true );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 1, $this->stored() );
		$this->assertCount( 1, $response->get_data()['kept_apart'] );
	}

	/**
	 * heera.it, 2026-11-30: the admin screen saves the WHOLE settings object it
	 * loaded with the page. A save from a page opened before "Different on
	 * purpose" was clicked wrote the old, empty list back.
	 */
	public function test_a_settings_save_from_an_older_page_keeps_the_decision() {
		$stale = $this->settings->stored(); // What the screen loaded: nothing kept apart yet.
		$this->triage()->keep_pages_apart( $this->pages, true );
		$this->triage()->set_search_page_aside( (int) url_to_postid( $this->pages[0] ), '', true );

		$request = new \WP_REST_Request( 'POST', '/agentimus/v1/settings' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $stale ) );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 1, $this->stored(), 'The kept-apart group survives.' );
		$this->assertCount( 1, (array) $this->settings->stored()['search_ignored'], 'So does the set-aside page.' );
	}

	public function test_a_settings_save_cannot_write_a_ledger_either() {
		$all                      = $this->settings->stored();
		$all['search_kept_apart'] = array( implode( "\n", $this->pages ) );

		$request = new \WP_REST_Request( 'POST', '/agentimus/v1/settings' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $all ) );
		rest_do_request( $request );

		$this->assertSame( array(), $this->stored(), 'Only its own route changes it.' );
	}

	public function test_it_is_a_write_tool() {
		$this->assertTrue( Registrar::is_write_tool_name( 'agentimus/keep-pages-apart' ) );
	}
}
