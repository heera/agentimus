<?php
/**
 * Sitemap detection — the single source of truth for *which* XML sitemap this
 * site serves and *who* owns it, linked from robots.txt, llms.txt and the
 * discovery document.
 *
 * Two postures, decided by the mode ({@see SeoContext}):
 *   - solo (no SEO suite): Agentimus's own sitemap is promoted to THE sitemap —
 *     it carries per-URL lastmod dates, which core's wp-sitemap leaves out —
 *     and core's duplicate is switched off ({@see register()}). The promoted
 *     index is served AT core's own address, /wp-sitemap.xml: that path is
 *     what the world registers in search consoles, so taking over the sitemap
 *     must never move it. The other doors — /sitemap.xml (the de-facto web
 *     convention crawlers guess blind) and the legacy /agentimus-sitemap.xml —
 *     answer with a permanent redirect, so a registration made years ago, or
 *     under an earlier Agentimus, keeps working ({@see route_for()}).
 *   - coexist: Agentimus never competes. It detects the existing sitemap
 *     (core's or the suite's) and links that; its own generator is only the
 *     opt-in fallback when nobody else provides one — served at the legacy
 *     path, with no redirects, so it never shadows an address another plugin
 *     might claim tomorrow.
 *
 * Suite detection is read from {@see SeoContext} — the same table Schema and the
 * mode resolver use, so all three stay in lockstep by construction.
 *
 * @package Agentimus
 */

namespace Agentimus;

defined( 'ABSPATH' ) || exit;

final class Sitemap {

	/** The legacy Agentimus index path — still the fallback-mode address, and a
	 * permanent redirect to INDEX_PATH while promoted. Sub-sitemaps keep this
	 * prefix in both modes (only the index is an address anyone registers). */
	const PATH = '/agentimus-sitemap.xml';

	/** Where the PROMOTED index is served: core's canonical path since WP 5.5.
	 * Search consoles, tutorials and muscle memory all point here — a sitemap
	 * that moves off this address silently kills every registration of it. */
	const INDEX_PATH = '/wp-sitemap.xml';

	/**
	 * Register the runtime hook: while the solo-mode promotion is on, core's
	 * sitemap is switched off so the site serves ONE sitemap, not a promoted one
	 * plus core's lastmod-less duplicate. Runtime like every mode decision —
	 * deactivating the last SEO suite promotes on the next request, activating
	 * one un-promotes it, no setting saved either way.
	 */
	public static function register() {
		add_filter( 'wp_sitemaps_enabled', array( __CLASS__, 'filter_core_sitemaps' ) );
	}

	/**
	 * `wp_sitemaps_enabled` callback — never turns core ON, only off during promotion.
	 *
	 * @param bool $enabled Core's current verdict.
	 * @return bool
	 */
	public static function filter_core_sitemaps( $enabled ) {
		return (bool) $enabled && ! self::promoted();
	}

	/**
	 * Whether the solo-mode promotion is on: the sitemap feature is enabled and
	 * no SEO suite is installed ({@see SeoContext::solo()}, filter included).
	 *
	 * @return bool
	 */
	public static function promoted() {
		// ⛔ Not while taking over SEO: the suite stays installed and keeps its
		// sitemap (Yoast has no hook to turn it off, only its own setting).
		return ( new Settings() )->enabled( 'enable_sitemap' ) && SeoContext::solo() && ! SeoContext::taking_over();
	}

	/**
	 * Routing verdict for a request path, promotion-only. Outside promotion
	 * every path passes through untouched: core or a suite owns these
	 * addresses then, and the coexist fallback keeps its legacy serving with
	 * no redirects.
	 *
	 * @param string $path Request path, e.g. '/wp-sitemap.xml'.
	 * @return string 'index' (serve the promoted index here), 'redirect'
	 *                (301 to INDEX_PATH), or '' (not ours to answer).
	 */
	public static function route_for( $path ) {
		if ( ! self::promoted() ) {
			return '';
		}
		if ( self::INDEX_PATH === $path ) {
			return 'index';
		}
		if ( '/sitemap.xml' === $path || self::PATH === $path ) {
			return 'redirect';
		}
		return '';
	}

