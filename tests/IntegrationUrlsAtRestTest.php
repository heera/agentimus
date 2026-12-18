<?php
/**
 * Slack's and Discord's incoming-webhook URLs are the whole credential: anyone
 * holding one can post into that channel. The generic webhook's URL can carry a
 * token too. So all three are encrypted in the settings option like every other
 * key, and each service reads its URL back in plain form.
 *
 * A partial settings save that never names the integrations keeps what is
 * stored, encrypted or not; a URL saved before encryption still works.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\Crypto;
use Agentimus\Integrations\Services\Discord;
use Agentimus\Integrations\Services\Slack;
use Agentimus\Integrations\Services\Webhook;
use Agentimus\Settings;
use PHPUnit\Framework\TestCase;

final class IntegrationUrlsAtRestTest extends TestCase {

	const SLACK   = 'https://hooks.slack.test/services/T0/B0/secret-slack';
	const DISCORD = 'https://discord.test/api/webhooks/1/secret-discord';
	const HOOK    = 'https://example.test/hook?token=secret-hook';

	protected function setUp(): void {
		if ( ! Crypto::available() ) {
			$this->markTestSkipped( 'libsodium is not available.' );
		}
		\_af_reset_options();
	}

	protected function tearDown(): void {
		\_af_reset_options();
	}

	private function save( array $integrations ) {
		$clean = ( new Settings() )->sanitize( array( 'integrations' => $integrations ) );
		$GLOBALS['_af_options'][ Settings::OPTION ] = $clean;
		return $clean;
	}

	private function connected() {
		return $this->save(
			array(
				'slack_enabled'   => true,
				'slack_url'       => self::SLACK,
				'discord_enabled' => true,
				'discord_url'     => self::DISCORD,
				'webhook_enabled' => true,
				'webhook_url'     => self::HOOK,
			)
		);
	}

	public function test_the_urls_are_not_stored_in_plain_text() {
		$clean = $this->connected();

		$raw = serialize( $clean['integrations'] );
		foreach ( array( 'secret-slack', 'secret-discord', 'secret-hook' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $raw );
		}
		foreach ( array( 'slack_url', 'discord_url', 'webhook_url' ) as $key ) {
			$this->assertStringStartsWith( Crypto::PREFIX, $clean['integrations'][ $key ], $key );
		}
	}

	public function test_each_service_reads_its_url_back_in_plain_form() {
		$this->connected();
		$settings = new Settings();

		$this->assertSame( self::SLACK, Slack::config( $settings )['url'] );
		$this->assertSame( self::DISCORD, Discord::config( $settings )['url'] );
		$this->assertSame( self::HOOK, Webhook::config( $settings )['url'] );
		$this->assertTrue( $this->connected()['integrations']['slack_enabled'] );
	}

	public function test_a_partial_save_keeps_the_encrypted_urls() {
		$stored = $this->connected();

		$clean = ( new Settings() )->sanitize( array( 'enable_llms_txt' => true ) );

		$this->assertSame( $stored['integrations']['slack_url'], $clean['integrations']['slack_url'] );
		$this->assertSame( $stored['integrations']['discord_url'], $clean['integrations']['discord_url'] );
		$this->assertSame( $stored['integrations']['webhook_url'], $clean['integrations']['webhook_url'] );
		$this->assertTrue( $clean['integrations']['slack_enabled'] );
	}

	public function test_the_settings_form_sending_the_stored_value_back_keeps_it() {
		$stored = $this->connected();

		// The admin form round-trips settings.integrations as it received it.
		$clean = $this->save( $stored['integrations'] );

		$this->assertSame( $stored['integrations']['slack_url'], $clean['integrations']['slack_url'] );
		$this->assertSame( self::SLACK, Slack::config( new Settings() )['url'] );
	}

	public function test_a_url_saved_before_encryption_still_works() {
		$GLOBALS['_af_options'][ Settings::OPTION ] = array(
			'integrations' => array(
				'slack_enabled' => true,
				'slack_url'     => self::SLACK,
			),
		);

		$this->assertSame( self::SLACK, Slack::config( new Settings() )['url'] );
	}

	public function test_a_forged_ciphertext_is_dropped() {
		$clean = $this->save(
			array(
				'slack_enabled' => true,
				'slack_url'     => Crypto::PREFIX . base64_encode( str_repeat( 'x', 64 ) ),
			)
		);

		$this->assertSame( '', $clean['integrations']['slack_url'] );
		$this->assertFalse( $clean['integrations']['slack_enabled'] );
	}
}
