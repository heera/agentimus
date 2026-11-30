<?php
/**
 * ItemList — a list the owner confirmed for a post: what is stored, how it is
 * checked against the page as it is NOW, and the JSON-LD it becomes.
 *
 * The rules under test:
 *   - only what the owner confirmed is stored, cleaned, and bounded;
 *   - item types are limited to ones search engines do not grade, so a list can
 *     never earn the owner a Search Console error (a Product with no price is one);
 *   - the JSON-LD names only items still on the page, and links to a spot on the
 *     page only when that heading really carries the id;
 *   - who saved it is kept, so an agent's save is never mistaken for the owner's.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\ItemList;
use PHPUnit\Framework\TestCase;

final class ItemListTest extends TestCase {

	protected function setUp(): void {
		\_af_reset_options();
	}

	protected function tearDown(): void {
		\_af_reset_options();
	}

	private function picks_html(): string {
		return '<h2>My picks</h2>'
			. '<h3 id="oud-wood"><a href="https://example.org/oud-wood">Oud Wood</a></h3><p>a</p>'
			. '<h3><a href="https://example.org/layton">Layton</a></h3><p>b</p>'
			. '<h3>3. Hawas</h3><p>c</p>';
	}

	private function input(): array {
		return array(
			'type'  => 'Thing',
			'items' => array(
				array( 'name' => 'Oud Wood', 'anchor' => 'oud-wood', 'link' => 'https://example.org/oud-wood' ),
				array( 'name' => 'Layton', 'anchor' => 'layton', 'link' => 'https://example.org/layton' ),
				array( 'name' => 'Hawas', 'anchor' => '', 'link' => '' ),
			),
		);
	}

	private function person(): array {
		return array( 'kind' => 'person', 'name' => 'Sam', 'user_id' => 7 );
	}

	/* -- Saving ----------------------------------------------------------- */

	public function test_a_saved_list_keeps_its_items_and_who_saved_it() {
		$saved = ItemList::save( 11, $this->input(), $this->person() );

		$this->assertSame( 'Thing', $saved['type'] );
		$this->assertSame( array( 'Oud Wood', 'Layton', 'Hawas' ), array_column( $saved['items'], 'name' ) );
		$this->assertSame( 'person', $saved['by']['kind'] );
		$this->assertSame( 'Sam', $saved['by']['name'] );
		$this->assertIsInt( $saved['at'] );
		$this->assertSame( $saved, ItemList::get( 11 ) );
	}

	public function test_input_is_cleaned_before_it_is_stored() {
		$saved = ItemList::save(
			11,
			array(
				'type'  => 'Thing',
				'items' => array(
					array( 'name' => '<b>Oud</b> Wood', 'anchor' => 'oud wood"><script>', 'link' => 'javascript:alert(1)' ),
					array( 'name' => 'Layton', 'anchor' => 'layton', 'link' => 'https://example.org/layton' ),
					array( 'name' => '   ', 'anchor' => '', 'link' => '' ), // Blank → dropped.
				),
			),
			$this->person()
		);

		$this->assertSame( array( 'Oud Wood', 'Layton' ), array_column( $saved['items'], 'name' ) );
		$this->assertSame( 'oudwoodscript', $saved['items'][0]['anchor'] );
		$this->assertSame( '', $saved['items'][0]['link'] ); // Only http(s) links are kept.
	}

	public function test_an_unknown_or_graded_type_falls_back_to_thing() {
		// Product would put the list in front of Google's product checks, which
		// fail without a price or rating, and we never invent those.
		foreach ( array( 'Product', 'Recipe', 'NotAType', '' ) as $type ) {
			$input         = $this->input();
			$input['type'] = $type;
			$this->assertSame( 'Thing', ItemList::save( 11, $input, $this->person() )['type'], $type );
		}
		$input         = $this->input();
		$input['type'] = 'Organization';
		$this->assertSame( 'Organization', ItemList::save( 11, $input, $this->person() )['type'] );
	}

	public function test_fewer_than_two_items_is_not_saved() {
		$input          = $this->input();
		$input['items'] = array_slice( $input['items'], 0, 1 );
		$this->assertNull( ItemList::save( 11, $input, $this->person() ) );
		$this->assertNull( ItemList::get( 11 ) );
	}

	public function test_items_are_capped() {
		$input          = $this->input();
		$input['items'] = array();
		for ( $i = 0; $i < 150; $i++ ) {
			$input['items'][] = array( 'name' => "Item {$i}", 'anchor' => '', 'link' => '' );
		}
		$this->assertCount( ItemList::MAX_ITEMS, ItemList::save( 11, $input, $this->person() )['items'] );
	}

	public function test_remove_forgets_the_list() {
		ItemList::save( 11, $this->input(), $this->person() );
		ItemList::remove( 11 );
		$this->assertNull( ItemList::get( 11 ) );
	}

	/* -- The live page catches up ------------------------------------------- */

	/** The URLs the next cache purge would clear. */
	private function purged(): array {
		$seen = array();
		remove_all_filters( 'agentimus_purge_urls' ); // One recorder at a time: an earlier one would empty the list first.
		add_filter( 'agentimus_purge_urls', static function ( $urls ) use ( &$seen ) {
			$seen = $urls;
			return array(); // Record only: nothing is sent anywhere.
		} );
		\Agentimus\CachePurge::flush_queue();
		return $seen;
	}

	public function test_saving_or_removing_a_list_clears_the_page_from_the_cache() {
		// A list lives in post meta: no save_post fires, so without this an edge
		// cache (Cloudflare on heera.it) kept serving the old JSON-LD.
		$GLOBALS['_af_posts'][11] = (object) array( 'ID' => 11, 'post_type' => 'post', 'post_status' => 'publish' );
		$this->purged(); // Start from an empty queue.

		ItemList::save( 11, $this->input(), $this->person() );
		$this->assertContains( 'https://example.com/?p=11', $this->purged() );

		ItemList::remove( 11 );
		$this->assertContains( 'https://example.com/?p=11', $this->purged() );
	}

	public function test_no_purge_when_the_owner_turned_purging_off() {
		update_option( \Agentimus\Settings::OPTION, array( 'purge_cache_on_change' => false ) );
		$GLOBALS['_af_posts'][11] = (object) array( 'ID' => 11, 'post_type' => 'post', 'post_status' => 'publish' );
		$this->purged();

		ItemList::save( 11, $this->input(), $this->person() );
		$this->assertSame( array(), $this->purged() );
	}

	/* -- Checking it against the page -------------------------------------- */

	public function test_each_item_is_matched_to_its_heading_by_id_or_by_name() {
		$saved = ItemList::save( 11, $this->input(), $this->person() );
		$check = ItemList::reconcile( $saved, $this->picks_html() );

		$this->assertSame( array( true, true, true ), array_column( $check, 'found' ) );
		// Found by id, then by name (no id on the page yet), then by name with the
		// list number stripped ("3. Hawas" is the item "Hawas").
		$this->assertSame( array( 'oud-wood', '', '' ), array_column( $check, 'live_anchor' ) );
	}

	public function test_an_item_whose_heading_is_gone_is_marked_not_found() {
		$saved = ItemList::save( 11, $this->input(), $this->person() );
		$html  = str_replace( '<h3><a href="https://example.org/layton">Layton</a></h3>', '<p>Layton was removed</p>', $this->picks_html() );

		$this->assertSame( array( true, false, true ), array_column( ItemList::reconcile( $saved, $html ), 'found' ) );
	}

	/* -- The JSON-LD it becomes -------------------------------------------- */

	public function test_the_node_lists_the_items_on_the_page() {
		$saved = ItemList::save( 11, $this->input(), $this->person() );
		$node  = ItemList::node( $saved, $this->picks_html(), 'https://example.com/p/', 'https://example.com/p/', 'Winter Picks' );

		$this->assertSame( 'ItemList', $node['@type'] );
		$this->assertSame( 'https://example.com/p/#list', $node['@id'] );
		$this->assertSame( array( '@id' => 'https://example.com/p/' ), $node['isPartOf'] );
		$this->assertSame( 'Winter Picks', $node['name'] );
		$this->assertSame( 3, $node['numberOfItems'] );

		$first = $node['itemListElement'][0];
		$this->assertSame( 'ListItem', $first['@type'] );
		$this->assertSame( 1, $first['position'] );
		$this->assertSame( 'https://example.com/p/#oud-wood', $first['url'] );
		$this->assertSame( array( '@type' => 'Thing', 'name' => 'Oud Wood', 'sameAs' => 'https://example.org/oud-wood' ), $first['item'] );
	}

	public function test_a_jump_link_is_only_given_when_the_heading_really_has_that_id() {
		// "layton" was saved as an anchor, but the page has not been updated yet,
		// so the heading carries no id: a link to #layton would lead nowhere.
		$saved = ItemList::save( 11, $this->input(), $this->person() );
		$node  = ItemList::node( $saved, $this->picks_html(), 'https://example.com/p/', 'https://example.com/p/', 'T' );

		$this->assertArrayNotHasKey( 'url', $node['itemListElement'][1] );
		$this->assertArrayNotHasKey( 'url', $node['itemListElement'][2] );
		$this->assertArrayNotHasKey( 'sameAs', $node['itemListElement'][2]['item'] ); // No link → no sameAs.
	}

	public function test_items_no_longer_on_the_page_are_left_out_and_positions_close_up() {
		$saved = ItemList::save( 11, $this->input(), $this->person() );
		$html  = str_replace( '<h3><a href="https://example.org/layton">Layton</a></h3>', '', $this->picks_html() );
		$node  = ItemList::node( $saved, $html, 'https://example.com/p/', 'https://example.com/p/', 'T' );

		$this->assertSame( array( 'Oud Wood', 'Hawas' ), array_column( array_column( $node['itemListElement'], 'item' ), 'name' ) );
		$this->assertSame( array( 1, 2 ), array_column( $node['itemListElement'], 'position' ) );
		$this->assertSame( 2, $node['numberOfItems'] );
	}

	public function test_no_node_when_fewer_than_two_items_survive() {
		$saved = ItemList::save( 11, $this->input(), $this->person() );
		$this->assertNull( ItemList::node( $saved, '<h3>Hawas</h3>', 'https://example.com/p/', 'https://example.com/p/', 'T' ) );
		$this->assertNull( ItemList::node( null, $this->picks_html(), 'https://example.com/p/', 'https://example.com/p/', 'T' ) );
	}
}
