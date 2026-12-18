<?php
/**
 * Pages left out of the sitemap on purpose.
 *
 * A sitemap should list only pages a search engine can index. Some published
 * pages are not that: a page the theme redirects elsewhere (heera.it's /terms
 * opens a drawer on the home page, yet must stay a page because the drawer reads
 * it), a thank-you page, a landing page meant only for a campaign. Listing one
 * earns a Search Console error ("Page with redirect") and tells crawlers to
 * spend time on a URL that leads nowhere.
 *
 * Two ways in, one list out:
 *   - the owner ticks "Leave out of the sitemap" in the editor box (post meta);
 *   - code hands over IDs through `agentimus_sitemap_exclude_ids` — the seam for
 *     a theme that redirects its own pages, so it never needs the owner to know.
 *
 * {@see excluded_ids()} is the single answer every sitemap query reads: our own
 * generator ({@see Sitemap}) and, when WordPress core serves the sitemap, core's
 * query args. Under an SEO suite the suite owns the sitemap and its own exclude
 * setting, so the field stands down there instead of offering a switch that
 * would do nothing.
 *
 * @package Agentimus
 */

namespace Agentimus;

defined( 'ABSPATH' ) || exit;

final class SitemapExclusion {

	/** Post meta: '1' when the owner left this page out of the sitemap. */
	const META = '_agentimus_sitemap_exclude';

	/** Nonce action and field name for the classic-editor save. */
	const NONCE = 'agentimus_sitemap_exclude_meta';

	/** The form field carrying the checkbox. */
	const FIELD = 'agentimus_sitemap_exclude';

	/** Filter tag: code adds post IDs to leave out. */
	const FILTER = 'agentimus_sitemap_exclude_ids';

