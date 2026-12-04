<?php
/**
 * read-scheduled-tasks: which of WordPress's scheduled tasks are overdue.
 *
 * heera.it 12-04: notices sat in the queue for two days and Site Health named
 * one late core task — nothing showed the whole picture. On cached and shared
 * hosting WordPress runs its scheduled tasks only when a visit reaches PHP, so
 * this is a common, silent failure.
 *
 * @package Agentimus
 */

namespace Agentimus\Tests;

use Agentimus\Abilities\ScheduledTasks;
use PHPUnit\Framework\TestCase;

final class ScheduledTasksTest extends TestCase {

	protected function tearDown(): void {
		unset( $GLOBALS['_af_cron'] );
	}

	private function event( string $schedule = '' ): array {
		return array( md5( 'x' ) => array( 'schedule' => '' === $schedule ? false : $schedule, 'args' => array( 'secret' => 'never shown' ) ) );
	}

	public function test_nothing_overdue_says_so() {
		$now = 1800000000;
		$GLOBALS['_af_cron'] = array(
			$now + 3600 => array( 'wp_version_check' => $this->event( 'twicedaily' ) ),
			$now - 60   => array( 'agentimus_integrations_deliver' => $this->event() ), // Due a minute ago: normal.
			'version'   => 2,
		);
		$out = ScheduledTasks::read( $now );

		$this->assertTrue( $out['onTime'] );
		$this->assertSame( 0, $out['overdueTotal'] );
		$this->assertSame( 2, $out['scheduledTotal'] );
		$this->assertSame( array(), $out['overdue'] );
		$this->assertStringContainsString( 'on time', $out['summary'] );
	}

	public function test_overdue_tasks_are_listed_oldest_first_with_how_late() {
		$now = 1800000000;
		$GLOBALS['_af_cron'] = array(
			$now - 3 * HOUR_IN_SECONDS => array( 'agentimus_integrations_deliver' => $this->event() ),
			$now - 2 * DAY_IN_SECONDS  => array( 'wp_privacy_delete_old_export_files' => $this->event( 'hourly' ) ),
			$now + 600                 => array( 'wp_version_check' => $this->event( 'twicedaily' ) ),
			'version'                  => 2,
		);
		$out = ScheduledTasks::read( $now );

		$this->assertFalse( $out['onTime'] );
		$this->assertSame( 2, $out['overdueTotal'] );
		$this->assertSame( 2 * DAY_IN_SECONDS, $out['oldestLateSecs'] );
		$this->assertSame( 'wp_privacy_delete_old_export_files', $out['overdue'][0]['hook'] );
		$this->assertSame( 'hourly', $out['overdue'][0]['repeats'] );
		$this->assertFalse( $out['overdue'][0]['agentimus'] );
		$this->assertSame( gmdate( 'c', $now - 2 * DAY_IN_SECONDS ), $out['overdue'][0]['dueAt'] );
		$this->assertSame( 'agentimus_integrations_deliver', $out['overdue'][1]['hook'] );
		$this->assertSame( '', $out['overdue'][1]['repeats'], 'a one-off task repeats never' );
		$this->assertTrue( $out['overdue'][1]['agentimus'] );
		$this->assertStringContainsString( '2 tasks are overdue, the oldest by 2 days', $out['summary'] );
		$this->assertStringContainsString( '/wp-cron.php', $out['summary'], 'the fix a shared-hosting owner can make is named' );
	}

	public function test_a_task_s_arguments_are_never_shown() {
		$now = 1800000000;
		$GLOBALS['_af_cron'] = array( $now - DAY_IN_SECONDS => array( 'some_hook' => $this->event() ), 'version' => 2 );
		$this->assertStringNotContainsString( 'never shown', (string) wp_json_encode( ScheduledTasks::read( $now ) ) );
	}

	public function test_the_list_is_bounded_and_the_total_stays_true() {
		$now  = 1800000000;
		$cron = array( 'version' => 2 );
		for ( $i = 1; $i <= ScheduledTasks::LIST_CAP + 7; $i++ ) {
			$cron[ $now - DAY_IN_SECONDS - $i ] = array( 'hook_' . $i => $this->event() );
		}
		$GLOBALS['_af_cron'] = $cron;
		$out = ScheduledTasks::read( $now );

		$this->assertCount( ScheduledTasks::LIST_CAP, $out['overdue'] );
		$this->assertSame( ScheduledTasks::LIST_CAP + 7, $out['overdueTotal'] );
	}

	public function test_lateness_reads_in_plain_units() {
		$this->assertSame( '45 minutes', ScheduledTasks::span( 45 * MINUTE_IN_SECONDS ) );
		$this->assertSame( '5 hours', ScheduledTasks::span( 5 * HOUR_IN_SECONDS ) );
		$this->assertSame( '3 days', ScheduledTasks::span( 3 * DAY_IN_SECONDS + 100 ) );
	}
}
