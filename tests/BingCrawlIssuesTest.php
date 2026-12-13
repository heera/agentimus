<?php
/**
 * The pages Bing flags right now (GetCrawlIssues) — what the Bing card's
 * "Needs a look" lists. Pinned here: the parse, the storage cap, and the
 * grouping, whose one hard rule is that a redirect is never counted as a
 * problem.
 *
 * @package Agentimus\Tests
 */

use Agentimus\Bing\Client;
use Agentimus\Bing\Settings;
use Agentimus\Bing\Summary;
use PHPUnit\Framework\TestCase;

final class BingCrawlIssuesTest extends TestCase {

	protected function setUp(): void {
		_af_reset_options();
	}

	public function test_the_client_keeps_url_code_and_inbound_links() {
		// The shape the live API answered with on 2026-12-13.
		$GLOBALS['_af_http_queue'][] = array(
			'response' => array( 'code' => 200 ),
			'headers'  => array(),
			'body'     => json_encode( array( 'd' => array(
				array( '__type' => 'UrlWithCrawlIssues:#Microsoft.Bing.Webmaster.Api', 'HttpCode' => 404, 'InLinks' => 0, 'Issues' => 4, 'Url' => 'https://example.com/tag/video' ),
				array( '__type' => 'UrlWithCrawlIssues:#Microsoft.Bing.Webmaster.Api', 'HttpCode' => 301, 'InLinks' => 21, 'Issues' => 1, 'Url' => 'https://example.com' ),
				array( 'HttpCode' => 500, 'InLinks' => 3, 'Issues' => 8, 'Url' => '' ), // No address — nothing to list.
			) ) ),
		);

		$out = ( new Client() )->crawl_issues( 'key', 'https://example.com/' );

		$this->assertStringContainsString( 'GetCrawlIssues', $GLOBALS['_af_http_last']['url'] );
		$this->assertSame(
			array(
				array( 'url' => 'https://example.com/tag/video', 'code' => 404, 'inLinks' => 0 ),
				array( 'url' => 'https://example.com', 'code' => 301, 'inLinks' => 21 ),
			),
			$out['rows']
		);
	}

	public function test_a_refusal_from_bing_is_an_error_not_an_empty_list() {
		$GLOBALS['_af_http_queue'][] = array(
			'response' => array( 'code' => 400 ),
			'headers'  => array(),
			'body'     => '{"ErrorCode":3,"Message":"ERROR!!! InvalidApiKey"}',
		);

		$out = ( new Client() )->crawl_issues( 'key', 'https://example.com/' );

		$this->assertArrayNotHasKey( 'rows', $out, 'An empty list would read as "Bing flags nothing".' );
		$this->assertSame( 'ERROR!!! InvalidApiKey', $out['error'] );
	}

	public function test_redirects_get_their_own_fold_and_are_not_counted_as_problems() {
		$issues = Summary::crawl_issues(
			array(
				array( 'url' => 'https://example.com/old', 'code' => 301, 'inLinks' => 9 ),
				array( 'url' => 'https://example.com/temp', 'code' => 302, 'inLinks' => 0 ),
				array( 'url' => 'https://example.com/gone', 'code' => 404, 'inLinks' => 0 ),
				array( 'url' => 'https://example.com/removed', 'code' => 410, 'inLinks' => 4 ),
				array( 'url' => 'https://example.com/private', 'code' => 403, 'inLinks' => 0 ),
				array( 'url' => 'https://example.com/broken', 'code' => 503, 'inLinks' => 0 ),
				array( 'url' => 'https://example.com/odd', 'code' => 0, 'inLinks' => 0 ),
			),
			1765600000,
			7
		);

		$this->assertSame( 4, $issues['problems'], 'Two of the seven are redirects, and one was removed on purpose.' );
		$this->assertSame( 7, $issues['listed'] );
		$this->assertSame( 7, $issues['total'] );
		$this->assertSame( 1765600000, $issues['at'] );

		// Problems first, in reading order; the redirect fold last.
		$this->assertSame(
			array( 'not-found', 'refused', 'server', 'other', 'gone', 'redirect' ),
			array_column( $issues['groups'], 'key' )
		);
		$by_key = array_column( $issues['groups'], null, 'key' );
		$this->assertFalse( $by_key['redirect']['problem'] );
		$this->assertSame( 2, $by_key['redirect']['count'] );
		$this->assertTrue( $by_key['not-found']['problem'] );
		$this->assertSame( array( 'https://example.com/gone' ), array_column( $by_key['not-found']['rows'], 'url' ) );
		// 410 is the owner saying "gone on purpose" — his ruling, 2026-12-13.
		$this->assertSame( array( 'https://example.com/removed' ), array_column( $by_key['gone']['rows'], 'url' ) );
		$this->assertFalse( $by_key['gone']['problem'] );
	}

