<?php
/**
 * ListDetect::detect() — does a post read as a list of items, and which ones?
 *
 * The clues are about how the page is BUILT, never its words, so they hold on any
 * site and in any language: a run of 3+ same-level headings nested under a parent
 * heading, headings that each link out, numbered headings, and a number in the
 * title that is a count (not a version). "The sections look alike" is NOT a clue:
 * every essay's sections look alike.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\ListDetect;
use PHPUnit\Framework\TestCase;

final class ListDetectTest extends TestCase {

	/** h3 items under a parent h2, each linking to its own page. */
	private function linked_picks( int $n = 5, string $level = 'h3' ): string {
		$html = '<h2>Why winter</h2><p>Intro words here.</p><h2>My picks</h2>';
		for ( $i = 1; $i <= $n; $i++ ) {
			$html .= "<{$level}><a href=\"https://example.org/item-{$i}\">Item {$i}</a></{$level}><p>Why I like item {$i}.</p>";
		}
		return $html . '<h2>That is it</h2><p>Bye.</p>';
	}

	private function names( array $found ): array {
		return array_column( $found['items'], 'name' );
	}

	/* -- What it finds ---------------------------------------------------- */

	public function test_linked_headings_under_a_parent_are_a_strong_list() {
		$found = ListDetect::detect( $this->linked_picks(), 'Winter Perfumes' );

		$this->assertSame( 'strong', $found['strength'] );
		$this->assertSame( 3, $found['level'] );
		$this->assertSame( array( 'Item 1', 'Item 2', 'Item 3', 'Item 4', 'Item 5' ), $this->names( $found ) );
		$this->assertSame( 'https://example.org/item-1', $found['items'][0]['link'] );
		$this->assertContains( 'linked', $found['clues'] );
		$this->assertContains( 'nested', $found['clues'] );
	}

	public function test_numbered_headings_at_the_top_level_are_only_a_hint() {
		$html  = '<h2>1. First point</h2><p>a</p><h2>2. Second point</h2><p>b</p><h2>3. Third point</h2><p>c</p>';
		$found = ListDetect::detect( $html, 'Some Essay' );

		$this->assertSame( 'hint', $found['strength'] );
		$this->assertSame( array( 'numbered' ), $found['clues'] );
		// The "1." is the list's numbering, not part of the item's name.
		$this->assertSame( array( 'First point', 'Second point', 'Third point' ), $this->names( $found ) );
	}

	public function test_a_title_count_that_matches_makes_a_nested_run_strong() {
		$html = '<h2>The list</h2>';
		foreach ( array( 'Alpha', 'Beta', 'Gamma', 'Delta' ) as $name ) {
			$html .= "<h3>{$name}</h3><p>Words.</p>";
		}
		$found = ListDetect::detect( $html, '4 Things I Use Daily' );

		$this->assertSame( 'strong', $found['strength'] );
		$this->assertContains( 'title-count', $found['clues'] );
	}

	public function test_numbered_or_linked_runs_drop_the_headings_that_are_not_items() {
		$html  = '<h2>1. One</h2><p>a</p><h2>2. Two</h2><p>b</p><h2>3. Three</h2><p>c</p><h2>Conclusion</h2><p>d</p>';
		$found = ListDetect::detect( $html, 'Essay' );
		$this->assertSame( array( 'One', 'Two', 'Three' ), $this->names( $found ) );
	}

	public function test_an_existing_heading_id_is_kept_as_the_items_anchor() {
		$html  = '<h2>Picks</h2><h3 id="first"><a href="https://example.org/1">One</a></h3>'
			. '<h3><a href="https://example.org/2">Two</a></h3><h3><a href="https://example.org/3">Three</a></h3>';
		$found = ListDetect::detect( $html, 'Picks' );

		$this->assertSame( 'first', $found['items'][0]['anchor'] );
		$this->assertSame( '', $found['items'][1]['anchor'] ); // Absent, never invented.
	}

	public function test_headings_inside_a_wrapper_block_are_still_seen() {
		// A Group/Columns block wraps its headings in a <div>.
		$found = ListDetect::detect( '<div class="wp-block-group">' . $this->linked_picks() . '</div>', 'Picks' );
		$this->assertSame( 'strong', $found['strength'] );
	}

	public function test_words_in_any_language_do_not_matter() {
		$html = '<h2>আমার পছন্দ</h2>';
		foreach ( array( 'প্রথম', 'দ্বিতীয়', 'তৃতীয়' ) as $i => $name ) {
			$html .= '<h3><a href="https://example.org/' . $i . '">' . $name . '</a></h3><p>লেখা</p>';
		}
		$found = ListDetect::detect( $html, 'শীতের সুগন্ধি' );

		$this->assertSame( 'strong', $found['strength'] );
		$this->assertSame( array( 'প্রথম', 'দ্বিতীয়', 'তৃতীয়' ), $this->names( $found ) );
	}

	public function test_a_link_to_a_spot_on_the_same_page_is_not_an_item_link() {
		$html = '<h2>Picks</h2>';
		for ( $i = 1; $i <= 3; $i++ ) {
			$html .= "<h3><a href=\"#item-{$i}\">Item {$i}</a></h3><p>x</p>";
		}
		$found = ListDetect::detect( $html, 'Picks' );

		$this->assertNotContains( 'linked', $found['clues'] ?? array() );
		$this->assertSame( '', $found['items'][0]['link'] ?? '' );
	}

	/* -- What it must NOT find ---------------------------------------------- */

	public function test_an_ordinary_essay_is_not_a_list() {
		// Plain top-level sections: alike in shape, but that is every article.
		$html = '<h2>The problem</h2><p>a b c</p><h2>What we tried</h2><p>a b c</p>'
			. '<h2>What worked</h2><p>a b c</p><h2>Final thoughts</h2><p>a b c</p>';
		$this->assertNull( ListDetect::detect( $html, 'An Essay' ) );
	}

	public function test_question_headings_are_an_faq_not_a_list() {
		$html = '<h2>Questions</h2><h3><a href="https://x.org/1">Is it free?</a></h3><p>Yes.</p>'
			. '<h3><a href="https://x.org/2">Does it work offline?</a></h3><p>No.</p>'
			. '<h3><a href="https://x.org/3">Can I export?</a></h3><p>Yes.</p>';
		$this->assertNull( ListDetect::detect( $html, 'FAQ' ) );
	}

	public function test_a_version_number_in_the_title_is_not_a_count() {
		$html = '<h2>Guide</h2><h3>Alpha</h3><p>a</p><h3>Beta</h3><p>b</p><h3>Gamma</h3><p>c</p>';
		foreach ( array( 'PHP 8.3 Features', 'Laravel 5.3 Notes', 'Part-3 Of The Series', 'Released In 2024' ) as $title ) {
			$found = ListDetect::detect( $html, $title );
			$this->assertNotContains( 'title-count', $found['clues'] ?? array(), $title );
		}
	}

	public function test_fewer_than_three_items_is_not_a_list() {
		$html = '<h2>Picks</h2><h3><a href="https://x.org/1">One</a></h3><h3><a href="https://x.org/2">Two</a></h3>';
		$this->assertNull( ListDetect::detect( $html, '2 Picks' ) );
	}

	public function test_a_higher_heading_splits_a_run() {
		// Two h3s, an h2, two more h3s: two runs of two, neither a list.
		$html = '<h2>A</h2><h3><a href="https://x.org/1">1</a></h3><h3><a href="https://x.org/2">2</a></h3>'
			. '<h2>B</h2><h3><a href="https://x.org/3">3</a></h3><h3><a href="https://x.org/4">4</a></h3>';
		$this->assertNull( ListDetect::detect( $html, 'Mixed' ) );
	}

	public function test_empty_or_unparseable_content_is_not_a_list() {
		$this->assertNull( ListDetect::detect( '', 'Anything' ) );
		$this->assertNull( ListDetect::detect( '<p>Just a paragraph.</p>', '10 Things' ) );
	}
}
