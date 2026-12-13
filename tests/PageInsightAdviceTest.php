<?php
/**
 * Page Insight's advice: built from the page's own findings, most important
 * first, and never a finding of its own.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\PageInsight;
use PHPUnit\Framework\TestCase;

final class PageInsightAdviceTest extends TestCase {

	private function payload( array $over = array() ) {
		return array_replace_recursive(
			array(
				'post'   => array( 'public' => true, 'tracked' => true ),
				'google' => array( 'connected' => true, 'status' => 'found', 'row' => null ),
				'check'  => array(
					'checks'   => array(),
					'coverage' => array( 'measured' => false, 'state' => '', 'query' => '', 'detail' => '', 'setAside' => false ),
				),
				'aiGets' => array( 'descriptionOn' => true, 'descriptionOwn' => true ),
			),
			$over
		);
	}

	private function ids( array $advice ) {
		return array_map( static function ( $a ) { return $a['id']; }, $advice );
	}

	public function test_a_page_with_nothing_wrong_gets_no_advice() {
		$this->assertSame( array(), PageInsight::advice( $this->payload() ) );
	}

	public function test_the_order_is_issues_in_the_wild_then_content_suggestions() {
		$advice = PageInsight::advice(
			$this->payload(
				array(
					'google' => array( 'row' => array( 'verdict' => 'neutral', 'state' => 'Crawled - currently not indexed', 'noindex' => false, 'robotsBlocked' => false, 'healedAt' => 0 ) ),
					'check'  => array(
						'checks'   => array(
							array( 'id' => 'alt', 'label' => 'Images need alt text', 'status' => 'warn', 'detail' => '2 images' ),
							array( 'id' => 'words', 'label' => 'Thin content', 'status' => 'fail', 'detail' => '40 words' ),
							array( 'id' => 'headings', 'label' => 'Headings', 'status' => 'pass', 'detail' => '' ),
						),
						'coverage' => array( 'measured' => true, 'state' => 'missing', 'query' => 'laravel routes', 'detail' => 'Not on the page.' ),
					),
					'aiGets' => array( 'descriptionOwn' => false ),
				)
			)
		);

		$this->assertSame(
			array( 'google-not-indexed', 'coverage', 'check-words', 'check-alt', 'description' ),
			$this->ids( $advice )
		);
		$this->assertSame( 'Google says: “Crawled - currently not indexed”.', $advice[0]['detail'] );
		// Out on the internet = an issue. How it is written = a suggestion.
		$this->assertSame( array( 'bad', 'bad', 'tip', 'tip', 'tip' ), array_map( static function ( $a ) { return $a['tone']; }, $advice ) );
	}

	public function test_a_page_that_does_not_open_leads_the_list() {
		$advice = PageInsight::advice(
			$this->payload(
				array(
					'wild'   => array(
						array( 'id' => 'opens', 'group' => 'search', 'label' => 'The page opens', 'status' => 'fail', 'value' => 'HTTP 404', 'detail' => 'd' ),
						array( 'id' => 'ai-bots', 'group' => 'ai', 'label' => 'Read by AI bots', 'status' => 'warn', 'value' => '0', 'detail' => 'd' ),
					),
					'google' => array( 'row' => array( 'verdict' => 'neutral', 'state' => 'Not found (404)', 'noindex' => false, 'robotsBlocked' => false, 'healedAt' => 0 ) ),
				)
			)
		);

		// Reach that is merely low (no bot yet) is a fact, not a task.
		$this->assertSame( array( 'wild-opens', 'google-not-indexed' ), $this->ids( $advice ) );
		$this->assertSame( 'The page opens: HTTP 404', $advice[0]['title'] );
	}

	public function test_a_passing_check_is_never_advice() {
		$advice = PageInsight::advice(
			$this->payload( array( 'check' => array( 'checks' => array( array( 'id' => 'headings', 'label' => 'Headings', 'status' => 'pass', 'detail' => '' ) ) ) ) )
		);
		$this->assertSame( array(), $advice );
	}

	public function test_a_page_google_holds_gets_no_google_advice() {
		$advice = PageInsight::advice(
			$this->payload( array( 'google' => array( 'row' => array( 'verdict' => 'pass', 'state' => 'Submitted and indexed', 'noindex' => false, 'robotsBlocked' => false, 'healedAt' => 0 ) ) ) )
		);
		$this->assertSame( array(), $advice );
	}

	public function test_noindex_is_named_as_the_cause_not_as_not_indexed() {
		$advice = PageInsight::advice(
			$this->payload( array( 'google' => array( 'row' => array( 'verdict' => 'neutral', 'state' => 'Excluded by ‘noindex’ tag', 'noindex' => true, 'robotsBlocked' => false, 'healedAt' => 0 ) ) ) )
		);
		$this->assertSame( array( 'google-noindex' ), $this->ids( $advice ) );
	}

	public function test_a_page_that_answers_its_search_gets_no_coverage_advice() {
		$advice = PageInsight::advice(
			$this->payload( array( 'check' => array( 'coverage' => array( 'measured' => true, 'state' => 'answered', 'query' => 'x', 'detail' => 'd' ) ) ) )
		);
		$this->assertSame( array(), $advice );
	}

	public function test_a_scattered_answer_is_a_warning_not_a_failure() {
		$advice = PageInsight::advice(
			$this->payload( array( 'check' => array( 'coverage' => array( 'measured' => true, 'state' => 'scattered', 'query' => 'x', 'detail' => 'd' ) ) ) )
		);
		$this->assertSame( 'warn', $advice[0]['tone'] );
	}

	public function test_a_search_the_owner_set_aside_is_not_advice() {
		$advice = PageInsight::advice(
			$this->payload( array( 'check' => array( 'coverage' => array( 'measured' => true, 'state' => 'missing', 'query' => 'x', 'detail' => 'd', 'setAside' => true ) ) ) )
		);
		$this->assertSame( array(), $advice );
	}

	public function test_a_page_that_is_not_public_says_so_first() {
		$advice = PageInsight::advice( $this->payload( array( 'post' => array( 'public' => false ), 'aiGets' => array( 'descriptionOwn' => false ) ) ) );

		$this->assertSame( array( 'not-public' ), $this->ids( $advice ) );
	}

	/**
	 * "Edit page" opens the editor AT the thing to fix: each item names where.
	 */
	public function test_each_editable_item_names_where_in_the_editor_it_lives() {
		$advice = PageInsight::advice(
			$this->payload(
				array(
					'check'  => array(
						'checks'   => array( array( 'id' => 'reading_ease', 'label' => 'Low reading ease', 'status' => 'warn', 'detail' => '' ) ),
						'coverage' => array( 'measured' => true, 'state' => 'missing', 'query' => 'x', 'detail' => 'Not on the page.' ),
					),
					'aiGets' => array( 'descriptionOwn' => false ),
				)
			)
		);
		$where = array();
		foreach ( $advice as $a ) {
			$where[ $a['id'] ] = isset( $a['target'] ) ? $a['target'] : null;
		}
		$this->assertSame(
			array( 'coverage' => 'focus', 'check-reading_ease' => 'check:reading_ease', 'description' => 'description' ),
			$where
		);
	}
}
