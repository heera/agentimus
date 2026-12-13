<?php
/**
 * Bing's URL check answers some failures with a bare code ("ERROR!!! UnknownError").
 * The owner reads a sentence instead — on the Bing card and in Page Insight alike.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\Bing\Rest;
use PHPUnit\Framework\TestCase;

final class BingPlainErrorTest extends TestCase {

	public function test_unknown_error_says_it_was_bing_and_to_try_again() {
		$this->assertSame( 'Bing had a problem on its side and gave no reason. Try again in a few minutes.', Rest::plain_error( 'ERROR!!! UnknownError' ) );
	}

	public function test_a_refused_key_says_to_reconnect() {
		$this->assertSame( 'Bing refused the saved API key. Reconnect Bing Webmaster Tools.', Rest::plain_error( 'ERROR!!! InvalidApiKey' ) );
	}

	public function test_any_other_message_loses_only_the_shouting_prefix() {
		$this->assertSame( 'NotAuthorized', Rest::plain_error( 'ERROR!!! NotAuthorized' ) );
		$this->assertSame( 'Bing answered with status 503.', Rest::plain_error( 'Bing answered with status 503.' ) );
	}
}
