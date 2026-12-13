<?php
/**
 * POST /assistant/plan with review=true is the editor's read-through: the
 * instruction is the plugin's own, so the caller sends none.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Settings;

final class AssistantReviewRestTest extends RestTestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION, array() ), array( 'enable_agent_writes' => true ) ) );
		add_filter( 'wp_supports_ai', '__return_false' ); // Reaching the AI step answers 503.
		wp_set_current_user( $this->admin );
	}

	private function plan( array $params ) {
		$request = new \WP_REST_Request( 'POST', '/agentimus/v1/assistant/plan' );
		$request->set_param( 'outline', array( array( 'type' => 'core/paragraph', 'text' => 'Some text.' ) ) );
		foreach ( $params as $k => $v ) {
			$request->set_param( $k, $v );
		}
		return rest_do_request( $request );
	}

	public function test_a_read_through_needs_no_instruction() {
		$this->assertSame( 503, $this->plan( array( 'review' => true ) )->get_status(), 'It got as far as the AI.' );
	}

	public function test_an_ordinary_plan_still_needs_one() {
		$resp = $this->plan( array() );
		$this->assertSame( 400, $resp->get_status() );
		$this->assertSame( 'agentimus_plan_empty', $resp->get_data()['code'] );
	}
}
