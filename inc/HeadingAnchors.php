<?php
/**
 * Give chosen headings an id in a post's SAVED content, the way the block
 * editor's "HTML anchor" field does, so a list saved by an agent gets the same
 * jump links as one the owner saves in the editor ({@see ListMetaBox}).
 *
 * His call, 2026-11-30: an agent could save a list but not its jump links, so the
 * owner had to open every post and do it by hand.
 *
 * This edits saved post content, so it changes as little as it can:
 *   - only the chosen headings, and only those without an id;
 *   - text is INSERTED at two exact places per heading. Blocks are never parsed
 *     and written back, because writing them back can change other blocks' bytes;
 *   - a heading block gets the anchor in BOTH places the editor keeps it, the
 *     block comment and the tag, or the editor would call the block broken;
 *   - a heading inside any OTHER block is left alone: that block's saved markup
 *     would no longer match what it expects. Classic content has no blocks, so
 *     its tags are safe to change;
 *   - an id already on the page is never reused.
 * A heading it cannot change is skipped: its item simply has no jump link.
 *
 * Pure: content and targets in, new content and the ids it gave out.
 *
 * @package Agentimus
 */

namespace Agentimus;

defined( 'ABSPATH' ) || exit;

final class HeadingAnchors {

	/** Longest id made from a name. */
	const MAX = 60;

	/**
	 * @param string $content Raw post content.
	 * @param array  $targets [ { index, level, text } ] in page order: the
	 *                        headings to anchor, as {@see ListDetect::headings()} reads them.
	 * @return array{content:string,anchors:array<int,string>} anchors: index => id given.
	 */
	public static function add( $content, array $targets ) {
		$content = (string) $content;
		$blocks  = false !== strpos( $content, '<!-- wp:' );

		if ( ! preg_match_all( '/<h([2-4])(\s[^>]*)?>(.*?)<\/h\1\s*>/is', $content, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return array( 'content' => $content, 'anchors' => array() );
		}

		// Every id already in use: on any element, and in any block comment.
		$taken = array();
		preg_match_all( '/\sid\s*=\s*["\']([^"\']+)["\']/i', $content, $ids );
		preg_match_all( '/"anchor"\s*:\s*"([^"]+)"/', $content, $anchors );
		foreach ( array_merge( $ids[1], $anchors[1] ) as $id ) {
			$taken[ $id ] = true;
		}

		$tags = array();
		foreach ( $m as $hit ) {
			$attrs  = isset( $hit[2][0] ) ? (string) $hit[2][0] : '';
			$start  = (int) $hit[0][1];
			$opener = null;
			if ( $blocks ) {
				// The heading block's own opening comment, directly before the tag
				// with only white space between. ⚠️ Read from the LAST comment start
				// only: a pattern run over the text before could begin at an earlier
				// heading's comment and span both (caught by the "nothing else
				// changes" test, which saw the second comment written twice).
				$open = strrpos( substr( $content, 0, $start ), '<!--' );
				if ( false !== $open ) {
					$segment = substr( $content, $open, $start - $open );
					if ( preg_match( '/^<!--\s+wp:heading(\s+(\{(?:(?!-->).)*\}))?\s+-->\s*$/s', $segment, $o ) ) {
						$opener = array(
							'at'    => $open,
							'text'  => rtrim( $segment ),
							'attrs' => isset( $o[2] ) ? (string) $o[2] : '',
						);
					}
				}
			}
			$tags[] = array(
				'level'    => (int) $hit[1][0],
				'text'     => self::fold( (string) $hit[3][0] ),
				'has_id'   => (bool) preg_match( '/\sid\s*=/i', $attrs ),
				'tag_end'  => $start + 3 + strlen( $attrs ), // The ">" of the opening tag.
				'opener'   => $opener,
				'editable' => ! $blocks || null !== $opener,
			);
		}

		usort(
			$targets,
			static function ( $a, $b ) {
				return (int) $a['index'] - (int) $b['index'];
			}
		);

		$edits  = array(); // position => text to insert.
		$given  = array();
		$cursor = 0;
		$n      = 0;
		foreach ( $targets as $t ) {
			++$n;
			$want = self::fold( (string) $t['text'] );
			for ( $i = $cursor; $i < count( $tags ); $i++ ) {
				if ( $tags[ $i ]['level'] === (int) $t['level'] && $tags[ $i ]['text'] === $want ) {
					break;
				}
			}
			if ( $i >= count( $tags ) ) {
				continue; // Not in the saved content (a reusable or dynamic block draws it).
			}
			$cursor = $i + 1;
			$tag    = $tags[ $i ];
			if ( $tag['has_id'] || ! $tag['editable'] ) {
				continue;
			}

			$base = self::slug( ListDetect::item_name( (string) $t['text'] ) );
			if ( '' === $base ) {
				$base = 'item-' . $n;
			}
			$id = $base;
			for ( $k = 2; isset( $taken[ $id ] ); $k++ ) {
				$id = $base . '-' . $k;
			}
			$taken[ $id ]                       = true;
			$given[ (int) $t['index'] ]         = $id;
			$edits[ $tag['tag_end'] ]           = ' id="' . $id . '"';
			if ( $tag['opener'] ) {
				$op = $tag['opener'];
				if ( '' === $op['attrs'] || '{}' === trim( $op['attrs'] ) ) {
					$new = '<!-- wp:heading {"anchor":"' . $id . '"} -->';
				} else {
					$attrs = rtrim( $op['attrs'] );
					$new   = str_replace( $attrs, substr( $attrs, 0, -1 ) . ',"anchor":"' . $id . '"}', $op['text'] );
				}
				$edits[ $op['at'] ] = array( strlen( $op['text'] ), $new );
			}
		}

		// Apply from the end, so earlier positions stay true.
		krsort( $edits );
		foreach ( $edits as $at => $edit ) {
			if ( is_array( $edit ) ) {
				$content = substr_replace( $content, $edit[1], $at, $edit[0] );
			} else {
				$content = substr_replace( $content, $edit, $at, 0 );
			}
		}

		return array( 'content' => $content, 'anchors' => $given );
	}

	/**
	 * Heading text for matching: tags out, entities decoded, spaces collapsed, lower case.
	 *
	 * @param string $html Heading inner HTML or text.
	 * @return string
	 */
	private static function fold( $html ) {
		$text = html_entity_decode( (string) preg_replace( '/<[^>]*>/', '', (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return mb_strtolower( trim( (string) preg_replace( '/\s+/u', ' ', $text ) ), 'UTF-8' );
	}

	/**
	 * An id from a name: accents dropped, lower case, letters and digits joined by
	 * hyphens. '' when nothing Latin is left (the caller numbers it instead).
	 *
	 * @param string $name Item name.
	 * @return string
	 */
	private static function slug( $name ) {
		$name = (string) $name;
		if ( function_exists( 'remove_accents' ) ) {
			$name = remove_accents( $name );
		} elseif ( class_exists( '\Normalizer' ) ) {
			$name = (string) preg_replace( '/\p{Mn}+/u', '', (string) \Normalizer::normalize( $name, \Normalizer::FORM_D ) );
		}
		$slug = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $name ) ), '-' );
		return trim( substr( $slug, 0, self::MAX ), '-' );
	}
}
