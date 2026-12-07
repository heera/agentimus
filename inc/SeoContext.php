<?php
/**
 * The solo/coexist mode resolver — the single source of truth for "is a known
 * SEO suite active, and which one?".
 *
 * Agentimus runs in one of two modes:
 *   - solo:    no known SEO suite is active. Agentimus covers the basics a site
 *              needs (titles, descriptions, social cards, canonical, sitemap)
 *              on top of its agent-facing surfaces.
 *   - coexist: a known SEO suite owns search SEO. Agentimus defers on every
 *              surface the suite provides and adds only what it doesn't.
 *
 * Detection is evaluated live on every call, so the mode flips automatically
 * the moment a suite is activated or deactivated — there is no stored state to
 * go stale. The suites table below is the ONLY copy of the detection list;
 * {@see Schema::seo_plugin_present()} and {@see Sitemap::detect()} both read it
 * from here.
 *
 * @package Agentimus
 */

namespace Agentimus;

defined( 'ABSPATH' ) || exit;

final class SeoContext {

	/** @var string Option: the mode the cached surfaces were last built under. */
	const MODE_OPTION = 'agentimus_seo_mode';

	/**
	 * Watch for the mode changing between requests. Detection itself is live,
	 * but the mode is BAKED into cached surfaces — robots.txt/llms.txt advertise
	 * the promoted sitemap, schema defers, cards stand down — and the cache
	 * flush hooks deliberately ignore plugin (de)activations. Without this, a
	 * suite coming or going leaves stale advertising (up to and including 404
	 * sitemap links) until the next content edit.
	 */
	public static function watch() {
		add_action( 'init', array( __CLASS__, 'sync_cached_mode' ) );
	}

	/**
	 * Flush the content caches once per mode flip: compare the resolved mode to
	 * the one the caches were built under, rebuild on mismatch. A deactivated
	 * suite's constants are still loaded during its final request, so the flip
	 * lands on the request AFTER — which is exactly when this runs.
	 */
	public static function sync_cached_mode() {
		$mode = self::resolve()['mode'];
		if ( get_option( self::MODE_OPTION, '' ) === $mode ) {
			return;
		}
		update_option( self::MODE_OPTION, $mode, true );
		Cache::flush();
	}

	/**
	 * The known SEO suites, in priority order — when several are active (a
	 * misconfiguration, but it happens mid-migration), the FIRST active entry
	 * is the one Agentimus credits and links. This order predates this class:
	 * it is the sitemap detector's historical order, kept so `source` values
	 * in existing installs never change.
	 *
	 * Yoast and Rank Math serve `/sitemap_index.xml`; AIOSEO, SEOPress,
	 * The SEO Framework and ThinkRank serve `/sitemap.xml`.
	 *
	 * @return array<int,array{active:bool,id:string,label:string,sitemap_path:string}>
	 */
	public static function suites() {
		return array(
			array(
				'active'       => defined( 'WPSEO_VERSION' ),
				'id'           => 'yoast',
				'mutes'        => true, // SeoTakeover has an adapter.
				'label'        => __( 'Yoast SEO', 'agentimus' ),
				'sitemap_path' => '/sitemap_index.xml',
			),
			array(
				'active'       => class_exists( 'RankMath' ),
				'id'           => 'rankmath',
				'mutes'        => true, // SeoTakeover has an adapter.
				'label'        => __( 'Rank Math', 'agentimus' ),
				'sitemap_path' => '/sitemap_index.xml',
			),
			array(
				'active'       => defined( 'AIOSEO_VERSION' ),
				'id'           => 'aioseo',
				'mutes'        => false, // SeoTakeover has an adapter.
				'label'        => __( 'All in One SEO', 'agentimus' ),
				'sitemap_path' => '/sitemap.xml',
			),
			array(
				'active'       => defined( 'SEOPRESS_VERSION' ),
				'id'           => 'seopress',
				'mutes'        => false, // SeoTakeover has an adapter.
				'label'        => __( 'SEOPress', 'agentimus' ),
				'sitemap_path' => '/sitemap.xml',
			),
			array(
				'active'       => class_exists( '\\The_SEO_Framework\\Load' ),
				'id'           => 'seoframework',
				'mutes'        => false, // SeoTakeover has an adapter.
				'label'        => __( 'The SEO Framework', 'agentimus' ),
				'sitemap_path' => '/sitemap.xml',
			),
			array(
				'active'       => defined( 'THINKRANK_VERSION' ),
				'id'           => 'thinkrank',
				'mutes'        => false, // SeoTakeover has an adapter.
				'label'        => __( 'ThinkRank', 'agentimus' ),
				'sitemap_path' => '/sitemap.xml',
			),
		);
	}