	/**
	 * Resolve the live sitemap, in priority order:
	 *   0. The solo-mode promotion — Agentimus's own sitemap wins outright.
	 *   1. WordPress core sitemaps (on by default since 5.5).
	 *   2. A known SEO plugin (which would have disabled core).
	 *   3. Agentimus's own generator as opt-in fallback — ONLY if neither of the
	 *      above provides one, so coexist mode never emits a duplicate.
	 *
	 * When nothing provides one, `url` is an empty string — callers must treat
	 * that as "no sitemap to advertise" rather than guessing a URL that may 404.
	 *
	 * @return array{url:string,source:string,label:string}
	 */
	public static function detect() {
		// 0. Solo-mode promotion (the wp_sitemaps_enabled filter above keeps
		// core's duplicate off for exactly the requests this branch wins on).
		// Advertised at the canonical address — robots.txt, llms.txt and the
		// discovery document all name the URL that never moves.
		if ( self::promoted() ) {
			return array(
				'url'    => home_url( self::INDEX_PATH ),
				'source' => 'agentimus',
				'label'  => __( 'Agentimus', 'agentimus' ),
			);
		}

		// 1. WordPress core sitemaps.
		if ( function_exists( 'wp_sitemaps_get_server' ) ) {
			$server = wp_sitemaps_get_server();
			if ( $server && $server->sitemaps_enabled() ) {
				return array(
					'url'    => home_url( '/wp-sitemap.xml' ),
					'source' => 'core',
					'label'  => __( 'WordPress core', 'agentimus' ),
				);
			}
		}

		// 2. A known SEO plugin owns the sitemap — link its real location.
		$suite = SeoContext::installed(); // Its sitemap, even while Agentimus handles SEO.
		if ( null !== $suite ) {
			return array(
				'url'    => home_url( $suite['sitemap_path'] ),
				'source' => $suite['id'],
				'label'  => $suite['label'],
			);
		}

		// 3. Agentimus's opt-in fallback — fills the gap when nobody else does.
		if ( ( new Settings() )->enabled( 'enable_sitemap' ) ) {
			return array(
				'url'    => home_url( self::PATH ),
				'source' => 'agentimus',
				'label'  => __( 'Agentimus', 'agentimus' ),
			);
		}

		// 4. Nothing detected.
		$none = array(
			'url'    => '',
			'source' => '',
			'label'  => '',
		);

		/**
		 * Filter the detected sitemap (lets an add-on declare one Agentimus can't
		 * see, e.g. a less common plugin or a hand-rolled file).
		 *
		 * @param array $none The "no sitemap" result.
		 */
		return apply_filters( 'agentimus_sitemap', $none );
	}

	/* ---------------------------------------------------------------------- *
	 *  Fallback generator — a real sitemap *index* plus paginated sub-sitemaps,
	 *  the same shape core and the SEO plugins ship, so big sites are covered
	 *  too. The index lives at PATH; each sub-sitemap is one content type, one
	 *  page of up to per_page() URLs, newest-modified first.
	 * ---------------------------------------------------------------------- */

	/**
	 * Render the document for a sitemap request path, or '' if the path is not a
	 * valid Agentimus sitemap (so the caller can 404 it). Results are cached for
	 * an hour, namespaced by a generation token that Cache::flush() resets on
	 * any content change.
	 *
	 * @param string $path Request path, e.g. '/agentimus-sitemap.xml' or
	 *                     '/agentimus-sitemap-post-2.xml'.
	 * @return string
	 */
	public static function body( $path ) {
		if ( self::PATH === $path ) {
			return self::cached( $path, array( __CLASS__, 'index_xml' ) );
		}

		// /agentimus-sitemap-{type}-{page}.xml — {type} may contain hyphens, so
		// anchor on the trailing -{digits}.xml and treat the rest as the type.
		if ( preg_match( '#^/agentimus-sitemap-(.+)-(\d+)\.xml$#', $path, $m ) ) {
			$type = $m[1];
			$page = (int) $m[2];
			if ( $page < 1 || ! in_array( $type, Content::post_types(), true ) ) {
				return '';
			}
			if ( $page > self::page_count( $type ) ) {
				return '';
			}
			return self::cached(
				$path,
				static function () use ( $type, $page ) {
					return self::sub_xml( $type, $page );
				}
			);
		}

		return '';
	}

