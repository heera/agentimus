<?php
/**
 * PageCache — is a full-page cache answering for this site's pages?
 *
 * ⛔ WHY THIS EXISTS. "Traffic from AI" is counted on the server unless the
 * owner turns on CDN mode ({@see Referrals::beacon_enabled()}). A page served
 * from a cache in front of PHP — Cloudflare, Nginx, Varnish, a caching plugin —
 * never runs WordPress, so a reader an assistant sent to a cached page is never
 * counted. The count was silently low, and nothing on the screen said so: the
 * owner had to already know a switch existed to learn they needed it. This
 * asks the site for its own home page, reads what answered, and lets the AI
 * Traffic screen name the gap.
 *
 * It only ever says "a cache IS there" on evidence — a header a cache wrote,
 * or a caching plugin's drop-in. No evidence is "not seen", never "none".
 *
 * @package Agentimus
 */

namespace Agentimus\Activity;

defined( 'ABSPATH' ) || exit;

final class PageCache {

	/** @var string Where the last look is kept (autoload off). */
	const OPTION = 'agentimus_page_cache';

	/** @var int Seconds before the site is asked again. */
	const TTL = DAY_IN_SECONDS;

	/** @var int Seconds the look may take. */
	const TIMEOUT = 5;

	/**
	 * Name the cache a response came through, from its headers alone. PURE.
	 *
	 * A MISS counts: it means the cache considered the page and will keep
	 * it, so the next reader is served without WordPress. A BYPASS or
	 * DYNAMIC does not — that page always reaches WordPress.
	 *
	 * @param array<string,string> $headers Response headers, any case.
	 * @return string The cache's name, or '' when nothing says one answered.
	 */
	public static function name_from_headers( array $headers ) {
		$h = array();
		foreach ( $headers as $name => $value ) {
			$h[ strtolower( (string) $name ) ] = strtolower( trim( is_array( $value ) ? (string) reset( $value ) : (string) $value ) );
		}
		$get     = static function ( $name ) use ( $h ) {
			return isset( $h[ $name ] ) ? $h[ $name ] : '';
		};
		$storing = array( 'hit', 'miss', 'expired', 'stale', 'updating', 'revalidated' );

		if ( in_array( $get( 'cf-cache-status' ), $storing, true ) ) {
			return 'Cloudflare';
		}
		// "hit", "miss", "hit,private" … — the first word is the verdict.
		$litespeed = strtok( $get( 'x-litespeed-cache' ), ',' );
		if ( in_array( $litespeed, array( 'hit', 'miss' ), true ) ) {
			return 'LiteSpeed Cache';
		}
		if ( in_array( $get( 'x-qc-cache' ), array( 'hit', 'miss' ), true ) ) {
			return 'QUIC.cloud';
		}
		if ( in_array( $get( 'x-kinsta-cache' ), $storing, true ) ) {
			return 'Kinsta';
		}
		if ( in_array( $get( 'x-sucuri-cache' ), $storing, true ) ) {
			return 'Sucuri';
		}
		foreach ( array( 'x-fastcgi-cache', 'x-nginx-cache', 'x-proxy-cache', 'x-cache-status', 'x-srcache-fetch-status' ) as $name ) {
			if ( in_array( $get( $name ), $storing, true ) ) {
				return __( 'your server’s page cache', 'agentimus' );
			}
		}
		// x-cache is written by many layers ("HIT", "Hit from cloudfront").
		// Only a hit is evidence: a miss there is also what an uncacheable
		// page answers.
		if ( 0 === strpos( $get( 'x-cache' ), 'hit' ) ) {
			return false !== strpos( $get( 'x-cache' ), 'cloudfront' ) ? 'CloudFront' : __( 'a cache in front of your site', 'agentimus' );
		}
		// A shared cache stamps how old its copy is.
		if ( (int) $get( 'age' ) > 0 ) {
			return __( 'a cache in front of your site', 'agentimus' );
		}
		return '';
	}

	/**
	 * Whether a caching plugin's drop-in is installed and switched on — the
	 * one page cache that writes no header (WP Rocket, WP Super Cache, W3TC…
	 * answer before plugins load).
	 *
	 * @return bool
	 */
	public static function plugin_cache_on() {
		$on = defined( 'WP_CACHE' ) && WP_CACHE && defined( 'WP_CONTENT_DIR' ) && is_readable( WP_CONTENT_DIR . '/advanced-cache.php' );
		/**
		 * Filter whether a caching plugin is serving this site's pages.
		 *
		 * @param bool $on Whether the page-cache drop-in is installed and on.
		 */
		return (bool) apply_filters( 'agentimus_page_cache_plugin', $on );
	}

	/**
	 * Ask the site for its own home page, as a visitor with no cookies, and
	 * store what answered.
	 *
	 * @return array{detected:bool,by:string,at:int}
	 */
	public static function look() {
		$by = '';
		// Asked exactly as a visitor would — no cache-busting, which would
		// both miss the cached answer and seed the cache with a junk URL.
		$response = wp_remote_get( home_url( '/' ), array(
			'timeout'             => self::TIMEOUT,
			'redirection'         => 3,
			'limit_response_size' => 2048,
			'cookies'             => array(),
		) );
		if ( ! is_wp_error( $response ) ) {
			$headers = wp_remote_retrieve_headers( $response );
			$headers = is_object( $headers ) && method_exists( $headers, 'getAll' ) ? $headers->getAll() : (array) $headers;
			$by      = self::name_from_headers( $headers );
		}
		if ( '' === $by && self::plugin_cache_on() ) {
			$by = __( 'a caching plugin', 'agentimus' );
		}

		$state = array( 'detected' => '' !== $by, 'by' => $by, 'at' => time() );
		update_option( self::OPTION, $state, false );
		return $state;
	}

	/**
	 * The last look, without asking again. at = 0 means never looked.
	 *
	 * @return array{detected:bool,by:string,at:int}
	 */
	public static function state() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'detected' => ! empty( $stored['detected'] ),
			'by'       => isset( $stored['by'] ) ? (string) $stored['by'] : '',
			'at'       => isset( $stored['at'] ) ? (int) $stored['at'] : 0,
		);
	}

	/**
	 * Look again when the last look is older than a day — and only while it
	 * matters: with CDN mode on, a cache no longer hides anything, so the
	 * site is not asked at all.
	 *
	 * @return void
	 */
	public static function refresh_if_stale() {
		if ( Referrals::beacon_enabled() ) {
			return;
		}
		$state = self::state();
		if ( time() - $state['at'] >= self::TTL ) {
			self::look();
		}
	}

	/**
	 * What the AI Traffic report says about a cache: whether one was seen
	 * hiding server-side counts. With CDN mode on nothing is hidden, so this
	 * answers "not detected" without consulting the stored look.
	 *
	 * @return array{detected:bool,by:string,at:int}
	 */
	public static function for_report() {
		if ( Referrals::beacon_enabled() ) {
			return array( 'detected' => false, 'by' => '', 'at' => 0 );
		}
		return self::state();
	}
}
