<?php
/**
 * The handshake names the site the way an app shows it: the site's address
 * and its icon go into serverInfo (MCP 2025-11-25 `websiteUrl` + `icons`).
 *
 * Why: ChatGPT showed a broken image and "Website: Unavailable" for the
 * connector, because initialize carried only a name and a version.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Abilities\Registrar;
use Agentimus\Settings;

final class IdentityTestServer {
	private $id;
	public function __construct( $id ) {
		$this->id = $id;
	}
	public function get_server_id() {
		return $this->id;
	}
}

final class McpServerIdentityTest extends \WP_UnitTestCase {

	/** @var string */
	private $icon = '';

	/** @var Registrar */
	private $registrar;

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( '\WP\McpSchema\Common\Protocol\DTO\InitializeResult' ) ) {
			$this->markTestSkipped( 'Needs the bundled MCP schema.' );
		}
		add_filter( 'get_site_icon_url', array( $this, 'icon_url' ), 10, 2 );
		// The one hook under test, on its own: register() would re-register
		// every ability the plugin's boot already registered.
		$this->registrar = new Registrar( new Settings() );
		add_filter( 'mcp_adapter_initialize_response', array( $this->registrar, 'trim_initialize_capabilities' ), 10, 2 );
	}

	public function tear_down(): void {
		remove_filter( 'get_site_icon_url', array( $this, 'icon_url' ), 10 );
		remove_filter( 'mcp_adapter_initialize_response', array( $this->registrar, 'trim_initialize_capabilities' ), 10 );
		parent::tear_down();
	}

	public function icon_url( $url, $size ) {
		return '' === $this->icon ? $url : $this->icon . '?size=' . (int) $size;
	}

	private function handshake( $server_id ) {
		$result = \WP\McpSchema\Common\Protocol\DTO\InitializeResult::fromArray(
			array(
				'protocolVersion' => '2025-06-18',
				'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
				'serverInfo'      => array( 'name' => 'Agentimus', 'version' => 'v1' ),
			)
		);
		$out = apply_filters( 'mcp_adapter_initialize_response', $result, new IdentityTestServer( $server_id ) );
		return $out->toArray()['serverInfo'];
	}

	public function test_the_handshake_carries_the_site_icon_and_address() {
		$this->icon = 'https://example.org/wp-content/uploads/icon.png';

		$info = $this->handshake( 'agentimus' );

		$this->assertSame( home_url( '/' ), $info['websiteUrl'] ?? null, 'the site address is named' );
		$this->assertSame(
			array(
				array(
					'src'      => 'https://example.org/wp-content/uploads/icon.png?size=512',
					'mimeType' => 'image/png',
					'sizes'    => array( '512x512' ),
				),
			),
			$info['icons'] ?? null,
			'the site icon is offered at 512px with its type'
		);
		$this->assertSame( 'Agentimus', $info['name'], 'name untouched' );
	}

	public function test_no_site_icon_means_no_icons_key() {
		$this->icon = '';

		$info = $this->handshake( 'agentimus' );

		$this->assertArrayNotHasKey( 'icons', $info, 'never an empty or invented icon' );
		$this->assertSame( home_url( '/' ), $info['websiteUrl'] ?? null );
	}

	public function test_another_server_is_left_alone() {
		$this->icon = 'https://example.org/wp-content/uploads/icon.png';

		$info = $this->handshake( 'someone-else' );

		$this->assertArrayNotHasKey( 'icons', $info );
		$this->assertArrayNotHasKey( 'websiteUrl', $info );
	}
}
