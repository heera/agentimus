<?php
/**
 * find-content: published posts and pages by words in the title, so an agent can
 * learn a post's id before it reads or changes anything about it.
 *
 * Found missing by a real agent on heera.it, 2026-11-30: asked to save the lists on
 * five posts named by title, it had no Agentimus tool that could turn a title into
 * an id, and fell back on the site's public search. {@see ContentList} lists only
 * what is NOT live, by its own design.
 *
 * Only what a visitor could already see: published content of the types Agentimus
 * covers, password-protected posts left out as everywhere else in the plugin. So it
 * is a READ, there at the Read level with writes off. Still checked against the
 * user's own right to edit that type, like every per-post tool it leads to.
 *
 * @package Agentimus
 */

namespace Agentimus\Abilities;

use Agentimus\Content;

defined( 'ABSPATH' ) || exit;

final class ContentFind {

	/** The most rows in one answer. */
	const MAX_PER = 50;

	/** Rows in one answer when none is asked for. */
	const DEFAULT_PER = 20;

	/**
	 * @param array $input { search?, type?, page?, per? }.
	 * @return array|\WP_Error { items, total, pages, page, per }.
	 */
	public function read( array $input ) {
		$covered = Content::post_types();
		$type    = isset( $input['type'] ) ? (string) $input['type'] : '';
		if ( '' !== $type && ! in_array( $type, $covered, true ) ) {
			return new \WP_Error(
				'agentimus_bad_type',
				sprintf(
					/* translators: %s: comma-separated list of allowed post types. */
					__( 'That content type isn’t shared with agents on this site. Allowed: %s.', 'agentimus' ),
					implode( ', ', $covered )
				),
				array( 'status' => 400 )
			);
		}

		// Only the types this user may edit: the tools a found id leads to ask the same.
		$types = array();
		foreach ( '' === $type ? $covered : array( $type ) as $slug ) {
			$pto = get_post_type_object( $slug );
			if ( $pto && current_user_can( $pto->cap->edit_posts ) ) {
				$types[] = $slug;
			}
		}
		if ( ! $types ) {
			return new \WP_Error( 'agentimus_cannot_list', __( 'The connected user may not edit this content.', 'agentimus' ), array( 'status' => 403 ) );
		}

		$per  = isset( $input['per'] ) && (int) $input['per'] > 0 ? min( self::MAX_PER, (int) $input['per'] ) : self::DEFAULT_PER;
		$page = isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1;

		$args = array(
			'post_type'           => $types,
			'post_status'         => 'publish',
			'has_password'        => false,
			'posts_per_page'      => $per,
			'paged'               => $page,
			'ignore_sticky_posts' => true,
			'orderby'             => 'date',
			'order'               => 'DESC',
		);
		$search = isset( $input['search'] ) ? trim( (string) $input['search'] ) : '';
		if ( '' !== $search ) {
			$args['s']              = $search;
			$args['search_columns'] = array( 'post_title' ); // WP 6.2+; older cores search the body too.
			$args['orderby']        = 'relevance';
		}

		$query = new \WP_Query( $args );

		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = array(
				'id'        => (int) $post->ID,
				'title'     => (string) $post->post_title,
				'type'      => (string) $post->post_type,
				'url'       => (string) get_permalink( $post ),
				'published' => (string) get_post_time( 'c', true, $post ),
				'modified'  => (string) get_post_modified_time( 'c', true, $post ),
			);
		}

		return array(
			'items' => $items,
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
			'page'  => $page,
			'per'   => $per,
		);
	}
}
