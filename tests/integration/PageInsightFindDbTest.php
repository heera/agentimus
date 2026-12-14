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

	private function referral( $post_id, $hits ) {
		global $wpdb;
		$wpdb->insert( Referrals::name(), array(
			'day'     => gmdate( 'Y-m-d' ),
			'source'  => 'chatgpt',
			'path'    => '/p-' . $post_id,
			'post_id' => $post_id,
			'hits'    => $hits,
		) ); // phpcs:ignore WordPress.DB
	}

	private function bot_reads( $post_id, $n ) {
		global $wpdb;
		for ( $i = 0; $i < $n; $i++ ) {
			$wpdb->insert( HitTable::name(), array(
				'endpoint' => 'page',
				'agent'    => 'GPTBot (OpenAI)',
				'ua'       => 'GPTBot/1.0',
				'verdict'  => 1,
				'refused'  => 0,
				'path'     => '',
				'post_id'  => $post_id,
				'hit_at'   => gmdate( 'Y-m-d H:i:s' ),
			) ); // phpcs:ignore WordPress.DB
		}
	}

	private function ids( array $out ) {
		return array_map( 'intval', wp_list_pluck( $out['pages'], 'id' ) );
	}

	/* -- The whole site, a screen at a time ---------------------------------- */

	public function test_every_published_page_is_reachable_a_screen_at_a_time() {
		$made = array();
		for ( $i = 0; $i < PageInsight::PER_PAGE + 5; $i++ ) {
			$made[] = $this->post( "Page $i", "page-$i" );
		}

		$one = PageInsight::browse( '' );
		$two = PageInsight::browse( '', array( 'page' => 2 ) );

		$this->assertSame( PageInsight::PER_PAGE + 5, $one['total'] );
		$this->assertCount( PageInsight::PER_PAGE, $one['pages'] );
		$this->assertCount( 5, $two['pages'] );
		$seen = array_merge( $this->ids( $one ), $this->ids( $two ) );
		sort( $seen );
		sort( $made );
		$this->assertSame( $made, $seen, 'Every page shows once across the two screens.' );
	}

	/* -- Every column orders the WHOLE list ----------------------------------- */

	public function test_from_ai_brings_up_a_page_the_busiest_list_would_never_reach() {
		// More bot-read pages than one screen holds, none sent readers by AI.
		for ( $i = 0; $i < PageInsight::PER_PAGE + 2; $i++ ) {
			$this->bot_reads( $this->post( "Busy $i", "busy-$i" ), 3 );
		}
		$quiet = $this->post( 'Quiet But Cited', 'quiet-but-cited' );
		$this->referral( $quiet, 7 );

		$this->assertNotContains( $quiet, $this->ids( PageInsight::browse( '' ) ), 'Busiest first: the quiet page is off the first screen.' );

		$by_ai = PageInsight::browse( '', array( 'sort' => 'ai', 'dir' => 'desc' ) );
		$this->assertSame( $quiet, $this->ids( $by_ai )[0] );
		$this->assertSame( 7, $by_ai['pages'][0]['ai'] );
		$this->assertSame( 'ai', $by_ai['sort'] );
	}

	public function test_title_orders_a_to_z_and_back() {
		$b = $this->post( 'Banana', 'banana' );
		$a = $this->post( 'Apple', 'apple' );
		$c = $this->post( 'Cherry', 'cherry' );

		$this->assertSame( array( $a, $b, $c ), $this->ids( PageInsight::browse( '', array( 'sort' => 'title', 'dir' => 'asc' ) ) ) );
		$this->assertSame( array( $c, $b, $a ), $this->ids( PageInsight::browse( '', array( 'sort' => 'title', 'dir' => 'desc' ) ) ) );
	}

	/* -- Filters narrow the whole list, and the count follows ----------------- */

	public function test_the_from_ai_filter_keeps_only_pages_ai_sent_readers_to() {
		$cited = $this->post( 'Cited', 'cited' );
		$this->referral( $cited, 2 );
		$this->bot_reads( $this->post( 'Only Bots', 'only-bots' ), 4 );
		$this->post( 'Nobody', 'nobody' );

		$out = PageInsight::browse( '', array( 'has' => 'ai' ) );

		$this->assertSame( array( $cited ), $this->ids( $out ) );
		$this->assertSame( 1, $out['total'] );
	}

	public function test_the_type_filter_keeps_one_type() {
		$this->post( 'A Post', 'a-post' );
		$page = (int) self::factory()->post->create( array( 'post_status' => 'publish', 'post_type' => 'page', 'post_title' => 'A Page' ) );

		$out = PageInsight::browse( '', array( 'type' => 'page' ) );

		$this->assertSame( array( $page ), $this->ids( $out ) );
		$this->assertContains( 'page', wp_list_pluck( $out['types'], 'slug' ), 'The filter offers the types it can narrow to.' );
	}

	public function test_an_unknown_sort_or_type_falls_back_instead_of_failing() {
		$id = $this->post( 'Only One', 'only-one' );

		$out = PageInsight::browse( '', array( 'sort' => 'post_title; DROP', 'type' => 'nope', 'has' => 'x' ) );

		$this->assertSame( array( $id ), $this->ids( $out ) );
		$this->assertSame( 'bots', $out['sort'] );
	}

	public function test_a_percent_sign_is_a_character_not_a_wildcard() {
		$this->post( 'Winter Oud Picks', 'winter-picks' );

		$this->assertSame( array(), $this->found( '%' ) );
	}
}
