<?php
/**
 * Page Insight's picker: a search finds pages by their TITLE and their ADDRESS,
 * never by words in the body.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Activity\Referrals;
use Agentimus\Activity\Table as HitTable;
use Agentimus\PageInsight;
use Agentimus\Search\Table as SearchTable;

final class PageInsightFindDbTest extends DbTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( HitTable::VERSION_OPTION );
		HitTable::install();
		delete_option( Referrals::VERSION_OPTION );
		Referrals::install();
		delete_option( SearchTable::VERSION_OPTION );
		SearchTable::install();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function post( $title, $slug, $content = 'Plain words.' ) {
		return (int) self::factory()->post->create(
			array( 'post_status' => 'publish', 'post_title' => $title, 'post_name' => $slug, 'post_content' => $content )
		);
	}

	private function found( $q ) {
		return array_map( 'intval', wp_list_pluck( PageInsight::find( $q ), 'id' ) );
	}

	public function test_a_search_matches_the_title_and_the_address_but_not_the_body() {
		$by_title = $this->post( 'Winter Oud Picks', 'winter-picks' );
		$by_slug  = $this->post( 'Scents For The Cold', 'best-oud-for-cold' );
		$by_body  = $this->post( 'Teach Your Agents', 'teach-your-agents', 'A loud cloud, and oud in the body.' );

		$found = $this->found( 'oud' );

		$this->assertContains( $by_title, $found );
		$this->assertContains( $by_slug, $found );
		$this->assertNotContains( $by_body, $found, 'A word in the body is not a match.' );
	}

	public function test_words_typed_with_spaces_match_an_address_written_with_hyphens() {
		$by_slug = $this->post( 'Scents For The Cold', 'best-oud-for-cold' );

		$this->assertContains( $by_slug, $this->found( 'oud for cold' ) );
	}

	public function test_a_title_match_comes_before_an_address_match() {
		$by_slug  = $this->post( 'Scents For The Cold', 'best-oud-for-cold' );
		$by_title = $this->post( 'Winter Oud Picks', 'winter-picks' );

		$found = $this->found( 'oud' );

		$this->assertLessThan( array_search( $by_slug, $found, true ), array_search( $by_title, $found, true ) );
	}

	public function test_a_percent_sign_is_a_character_not_a_wildcard() {
		$this->post( 'Winter Oud Picks', 'winter-picks' );

		$this->assertSame( array(), $this->found( '%' ) );
	}
}
