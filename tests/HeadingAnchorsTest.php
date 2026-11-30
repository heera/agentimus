<?php
/**
 * HeadingAnchors::add(): give chosen headings an id in a post's SAVED content,
 * the way the block editor's "HTML anchor" field does, so save-list can give an
 * agent's list the jump links the owner's Save list gives theirs.
 *
 * It changes saved post content, so the rules are strict:
 *   - only the chosen headings, only those without an id, nothing else in the post;
 *   - a heading block gets the anchor in BOTH places the editor keeps it (the block
 *     comment and the tag), or the editor reports the block as broken;
 *   - a heading inside any other block is left alone (its block would no longer
 *     match its own saved markup); classic content has no blocks, so its tag is safe;
 *   - an id is never reused.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\HeadingAnchors;
use PHPUnit\Framework\TestCase;

final class HeadingAnchorsTest extends TestCase {

	private function target( int $index, int $level, string $text ): array {
		return array( 'index' => $index, 'level' => $level, 'text' => $text );
	}

	/** The content with every anchor this class adds taken back out. */
	private function without_anchors( string $html ): string {
		$html = (string) preg_replace( '/ id="[a-z0-9-]+"/', '', $html );
		$html = (string) preg_replace( '/,"anchor":"[a-z0-9-]+"/', '', $html );
		return (string) preg_replace( '/ \{"anchor":"[a-z0-9-]+"\}/', '', $html );
	}

	public function test_a_heading_block_gets_the_anchor_in_its_comment_and_its_tag() {
		$html = "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\"><a href=\"https://x.org/1\">Oud Wood</a></h3>\n<!-- /wp:heading -->";
		$out  = HeadingAnchors::add( $html, array( $this->target( 0, 3, 'Oud Wood' ) ) );

		$this->assertSame( array( 0 => 'oud-wood' ), $out['anchors'] );
		$this->assertStringContainsString( '<!-- wp:heading {"level":3,"anchor":"oud-wood"} -->', $out['content'] );
		$this->assertStringContainsString( '<h3 class="wp-block-heading" id="oud-wood">', $out['content'] );
	}

	public function test_a_level_two_block_with_no_attributes_gains_them() {
		$html = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Layton</h2>\n<!-- /wp:heading -->";
		$out  = HeadingAnchors::add( $html, array( $this->target( 0, 2, 'Layton' ) ) );
		$this->assertStringContainsString( '<!-- wp:heading {"anchor":"layton"} -->', $out['content'] );
		$this->assertStringContainsString( '<h2 class="wp-block-heading" id="layton">', $out['content'] );
	}

	public function test_classic_content_gets_the_id_on_its_tag() {
		$out = HeadingAnchors::add( "<p>Intro</p>\n<h3>Hawas</h3>\n<p>Text</p>", array( $this->target( 0, 3, 'Hawas' ) ) );
		$this->assertSame( "<p>Intro</p>\n<h3 id=\"hawas\">Hawas</h3>\n<p>Text</p>", $out['content'] );
	}

	public function test_nothing_but_the_anchors_changes() {
		$html = "<!-- wp:paragraph -->\n<p>Intro &amp; more “quotes” \\ slash</p>\n<!-- /wp:paragraph -->\n\n"
			. "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">1. Oud Wood</h3>\n<!-- /wp:heading -->\n\n"
			. "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">2. Layton</h3>\n<!-- /wp:heading -->\n\n"
			. "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">That's it</h2>\n<!-- /wp:heading -->";
		$out = HeadingAnchors::add( $html, array( $this->target( 0, 3, '1. Oud Wood' ), $this->target( 1, 3, '2. Layton' ) ) );

		$this->assertSame( array( 0 => 'oud-wood', 1 => 'layton' ), $out['anchors'], 'The list number is not part of the id.' );
		$this->assertSame( $html, $this->without_anchors( $out['content'] ) );
		$this->assertStringNotContainsString( 'thats-it', $out['content'], 'A heading nobody chose is left alone.' );
	}

	public function test_a_heading_inside_another_block_is_left_alone() {
		$html = "<!-- wp:html -->\n<h3>Oud Wood</h3>\n<!-- /wp:html -->";
		$out  = HeadingAnchors::add( $html, array( $this->target( 0, 3, 'Oud Wood' ) ) );
		$this->assertSame( $html, $out['content'] );
		$this->assertSame( array(), $out['anchors'] );
	}

	public function test_a_heading_that_already_has_an_id_is_left_alone() {
		$html = "<!-- wp:heading {\"level\":3,\"anchor\":\"mine\"} -->\n<h3 class=\"wp-block-heading\" id=\"mine\">Oud Wood</h3>\n<!-- /wp:heading -->";
		$out  = HeadingAnchors::add( $html, array( $this->target( 0, 3, 'Oud Wood' ) ) );
		$this->assertSame( $html, $out['content'] );
	}

	public function test_a_target_not_in_the_saved_content_is_skipped() {
		// A heading drawn by a reusable block or a dynamic block lives elsewhere.
		$out = HeadingAnchors::add( '<h3>Layton</h3>', array( $this->target( 0, 3, 'Oud Wood' ) ) );
		$this->assertSame( '<h3>Layton</h3>', $out['content'] );
		$this->assertSame( array(), $out['anchors'] );
	}

	public function test_ids_are_never_reused() {
		$html = '<h2 id="oud-wood">Intro</h2><h3>Oud Wood</h3><h3>Oud Wood</h3>';
		$out  = HeadingAnchors::add( $html, array( $this->target( 1, 3, 'Oud Wood' ), $this->target( 2, 3, 'Oud Wood' ) ) );
		$this->assertSame( array( 1 => 'oud-wood-2', 2 => 'oud-wood-3' ), $out['anchors'] );
	}

	public function test_a_name_with_no_latin_letters_gets_a_numbered_id() {
		$out = HeadingAnchors::add( '<h3>প্রথম</h3><h3>দ্বিতীয়</h3>', array( $this->target( 0, 3, 'প্রথম' ), $this->target( 1, 3, 'দ্বিতীয়' ) ) );
		$this->assertSame( array( 0 => 'item-1', 1 => 'item-2' ), $out['anchors'] );
	}

	public function test_accents_are_kept_readable() {
		$out = HeadingAnchors::add( '<h3>Jovoy Paris Psychédélique</h3>', array( $this->target( 0, 3, 'Jovoy Paris Psychédélique' ) ) );
		$this->assertSame( array( 0 => 'jovoy-paris-psychedelique' ), $out['anchors'] );
	}
}