	// ── What the site answers TODAY ─────────────────────────────────────────

	public function test_a_page_that_answers_fine_today_is_not_a_problem() {
		// The live case, 2026-12-13: Bing said 404 for both; one had been
		// answering 200 for five weeks.
		$issues = Summary::crawl_issues(
			array(
				array( 'url' => 'https://example.com/category/wordpress', 'code' => 404, 'inLinks' => 0, 'now' => 200, 'nowAt' => 1765600000 ),
				array( 'url' => 'https://example.com/tag/video', 'code' => 404, 'inLinks' => 0, 'now' => 404, 'nowAt' => 1765600000 ),
			),
			1765600000,
			2
		);

		$this->assertSame( 1, $issues['problems'], 'Only the page that is still missing needs a look.' );
		$by_key = array_column( $issues['groups'], null, 'key' );
		$this->assertSame( array( 'https://example.com/tag/video' ), array_column( $by_key['not-found']['rows'], 'url' ) );
		$this->assertSame( array( 'https://example.com/category/wordpress' ), array_column( $by_key['healed']['rows'], 'url' ) );
		$this->assertFalse( $by_key['healed']['problem'] );
		// Both facts travel: what Bing last got, and what the site says now.
		$this->assertSame( 404, $by_key['healed']['rows'][0]['code'] );
		$this->assertSame( 200, $by_key['healed']['rows'][0]['now'] );
	}

	public function test_a_page_that_now_redirects_is_healed_too() {
		$issues = Summary::crawl_issues(
			array( array( 'url' => 'https://example.com/moved', 'code' => 404, 'inLinks' => 0, 'now' => 301, 'nowAt' => 1 ) ),
			1,
			1
		);

		$this->assertSame( 0, $issues['problems'] );
		$this->assertSame( array( 'healed' ), array_column( $issues['groups'], 'key' ) );
	}

	public function test_todays_error_decides_the_fold_when_it_differs_from_bings() {
		// Bing last saw "not found"; today the server itself is failing.
		$issues = Summary::crawl_issues(
			array( array( 'url' => 'https://example.com/a', 'code' => 404, 'inLinks' => 0, 'now' => 503, 'nowAt' => 1 ) ),
			1,
			1
		);

		$this->assertSame( array( 'server' ), array_column( $issues['groups'], 'key' ) );
		$this->assertSame( 1, $issues['problems'] );
	}

	public function test_an_unanswered_ask_leaves_bings_word_standing() {
		// now = 0: the site could not be asked. That is not "fixed".
		$issues = Summary::crawl_issues(
			array( array( 'url' => 'https://example.com/a', 'code' => 404, 'inLinks' => 0, 'now' => 0, 'nowAt' => 1 ) ),
			1,
			1
		);

		$this->assertSame( array( 'not-found' ), array_column( $issues['groups'], 'key' ) );
		$this->assertSame( 1, $issues['problems'] );
	}

	private function answer( int $code, string $location = '' ): array {
		return array( 'response' => array( 'code' => $code ), 'body' => '', 'headers' => $location ? array( 'location' => $location ) : array() );
	}

