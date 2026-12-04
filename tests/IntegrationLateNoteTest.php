<?php
/**
 * A notice that waited in the queue must say when it happened.
 *
 * heera.it 12-04: write-description edits from Dec 2 reached Telegram two days
 * later, worded in the present tense with no time on them — the owner read them
 * as edits happening while he browsed wp-admin. WP-cron on a cached site only
 * drains the queue when a request reaches PHP, so a late delivery is normal
 * there; a late delivery that LOOKS current is the bug.
 *
 * @package Agentimus
 */

namespace Agentimus\Tests;

use Agentimus\Integrations\Events;
use Agentimus\Integrations\Services\Discord;
use Agentimus\Integrations\Services\Slack;
use Agentimus\Integrations\Services\Telegram;
use PHPUnit\Framework\TestCase;

final class IntegrationLateNoteTest extends TestCase {

	private function envelope( int $at ): array {
		return array(
			'event' => Events::AGENT_WROTE_CONTENT,
			'site'  => 'https://example.test/',
			'at'    => $at,
			'data'  => array( 'action' => 'update', 'title' => 'Hello', 'ability' => 'agentimus/write-description' ),
		);
	}

	public function test_a_fresh_notice_carries_no_note() {
		$this->assertSame( '', Events::late_note( $this->envelope( time() - 40 ) ) );
	}

	public function test_a_notice_without_a_time_carries_no_note() {
		$this->assertSame( '', Events::late_note( array( 'data' => array() ) ) );
	}

	public function test_a_late_notice_names_when_it_happened() {
		$at = gmmktime( 3, 0, 0, 12, 2, 2026 );
		$this->assertSame( 'Happened Dec 2, 3:00 am — sent late.', Events::late_note( $this->envelope( $at ), $at + 2 * DAY_IN_SECONDS ) );
	}

	public function test_telegram_says_it_on_a_late_notice_only() {
		$late  = Telegram::format( Events::AGENT_WROTE_CONTENT, $this->envelope( time() - 2 * DAY_IN_SECONDS ) );
		$fresh = Telegram::format( Events::AGENT_WROTE_CONTENT, $this->envelope( time() - 40 ) );
		$this->assertStringContainsString( 'sent late.', $late );
		$this->assertStringNotContainsString( 'sent late', $fresh );
		$this->assertStringStartsWith( $fresh, $late, 'the note is added, the message itself unchanged' );
	}

	public function test_slack_says_it_in_the_notification_and_the_message() {
		$env = $this->envelope( time() - 2 * DAY_IN_SECONDS );
		$this->assertStringContainsString( 'sent late.', Slack::fallback( Events::AGENT_WROTE_CONTENT, $env ) );
		$this->assertStringContainsString( 'sent late.', (string) wp_json_encode( Slack::blocks( Events::AGENT_WROTE_CONTENT, $env ) ) );
		$this->assertStringNotContainsString( 'sent late', (string) wp_json_encode( Slack::blocks( Events::AGENT_WROTE_CONTENT, $this->envelope( time() - 40 ) ) ) );
	}

	public function test_discord_stamps_every_embed_and_says_late_when_late() {
		$at    = time() - 2 * DAY_IN_SECONDS;
		$embed = Discord::embed( Events::AGENT_WROTE_CONTENT, $this->envelope( $at ) );
		$this->assertSame( gmdate( 'c', $at ), $embed['timestamp'], 'Discord shows the event time in each reader’s own clock' );
		$this->assertStringContainsString( 'sent late.', $embed['footer']['text'] );
		$fresh = Discord::embed( Events::AGENT_WROTE_CONTENT, $this->envelope( time() - 40 ) );
		$this->assertStringNotContainsString( 'sent late', $fresh['footer']['text'] );
	}
}
