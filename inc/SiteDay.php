<?php
/**
 * The site's calendar day — the one definition every count of days uses.
 *
 * A day starts at midnight in the site's own timezone (Settings → General), his
 * ruling 12-17: at 04:55 on the 17th his +06:00 site still showed the 16th, and
 * picking the 17th in the Request Log found nothing.
 *
 * Requests are stored in GMT, and stay so. What lives here is the way from a
 * site day to the GMT moments that bound it, and back. ⛔ Nothing else may turn
 * a time into a day for a traffic count: two screens on two clocks disagree.
 *
 * ⚠️ Visits from AI are stored as a count per day, with no time, so a row keeps
 * the day it was written under: UTC before 1.64.6, the site's day since. Google,
 * Bing and Cloudflare date their own numbers and are not touched by this.
 *
 * @package Agentimus
 */

namespace Agentimus;

defined( 'ABSPATH' ) || exit;

final class SiteDay {

	/** The day it is now on the site, 'Y-m-d'. */
	public static function today() {
		return self::at( time() );
	}

	/**
	 * A day moved by whole days. Plain calendar arithmetic, so a 23- or 25-hour
	 * day never skips or repeats a date.
	 *
	 * @param string $day Y-m-d.
	 * @param int    $by  Days to add; negative goes back.
	 * @return string Y-m-d.
	 */
	public static function shift( $day, $by ) {
		return gmdate( 'Y-m-d', (int) strtotime( $day . ' 00:00:00 UTC' ) + (int) $by * DAY_IN_SECONDS );
	}

	/**
	 * First day of a window of this many days that ends today, today included.
	 *
	 * @param int $days Window length.
	 * @return string Y-m-d.
	 */
	public static function since( $days ) {
		return self::shift( self::today(), 1 - max( 1, (int) $days ) );
	}

	/**
	 * How many days from one day to another, both counted.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return int
	 */
	public static function count( $from, $to ) {
		return (int) round( ( strtotime( $to . ' 00:00:00 UTC' ) - strtotime( $from . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS ) + 1;
	}

	/**
	 * The GMT moment a day starts on the site.
	 *
	 * @param string $day Y-m-d.
	 * @return string 'Y-m-d H:i:s' in GMT.
	 */
	public static function start( $day ) {
		try {
			$at = new \DateTimeImmutable( $day . ' 00:00:00', wp_timezone() );
		} catch ( \Exception $e ) {
			return $day . ' 00:00:00'; // Not a date: it matches nothing sensible, as before.
		}
		return gmdate( 'Y-m-d H:i:s', $at->getTimestamp() );
	}

	/**
	 * The GMT moment a day is over — the next day's start, so a window is
	 * [start, end).
	 *
	 * @param string $day Y-m-d.
	 * @return string 'Y-m-d H:i:s' in GMT.
	 */
	public static function end( $day ) {
		return self::start( self::shift( $day, 1 ) );
	}

	/**
	 * The site's day at a Unix time.
	 *
	 * @param int $timestamp Unix time.
	 * @return string Y-m-d.
	 */
	public static function at( $timestamp ) {
		return ( new \DateTimeImmutable( '@' . (int) $timestamp ) )->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	}

	/**
	 * The site's day a stored GMT datetime falls in.
	 *
	 * @param string $gmt 'Y-m-d H:i:s' in GMT.
	 * @return string Y-m-d.
	 */
	public static function of( $gmt ) {
		return self::at( (int) strtotime( $gmt . ' UTC' ) );
	}

	/**
	 * SQL for the site's day of a GMT datetime column, for GROUP BY.
	 *
	 * MySQL's own CONVERT_TZ() needs timezone tables many hosts never load, and
	 * answers NULL without them — so the offsets are written into the query,
	 * one per clock change inside the window.
	 *
	 * @param string $column   Column name, from the caller's own literals.
	 * @param string $from_gmt The query's lower bound, 'Y-m-d H:i:s' in GMT.
	 * @return string SQL built from integers and dates we format; nothing to bind.
	 */
	public static function sql( $column, $from_gmt ) {
		$zone    = wp_timezone();
		$from    = (int) strtotime( $from_gmt . ' UTC' );
		$offset  = $zone->getOffset( new \DateTimeImmutable( '@' . $from ) );
		$seconds = (string) (int) $offset;
		$changes = $zone->getTransitions( $from, time() + DAY_IN_SECONDS );
		// The first entry is the window's own start, not a change. A plain offset has none.
		$changes = is_array( $changes ) ? array_slice( $changes, 1 ) : array();
		if ( $changes ) {
			$cases = '';
			foreach ( array_reverse( $changes ) as $c ) {
				$cases .= sprintf( " WHEN %s >= '%s' THEN %d", $column, gmdate( 'Y-m-d H:i:s', (int) $c['ts'] ), (int) $c['offset'] );
			}
			$seconds = "CASE$cases ELSE $seconds END";
		} elseif ( 0 === (int) $offset ) {
			return "DATE($column)";
		}
		return "DATE(DATE_ADD($column, INTERVAL $seconds SECOND))";
	}
}