	public function test_the_site_asks_its_own_flagged_pages_and_no_other_host() {
		$GLOBALS['_af_home']       = 'https://example.com';
		$GLOBALS['_af_http_queue'] = array(
			$this->answer( 200 ),
			new \WP_Error( 'http_request_failed', 'timed out' ),
		);

		$rows = \Agentimus\Bing\SiteAnswer::annotate(
			array(
				array( 'url' => 'https://example.com/fixed', 'code' => 404, 'inLinks' => 0 ),
				array( 'url' => 'https://example.com/unreachable', 'code' => 404, 'inLinks' => 0 ),
				array( 'url' => 'https://elsewhere.example/x', 'code' => 404, 'inLinks' => 0 ),
			),
			array()
		);

		$this->assertSame( 200, $rows[0]['now'] );
		$this->assertSame( 200, $rows[0]['final'] );
		$this->assertSame( '', $rows[0]['to'] );
		$this->assertGreaterThan( 0, $rows[0]['nowAt'] );
		$this->assertSame( 0, $rows[1]['now'], 'A failed ask is "not known", never "fine".' );
		// Another host is never requested from this server.
		$this->assertSame( 0, $rows[2]['now'] );
		$this->assertSame( array(), $GLOBALS['_af_http_queue'], 'Exactly two requests left the server.' );
		$this->assertSame( 'https://example.com/unreachable', $GLOBALS['_af_http_last']['url'], 'Asked exactly as Bing holds it — no cache-busting.' );
		$this->assertSame( 0, $GLOBALS['_af_http_last']['args']['redirection'] );
	}

	public function test_a_redirect_is_followed_to_where_it_lands() {
		// The live case, 2026-12-13: Bing listed /tag/facebook-share as a 301.
		// It redirects to the slashed address — which is a 404.
		$GLOBALS['_af_home']       = 'https://example.com';
		$GLOBALS['_af_http_queue'] = array(
			$this->answer( 301, '/tag/facebook-share/' ),
			$this->answer( 404 ),
		);

		$rows = \Agentimus\Bing\SiteAnswer::annotate(
			array( array( 'url' => 'https://example.com/tag/facebook-share', 'code' => 301, 'inLinks' => 0 ) ),
			array()
		);

		$this->assertSame( 301, $rows[0]['now'] );
		$this->assertSame( 404, $rows[0]['final'] );
		$this->assertSame( 'https://example.com/tag/facebook-share/', $rows[0]['to'] );

		$issues = Summary::crawl_issues( $rows, 1, 1 );
		$this->assertSame( 1, $issues['problems'], 'A redirect that lands on a missing page is a missing page.' );
		$this->assertSame( array( 'not-found' ), array_column( $issues['groups'], 'key' ) );
	}

	public function test_a_redirect_that_lands_on_a_working_page_stays_quiet() {
		$GLOBALS['_af_home']       = 'https://example.com';
		$GLOBALS['_af_http_queue'] = array(
			$this->answer( 301, 'https://example.com/post/' ),
			$this->answer( 200 ),
		);

		$rows = \Agentimus\Bing\SiteAnswer::annotate(
			array( array( 'url' => 'http://example.com/post', 'code' => 301, 'inLinks' => 3 ) ),
			array()
		);
		$issues = Summary::crawl_issues( $rows, 1, 1 );

		$this->assertSame( 200, $rows[0]['final'] );
		$this->assertSame( 0, $issues['problems'] );
		$this->assertSame( array( 'redirect' ), array_column( $issues['groups'], 'key' ) );
	}

	public function test_a_redirect_that_leaves_the_site_is_reported_but_never_requested() {
		$GLOBALS['_af_home']       = 'https://example.com';
		$GLOBALS['_af_http_queue'] = array( $this->answer( 302, 'https://elsewhere.example/landing' ) );

		$rows = \Agentimus\Bing\SiteAnswer::annotate(
			array( array( 'url' => 'https://example.com/out', 'code' => 302, 'inLinks' => 0 ) ),
			array()
		);

		$this->assertSame( array(), $GLOBALS['_af_http_queue'] );
		$this->assertSame( 'https://example.com/out', $GLOBALS['_af_http_last']['url'], 'The other site was not asked.' );
		$this->assertSame( 'https://elsewhere.example/landing', $rows[0]['to'] );
		$this->assertSame( 0, $rows[0]['final'], 'Where it lands is not known — and not claimed.' );
		// Unknown landing: Bing's word (a redirect) stands.
		$this->assertSame( array( 'redirect' ), array_column( Summary::crawl_issues( $rows, 1, 1 )['groups'], 'key' ) );
	}