	/**
	 * Hook the meta, the editor save, core's sitemap query and cache busting.
	 */
	public function register() {
		add_action( 'init', array( __CLASS__, 'register_meta' ) );

		if ( is_admin() ) {
			add_action( 'save_post', array( $this, 'save' ), 10, 2 );
		}

		// When core serves the sitemap, the same list applies to core's queries.
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'filter_core_query' ) );

		// A REST or agent write changes the meta without the classic save_post
		// path, so the sitemap cache has to hear about the meta itself.
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush_on_change' ), 10, 3 );
		}
	}

	/**
	 * Register the meta on every agent-visible post type: a boolean, visible to
	 * the block editor and REST, writable by whoever may edit the post.
	 */
	public static function register_meta() {
		foreach ( Content::post_types() as $type ) {
			register_post_meta(
				$type,
				self::META,
				array(
					'type'              => 'boolean',
					'single'            => true,
					'default'           => false,
					'show_in_rest'      => true,
					'sanitize_callback' => 'rest_sanitize_boolean',
					'auth_callback'     => array( Description::class, 'can_edit' ),
				)
			);
		}
	}

	/**
	 * Every post ID the sitemap must not list: the owner's ticks plus whatever
	 * code hands over, as unique positive integers.
	 *
	 * @return int[]
	 */
	public static function excluded_ids() {
		$ticked = get_posts(
			array(
				'post_type'        => Content::post_types(),
				'post_status'      => 'any',
				'meta_key'         => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a handful of rows, read once per sitemap build (the build is cached).
				'meta_value'       => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
				'fields'           => 'ids',
				'numberposts'      => -1,
				'suppress_filters' => false,
			)
		);

		$ids = array_merge( array_map( 'intval', (array) $ticked ), self::not_for_search_ids() );

		/**
		 * Filter the posts left out of the sitemap. A theme that redirects some of
		 * its pages hands their IDs over here, so the sitemap never lists them.
		 *
		 * @param int[] $ids Post IDs the owner left out in the editor, plus the
		 *                   pages that are not for search ({@see not_for_search_ids()}).
		 */
		$ids = (array) apply_filters( self::FILTER, array_values( array_unique( $ids ) ) );

		return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	}

	/**
	 * Pages that are not for search, whatever the owner ticked: WooCommerce's
	 * cart, checkout and account pages (containers that only mean something to
	 * one signed-in shopper), and posts the active Yoast SEO or Rank Math marks
	 * noindex. The sitemap leaves them out through {@see excluded_ids()}, and
	 * llms.txt through {@see Content::query()} — a page that asks search
	 * engines to skip it is not one to point agents at either.
	 *
	 * Only an ACTIVE suite counts: its meta outlives it, but once it is off the
	 * page no longer prints the noindex. Read per post only — a suite's
	 * "noindex every post of this type" default is not read here.
	 *
	 * @return int[]
	 */
	public static function not_for_search_ids() {
		$ids = array();

		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
				$ids[] = (int) wc_get_page_id( $page );
			}
		}

		$active = array();
		foreach ( SeoContext::suites() as $suite ) {
			if ( ! empty( $suite['active'] ) ) {
				$active[ $suite['id'] ] = true;
			}
		}

		$base = array(
			'post_type'        => Content::post_types(),
			'post_status'      => 'publish',
			'fields'           => 'ids',
			'numberposts'      => -1,
			'suppress_filters' => false,
		);
		if ( isset( $active['yoast'] ) ) {
			// Yoast: '1' = noindex, '2' = index, empty = the type's default.
			$ids = array_merge(
				$ids,
				(array) get_posts(
					$base + array(
						'meta_key'   => '_yoast_wpseo_meta-robots-noindex', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- read once per sitemap / llms.txt build, which is cached.
						'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
					)
				)
			);
		}
		if ( isset( $active['rankmath'] ) ) {
			// Rank Math: a serialized list, e.g. a:2:{i:0;s:7:"noindex";i:1;s:8:"nofollow";}.
			$ids = array_merge(
				$ids,
				(array) get_posts(
					$base + array(
						'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- as above.
							array(
								'key'     => 'rank_math_robots',
								'value'   => '"noindex"',
								'compare' => 'LIKE',
							),
						),
					)
				)
			);
		}

		/**
		 * Filter the pages that are not for search: left out of the sitemap and
		 * of llms.txt. The seam for another shop or SEO plugin.
		 *
		 * @param int[] $ids Post IDs.
		 */
		$ids = (array) apply_filters( 'agentimus_not_for_search_ids', $ids );

		return array_values( array_unique( array_filter( array_map( 'intval', $ids ), static function ( $id ) {
			return $id > 0;
		} ) ) );
	}

	/**
	 * Whether one post is left out — for the editor box and the readiness check.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_excluded( $post_id ) {
		return in_array( (int) $post_id, self::excluded_ids(), true );
	}

	/**
	 * Whether the sitemap lists this post right now: published, not behind a
	 * password, an advertised content type, and not left out.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_listed( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			return false;
		}
		if ( ! in_array( $post->post_type, Content::post_types(), true ) ) {
			return false;
		}
		return ! self::is_excluded( $post->ID );
	}

	/**
	 * `wp_sitemaps_posts_query_args` callback: core's sitemap skips the same posts.
	 *
	 * @param array $args Core's WP_Query args for one post-type sitemap page.
	 * @return array
	 */
	public static function filter_core_query( $args ) {
		$ids = self::excluded_ids();
		if ( empty( $ids ) ) {
			return $args;
		}
		$already              = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
		$args['post__not_in'] = array_values( array_unique( array_merge( $already, $ids ) ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a short, owner-chosen list.
		return $args;
	}

	/**
	 * Drop the cached sitemap when our meta changes outside the classic save.
	 *
	 * @param int|int[] $meta_ids  Meta row ID(s) — unused.
	 * @param int       $object_id Post ID — unused.
	 * @param string    $meta_key  The meta key that changed.
	 */
	public static function flush_on_change( $meta_ids, $object_id, $meta_key ) {
		if ( self::META === $meta_key ) {
			Cache::flush();
		}
	}

	/**
	 * Whether the editor switch should show: only when the sitemap is ours or
	 * core's — the two this list actually reaches.
	 *
	 * @return bool
	 */
	public static function ui_enabled() {
		$source = Sitemap::detect()['source'];
		return 'agentimus' === $source || 'core' === $source;
	}

	/**
	 * Render the switch — called by {@see Topics::render_meta_box()} under the
	 * SEO title, the other field about how search engines see this page.
	 *
	 * @param \WP_Post $post Post being edited.
	 */
	public function render_field( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE );

		$obj  = get_post_type_object( $post->post_type );
		$noun = ( $obj && ! empty( $obj->labels->singular_name ) ) ? strtolower( $obj->labels->singular_name ) : $post->post_type;

		$ticked  = (bool) get_post_meta( $post->ID, self::META, true );
		$by_code = ! $ticked && self::is_excluded( $post->ID );

		echo '<div class="agentimus-sitemap-exclude">';
		echo '<p class="agentimus-fieldhead">' . esc_html__( 'Sitemap', 'agentimus' ) . '</p>';
		echo '<p class="agentimus-fieldhint">'
			. esc_html(
				sprintf(
					/* translators: %s: the content type in lowercase, e.g. "post", "page", "product". */
					__( 'Leave this %s out if it redirects somewhere else or isn’t meant for search. It stays published.', 'agentimus' ),
					$noun
				)
			)
			. '</p>';
		echo '<p><label><input type="checkbox" name="' . esc_attr( self::FIELD ) . '" value="1" '
			. checked( $ticked, true, false ) . ' /> '
			. esc_html__( 'Leave out of the sitemap', 'agentimus' ) . '</label></p>';
		if ( $by_code ) {
			echo '<p class="agentimus-fieldhint">'
				. esc_html__( 'Your theme or a plugin already leaves this out of the sitemap.', 'agentimus' )
				. '</p>';
		}
		echo '</div>';
	}

	/**
	 * Classic-editor save. Guards come from {@see MetaSave}; only acts when this
	 * POST carried our nonce, so quick-edit and REST saves never clear the tick.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post — unused (kept for the save_post signature).
	 */
	public function save( $post_id, $post ) {
		if ( ! MetaSave::verified( $post_id, self::NONCE ) ) {
			return;
		}

		if ( empty( $_POST[ self::FIELD ] ) ) {
			delete_post_meta( $post_id, self::META );
			return;
		}
		update_post_meta( $post_id, self::META, '1' );
	}
}
