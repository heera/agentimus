<?php
/**
 * Page Insight's in-the-wild rows: each a measured fact, or said to be
 * unmeasured. Never a score, never a zero for something nobody measured.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\PageInsight;
use PHPUnit\Framework\TestCase;

final class PageInsightWildTest extends TestCase {

	private function payload( array $over = array() ) {
		return array_replace_recursive(
			array(
				'post'      => array( 'public' => true ),
				'live'      => array( 'page' => 200, 'pageTo' => '', 'markdown' => 200, 'at' => 1 ),
				'google'    => array( 'connected' => true, 'row' => array( 'verdict' => 'pass', 'state' => 'Submitted and indexed', 'healedAt' => 0 ) ),
				'bing'      => array( 'connected' => true, 'issue' => null, 'issuesAt' => 5 ),
				'ranking'   => array(
					array( 'engine' => 'Google', 'source' => 'google', 'clicks' => 12, 'impressions' => 400, 'position' => 6.4, 'searches' => 9, 'queries' => array() ),
				),
				'links'     => 3,
				'aiGets'    => array( 'markdownUrl' => 'https://example.test/a.md' ),
				'traffic'   => array( 'recording' => true, 'window' => 30, 'bots' => array( 'total' => 7, 'byBot' => array( array(), array() ), 'more' => 1 ), 'ai' => array( 'total' => 0 ) ),
				'citations' => array( 'tracked' => true, 'answers' => 2, 'total' => 40 ),
				'check'     => array( 'coverage' => array( 'measured' => true, 'state' => 'answered', 'label' => 'Answered', 'query' => 'q', 'detail' => 'd' ) ),
			),
			$over
		);
	}

	private function by_id( array $rows ) {
		$out = array();
		foreach ( $rows as $r ) {
			$out[ $r['id'] ] = $r;
		}
		return $out;
	}

	public function test_a_healthy_page_reports_each_fact_with_its_number() {
		$rows = $this->by_id( PageInsight::wild( $this->payload() ) );

		$this->assertSame( array( 'pass', 'HTTP 200' ), array( $rows['opens']['status'], $rows['opens']['value'] ) );
		$this->assertSame( 'Indexed', $rows['google']['value'] );
		$this->assertSame( 'Not flagged', $rows['bing']['value'] );
		$this->assertSame( array( 'pass', 'Position 6.4' ), array( $rows['rank-google']['status'], $rows['rank-google']['value'] ) );
		$this->assertSame( '3', $rows['links']['value'] );
		$this->assertSame( 'pass', $rows['ai-copy']['status'] );
		$this->assertSame( array( 'pass', '7' ), array( $rows['ai-bots']['status'], $rows['ai-bots']['value'] ) );
		$this->assertStringContainsString( '3 different bots', $rows['ai-bots']['detail'] );
		// Nobody was sent: a real zero, and it is said as one.
		$this->assertSame( array( 'warn', '0' ), array( $rows['ai-sent']['status'], $rows['ai-sent']['value'] ) );
		$this->assertSame( '2', $rows['ai-cited']['value'] );
		$this->assertSame( 'pass', $rows['ai-answers']['status'] );
	}

	public function test_rows_are_grouped_as_search_and_ai_and_none_carries_a_score() {
		$rows = PageInsight::wild( $this->payload() );

		$this->assertSame( array( 'search', 'ai' ), array_values( array_unique( array_map( static function ( $r ) { return $r['group']; }, $rows ) ) ) );
		foreach ( $rows as $r ) {
			$this->assertSame( array( 'id', 'group', 'label', 'status', 'value', 'detail' ), array_keys( $r ) );
		}
	}

	public function test_a_rank_past_page_one_is_not_a_pass() {
		$on_two   = $this->by_id( PageInsight::wild( $this->payload( array( 'ranking' => array( array( 'position' => 14.2 ) ) ) ) ) );
		$far_back = $this->by_id( PageInsight::wild( $this->payload( array( 'ranking' => array( array( 'position' => 48.0 ) ) ) ) ) );

		$this->assertSame( 'warn', $on_two['rank-google']['status'] );
		$this->assertSame( 'fail', $far_back['rank-google']['status'] );
	}

	public function test_an_engine_that_is_not_connected_is_unmeasured_not_unranked() {
		$payload            = $this->payload( array( 'bing' => array( 'connected' => false ), 'google' => array( 'connected' => false ) ) );
		$payload['ranking'] = array(); // Replaced outright: a recursive merge would keep Google's row.
		$rows               = $this->by_id( PageInsight::wild( $payload ) );

		foreach ( array( 'google', 'bing', 'rank-google', 'rank-bing' ) as $id ) {
			$this->assertSame( 'unmeasured', $rows[ $id ]['status'], $id );
		}
	}

	public function test_a_connected_engine_that_reported_nothing_says_no_searches() {
		$rows = $this->by_id( PageInsight::wild( $this->payload() ) );

		// Bing is connected but reported no search for this page.
		$this->assertSame( array( 'warn', 'No searches' ), array( $rows['rank-bing']['status'], $rows['rank-bing']['value'] ) );
	}

	public function test_a_page_that_answers_404_fails_and_a_redirect_warns() {
		$gone  = $this->by_id( PageInsight::wild( $this->payload( array( 'live' => array( 'page' => 404 ) ) ) ) );
		$moved = $this->by_id( PageInsight::wild( $this->payload( array( 'live' => array( 'page' => 301, 'pageTo' => 'https://other.test/' ) ) ) ) );

		$this->assertSame( array( 'fail', 'HTTP 404' ), array( $gone['opens']['status'], $gone['opens']['value'] ) );
		$this->assertSame( 'warn', $moved['opens']['status'] );
		$this->assertStringContainsString( 'https://other.test/', $moved['opens']['detail'] );
	}

	public function test_a_fetch_that_got_no_answer_is_unmeasured() {
		$rows = $this->by_id( PageInsight::wild( $this->payload( array( 'live' => array( 'page' => 0, 'markdown' => 0 ) ) ) ) );

		$this->assertSame( 'unmeasured', $rows['opens']['status'] );
		$this->assertSame( 'unmeasured', $rows['ai-copy']['status'] );
	}

	public function test_bing_flags_only_a_page_that_still_fails() {
		$flagged = $this->by_id( PageInsight::wild( $this->payload( array( 'bing' => array( 'issue' => array( 'code' => 404, 'now' => 404 ) ) ) ) ) );
		$healed  = $this->by_id( PageInsight::wild( $this->payload( array( 'bing' => array( 'issue' => array( 'code' => 404, 'now' => 200 ) ) ) ) ) );

		$this->assertSame( array( 'fail', 'HTTP 404' ), array( $flagged['bing']['status'], $flagged['bing']['value'] ) );
		$this->assertSame( 'pass', $healed['bing']['status'] );
	}

	public function test_traffic_that_is_not_recorded_and_citations_never_checked_are_unmeasured() {
		$rows = $this->by_id( PageInsight::wild( $this->payload( array( 'traffic' => array( 'recording' => false ), 'citations' => array( 'tracked' => false ) ) ) ) );

		foreach ( array( 'ai-bots', 'ai-sent', 'ai-cited' ) as $id ) {
			$this->assertSame( 'unmeasured', $rows[ $id ]['status'], $id );
		}
	}

	public function test_a_page_that_is_not_public_has_no_rows() {
		$this->assertSame( array(), PageInsight::wild( $this->payload( array( 'post' => array( 'public' => false ) ) ) ) );
	}

	public function test_bing_issue_matches_the_page_whatever_the_scheme_or_slash() {
		$rows = array( array( 'url' => 'http://www.example.test/a-post', 'code' => 404, 'now' => 404, 'final' => 0 ) );

		$this->assertSame( array( 'code' => 404, 'now' => 404 ), PageInsight::bing_issue( 'https://example.test/a-post/', $rows ) );
		$this->assertNull( PageInsight::bing_issue( 'https://example.test/another/', $rows ) );
	}
}