	public function test_a_redirect_loop_gives_up_without_an_answer() {
		$GLOBALS['_af_home']       = 'https://example.com';
		$GLOBALS['_af_http_queue'] = array_fill( 0, 1 + \Agentimus\Bing\SiteAnswer::MAX_HOPS, $this->answer( 301, '/loop' ) );

		$rows = \Agentimus\Bing\SiteAnswer::annotate(
			array( array( 'url' => 'https://example.com/loop', 'code' => 301, 'inLinks' => 0 ) ),
			array()
		);

		$this->assertSame( array(), $GLOBALS['_af_http_queue'], 'Followed up to the hop limit, then stopped.' );
		$this->assertSame( 0, $rows[0]['final'] );
	}

	public function test_pages_bing_reports_an_error_for_are_asked_before_redirects() {
		$GLOBALS['_af_home'] = 'https://example.com';
		$budget              = \Agentimus\Bing\SiteAnswer::BUDGET;

		$fresh = array();
		for ( $i = 0; $i < $budget; $i++ ) {
			$fresh[] = array( 'url' => 'https://example.com/r' . $i, 'code' => 301, 'inLinks' => 9 );
		}
		$fresh[] = array( 'url' => 'https://example.com/gone', 'code' => 404, 'inLinks' => 0 ); // Bing sent it last.
		$GLOBALS['_af_http_queue'] = array( $this->answer( 404 ) ); // Everything after answers 200.

		$rows = \Agentimus\Bing\SiteAnswer::annotate( $fresh, array() );

		$this->assertSame( 404, $rows[ $budget ]['now'], 'The broken page was asked first, inside the budget.' );
		$this->assertSame( 0, $rows[ $budget - 1 ]['nowAt'], 'One redirect waited for the next poll instead.' );
	}

	public function test_pages_past_the_budget_keep_their_last_answer_and_go_first_next_time() {
		$GLOBALS['_af_home'] = 'https://example.com';
		$budget              = \Agentimus\Bing\SiteAnswer::BUDGET;

		$fresh    = array();
		$previous = array();
		for ( $i = 0; $i < $budget + 2; $i++ ) {
			$url     = 'https://example.com/p' . $i;
			$fresh[] = array( 'url' => $url, 'code' => 404, 'inLinks' => 0 );
			// The first two were asked long ago; the rest a moment ago.
			$previous[] = array( 'url' => $url, 'code' => 404, 'inLinks' => 0, 'now' => 404, 'nowAt' => $i < 2 ? 100 : 5000 + $i );
		}
		// Every ask this round answers 200.
		$GLOBALS['_af_http_queue'] = array_fill( 0, $budget, array( 'response' => array( 'code' => 200 ), 'body' => '', 'headers' => array() ) );

		$rows = \Agentimus\Bing\SiteAnswer::annotate( $fresh, $previous );

		$this->assertSame( array(), $GLOBALS['_af_http_queue'], 'The budget is the most that is asked in one poll.' );
		$this->assertSame( 200, $rows[0]['now'], 'The longest-waiting page was asked.' );
		$this->assertSame( 200, $rows[1]['now'] );
		// The two asked most recently waited their turn and kept their answer.
		$this->assertSame( 404, $rows[ $budget + 1 ]['now'] );
		$this->assertSame( 5000 + $budget + 1, $rows[ $budget + 1 ]['nowAt'] );
	}

	public function test_an_old_answer_is_dropped_when_bing_changes_its_verdict() {
		$GLOBALS['_af_home']       = 'https://example.com';
		$GLOBALS['_af_http_queue'] = array( new \WP_Error( 'http_request_failed', 'timed out' ) );

		$rows = \Agentimus\Bing\SiteAnswer::annotate(
			array( array( 'url' => 'https://example.com/a', 'code' => 500, 'inLinks' => 0 ) ),
			array( array( 'url' => 'https://example.com/a', 'code' => 404, 'inLinks' => 0, 'now' => 200, 'nowAt' => 100 ) )
		);

		$this->assertSame( 0, $rows[0]['now'], 'A 200 that answered a different report must not excuse this one.' );
	}