	/**
	 * The sitemap index: one <sitemap> entry per content-type page, each with the
	 * newest <lastmod> in that page so crawlers know which sub-sitemaps changed.
	 *
	 * @return string
	 */
	private static function index_xml() {
		$entries = '';
		foreach ( Content::post_types() as $type ) {
			$pages = self::page_count( $type );
			for ( $page = 1; $page <= $pages; $page++ ) {
				$loc     = home_url( self::sub_path( $type, $page ) );
				$lastmod = self::page_lastmod( $type, $page );
				$entries .= "\t<sitemap>\n\t\t<loc>" . esc_url( $loc ) . "</loc>\n";
				if ( '' !== $lastmod ) {
					$entries .= "\t\t<lastmod>" . esc_html( $lastmod ) . "</lastmod>\n";
				}
				$entries .= "\t</sitemap>\n";
			}
		}

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		$xml .= $entries;
		$xml .= '</sitemapindex>' . "\n";
		return $xml;
	}

	/**
	 * One sub-sitemap: a urlset for a single content type and page. The very
	 * first sub-sitemap also carries the home page URL (deduped against a static
	 * front page), mirroring how WordPress core seeds the front page.
	 *
	 * @param string $type Post type.
	 * @param int    $page 1-based page.
	 * @return string
	 */
	private static function sub_xml( $type, $page ) {
		$query = new \WP_Query(
			array(
				'post_type'              => $type,
				'post_status'            => 'publish',
				'has_password'           => false, // Never list URLs the HTML site gates behind a password (matches core's sitemap).
				'post__not_in'           => SitemapExclusion::excluded_ids(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a short, owner-chosen list.
				'posts_per_page'         => self::per_page(),
				'paged'                  => $page,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$home  = untrailingslashit( home_url( '/' ) );
		$nodes = '';

		if ( self::is_first_page( $type, $page ) ) {
			$nodes .= self::url_node( home_url( '/' ), self::home_lastmod() );
		}

		foreach ( $query->posts as $post ) {
			$loc = (string) get_permalink( $post );
			// A static front page resolves to the home URL — emitted once, above.
			if ( untrailingslashit( $loc ) === $home ) {
				continue;
			}
			$nodes .= self::url_node( $loc, (string) get_post_modified_time( 'c', true, $post ) );
		}

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		$xml .= $nodes;
		$xml .= '</urlset>' . "\n";
		return $xml;
	}

	/**
	 * One <url> entry.
	 *
	 * @param string $loc     Absolute URL.
	 * @param string $lastmod ISO-8601 timestamp, or '' to omit.
	 * @return string
	 */
	private static function url_node( $loc, $lastmod ) {
		$node = "\t<url>\n\t\t<loc>" . esc_url( $loc ) . "</loc>\n";
		if ( '' !== $lastmod ) {
			$node .= "\t\t<lastmod>" . esc_html( $lastmod ) . "</lastmod>\n";
		}
		return $node . "\t</url>\n";
	}

	/** Sub-sitemap path for a type + page. */
	private static function sub_path( $type, $page ) {
		return '/agentimus-sitemap-' . $type . '-' . (int) $page . '.xml';
	}

	/** Max URLs per sub-sitemap (protocol ceiling is 50k). */
	private static function per_page() {
		$n = (int) apply_filters( 'agentimus_sitemap_max_urls', 2000 );
		return max( 1, min( 50000, $n ) );
	}

	/**
	 * Published, non-password-protected, not-left-out count for a type — must
	 * match what sub_xml() actually lists, so pagination never declares a page
	 * that the password or exclusion filter leaves short or empty. (wp_count_posts() can't exclude
	 * password-protected posts, so we count via WP_Query.)
	 */
	private static function published_count( $type ) {
		$q = new \WP_Query(
			array(
				'post_type'              => $type,
				'post_status'            => 'publish',
				'has_password'           => false,
				'post__not_in'           => SitemapExclusion::excluded_ids(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a short, owner-chosen list.
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		return (int) $q->found_posts;
	}

	/** Number of sub-sitemap pages a type needs (0 if it has no content). */
	private static function page_count( $type ) {
		return (int) ceil( self::published_count( $type ) / self::per_page() );
	}

	/** Whether this is the globally-first sub-sitemap (gets the home page URL). */
	private static function is_first_page( $type, $page ) {
		if ( 1 !== (int) $page ) {
			return false;
		}
		foreach ( Content::post_types() as $candidate ) {
			if ( self::published_count( $candidate ) > 0 ) {
				return $candidate === $type;
			}
		}
		return false;
	}

	/** Newest <lastmod> within a type's page (page is newest-first). */
	private static function page_lastmod( $type, $page ) {
		$ids = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => 'publish',
				'has_password'     => false,
				'post__not_in'     => SitemapExclusion::excluded_ids(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a short, owner-chosen list.
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'numberposts'      => 1,
				'offset'           => ( (int) $page - 1 ) * self::per_page(),
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);
		return $ids ? (string) get_post_modified_time( 'c', true, $ids[0] ) : '';
	}

	/** lastmod for the home URL: the front page's, else the newest content's. */
	private static function home_lastmod() {
		$front = (int) get_option( 'page_on_front' );
		if ( $front && 'publish' === get_post_status( $front ) ) {
			return (string) get_post_modified_time( 'c', true, $front );
		}
		$ids = get_posts(
			array(
				'post_type'        => Content::post_types(),
				'post_status'      => 'publish',
				'has_password'     => false,
				'post__not_in'     => SitemapExclusion::excluded_ids(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a short, owner-chosen list.
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'numberposts'      => 1,
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);
		return $ids ? (string) get_post_modified_time( 'c', true, $ids[0] ) : '';
	}

	/**
	 * Return a cached render, or build + cache it. Keyed by a generation token
	 * so Cache::flush() (content changes) invalidates every page at once without
	 * having to enumerate them.
	 *
	 * @param string   $path    Request path (cache identity).
	 * @param callable $builder Produces the XML.
	 * @return string
	 */
	private static function cached( $path, $builder ) {
		$key = self::cache_key( $path );
		$hit = get_transient( $key );
		if ( is_string( $hit ) && '' !== $hit ) {
			return $hit;
		}

		// Cold cache. Take a short build lock so a crawler burst on the sitemap can't
		// each run the DB-heavy generation at once. If we don't win the lock, re-read
		// the transient — the winner may have just filled it — and serve that; only
		// build ourselves when it is still cold, so a real sitemap URL never 404s
		// under load. (A true mutex only on object-cache sites; see Cache::acquire_lock.)
		$locked = Cache::acquire_lock( $key );
		if ( ! $locked ) {
			$hit = get_transient( $key );
			if ( is_string( $hit ) && '' !== $hit ) {
				return $hit;
			}
		}
		try {
			$xml = (string) call_user_func( $builder );
		} finally {
			if ( $locked ) {
				Cache::release_lock( $key );
			}
		}
		if ( '' !== $xml ) {
			set_transient( $key, $xml, HOUR_IN_SECONDS );
		}
		return $xml;
	}

	/** Generation-namespaced transient key for a sitemap path. */
	private static function cache_key( $path ) {
		$gen = get_transient( Cache::SITEMAP_GEN );
		if ( ! $gen ) {
			// Unique per flush, not per second: a token from time() came back
			// identical when a change landed in the same second as the last
			// build, and the "flushed" sitemap was served from the old key.
			$gen = str_replace( '.', '', uniqid( '', true ) );
			set_transient( Cache::SITEMAP_GEN, $gen, DAY_IN_SECONDS );
		}
		return 'agentimus_sm_' . $gen . '_' . md5( $path );
	}

	/**
	 * Every sitemap address this site actually serves — the index plus, when
	 * the promotion is on, the sub-sitemaps behind it.
	 *
	 * For a CDN, not for advertising: these files are rebuilt on every publish
	 * and a CDN caches them like any other page, so an edge that is never told
	 * keeps handing search engines yesterday's list. {@see \Agentimus\CachePurge}.
	 *
	 * ⛔ Sub-sitemaps are listed only when WE generate them. Under core or an
	 * SEO suite the index address is knowable and its children are not ours to
	 * enumerate — the index is the file that carries every lastmod, so purging
	 * it is the part that matters either way.
	 *
	 * @return string[] Absolute URLs; empty when no sitemap is detectable.
	 */
	public static function public_urls() {
		$index = self::url();
		if ( '' === $index ) {
			return array();
		}
		$urls = array( $index );
		if ( self::promoted() ) {
			foreach ( Content::post_types() as $type ) {
				$pages = self::page_count( $type );
				for ( $page = 1; $page <= $pages; $page++ ) {
					$urls[] = home_url( self::sub_path( $type, $page ) );
				}
			}
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * Best-effort sitemap URL, or '' when none is detectable.
	 *
	 * @return string
	 */
	public static function url() {
		$detected = self::detect();
		return isset( $detected['url'] ) ? (string) $detected['url'] : '';
	}

}
