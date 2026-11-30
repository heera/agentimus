<?php
/**
 * save-list gives an agent's list its jump links, the way Save list in the editor
 * does for the owner. His ruling, 2026-11-30: the owner had to open every post an
 * agent saved a list on and add the heading ids by hand.
 *
 * It edits saved post content, so: only the chosen headings without an id; the post
 * byte-identical apart from those ids; saved as one revision through the same guarded
 * write edit-content uses; and when the ids cannot be written (the post is open in
 * the editor) the list is still saved, without jump links, and the answer says why.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Abilities\ListWriter;
use Agentimus\ItemList;
use Agentimus\ListDetect;
use Agentimus\Settings;

final class SaveListAnchorsDbTest extends DbTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function heading( $text, $level = 3, $id = '' ) {
		$attrs = 3 === $level ? array( 'level' => 3 ) : array();
		if ( '' !== $id ) {
			$attrs['anchor'] = $id;
		}
		$comment = $attrs ? ' ' . wp_json_encode( $attrs ) : '';
		$idattr  = '' !== $id ? ' id="' . $id . '"' : '';
		return "<!-- wp:heading{$comment} -->\n<h{$level} class=\"wp-block-heading\"{$idattr}><a href=\"https://example.org/{$text}\">{$text}</a></h{$level}>\n<!-- /wp:heading -->\n\n"
			. "<!-- wp:paragraph -->\n<p>About {$text} &amp; why “it” works \\ well.</p>\n<!-- /wp:paragraph -->\n\n";
	}

	private function post( $content ) {
		return (int) self::factory()->post->create(
			array(
				'post_title'   => 'Winter Picks',
				'post_status'  => 'publish',
				'post_content' => wp_slash( $content ),
			)
		);
	}

	private function picks( array $ids = array( '', '', '' ) ) {
		return "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">My picks</h2>\n<!-- /wp:heading -->\n\n"
			. $this->heading( 'Oud Wood', 3, $ids[0] ) . $this->heading( 'Layton', 3, $ids[1] ) . $this->heading( 'Hawas', 3, $ids[2] );
	}

	private function save( $post_id, array $headings = array( 1, 2, 3 ) ) {
		return ( new ListWriter( new Settings() ) )->save(
			array( 'post_id' => $post_id, 'headings' => $headings ),
			array( 'kind' => 'agent', 'name' => 'Test Agent', 'user_id' => get_current_user_id() )
		);
	}

	private function revisions( $post_id ) {
		return count( wp_get_post_revisions( $post_id ) );
	}

	public function test_the_chosen_headings_get_ids_and_every_item_a_jump_link() {
		$id     = $this->post( $this->picks() );
		$before = get_post( $id )->post_content;
		$revs   = $this->revisions( $id );

		$out = $this->save( $id );

		$this->assertNotWPError( $out );
		// ⭐ The answer SAYS the post changed: the agent who ran it noticed that
		// only the new ids gave it away (heera.it, 2026-11-30).
		$this->assertSame( 3, $out['ids_added'] );
		$this->assertStringContainsString( '3', $out['note'] );
		$this->assertStringContainsString( 'revision', $out['note'] );
		$after = get_post( $id )->post_content;
		$this->assertStringContainsString( '<!-- wp:heading {"level":3,"anchor":"oud-wood"} -->', $after );
		$this->assertStringContainsString( 'id="hawas"', $after );
		$this->assertStringNotContainsString( 'id="my-picks"', $after, 'A heading nobody chose is left alone.' );

		// Byte-identical apart from the ids.
		$strip = preg_replace( array( '/ id="[a-z0-9-]+"/', '/,"anchor":"[a-z0-9-]+"/' ), '', $after );
		$this->assertSame( $before, $strip );

		$this->assertSame( $revs + 1, $this->revisions( $id ), 'One saved change, with a revision to roll back to.' );

		$check = ItemList::reconcile( ItemList::get( $id ), do_blocks( $after ) );
		$this->assertSame( array( 'oud-wood', 'layton', 'hawas' ), array_column( $check, 'live_anchor' ) );
	}

	public function test_headings_that_already_have_ids_cause_no_post_save() {
		$id   = $this->post( $this->picks( array( 'a', 'b', 'c' ) ) );
		$revs = $this->revisions( $id );
		$was  = get_post( $id )->post_modified_gmt;

		$out = $this->save( $id );
		$this->assertNotWPError( $out );
		$this->assertSame( 0, $out['ids_added'] );
		$this->assertSame( '', $out['note'], 'Nothing happened to the post, so there is nothing to say.' );
		$this->assertSame( $revs, $this->revisions( $id ) );
		$this->assertSame( $was, get_post( $id )->post_modified_gmt );
		$this->assertSame( array( 'a', 'b', 'c' ), array_column( ItemList::get( $id )['items'], 'anchor' ) );
	}

	public function test_a_post_open_in_the_editor_keeps_its_content_and_the_answer_says_why() {
		$id     = $this->post( $this->picks() );
		$before = get_post( $id )->post_content;
		// Someone else has it open: their next autosave would undo our edit.
		$other = self::factory()->user->create( array( 'role' => 'editor', 'display_name' => 'Sam' ) );
		update_post_meta( $id, '_edit_lock', time() . ':' . $other );

		$out = $this->save( $id );

		$this->assertNotWPError( $out );
		$this->assertSame( $before, get_post( $id )->post_content );
		$this->assertSame( 0, $out['ids_added'] );
		$this->assertStringContainsString( 'Sam', $out['note'] );
		$this->assertSame( array( '', '', '' ), array_column( ItemList::get( $id )['items'], 'anchor' ), 'The list is still saved, without jump links.' );
	}

	public function test_a_refused_list_changes_nothing() {
		$id     = $this->post( $this->picks() );
		$before = get_post( $id )->post_content;

		$this->assertWPError( $this->save( $id, array( 1, 99 ) ) );
		$this->assertSame( $before, get_post( $id )->post_content );
		$this->assertNull( ItemList::get( $id ) );
	}

	public function test_the_headings_still_match_their_numbers_after_the_ids_are_added() {
		$id = $this->post( $this->picks() );
		$this->save( $id );
		$names = array_column( ListDetect::headings( do_blocks( get_post( $id )->post_content ) ), 'text' );
		$this->assertSame( array( 'My picks', 'Oud Wood', 'Layton', 'Hawas' ), $names );
	}
}
