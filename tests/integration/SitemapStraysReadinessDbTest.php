<?php
/**
 * The readiness check "Sitemap lists only real pages" — a page Google found
 * redirecting or missing, still listed in the sitemap, is a Search Console
 * error the owner can fix with one tick.
 *
 * ⚠️ THE CASE THIS PINS: heera.it's /terms sat in the sitemap for weeks while
 * Google reported "Page with redirect", and nothing on the Readiness screen
 * said so. The answer was already stored by the Google index watch.
 *
 * ⛔ Real posts and a real stored Google answer: the check joins the two, and
 * either side faked away would let it pass on nothing.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Google\Index;
use Agentimus\Google\Settings as GoogleSettings;
use Agentimus\Readiness;
use Agentimus\Settings;
use Agentimus\SitemapExclusion;

final class SitemapStraysReadinessDbTest extends DbTestCase {

	/** @var int A page Google reports as "Page with redirect". */
	private $redirecting = 0;

	/** @var int A page Google could not find. */
	private $missing = 0;

	/** @var int A healthy page. */
	private $healthy = 0;

	public function set_up(): void {
		parent::set_up();

		$this->redirecting = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'terms' ) );
		$this->missing     = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'gone' ) );
		$this->healthy     = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'fine' ) );

		update_option(
			GoogleSettings::OPTION,
			array(
				'sa_json'  => 'stored-key',
				'property' => 'https://example.org/',
			)
		);
		update_option(
			Index::OPTION,
			array(
				'cov' => array(
					'http://example.org/terms' => $this->answer( $this->redirecting, '/terms', array( 'coverage_state' => 'Page with redirect', 'verdict' => 'NEUTRAL' ) ),
					'http://example.org/gone'  => $this->answer( $this->missing, '/gone', array( 'coverage_state' => 'Not found (404)', 'fetch_state' => 'NOT_FOUND', 'verdict' => 'FAIL' ) ),
					'http://example.org/fine'  => $this->answer( $this->healthy, '/fine', array( 'verdict' => 'PASS' ) ),
				),
			)
		);
	}

	/** One stored Google answer. */
	private function answer( $post_id, $path, array $fields ) {
		return array_merge(
			array(
				'url'          => 'http://example.org' . $path,
				'post_id'      => $post_id,
				'inspected_at' => time(),
				'error'        => '',
			),
			$fields
		);
	}

	/** The check's row, or null when it does not show. */
	private function row() {
		foreach ( ( new Readiness( new Settings() ) )->report() as $row ) {
			if ( 'sitemap_strays' === $row['id'] ) {
				return $row;
			}
		}
		return null;
	}

	/** Listed pages Google found redirecting or missing: a warning naming both. */
	public function test_warns_about_listed_pages_google_found_redirecting_or_missing() {
		$row = $this->row();

		$this->assertNotNull( $row );
		$this->assertSame( 'warn', $row['status'] );
		$this->assertStringContainsString( '2 pages', $row['detail'] );
		$this->assertStringContainsString( '/terms (redirects)', $row['detail'] );
		$this->assertStringContainsString( '/gone (missing)', $row['detail'] );
		$this->assertStringNotContainsString( '/fine', $row['detail'] );
	}

	/** Leaving the pages out clears the warning. */
	public function test_passes_once_those_pages_are_left_out() {
		update_post_meta( $this->redirecting, SitemapExclusion::META, '1' );
		update_post_meta( $this->missing, SitemapExclusion::META, '1' );

		$this->assertSame( 'pass', $this->row()['status'] );
	}

	/** A page the theme leaves out through the filter counts as handled. */
	public function test_a_page_left_out_by_the_theme_is_not_flagged() {
		$redirecting = $this->redirecting;
		add_filter(
			SitemapExclusion::FILTER,
			static function ( $ids ) use ( $redirecting ) {
				$ids[] = $redirecting;
				return $ids;
			}
		);

		$row = $this->row();
		remove_all_filters( SitemapExclusion::FILTER );

		$this->assertSame( 'warn', $row['status'] );
		$this->assertStringContainsString( '1 page', $row['detail'] );
		$this->assertStringNotContainsString( '/terms', $row['detail'] );
	}

	/** An unpublished page is not in the sitemap, so it is not the sitemap's problem. */
	public function test_an_unpublished_page_is_not_flagged() {
		wp_update_post( array( 'ID' => $this->missing, 'post_status' => 'draft' ) );

		$this->assertStringNotContainsString( '/gone', $this->row()['detail'] );
	}

	/** Without Search Console there is nothing honest to say: no row at all. */
	public function test_no_row_without_search_console() {
		delete_option( GoogleSettings::OPTION );

		$this->assertNull( $this->row() );
	}

	/** Connected but never answered: no row, not a free pass. */
	public function test_no_row_before_google_has_answered() {
		delete_option( Index::OPTION );

		$this->assertNull( $this->row() );
	}
}