	/**
	 * The suite Agentimus defers to — null when none is active, AND null when
	 * the owner chose "Let Agentimus Handle SEO" ({@see taking_over()}): then
	 * every deferral path (schema, the description meta tag, the sitemap and its
	 * robots.txt line) behaves exactly as on a site with no suite, because that
	 * is what the owner asked for. No Agentimus FILTER is applied here, so the
	 * deferral paths that predate modes keep their semantics:
	 * {@see Description::should_emit()} reads this signal directly (deliberately
	 * bypassing `agentimus_defer_schema`), while {@see Schema::seo_plugin_active()}
	 * layers that filter on top.
	 *
	 * Use {@see installed()} to NAME the suite on screen — it ignores the switch.
	 *
	 * @return array{id:string,label:string,sitemap_path:string}|null
	 */
	public static function detected() {
		return self::taking_over() ? null : self::installed();
	}

	/**
	 * The first active known suite, whatever the owner chose — for wording only
	 * ("Yoast SEO is still active"), never for deciding what to print.
	 *
	 * @return array{id:string,label:string,sitemap_path:string}|null
	 */
	public static function installed() {
		return self::detected_from( self::suites() );
	}

	/**
	 * Whether the owner switched on "Let Agentimus Handle SEO" and every
	 * active suite can be muted ({@see can_take_over()}). Off by default: two plugins printing the same tags hurts
	 * a site nobody configured, so stepping aside stays the default and taking
	 * over is the owner's own choice. With no suite installed the switch means
	 * nothing and this is false.
	 *
	 * @return bool
	 */
	public static function taking_over() {
		return self::takeover_on() && self::can_take_over( self::suites() );
	}

	/**
	 * The first active suite Agentimus cannot mute ('' when none): the reason
	 * the switch is not offered. Pure.
	 *
	 * @param array $suites Suites table in {@see suites()} shape.
	 * @return string Its label.
	 */
	public static function blocked_by( array $suites ) {
		foreach ( $suites as $suite ) {
			if ( ! empty( $suite['active'] ) && empty( $suite['mutes'] ) ) {
				return (string) $suite['label'];
			}
		}
		return '';
	}

	/**
	 * All or nothing (his call, 12-08): Agentimus takes over only when it can
	 * switch off EVERY active suite's copies of its tags ({@see SeoTakeover}).
	 * One suite it cannot mute would leave pages with two sets, so then it
	 * takes over nothing and steps aside as before. Pure.
	 *
	 * @param array $suites Suites table in {@see suites()} shape.
	 * @return bool False with no active suite.
	 */
	public static function can_take_over( array $suites ) {
		$active = 0;
		foreach ( $suites as $suite ) {
			if ( empty( $suite['active'] ) ) {
				continue;
			}
			if ( empty( $suite['mutes'] ) ) {
				return false;
			}
			$active++;
		}
		return $active > 0;
	}

	/**
	 * The saved switch, counted only for the suites the owner said yes beside.
	 *
	 * @return bool
	 */
	private static function takeover_on() {
		$settings = new Settings();
		return $settings->enabled( 'seo_takeover' )
			&& self::approved_for( self::suites(), (string) $settings->get( 'seo_takeover_for', '' ) );
	}

	/**
	 * Whether the owner's yes covers every active suite. The yes is given
	 * beside particular plugins, after reading what happens to THEM; a suite
	 * installed later (Yoast removed, Rank Math added) is never muted on the
	 * strength of it — Agentimus steps aside until the owner chooses again.
	 * Pure.
	 *
	 * @param array  $suites   Suites table in {@see suites()} shape.
	 * @param string $approved Comma-separated suite ids the yes was given beside.
	 * @return bool False with no active suite or an empty list.
	 */
	public static function approved_for( array $suites, $approved ) {
		$ok     = array_filter( array_map( 'trim', explode( ',', (string) $approved ) ) );
		$active = 0;
		foreach ( $suites as $suite ) {
			if ( empty( $suite['active'] ) ) {
				continue;
			}
			if ( ! in_array( $suite['id'], $ok, true ) ) {
				return false;
			}
			$active++;
		}
		return $active > 0;
	}

