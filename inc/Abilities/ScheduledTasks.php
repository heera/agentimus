<?php
/**
 * read-scheduled-tasks: which of WordPress's scheduled tasks are overdue.
 *
 * WordPress runs its scheduled tasks (wp-cron) only when a request reaches PHP.
 * On cached and shared hosting that can be rare, and nothing says so: queued
 * notices, update checks and this plugin's own daily checks simply wait.
 * heera.it 12-04: notices sat two days in the queue and Site Health named one
 * late core task — never the whole list, never what to do about it.
 *
 * Only reads. A task's arguments are never shown: plugins put real data in them.
 *
 * @package Agentimus
 */

namespace Agentimus\Abilities;

defined( 'ABSPATH' ) || exit;

final class ScheduledTasks {

	/** A task this far past its time is overdue; anything less is the normal wait for a visit. */
	const LATE_AFTER = 10 * MINUTE_IN_SECONDS;

	/** At most this many overdue tasks are listed; overdueTotal stays the true count. */
	const LIST_CAP = 50;

	/**
	 * The overdue tasks, oldest first, and one plain sentence about them.
	 *
	 * @param int|null $now The clock (tests pin it).
	 * @return array
	 */
	public static function read( $now = null ) {
		$now   = null === $now ? time() : (int) $now;
		$cron  = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		$cron  = is_array( $cron ) ? $cron : array();
		$total = 0;
		$late  = array();

		foreach ( $cron as $at => $hooks ) {
			if ( ! is_numeric( $at ) || ! is_array( $hooks ) ) {
				continue; // The array's own 'version' key, or a corrupt entry.
			}
			foreach ( $hooks as $hook => $events ) {
				foreach ( (array) $events as $event ) {
					++$total;
					if ( $now - (int) $at < self::LATE_AFTER ) {
						continue;
					}
					$late[] = array(
						'hook'      => (string) $hook,
						'dueAt'     => gmdate( 'c', (int) $at ),
						'lateSecs'  => $now - (int) $at,
						'repeats'   => is_array( $event ) && ! empty( $event['schedule'] ) ? (string) $event['schedule'] : '',
						'agentimus' => 0 === strpos( (string) $hook, 'agentimus' ),
					);
				}
			}
		}

		usort( $late, static function ( $a, $b ) {
			return $b['lateSecs'] <=> $a['lateSecs'];
		} );

		$disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$oldest   = $late ? (int) $late[0]['lateSecs'] : 0;

		return array(
			'onTime'         => ! $late,
			'scheduledTotal' => $total,
			'overdueTotal'   => count( $late ),
			'oldestLateSecs' => $oldest,
			'cronDisabled'   => $disabled,
			'overdue'        => array_slice( $late, 0, self::LIST_CAP ),
			'summary'        => self::summary( count( $late ), $total, $oldest, $disabled ),
		);
	}

	/**
	 * What the numbers mean, and what a site owner without server access can do.
	 *
	 * @param int  $overdue  Overdue tasks.
	 * @param int  $total    All scheduled tasks.
	 * @param int  $oldest   Seconds the oldest is late.
	 * @param bool $disabled DISABLE_WP_CRON is set.
	 * @return string
	 */
	private static function summary( $overdue, $total, $oldest, $disabled ) {
		if ( 0 === $overdue ) {
			return sprintf(
				/* translators: %d: number of scheduled tasks. */
				_n( 'The %d scheduled task is on time.', 'All %d scheduled tasks are on time.', $total, 'agentimus' ),
				$total
			);
		}
		$head = sprintf(
			/* translators: 1: number of overdue tasks, 2: how late the oldest is, e.g. "2 days". */
			_n( '%1$d task is overdue, the oldest by %2$s.', '%1$d tasks are overdue, the oldest by %2$s.', $overdue, 'agentimus' ),
			$overdue,
			self::span( $oldest )
		);
		$cron_url = site_url( '/wp-cron.php' );
		if ( $disabled ) {
			return $head . ' ' . sprintf(
				/* translators: %s: the site's wp-cron.php address. */
				__( 'WordPress’s own scheduler is turned off here (DISABLE_WP_CRON), so tasks run only when something outside calls %s — and nothing has lately.', 'agentimus' ),
				$cron_url
			);
		}
		return $head . ' ' . sprintf(
			/* translators: %s: the site's wp-cron.php address. */
			__( 'WordPress runs scheduled tasks only when a visit reaches it, which on a cached or quiet site can be rare. A free outside cron service calling %s every few minutes keeps them on time (if a CDN caches the site, that address must bypass its cache). If tasks stay overdue even while visits arrive, the oldest may be failing each time it runs: start with it.', 'agentimus' ),
			$cron_url
		);
	}

	/**
	 * Seconds in the plainest whole unit: minutes, hours or days.
	 *
	 * @param int $secs Seconds.
	 * @return string
	 */
	public static function span( $secs ) {
		$secs = max( 0, (int) $secs );
		if ( $secs < 2 * HOUR_IN_SECONDS ) {
			$n = (int) floor( $secs / MINUTE_IN_SECONDS );
			/* translators: %d: number of minutes. */
			return sprintf( _n( '%d minute', '%d minutes', $n, 'agentimus' ), $n );
		}
		if ( $secs < 2 * DAY_IN_SECONDS ) {
			$n = (int) floor( $secs / HOUR_IN_SECONDS );
			/* translators: %d: number of hours. */
			return sprintf( _n( '%d hour', '%d hours', $n, 'agentimus' ), $n );
		}
		$n = (int) floor( $secs / DAY_IN_SECONDS );
		/* translators: %d: number of days. */
		return sprintf( _n( '%d day', '%d days', $n, 'agentimus' ), $n );
	}
}