	public function test_an_answer_stored_before_redirects_were_followed_still_counts() {
		// Found live, 2026-12-13: rows asked by the previous build carry `now`
		// but no `final`. Carried into the next poll they came out as final = 0,
		// and a page answering 200 was filed back under "not found".
		$recent = time();
		$issues = Summary::crawl_issues(
			array( array( 'url' => 'https://example.com/category/wordpress', 'code' => 404, 'inLinks' => 0, 'now' => 200, 'final' => 0, 'to' => '', 'nowAt' => $recent ) ),
			1,
			1
		);

		$this->assertSame( array( 'healed' ), array_column( $issues['groups'], 'key' ), 'No redirect was involved, so where it lands IS what it answered.' );
		$this->assertSame( 0, $issues['problems'] );
		$this->assertSame( 200, $issues['groups'][0]['rows'][0]['final'] );
	}

	public function test_most_linked_pages_lead_a_fold() {
		$issues = Summary::crawl_issues(
			array(
				array( 'url' => 'https://example.com/a', 'code' => 404, 'inLinks' => 0 ),
				array( 'url' => 'https://example.com/b', 'code' => 404, 'inLinks' => 4 ),
			),
			1,
			2
		);

		$this->assertSame( array( 'https://example.com/b', 'https://example.com/a' ), array_column( $issues['groups'][0]['rows'], 'url' ) );
	}

	public function test_a_redirect_that_lands_on_a_410_is_removed_on_purpose_not_a_problem() {
		// The live case: http://…/bootstrap-3-delete-confirm-dialog → https → 410.
		$issues = Summary::crawl_issues(
			array( array( 'url' => 'http://example.com/old', 'code' => 301, 'inLinks' => 5, 'now' => 301, 'final' => 410, 'to' => 'https://example.com/old', 'nowAt' => 1 ) ),
			1,
			1
		);

		$this->assertSame( array( 'gone' ), array_column( $issues['groups'], 'key' ) );
		$this->assertSame( 0, $issues['problems'] );
		$this->assertSame( 5, $issues['groups'][0]['rows'][0]['inLinks'], 'The links still pointing at it stay visible.' );
	}

	public function test_an_empty_group_is_left_out_and_a_never_fetched_list_says_so() {
		$issues = Summary::crawl_issues( array(), 0, 0 );

		$this->assertSame( array(), $issues['groups'] );
		$this->assertSame( 0, $issues['problems'] );
		$this->assertSame( 0, $issues['at'], '0 = never fetched: the card must not read this as "nothing flagged".' );
	}

	public function test_the_storage_cap_drops_redirects_before_broken_pages() {
		$rows = array();
		for ( $i = 0; $i < Settings::CRAWL_ISSUES_CAP + 40; $i++ ) {
			$rows[] = array( 'url' => 'https://example.com/r' . $i, 'code' => 301, 'inLinks' => 50 );
		}
		// Bing sent the broken pages LAST, with no links pointing at them.
		$rows[] = array( 'url' => 'https://example.com/gone-a', 'code' => 404, 'inLinks' => 0 );
		$rows[] = array( 'url' => 'https://example.com/gone-b', 'code' => 500, 'inLinks' => 0 );

		$settings = new Settings();
		$settings->record_crawl_issues( $rows );

		$stored = (array) $settings->get( 'crawl_issues' );
		$this->assertCount( Settings::CRAWL_ISSUES_CAP, $stored );
		$this->assertSame( Settings::CRAWL_ISSUES_CAP + 42, $settings->get( 'crawl_issues_total' ) );
		$this->assertGreaterThan( 0, $settings->get( 'crawl_issues_at' ) );

		$issues = Summary::crawl_issues( $stored, 1, (int) $settings->get( 'crawl_issues_total' ) );
		$this->assertSame( 2, $issues['problems'], 'The two broken pages must survive the cap.' );
		$this->assertSame( Settings::CRAWL_ISSUES_CAP + 42, $issues['total'], 'The card can say the list was cut.' );
	}

	public function test_disconnecting_forgets_the_list() {
		$settings = new Settings();
		$settings->connect( 'plain-api-key-123', 'https://example.com/' );
		$settings->record_crawl_issues( array( array( 'url' => 'https://example.com/gone', 'code' => 404, 'inLinks' => 0 ) ) );

		$settings->disconnect();

		$this->assertSame( array(), $settings->get( 'crawl_issues' ) );
		$this->assertSame( 0, $settings->get( 'crawl_issues_at' ) );
	}
}
