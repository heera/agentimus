<?php
/**
 * Integration credentials are encrypted at rest, like every other key the
 * plugin keeps: the shared connection store (Telegram's bot token, the X and
 * LinkedIn grants) and the webhook's signing secret. A database-only leak
 * must not hand over the power to post as the site. Values saved before
 * encryption still read back, and move to the encrypted form on their own.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\Crypto;
use Agentimus\Integrations\Connections;
use Agentimus\Integrations\Services\Telegram;
use Agentimus\Integrations\Services\Webhook;
use PHPUnit\Framework\TestCase;

final class IntegrationSecretsAtRestTest extends TestCase {

	protected function setUp(): void {
		if ( ! Crypto::available() ) {
			$this->markTestSkipped( 'libsodium is not available.' );
		}
		\_af_reset_options();
	}

	protected function tearDown(): void {
		\_af_reset_options();
	}

	/* -- The connection store -------------------------------------------------- */

	public function test_a_stored_token_is_not_kept_in_plain_text() {
		Telegram::store_token( '111:secret-bot-token' );

		$raw = serialize( $GLOBALS['_af_options'][ Connections::OPTION ] );
		$this->assertStringNotContainsString( 'secret-bot-token', $raw );
		$this->assertStringStartsWith( Crypto::PREFIX, $GLOBALS['_af_options'][ Connections::OPTION ]['telegram']['token'] );
		$this->assertSame( '111:secret-bot-token', Telegram::token() );
	}

	public function test_every_string_field_of_a_grant_is_encrypted_and_reads_back() {
		$row = array(
			'client_id'     => 'cid',
			'client_secret' => 'li-secret',
			'access_token'  => 'at-123',
			'refresh_token' => 'rt-456',
			'expires'       => 1234,
		);
		Connections::store( 'linkedin', $row );

		$stored = $GLOBALS['_af_options'][ Connections::OPTION ]['linkedin'];
		foreach ( array( 'li-secret', 'at-123', 'rt-456' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, serialize( $stored ) );
		}
		$this->assertSame( 1234, $stored['expires'] ); // Not a string, not a secret.
		$this->assertSame( $row, Connections::read( 'linkedin' ) );
	}

	public function test_a_legacy_plain_row_reads_back_and_is_encrypted_on_read() {
		$GLOBALS['_af_options'][ Connections::OPTION ] = array( 'telegram' => array( 'token' => '111:legacy-plain' ) );

		$this->assertSame( array( 'token' => '111:legacy-plain' ), Connections::read( 'telegram' ) );
		$this->assertSame( '111:legacy-plain', Telegram::token() );

		$this->assertStringNotContainsString( 'legacy-plain', serialize( $GLOBALS['_af_options'][ Connections::OPTION ] ) );
		$this->assertSame( array( 'token' => '111:legacy-plain' ), Connections::read( 'telegram' ) );
	}

	/* -- The webhook's signing secret ------------------------------------------ */

	public function test_the_webhook_secret_is_not_kept_in_plain_text() {
		Webhook::keep_secret( 'whsec-plain-0123456789' );

		$this->assertStringStartsWith( Crypto::PREFIX, $GLOBALS['_af_options'][ Webhook::SECRET_OPTION ] );
		$this->assertStringNotContainsString( 'whsec-plain', $GLOBALS['_af_options'][ Webhook::SECRET_OPTION ] );
		$this->assertSame( 'whsec-plain-0123456789', Webhook::secret() );
		$this->assertTrue( Webhook::has_secret() );
	}

	public function test_a_legacy_plain_webhook_secret_still_signs_and_moves_to_encrypted() {
		$GLOBALS['_af_options'][ Webhook::SECRET_OPTION ] = 'legacy-secret-abc';

		$this->assertSame( 'legacy-secret-abc', Webhook::secret() );
		$this->assertStringStartsWith( Crypto::PREFIX, $GLOBALS['_af_options'][ Webhook::SECRET_OPTION ] );
		$this->assertSame( 'legacy-secret-abc', Webhook::secret() );
	}
}