	/**
	 * Whether ANY known SEO suite is active — the boolean form of the raw signal.
	 *
	 * @return bool
	 */
	public static function plugin_present() {
		return null !== self::detected();
	}

	/**
	 * Resolve the current mode. Unlike the raw signal above, the verdict runs
	 * through the `agentimus_solo_mode` filter, so a site owner can force solo
	 * mode alongside a suite Agentimus knows (or hold coexist behavior for a
	 * suite it doesn't). Mode-gated features (head output, sitemap promotion,
	 * the mode surfaces) key off THIS; the pre-mode deferral paths key off the
	 * raw signal and are not affected by the filter.
	 *
	 * @return array{mode:string,plugin:array{id:string,label:string,sitemap_path:string}|null}
	 */
	public static function resolve() {
		return self::resolve_from( self::suites(), self::takeover_on() );
	}

	/**
	 * Whether Agentimus is in solo mode (filter included).
	 *
	 * @return bool
	 */
	public static function solo() {
		return 'solo' === self::resolve()['mode'];
	}

	/**
	 * Pure resolution over a suites table — the testable seam: tests fabricate
	 * tables with `active` flags set instead of defining plugin constants that
	 * would leak between test cases.
	 *
	 * @param array $suites   Suites table in {@see suites()} shape.
	 * @param bool  $takeover Whether "Let Agentimus Handle SEO" is on.
	 * @return array{mode:string,plugin:array{id:string,label:string,sitemap_path:string,mutes:bool}|null,takeover:bool,can_take_over:bool}
	 */
	public static function resolve_from( array $suites, $takeover = false ) {
		$plugin   = self::detected_from( $suites );
		$takeover = $takeover && self::can_take_over( $suites );

		/**
		 * Filter whether Agentimus runs in solo mode.
		 *
		 * @param bool       $solo   True when no known SEO suite was detected, or
		 *                           the owner chose to let Agentimus handle SEO.
		 * @param array|null $plugin The detected suite {id, label, sitemap_path}, or null.
		 */
		$solo = (bool) apply_filters( 'agentimus_solo_mode', null === $plugin || $takeover, $plugin );

		return array(
			'mode'     => $solo ? 'solo' : 'coexist',
			// The detected suite is reported even when the filter or the owner's
			// switch forces solo — the screens name the plugin ("Yoast SEO is
			// still active"), and hiding it would just make support threads harder.
			'plugin'   => $plugin,
			// True only while every active suite can be muted AND the owner chose Agentimus.
			'takeover' => $takeover,
			// Whether the switch is offered at all: every active suite can be muted.
			'can_take_over' => self::can_take_over( $suites ),
			// The first active suite Agentimus cannot mute, named on screen as
			// the reason the switch is not offered. '' when none.
			'blocked_by'    => self::blocked_by( $suites ),
			// Ids of every active suite: what the owner's yes is saved beside.
			'active_ids'    => array_values( array_map( 'strval', array_column( array_filter( $suites, static function ( $s ) { return ! empty( $s['active'] ); } ), 'id' ) ) ),
		);
	}

	/**
	 * First active suite in a table, or null. Pure; see {@see resolve_from()}.
	 *
	 * @param array $suites Suites table in {@see suites()} shape.
	 * @return array{id:string,label:string,sitemap_path:string,mutes:bool}|null
	 */
	public static function detected_from( array $suites ) {
		foreach ( $suites as $suite ) {
			if ( ! empty( $suite['active'] ) ) {
				return array(
					'id'           => (string) $suite['id'],
					'label'        => (string) $suite['label'],
					'sitemap_path' => (string) $suite['sitemap_path'],
					// Whether Agentimus can switch its tags off ({@see SeoTakeover}).
					'mutes'        => ! empty( $suite['mutes'] ),
				);
			}
		}
		return null;
	}
}
