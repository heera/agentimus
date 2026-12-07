<?php
/**
 * SeoTakeover — with "Let Agentimus handle SEO" on, Yoast SEO and Rank Math
 * stop printing the tags Agentimus prints (title, description, canonical,
 * share cards, structured data) through their own hooks, and keep everything
 * else. Nothing is touched unless the suite is active AND the switch is on.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\SeoContext;
use Agentimus\SeoTakeover;
use PHPUnit\Framework\TestCase;

final class SeoTakeoverTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['_af_filters'] = array();
	}

	protected function tearDown(): void {
		$GLOBALS['_af_filters'] = array();
	}

	private function table_with_active( ...$ids ) {
		$table = SeoContext::suites();
		foreach ( $table as &$suite ) {
			$suite['active'] = in_array( $suite['id'], $ids, true );
		}
		return $table;
	}

	/* ---- the gate ---------------------------------------------------------- */

	public function test_nothing_is_muted_without_the_switch() {
		$this->assertSame( array(), SeoTakeover::adapters_for( $this->table_with_active( 'yoast' ), false ) );
	}

	public function test_nothing_is_muted_without_an_active_suite() {
		$this->assertSame( array(), SeoTakeover::adapters_for( $this->table_with_active(), true ) );
	}

	public function test_switch_on_with_yoast_mutes_yoast() {
		$this->assertSame( array( 'yoast' ), SeoTakeover::adapters_for( $this->table_with_active( 'yoast' ), true ) );
	}

	public function test_both_active_both_muted() {
		$this->assertSame( array( 'yoast', 'rankmath' ), SeoTakeover::adapters_for( $this->table_with_active( 'yoast', 'rankmath' ), true ) );
	}

	public function test_a_suite_without_an_adapter_is_never_touched() {
		$this->assertSame( array(), SeoTakeover::adapters_for( $this->table_with_active( 'aioseo' ), true ) );
	}

	/** Yoast beside a suite we can't mute: nothing is touched, not even Yoast. */
	public function test_nothing_is_muted_beside_a_suite_it_cannot_mute() {
		$this->assertSame( array(), SeoTakeover::adapters_for( $this->table_with_active( 'yoast', 'aioseo' ), true ) );
	}

	public function test_the_resolved_suite_says_whether_it_can_be_muted() {
		$this->assertTrue( SeoContext::detected_from( $this->table_with_active( 'rankmath' ) )['mutes'] );
		$this->assertFalse( SeoContext::detected_from( $this->table_with_active( 'seopress' ) )['mutes'] );
	}

	/* ---- Yoast -------------------------------------------------------------- */

	public function test_yoast_loses_only_the_tags_agentimus_prints() {
		$p    = 'Yoast\WP\SEO\Presenters\\';
		$kept = SeoTakeover::strip_yoast_presenters(
			array(
				$p . 'Title_Presenter',
				$p . 'Meta_Description_Presenter',
				$p . 'Robots_Presenter',
				$p . 'Canonical_Presenter',
				$p . 'Rel_Prev_Presenter',
				$p . 'Open_Graph\Title_Presenter',
				$p . 'Open_Graph\Image_Presenter',
				$p . 'Twitter\Card_Presenter',
				$p . 'Schema_Presenter',
				$p . 'Webmaster\Google_Presenter',
			)
		);
		$this->assertSame(
			array( $p . 'Robots_Presenter', $p . 'Rel_Prev_Presenter', $p . 'Webmaster\Google_Presenter' ),
			array_values( $kept )
		);
	}

	public function test_yoast_hooks_strip_its_presenters() {
		SeoTakeover::mute( array( 'yoast' ) );
		$out = apply_filters( 'wpseo_frontend_presenter_classes', array( 'Yoast\WP\SEO\Presenters\Meta_Description_Presenter', 'Yoast\WP\SEO\Presenters\Robots_Presenter' ) );
		$this->assertSame( array( 'Yoast\WP\SEO\Presenters\Robots_Presenter' ), array_values( $out ) );
	}

	/* ---- Rank Math ---------------------------------------------------------- */

	public function test_rank_math_prints_no_title_description_canonical_or_schema() {
		SeoTakeover::mute( array( 'rankmath' ) );
		$this->assertSame( '', apply_filters( 'rank_math/frontend/title', 'RM title' ) );
		$this->assertSame( '', apply_filters( 'rank_math/frontend/description', 'RM description' ) );
		$this->assertSame( '', apply_filters( 'rank_math/frontend/canonical', 'https://example.com/x/' ) );
		$this->assertSame( array(), apply_filters( 'rank_math/json_ld', array( 'WebPage' => array( '@type' => 'WebPage' ) ) ) );
	}

	public function test_rank_math_robots_are_left_alone() {
		SeoTakeover::mute( array( 'rankmath' ) );
		$this->assertSame( array( 'index' => 'noindex' ), apply_filters( 'rank_math/frontend/robots', array( 'index' => 'noindex' ) ) );
	}

	public function test_mute_with_no_adapters_hooks_nothing() {
		SeoTakeover::mute( array() );
		$this->assertSame( array(), $GLOBALS['_af_filters'] );
	}
}
