<?php
/**
 * Assist names the text models it prefers, in order.
 *
 * Without a preference the WordPress AI Client uses the FIRST model the provider
 * lists — and a provider lists models it no longer serves. On 2026-12-13 Google
 * listed a retired model first, so every Agentimus generation failed with the
 * provider's 404 while the site's own AI features, which state a preference,
 * kept working.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\Assist;
use PHPUnit\Framework\TestCase;

final class AssistModelPreferenceTest extends TestCase {

	protected function tearDown(): void {
		remove_all_filters( 'agentimus_ai_text_models' );
		parent::tearDown();
	}

	public function test_a_preference_is_always_stated() {
		$models = Assist::text_model_preference();
		$this->assertNotEmpty( $models, 'An empty list would hand the choice back to "whatever is listed first".' );
		foreach ( $models as $model ) {
			$this->assertTrue( is_string( $model ) && '' !== $model, 'Model ids only, so any provider serving the model may answer.' );
		}
	}

	public function test_a_site_can_set_its_own_order() {
		add_filter(
			'agentimus_ai_text_models',
			static function () {
				return array( 'my-model', array( 'google', 'gemini-x' ) );
			}
		);
		$this->assertSame( array( 'my-model', array( 'google', 'gemini-x' ) ), Assist::text_model_preference() );
	}

	public function test_its_own_calls_get_a_longer_wait_and_only_they_do() {
		// Seen 2026-12-13: a read-through of a 2,800-word article needed more than
		// the AI Client's 30 seconds and came back as a "network error".
		$default = 30.0;
		$this->assertSame( $default, apply_filters( 'wp_ai_client_default_request_timeout', $default, 'X' ), 'Untouched before.' );
		$during = Assist::with_patience(
			static function () use ( $default ) {
				return apply_filters( 'wp_ai_client_default_request_timeout', $default, 'X' );
			}
		);
		$this->assertSame( (float) Assist::REQUEST_TIMEOUT, (float) $during );
		$this->assertGreaterThan( 30, Assist::REQUEST_TIMEOUT );
		$this->assertLessThan( 60, Assist::REQUEST_TIMEOUT, 'Under the 60 seconds most web servers give a request.' );
		$this->assertSame( $default, apply_filters( 'wp_ai_client_default_request_timeout', $default, 'X' ), 'And untouched after: another plugin\'s calls keep the site\'s own limit.' );
	}

	public function test_junk_from_a_filter_is_dropped_and_never_empties_the_list() {
		add_filter(
			'agentimus_ai_text_models',
			static function () {
				return array( '', 42, array( 'only-one' ), array( 'google', '' ), null );
			}
		);
		$this->assertNotEmpty( Assist::text_model_preference(), 'A filter that returns nothing usable falls back to the defaults.' );
		$this->assertNotContains( 42, Assist::text_model_preference() );
	}
}
