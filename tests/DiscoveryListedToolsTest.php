<?php
/**
 * The tools Discovery says your public files name.
 *
 * heera.it, 2026-11-30: with "Show the tool list before sign-in" on, mcp.json
 * named all 66 Agentimus tools under its server, while the Discovery screen said
 * "Nothing is listed here, because every job on this site needs a sign-in".
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\Discovery\Hub;
use PHPUnit\Framework\TestCase;

final class DiscoveryListedToolsTest extends TestCase {

	public function test_a_servers_public_tool_list_counts_as_listed() {
		$surface = array(
			'tools' => array(),
			'mcp'   => array(
				'servers' => array(
					array( 'id' => 'agentimus', 'tool_list' => array( array( 'name' => 'agentimus-read-readiness' ), array( 'name' => 'agentimus-site-info' ) ) ),
				),
			),
		);

		$this->assertSame( array( 'agentimus-read-readiness', 'agentimus-site-info' ), array_column( Hub::listed_tools( $surface ), 'name' ) );
	}

	public function test_provider_tools_and_server_tools_are_merged_once() {
		$surface = array(
			'tools' => array( array( 'name' => 'shop-find' ), array( 'name' => 'agentimus-site-info' ) ),
			'mcp'   => array(
				'servers' => array(
					array( 'tool_list' => array( array( 'name' => 'agentimus-site-info' ) ) ),
				),
			),
		);

		$this->assertSame( array( 'shop-find', 'agentimus-site-info' ), array_column( Hub::listed_tools( $surface ), 'name' ) );
	}

	public function test_a_jobs_row_named_under_a_server_is_listed() {
		$rows = array(
			array( 'id' => 'abilities-agentimus', 'notPublic' => true ),
			array( 'id' => 'abilities-core', 'notPublic' => true ),
			array( 'id' => 'wordpress-core', 'notPublic' => false ),
		);
		$out  = Hub::mark_server_listed( $rows, array( array( 'name' => 'agentimus-read-readiness' ) ) );

		$this->assertFalse( $out[0]['notPublic'], 'Agentimus’s tools are in the public file.' );
		$this->assertTrue( $out[1]['notPublic'], 'WordPress’s own are not, so that row is unchanged.' );
		$this->assertFalse( $out[2]['notPublic'] );
	}

	public function test_a_lookalike_namespace_is_not_matched() {
		$rows = array( array( 'id' => 'abilities-agent', 'notPublic' => true ) );

		$this->assertTrue( Hub::mark_server_listed( $rows, array( array( 'name' => 'agentimus-site-info' ) ) )[0]['notPublic'] );
	}

	public function test_nothing_listed_stays_empty() {
		$this->assertSame( array(), Hub::listed_tools( array( 'tools' => array(), 'mcp' => array() ) ) );
	}
}
