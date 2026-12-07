<?php
/**
 * The solo/coexist mode resolver ({@see SeoContext}) — suite detection, priority
 * order, the `agentimus_solo_mode` filter, and that the consumers which predate
 * modes ({@see Schema::seo_plugin_present()}, {@see Sitemap::detect()}) still read
 * the exact same signal after the consolidation.
 *
 * Detection itself keys off plugin constants/classes that cannot be faked (and
 * un-faked) inside one PHP process, so the value-level tests run through the pure
 * seam {@see SeoContext::resolve_from()} over the REAL {@see SeoContext::suites()}
 * table with `active` flags flipped per case — the ids, labels and sitemap paths
 * asserted here are the live table's own.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\Schema;
use Agentimus\SeoContext;
use Agentimus\Settings;
use Agentimus\Sitemap;
use PHPUnit\Framework\TestCase;

final class SeoContextTest extends TestCase {

	protected function setUp(): void {
		\_af_reset_options();
	}

	protected function tearDown(): void {
		\_af_reset_options();
	}

	/**
	 * The live suites table with the given entries switched active.
	 *
	 * @param string ...$ids Suite ids to mark active.
	 * @return array
	 */
	private function table_with_active( ...$ids ) {
		$table = SeoContext::suites();
		foreach ( $table as &$suite ) {
			$suite['active'] = in_array( $suite['id'], $ids, true );
		}
		return $table;
	}

	/* ---- raw detection ---------------------------------------------------- */

	/** In a clean test env (no SEO plugin constants) nothing is detected. */
	public function test_clean_env_detects_nothing() {
		$this->assertNull( SeoContext::detected() );
		$this->assertFalse( SeoContext::plugin_present() );
		$this->assertFalse( Schema::seo_plugin_present() ); // The delegate reads the same table.
	}

	/** Each known suite resolves with its own id, label and sitemap path. */
	public function test_each_suite_detected_with_its_sitemap_path() {
		$expected = array(
			'yoast'        => array( 'Yoast SEO', '/sitemap_index.xml' ),
			'rankmath'     => array( 'Rank Math', '/sitemap_index.xml' ),
			'aioseo'       => array( 'All in One SEO', '/sitemap.xml' ),
			'seopress'     => array( 'SEOPress', '/sitemap.xml' ),
			'seoframework' => array( 'The SEO Framework', '/sitemap.xml' ),
			'thinkrank'    => array( 'ThinkRank', '/sitemap.xml' ),
		);

		foreach ( $expected as $id => $want ) {
			$plugin = SeoContext::detected_from( $this->table_with_active( $id ) );
			$this->assertSame( $id, $plugin['id'] );
			$this->assertSame( $want[0], $plugin['label'] );
			$this->assertSame( $want[1], $plugin['sitemap_path'] );
		}
	}

	/** The table covers exactly the six known suites — a new entry must extend this suite. */
	public function test_table_covers_the_six_known_suites() {
		$this->assertSame(
			array( 'yoast', 'rankmath', 'aioseo', 'seopress', 'seoframework', 'thinkrank' ),
			array_column( SeoContext::suites(), 'id' )
		);
	}

	/** Several suites active mid-migration: the first in priority order wins. */
	public function test_first_active_suite_wins() {
		$plugin = SeoContext::detected_from( $this->table_with_active( 'seopress', 'rankmath' ) );
		$this->assertSame( 'rankmath', $plugin['id'] );
	}

	/* ---- mode resolution -------------------------------------------------- */

	public function test_no_suite_resolves_solo() {
		$resolved = SeoContext::resolve_from( $this->table_with_active() );
		$this->assertSame( 'solo', $resolved['mode'] );
		$this->assertNull( $resolved['plugin'] );
		$this->assertTrue( SeoContext::solo() ); // Clean env, live path.
	}

	public function test_active_suite_resolves_coexist_with_the_plugin_named() {
		$resolved = SeoContext::resolve_from( $this->table_with_active( 'yoast' ) );
		$this->assertSame( 'coexist', $resolved['mode'] );
		$this->assertSame( 'yoast', $resolved['plugin']['id'] );
	}

	/** "Let Agentimus Handle SEO": a suite is active but the owner chose Agentimus. */
	public function test_takeover_resolves_solo_and_still_names_the_suite() {
		$resolved = SeoContext::resolve_from( $this->table_with_active( 'yoast' ), true );
		$this->assertSame( 'solo', $resolved['mode'] );
		$this->assertTrue( $resolved['takeover'] );
		$this->assertSame( 'yoast', $resolved['plugin']['id'], 'the screens still name the plugin to turn off' );
	}

	/** All or nothing (his call, 12-08): a suite Agentimus can't mute is never taken over. */
	public function test_takeover_refused_beside_a_suite_it_cannot_mute() {
		$resolved = SeoContext::resolve_from( $this->table_with_active( 'aioseo' ), true );
		$this->assertSame( 'coexist', $resolved['mode'] );
		$this->assertFalse( $resolved['takeover'] );
	}

	/** One unmutable suite beside Yoast is enough to refuse: its tags would still print. */
	public function test_takeover_refused_when_any_active_suite_cannot_be_muted() {
		$resolved = SeoContext::resolve_from( $this->table_with_active( 'yoast', 'seopress' ), true );
		$this->assertSame( 'coexist', $resolved['mode'] );
		$this->assertFalse( $resolved['takeover'] );
	}

	/** The screens name the plugin that stops Agentimus taking over. */
	public function test_the_blocking_suite_is_named() {
		$this->assertSame( 'SEOPress', SeoContext::resolve_from( $this->table_with_active( 'yoast', 'seopress' ), true )['blocked_by'] );
		$this->assertSame( '', SeoContext::resolve_from( $this->table_with_active( 'yoast' ), true )['blocked_by'] );
	}

	public function test_takeover_allowed_when_every_active_suite_can_be_muted() {
		$resolved = SeoContext::resolve_from( $this->table_with_active( 'yoast', 'rankmath' ), true );
		$this->assertSame( 'solo', $resolved['mode'] );
		$this->assertTrue( $resolved['takeover'] );
	}

	/* ---- the owner's yes covers the suites it was given for ---------------- */

	public function test_yes_given_beside_yoast_covers_yoast() {
		$this->assertTrue( SeoContext::approved_for( $this->table_with_active( 'yoast' ), 'yoast' ) );
	}

	/** Yoast removed, Rank Math installed later: Agentimus must ask again, never mute it blindly. */
	public function test_yes_given_beside_yoast_does_not_cover_a_later_rank_math() {
		$this->assertFalse( SeoContext::approved_for( $this->table_with_active( 'rankmath' ), 'yoast' ) );
	}

	public function test_a_second_suite_added_later_is_not_covered() {
		$this->assertFalse( SeoContext::approved_for( $this->table_with_active( 'yoast', 'rankmath' ), 'yoast' ) );
		$this->assertTrue( SeoContext::approved_for( $this->table_with_active( 'yoast', 'rankmath' ), 'yoast,rankmath' ) );
	}

	public function test_a_yes_that_names_no_suite_covers_nothing() {
		$this->assertFalse( SeoContext::approved_for( $this->table_with_active( 'yoast' ), '' ) );
	}

	public function test_the_saved_list_keeps_only_known_suite_ids() {
		$clean = ( new \Agentimus\Settings() )->sanitize( array( 'seo_takeover' => true, 'seo_takeover_for' => 'yoast, rankmath,<b>x</b>,yoast' ) );
		$this->assertSame( 'yoast,rankmath', $clean['seo_takeover_for'] );
	}

	public function test_resolve_lists_the_active_suite_ids() {
		$this->assertSame( array( 'yoast', 'rankmath' ), SeoContext::resolve_from( $this->table_with_active( 'yoast', 'rankmath' ) )['active_ids'] );
	}

	/** With no suite installed the switch means nothing. */
	public function test_takeover_without_a_suite_is_not_a_takeover() {
		$resolved = SeoContext::resolve_from( $this->table_with_active(), true );
		$this->assertSame( 'solo', $resolved['mode'] );
		$this->assertFalse( $resolved['takeover'] );
	}

	/** Off by default: the saved switch alone leaves a clean site exactly as it was. */
	public function test_switch_saved_on_with_no_suite_changes_nothing_live() {
		\update_option( \Agentimus\Settings::OPTION, array( 'seo_takeover' => true ) );
		$this->assertFalse( SeoContext::taking_over() );
		$this->assertNull( SeoContext::installed() );
		$this->assertFalse( SeoContext::resolve()['takeover'] );
	}

	/** The filter can force solo alongside a detected suite — which stays reported. */
	public function test_filter_can_force_solo_but_the_suite_stays_reported() {
		\add_filter( 'agentimus_solo_mode', function () {
			return true;
		} );
		$resolved = SeoContext::resolve_from( $this->table_with_active( 'seopress' ) );
		$this->assertSame( 'solo', $resolved['mode'] );
		$this->assertSame( 'seopress', $resolved['plugin']['id'] );
	}

	/** The filter can hold coexist behavior for a suite Agentimus doesn't know. */
	public function test_filter_can_force_coexist_without_a_detected_suite() {
		\add_filter( 'agentimus_solo_mode', function () {
			return false;
		} );
		$resolved = SeoContext::resolve_from( $this->table_with_active() );
		$this->assertSame( 'coexist', $resolved['mode'] );
		$this->assertNull( $resolved['plugin'] );
	}

	/** The filter receives the detected suite as context. */
	public function test_filter_receives_the_detected_suite() {
		$seen = null;
		\add_filter( 'agentimus_solo_mode', function ( $solo, $plugin ) use ( &$seen ) {
			$seen = $plugin;
			return $solo;
		} );
		SeoContext::resolve_from( $this->table_with_active( 'aioseo' ) );
		$this->assertSame( 'aioseo', $seen['id'] );
	}

	/** The raw signal ignores the mode filter — the pre-mode deferral contract. */
	public function test_raw_signal_ignores_the_mode_filter() {
		\add_filter( 'agentimus_solo_mode', function () {
			return true;
		} );
		$this->assertNull( SeoContext::detected_from( $this->table_with_active() ) );
		$this->assertFalse( SeoContext::plugin_present() );
		$this->assertFalse( Schema::seo_plugin_present() );
	}

	/* ---- consumers keep their behavior ------------------------------------ */

	/**
	 * Clean env + the enable_sitemap default: detect() promotes the Agentimus
	 * generator (core absent, no suite) — advertised at core's canonical
	 * /wp-sitemap.xml, the address that never moves out from under a
	 * search-console registration.
	 */
	public function test_sitemap_detect_falls_through_to_agentimus_in_clean_env() {
		\update_option( Settings::OPTION, array() ); // Defaults: enable_sitemap on.
		$detected = Sitemap::detect();
		$this->assertSame( 'agentimus', $detected['source'] );
		$this->assertSame( 'https://example.test' . Sitemap::INDEX_PATH, $detected['url'] );
	}

	/** enable_sitemap off in a clean env: nothing to advertise, url is ''. */
	public function test_sitemap_detect_reports_none_when_generator_opted_out() {
		\update_option( Settings::OPTION, array( 'enable_sitemap' => false ) );
		$detected = Sitemap::detect();
		$this->assertSame( '', $detected['url'] );
		$this->assertSame( '', $detected['source'] );
	}
}
