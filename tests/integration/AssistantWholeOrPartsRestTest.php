<?php
/**
 * POST /assistant/compose with an approved outline writes the article WHOLE, in
 * one call — unless the brief asks for more than one call can hold, and the
 * caller has said it can write in parts instead. That refusal must cost nothing:
 * it is decided from the brief, before any AI is asked.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Settings;

final class AssistantWholeOrPartsRestTest extends RestTestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION, array() ), array( 'enable_agent_writes' => true ) ) );
		// No provider: any request that reaches the AI answers 503, so a 409 here
		// proves the decision was made before that point.
		add_filter( 'wp_supports_ai', '__return_false' );
		wp_set_current_user( $this->admin );
	}

	private function compose( $brief, $parts_ok ) {
		$request = new \WP_REST_Request( 'POST', '/agentimus/v1/assistant/compose' );
		$request->set_param( 'prompt', $brief );
		$request->set_param( 'type', 'post' );
		$request->set_param( 'outline', array( 'title' => 'Tea', 'sections' => array( array( 'heading' => 'One', 'note' => '' ) ) ) );
		if ( $parts_ok ) {
			$request->set_param( 'parts_ok', true );
		}
		return rest_do_request( $request );
	}

	public function test_a_long_article_is_handed_back_to_be_written_in_parts() {
		$resp = $this->compose( 'A 5000 words guide to tea.', true );
		$this->assertSame( 409, $resp->get_status() );
		$this->assertSame( 'agentimus_write_in_parts', $resp->get_data()['code'] );
	}

	public function test_an_ordinary_article_goes_to_the_one_call() {
		$resp = $this->compose( 'An article on tea within 1000 words.', true );
		$this->assertSame( 503, $resp->get_status(), 'It reached the AI step.' );
	}

	public function test_a_caller_that_cannot_write_in_parts_is_never_handed_back() {
		$resp = $this->compose( 'A 5000 words guide to tea.', false );
		$this->assertSame( 503, $resp->get_status() );
	}
}
