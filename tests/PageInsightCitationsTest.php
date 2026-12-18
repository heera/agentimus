<?php
/**
 * Page Insight's "AI answers that cited this page" counts THIS page only.
 *
 * The saved answers keep their cited sources as JSON. A plain substring
 * search for the page's address counted the homepage ("example.com") on
 * every answer that cited any page of the site, "/foo" on "/foo-bar/", and
 * "example.com" on "notexample.com".
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\PageInsight;
use PHPUnit\Framework\TestCase;

final class PageInsightCitationsTest extends TestCase {

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
	}

	/**
	 * A stand-in for the visibility table: rows of saved answers, and just
	 * enough SQL to answer the queries citations() sends (LIKE '%x%', and the
	 * GROUP BY provider form).
	 *
	 * @param array[] $rows Each: provider, sources (list), checked_at.
	 */
	private function answers( array $rows ) {
		$GLOBALS['wpdb'] = new class( $rows ) {
			public $prefix = 'wp_';
			private $rows;
			public function __construct( $rows ) {
				foreach ( $rows as $r ) {
					$this->rows[] = array(
						'provider'   => $r['provider'],
						'sources'    => wp_json_encode( $r['sources'] ),
						'checked_at' => $r['checked_at'],
						'error'      => '',
					);
				}
			}
			public function esc_like( $s ) {
				return addcslashes( $s, '_%\\' );
			}
			public function prepare( $sql, ...$args ) {
				return array( $sql, $args );
			}
			public function get_var( $q ) {
				list( $sql, $args ) = is_array( $q ) ? $q : array( $q, array() );
				if ( 0 === strpos( $sql, 'SHOW TABLES' ) ) {
					return $args[0];
				}
				return count( $this->rows );
			}
			public function get_results( $q, $output = null ) {
				list( $sql, $args ) = $q;
				$needle = stripslashes( trim( (string) $args[0], '%' ) );
				$hit    = array_filter(
					$this->rows,
					static function ( $r ) use ( $needle ) {
						return false !== stripos( $r['sources'], $needle );
					}
				);
				if ( false === strpos( $sql, 'GROUP BY provider' ) ) {
					return array_values( $hit );
				}
				$by = array();
				foreach ( $hit as $r ) {
					$p = $r['provider'];
					if ( ! isset( $by[ $p ] ) ) {
						$by[ $p ] = array( 'provider' => $p, 'n' => 0, 'last_at' => '' );
					}
					++$by[ $p ]['n'];
					$by[ $p ]['last_at'] = max( $by[ $p ]['last_at'], $r['checked_at'] );
				}
				usort( $by, static function ( $a, $b ) { return $b['n'] <=> $a['n']; } );
				return $by;
			}
		};
	}

	private function site_answers() {
		$this->answers(
			array(
				array( 'provider' => 'openai', 'checked_at' => '2026-12-01 10:00:00', 'sources' => array( array( 'url' => 'https://example.com/foo-bar/', 'label' => '' ) ) ),
				array( 'provider' => 'openai', 'checked_at' => '2026-12-02 10:00:00', 'sources' => array( 'https://www.example.com/foo/?utm_source=openai' ) ),
				array( 'provider' => 'perplexity', 'checked_at' => '2026-12-03 10:00:00', 'sources' => array( array( 'url' => 'http://example.com/foo', 'label' => 'example.com' ) ) ),
				array( 'provider' => 'perplexity', 'checked_at' => '2026-12-04 10:00:00', 'sources' => array( array( 'url' => 'https://notexample.com/', 'label' => '' ) ) ),
				array( 'provider' => 'gemini', 'checked_at' => '2026-12-05 10:00:00', 'sources' => array( array( 'url' => 'https://example.com/', 'label' => '' ) ) ),
				array( 'provider' => 'gemini', 'checked_at' => '2026-12-06 10:00:00', 'sources' => array( array( 'url' => 'https://example.com/other/', 'label' => '' ) ) ),
			)
		);
	}

	public function test_a_page_is_not_counted_for_a_longer_address_that_starts_like_it() {
		$this->site_answers();
		$c = PageInsight::citations( 'https://example.com/foo/' );
		// Two answers cited /foo (one with a tracking query, one over http);
		// the one citing /foo-bar/ is a different page.
		$this->assertSame( 2, $c['answers'] );
		$this->assertSame(
			array( array( 'provider' => 'openai', 'answers' => 1 ), array( 'provider' => 'perplexity', 'answers' => 1 ) ),
			$c['by']
		);
		$this->assertSame( '2026-12-03 10:00:00', $c['last'] );
		$this->assertSame( 6, $c['total'] );
	}

	public function test_the_homepage_counts_only_answers_that_cited_the_homepage() {
		$this->site_answers();
		$c = PageInsight::citations( 'https://example.com/' );
		// Not every page of the site, not notexample.com: just the one answer.
		$this->assertSame( 1, $c['answers'] );
		$this->assertSame( array( array( 'provider' => 'gemini', 'answers' => 1 ) ), $c['by'] );
		$this->assertSame( '2026-12-05 10:00:00', $c['last'] );
	}

	public function test_one_answer_citing_the_page_twice_counts_once() {
		$this->answers(
			array(
				array( 'provider' => 'openai', 'checked_at' => '2026-12-01 10:00:00', 'sources' => array( 'https://example.com/foo/', 'https://example.com/foo/#part' ) ),
			)
		);
		$this->assertSame( 1, PageInsight::citations( 'https://example.com/foo/' )['answers'] );
	}
}
