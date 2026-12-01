<?php
/**
 * "See what this allows" on the MCP Server card reads ONE list: the read
 * groups and the write boxes in ConnectionAccess. These tests keep that list
 * honest: every read tool the server runs sits in exactly one read group,
 * every write tool in exactly one write box, and the admin gets both lists
 * from the same REST answer the Change access window already uses.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Abilities\ConnectionAccess;
use Agentimus\Abilities\Registrar;
use Agentimus\Abilities\ToolRouter;
use Agentimus\Settings;

final class AccessListTest extends \WP_UnitTestCase {

	/** Every read tool the server registers, minus the router's own and the ones it folds in. */
	private function read_tools() {
		$registrar = new Registrar( new Settings() );
		$out       = array();
		foreach ( $registrar->mcp_abilities() as $name ) {
			$slug = substr( (string) $name, strlen( Registrar::CATEGORY ) + 1 );
			if ( in_array( $slug, ToolRouter::LISTED, true ) || in_array( $slug, ToolRouter::FOLDED, true ) ) {
				continue;
			}
			if ( in_array( $slug, Registrar::WRITE_SLUGS, true ) ) {
				continue;
			}
			$out[] = $slug;
		}
		return $out;
	}

	public function test_every_read_tool_sits_in_exactly_one_read_group() {
		$this->assertTrue( method_exists( ConnectionAccess::class, 'read_choices' ), 'the read groups exist' );
		$seen = array();
		foreach ( ConnectionAccess::READ_GROUPS as $group => $tools ) {
			foreach ( $tools as $tool ) {
				$this->assertArrayNotHasKey( $tool, $seen, "$tool is in $group and in " . ( $seen[ $tool ] ?? '' ) );
				$seen[ $tool ] = $group;
			}
		}
		foreach ( $this->read_tools() as $tool ) {
			$this->assertArrayHasKey( $tool, $seen, "read tool $tool is in no group, so the owner would never see it" );
		}
		foreach ( array_keys( $seen ) as $tool ) {
			$this->assertContains( $tool, $this->read_tools(), "$tool is listed but the server has no such read tool" );
		}
	}

	public function test_every_write_tool_sits_in_exactly_one_write_box() {
		$seen = array();
		foreach ( ConnectionAccess::BOXES as $box => $tools ) {
			foreach ( $tools as $tool ) {
				$this->assertArrayNotHasKey( $tool, $seen, "$tool is in $box and in " . ( $seen[ $tool ] ?? '' ) );
				$seen[ $tool ] = $box;
			}
		}
		foreach ( Registrar::WRITE_SLUGS as $tool ) {
			$this->assertArrayHasKey( $tool, $seen, "write tool $tool is in no box" );
		}
	}

	public function test_each_read_group_has_a_label_and_one_line_for_the_screen() {
		$choices = ConnectionAccess::read_choices();
		$this->assertSame( array_keys( ConnectionAccess::READ_GROUPS ), wp_list_pluck( $choices, 'key' ), 'same groups, same order' );
		foreach ( $choices as $c ) {
			$this->assertNotSame( '', $c['label'] );
			$this->assertNotSame( '', $c['about'] );
		}
	}

	public function test_the_admin_gets_both_lists_from_one_answer() {
		$rest = new \Agentimus\Oauth\Rest( new Settings() );
		$data = $rest->oauth_grants()->get_data();
		$this->assertSame( ConnectionAccess::choices(), $data['choices'] );
		$this->assertSame( ConnectionAccess::read_choices(), $data['reads'] ?? null );
	}
}
