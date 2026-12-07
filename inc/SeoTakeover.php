<?php
/**
 * "Let Agentimus handle SEO" alongside a suite that stays installed.
 *
 * With the switch on, Agentimus prints titles, the meta description,
 * canonical links, share cards and structured data. A suite that keeps
 * running prints them too, so every page would carry two sets. For Yoast SEO
 * and Rank Math this class switches off exactly those tags, through each
 * plugin's own public hooks, and leaves the rest of the plugin alone:
 * robots, breadcrumbs, redirects, its sitemap and its editor tools.
 *
 * ⛔ Nothing here runs unless BOTH hold: the owner turned the switch on, and
 * EVERY active suite has an adapter ({@see SeoContext::can_take_over()}).
 * All or nothing (his call, 12-08): beside a suite without one, Agentimus
 * takes over nothing and the switch is not offered.
 *
 * ⛔ Hooks only, never output surgery: if a suite renames a hook, its tag
 * comes back (two sets again, which the warning already describes) rather
 * than a page losing something we cut out by pattern.
 *
 * Hooks read from Yoast SEO 29.0 and Rank Math 1.0.283.
 *
 * @package Agentimus
 */

namespace Agentimus;

defined( 'ABSPATH' ) || exit;

final class SeoTakeover {

	/** Suites with an adapter here. Keep SeoContext::suites()' `mutes` in step. */
	const ADAPTERS = array( 'yoast', 'rankmath' );

	/**
	 * Yoast presenters Agentimus replaces, by the name after
	 * `Yoast\WP\SEO\Presenters\`. A trailing `\` takes a whole family.
	 */
	const YOAST_MUTED = array( 'Title_Presenter', 'Meta_Description_Presenter', 'Canonical_Presenter', 'Schema_Presenter', 'Open_Graph\\', 'Twitter\\' );

	/**
	 * Hook in on front-end requests. The check waits for `wp`, when the suites
	 * have loaded and before the head prints.
	 */
	public static function register() {
		if ( is_admin() ) {
			return;
		}
		add_action( 'wp', array( __CLASS__, 'maybe_mute' ) );
	}

	/** On `wp`: mute the active suites that have an adapter, if the owner asked. */
	public static function maybe_mute() {
		// taking_over(): the switch, the owner's yes for THESE suites, and all of them mutable.
		self::mute( self::adapters_for( SeoContext::suites(), SeoContext::taking_over() ) );
	}

	/**
	 * Which adapters apply: every ACTIVE suite that has one, and none at all
	 * unless the switch is on. Pure — the tests' seam.
	 *
	 * @param array $suites   Suites table in {@see SeoContext::suites()} shape.
	 * @param bool  $takeover Whether "Let Agentimus handle SEO" is on.
	 * @return string[] Suite ids.
	 */
	public static function adapters_for( array $suites, $takeover ) {
		// All or nothing: beside a suite we cannot mute, touch none of them.
		if ( ! $takeover || ! SeoContext::can_take_over( $suites ) ) {
			return array();
		}
		$out = array();
		foreach ( $suites as $suite ) {
			if ( ! empty( $suite['active'] ) && in_array( $suite['id'], self::ADAPTERS, true ) ) {
				$out[] = (string) $suite['id'];
			}
		}
		return $out;
	}

