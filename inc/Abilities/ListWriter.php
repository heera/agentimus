<?php
/**
 * save-list's work: save or remove one post's list for an agent, and give the
 * chosen headings the ids their jump links need, as Save list does in the editor.
 *
 * His ruling, 2026-11-30: a list an agent saved had no jump links, so the owner
 * opened every post to add the ids by hand. Now the agent's save does it:
 *   1. the list is checked first ({@see ItemList::pick()}): a wrong number or type
 *      writes nothing at all;
 *   2. chosen headings without an id get one ({@see HeadingAnchors}), written as ONE
 *      body change through edit-content's own guarded write
 *      ({@see ContentEditor::write_body()}): refused while someone has the post open
 *      in the editor, read back after, kept as a revision;
 *   3. the list is saved with those ids.
 * When step 2 cannot happen (a page-builder page, the post open in the editor, a
 * heading inside another kind of block), the list is still saved, those items have
 * no jump link, and `note` says why. Nothing about a list is worth losing the list.
 *
 * @package Agentimus
 */

namespace Agentimus\Abilities;

use Agentimus\Content;
use Agentimus\HeadingAnchors;
use Agentimus\ItemList;
use Agentimus\ListMetaBox;
use Agentimus\PageBuilders;
use Agentimus\Settings;

defined( 'ABSPATH' ) || exit;

final class ListWriter {

	/** @var Settings */
	private $settings;

	/**
	 * @param Settings $settings Settings store.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * @param array $input { post_id, headings?, type?, remove? }.
	 * @param array $by    { kind, name, user_id }: who is saving.
	 * @return array|\WP_Error { post: \WP_Post, note: string, ids_added: int }.
	 *
	 * ⭐ The answer says when the POST changed, in `ids_added` and in `note`. The
	 * first agent to run it noticed that only the new ids gave it away (heera.it,
	 * 2026-11-30): a tool that edits a post must say so out loud.
	 */
	public function save( array $input, array $by ) {
		$post = get_post( (int) ( $input['post_id'] ?? 0 ) );
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_type, Content::post_types(), true ) ) {
			return new \WP_Error( 'agentimus_not_found', __( 'Post not found.', 'agentimus' ), array( 'status' => 404 ) );
		}
		if ( ! empty( $input['remove'] ) ) {
			ItemList::remove( $post->ID );
			return array( 'post' => $post, 'note' => '', 'ids_added' => 0 );
		}

		list( $html, $too_long ) = ListMetaBox::rendered( $post );
		if ( $too_long ) {
			return new \WP_Error( 'agentimus_list_too_long', __( 'This post is too long for Agentimus to read for a list, so no list can be published for it.', 'agentimus' ), array( 'status' => 409 ) );
		}
		$indexes = isset( $input['headings'] ) && is_array( $input['headings'] ) ? $input['headings'] : array();
		$type    = isset( $input['type'] ) ? (string) $input['type'] : '';

		// 1. Check before writing anything.
		$picked = ItemList::pick( $html, $indexes, $type );
		if ( is_wp_error( $picked ) ) {
			return $picked;
		}

		// 2. Ids for the chosen headings that have none.
		$targets = array();
		foreach ( $picked['headings'] as $h ) {
			if ( '' === $h['id'] ) {
				$targets[] = array(
					'index' => $h['index'],
					'level' => $h['level'],
					'text'  => $h['text'],
				);
			}
		}
		$anchors = array();
		$note    = '';
		if ( $targets ) {
			$owner = PageBuilders::owner( $post );
			if ( null !== $owner ) {
				$note = sprintf(
					/* translators: %s: page builder name (e.g. Elementor). */
					__( 'The list is saved without jump links: this page is built with %s, so its headings can’t be given ids here.', 'agentimus' ),
					$owner['name']
				);
			} else {
				$out = HeadingAnchors::add( (string) $post->post_content, $targets );
				if ( $out['anchors'] ) {
					$written = ( new ContentEditor() )->write_body( $post, $out['content'] );
					if ( is_wp_error( $written ) ) {
						$note = sprintf(
							/* translators: %s: why the post could not be saved. */
							__( 'The list is saved without jump links, because the headings could not be given ids: %s', 'agentimus' ),
							$written->get_error_message()
						);
					} else {
						$anchors = $out['anchors'];
					}
				}
				$missed = count( $targets ) - count( $anchors );
				if ( '' === $note && $missed > 0 ) {
					$note = sprintf(
						/* translators: %d: how many items have no jump link. */
						_n(
							'%d item has no jump link: its heading is inside another kind of block, or comes from outside this post, so it was left as it is.',
							'%d items have no jump link: their headings are inside another kind of block, or come from outside this post, so they were left as they are.',
							$missed,
							'agentimus'
						),
						$missed
					);
				}
			}
		}

		// 3. Save the list, with the ids just given.
		$saved = ItemList::save_from_headings( $post->ID, $html, $indexes, $type, $by, $anchors );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$added = count( $anchors );
		if ( $added > 0 ) {
			$done = sprintf(
				/* translators: %d: how many headings were given an id. */
				_n(
					'The post was changed: %d heading was given an id so its item has a jump link. This is one saved change, kept in the post’s revisions.',
					'The post was changed: %d headings were given ids so their items have jump links. This is one saved change, kept in the post’s revisions.',
					$added,
					'agentimus'
				),
				$added
			);
			$note = '' === $note ? $done : $done . ' ' . $note;
		}
		return array(
			'post'      => get_post( $post->ID ),
			'note'      => $note,
			'ids_added' => $added,
		);
	}
}
