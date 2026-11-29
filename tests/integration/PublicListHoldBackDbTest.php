<?php
/**
 * "Never publish jobs that change something" also keeps Agentimus's own
 * changing tools off the public tool list (his call, 2026-11-30): the switch
 * means the same thing on every surface.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\McpPublicSurface;
use Agentimus\Settings;

final class PublicListHoldBackDbTest extends DbTestCase {

	const READS   = 'agentimus/zz-fixture-reads';
	const CHANGES = 'agentimus/zz-fixture-changes';

	/** @var Settings */
	private $settings;

	public function set_up(): void {
		parent::set_up();
		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'Needs the Abilities API (WP 6.9+).' );
		}
		$this->settings = new Settings();
		$this->register_fixture();
	}

	private static function during( $hook, callable $fn ) {
		global $wp_current_filter;
		$wp_current_filter[] = $hook;
		try {
			$fn();
		} finally {
			array_pop( $wp_current_filter );
		}
	}

	private function register_fixture() {
		if ( ! wp_has_ability_category( 'zz-fixture' ) ) {
			self::during(
				'wp_abilities_api_categories_init',
				static function () {
					wp_register_ability_category( 'zz-fixture', array( 'label' => 'Fixture', 'description' => 'Test.' ) );
				}
			);
		}
		$make = static function ( $name, $readonly ) {
			if ( wp_has_ability( $name ) ) {
				return;
			}
			wp_register_ability(
				$name,
				array(
					'label'               => $name,
					'description'         => $name,
					'category'            => 'zz-fixture',
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => static function () {
						return array();
					},
					'permission_callback' => '__return_true',
					'meta'                => array( 'annotations' => array( 'readonly' => $readonly ) ),
				)
			);
		};
		self::during(
			'wp_abilities_api_init',
			static function () use ( $make ) {
				$make( self::READS, true );
				$make( self::CHANGES, false );
			}
		);
	}

	private function switch_to( $on ) {
		$all                            = $this->settings->stored();
		$all['hold_back_changing_jobs'] = $on;
		$this->settings->update( $all );
	}

	public function test_with_the_switch_on_a_changing_tool_is_held_back() {
		$this->switch_to( true );

		$this->assertTrue( McpPublicSurface::held_back( 'agentimus-zz-fixture-changes', $this->settings ) );
		$this->assertFalse( McpPublicSurface::held_back( 'agentimus-zz-fixture-reads', $this->settings ), 'A read-only tool stays listed.' );
	}

	public function test_with_the_switch_off_nothing_is_held_back() {
		$this->switch_to( false );

		$this->assertFalse( McpPublicSurface::held_back( 'agentimus-zz-fixture-changes', $this->settings ) );
	}

	public function test_a_tool_with_no_ability_behind_it_is_held_back() {
		$this->switch_to( true );

		$this->assertTrue( McpPublicSurface::held_back( 'agentimus-no-such-tool', $this->settings ), 'Naming too little is recoverable; too much is not.' );
	}
}