	/**
	 * Attach the adapters.
	 *
	 * @param string[] $ids Suite ids from {@see adapters_for()}.
	 */
	public static function mute( array $ids ) {
		if ( in_array( 'yoast', $ids, true ) ) {
			// Yoast builds its head from a list of presenter classes.
			add_filter( 'wpseo_frontend_presenter_classes', array( __CLASS__, 'strip_yoast_presenters' ), PHP_INT_MAX );
			// It also filters the document title at 15, which would win over
			// ours, and it removes WordPress's own title tag and canonical.
			add_action( 'wp_head', array( __CLASS__, 'release_yoast_title' ), 0 );
			add_action( 'wp_head', array( __CLASS__, 'core_title_tag' ), 1 );
			add_action( 'wp_head', array( __CLASS__, 'core_canonical' ), 10 );
		}
		if ( in_array( 'rankmath', $ids, true ) ) {
			// Empty means "print nothing" for each of these: Rank Math checks
			// Str::is_non_empty() before every tag, and its title filter falls
			// back to WordPress's own title.
			add_filter( 'rank_math/frontend/title', array( __CLASS__, 'nothing' ), PHP_INT_MAX );
			add_filter( 'rank_math/frontend/description', array( __CLASS__, 'nothing' ), PHP_INT_MAX );
			add_filter( 'rank_math/frontend/canonical', array( __CLASS__, 'nothing' ), PHP_INT_MAX );
			add_filter( 'rank_math/json_ld', array( __CLASS__, 'no_schema' ), PHP_INT_MAX );
			// Share cards print from these three actions; empty them before
			// Rank Math's head runs (wp_head, 1). It also removes WordPress's
			// canonical there, so ours goes back afterwards.
			add_action( 'wp_head', array( __CLASS__, 'release_rank_math_cards' ), 0 );
			add_action( 'wp_head', array( __CLASS__, 'core_canonical' ), 10 );
		}
	}

	/**
	 * Drop the presenters Agentimus replaces. Robots, rel prev/next and
	 * webmaster verification stay Yoast's.
	 *
	 * @param mixed $classes Fully qualified presenter class names.
	 * @return mixed
	 */
	public static function strip_yoast_presenters( $classes ) {
		if ( ! is_array( $classes ) ) {
			return $classes;
		}
		$base = 'Yoast\\WP\\SEO\\Presenters\\';
		return array_values(
			array_filter(
				$classes,
				static function ( $class ) use ( $base ) {
					$name = 0 === strpos( (string) $class, $base ) ? substr( (string) $class, strlen( $base ) ) : (string) $class;
					foreach ( self::YOAST_MUTED as $muted ) {
						if ( '\\' === substr( $muted, -1 ) ? 0 === strpos( $name, $muted ) : $name === $muted ) {
							return false;
						}
					}
					return true;
				}
			)
		);
	}

	/**
	 * Take Yoast's document-title filters off (its front-end integration hooks
	 * `pre_get_document_title` and `wp_title` at 15), so the title comes from
	 * WordPress and Agentimus's SEO title field.
	 */
	public static function release_yoast_title() {
		foreach ( array( 'pre_get_document_title', 'wp_title' ) as $hook ) {
			foreach ( self::callbacks( $hook, 15 ) as $cb ) {
				if ( is_array( $cb ) && is_object( $cb[0] ) && 0 === strpos( get_class( $cb[0] ), 'Yoast\\WP\\SEO\\' ) ) {
					remove_filter( $hook, $cb, 15 );
				}
			}
		}
	}

	/** WordPress's own `<title>`, which Yoast removed; its title presenter is gone now. */
	public static function core_title_tag() {
		if ( function_exists( '_wp_render_title_tag' ) && ! has_action( 'wp_head', '_wp_render_title_tag' ) ) {
			_wp_render_title_tag();
		}
	}

	/** WordPress's own canonical for single views, which the suite removed. */
	public static function core_canonical() {
		if ( function_exists( 'rel_canonical' ) && ! has_action( 'wp_head', 'rel_canonical' ) ) {
			rel_canonical();
		}
	}

	/** Empty Rank Math's share-card actions (Open Graph, X, Slack). */
	public static function release_rank_math_cards() {
		foreach ( array( 'facebook', 'twitter', 'slack' ) as $network ) {
			remove_all_actions( 'rank_math/opengraph/' . $network );
		}
	}

	/**
	 * Filter callback: print nothing.
	 *
	 * @return string
	 */
	public static function nothing() {
		return '';
	}

	/**
	 * Filter callback: no structured data.
	 *
	 * @return array
	 */
	public static function no_schema() {
		return array();
	}

	/**
	 * The callbacks on a hook at one priority.
	 *
	 * @param string $hook     Hook name.
	 * @param int    $priority Priority.
	 * @return array
	 */
	private static function callbacks( $hook, $priority ) {
		global $wp_filter;
		if ( empty( $wp_filter[ $hook ] ) || empty( $wp_filter[ $hook ]->callbacks[ $priority ] ) ) {
			return array();
		}
		return array_column( $wp_filter[ $hook ]->callbacks[ $priority ], 'function' );
	}
}
