<?php
/**
 * A list the owner confirmed for a post ("10 winter perfumes"), and the
 * schema.org ItemList it becomes.
 *
 * {@see ListDetect} only suggests. Nothing reaches the JSON-LD until someone who
 * may edit the post saves a list here — in the editor's List tab, or through an
 * agent the owner gave write access. Each save records who made it.
 *
 * What it will not do:
 *   - claim an item the page no longer has: at output, every saved item is
 *     checked against the page's headings as they are NOW ({@see reconcile()});
 *   - link to a spot on the page that does not exist: an item gets a `#id` link
 *     only when its heading really carries that id;
 *   - use a type search engines grade: a Product, Recipe or Course with no
 *     price, rating or image earns the owner a Search Console error, and we never
 *     invent those. The types offered carry no such checks ({@see types()}).
 *
 * @package Agentimus
 */

namespace Agentimus;

defined( 'ABSPATH' ) || exit;

final class ItemList {

	/** Post meta holding the confirmed list. Protected (underscore): not in the REST meta. */
	const META = '_agentimus_list';

	/** Most items stored. */
	const MAX_ITEMS = 100;

	/** Fewest items that make a list. */
	const MIN_ITEMS = 2;

	/** Longest name / anchor kept. */
	const NAME_MAX   = 200;
	const ANCHOR_MAX = 100;

	/** Default item type. */
	const DEFAULT_TYPE = 'Thing';

	/**
	 * The item types offered. Each is a schema.org type Google runs no
	 * rich-result checks on, so a list can only ever add meaning, never errors.
	 * Filterable for a site that knows better (and will fill what its type needs).
	 *
	 * @return string[]
	 */
	public static function types() {
		/**
		 * Filter the schema.org types a list item may be.
		 *
		 * @param string[] $types Type names.
		 */
		$types = (array) apply_filters( 'agentimus_list_item_types', array( 'Thing', 'Organization', 'Place', 'Person' ) );
		$types = array_values( array_filter( array_map( 'strval', $types ), static function ( $t ) {
			return 1 === preg_match( '/^[A-Z][A-Za-z]{1,40}$/', $t );
		} ) );
		return $types ? $types : array( self::DEFAULT_TYPE );
	}

	/**
	 * The saved list for a post, or null.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	public static function get( $post_id ) {
		$saved = get_post_meta( (int) $post_id, self::META, true );
		return ( is_array( $saved ) && ! empty( $saved['items'] ) ) ? $saved : null;
	}

	/**
	 * Clean and store a list. Returns what was stored, or null (nothing stored)
	 * when fewer than MIN_ITEMS usable items remain.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $input   { type, items: [ { name, anchor, link } ] }.
	 * @param array $by      { kind: person|agent, name, user_id }.
	 * @return array|null
	 */
	public static function save( $post_id, array $input, array $by ) {
		$type = isset( $input['type'] ) ? (string) $input['type'] : '';
		if ( ! in_array( $type, self::types(), true ) ) {
			$type = self::DEFAULT_TYPE;
		}

		$items = array();
		foreach ( (array) ( $input['items'] ?? array() ) as $raw ) {
			if ( count( $items ) >= self::MAX_ITEMS ) {
				break;
			}
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$name = mb_substr( sanitize_text_field( (string) ( $raw['name'] ?? '' ) ), 0, self::NAME_MAX );
			if ( '' === $name ) {
				continue;
			}
			$items[] = array(
				'name'   => $name,
				'anchor' => self::clean_anchor( (string) ( $raw['anchor'] ?? '' ) ),
				'link'   => self::clean_link( (string) ( $raw['link'] ?? '' ) ),
			);
		}
		if ( count( $items ) < self::MIN_ITEMS ) {
			return null;
		}

		$kind  = ( isset( $by['kind'] ) && 'agent' === $by['kind'] ) ? 'agent' : 'person';
		$saved = array(
			'type'  => $type,
			'items' => $items,
			'by'    => array(
				'kind'    => $kind,
				'name'    => mb_substr( sanitize_text_field( (string) ( $by['name'] ?? '' ) ), 0, 100 ),
				'user_id' => (int) ( $by['user_id'] ?? 0 ),
			),
			'at'    => time(),
		);
		update_post_meta( (int) $post_id, self::META, $saved );
		CachePurge::queue_page( $post_id ); // No save_post fires: clear the cached page.
		return $saved;
	}

	/**
	 * Check a list chosen by heading NUMBER (the order {@see ListDetect::headings()}
	 * reads them), the way an agent picks one, before anything is written. A caller
	 * can only choose what is really on the page: names, ids and links all come
	 * from the headings themselves, none from the caller.
	 *
	 * @param string $html    The post's rendered content.
	 * @param array  $indexes Heading numbers, in list order.
	 * @param string $type    Item type ('' = the default).
	 * @return array|\WP_Error { type, headings: the chosen headings in list order }.
	 */
	public static function pick( $html, array $indexes, $type ) {
		$type = '' === (string) $type ? self::DEFAULT_TYPE : (string) $type;
		if ( ! in_array( $type, self::types(), true ) ) {
			return new \WP_Error(
				'agentimus_list_type',
				sprintf(
					/* translators: 1: the type asked for. 2: the types offered. */
					__( 'Items can’t be “%1$s”. The types offered are: %2$s. Products, recipes and similar types are left out on purpose: search engines expect a price, rating or image for those.', 'agentimus' ),
					$type,
					implode( ', ', self::types() )
				),
				array( 'status' => 400 )
			);
		}

		$headings = array();
		foreach ( ListDetect::headings( (string) $html ) as $h ) {
			$headings[ $h['index'] ] = $h;
		}
		$chosen  = array();
		$unknown = array();
		foreach ( $indexes as $raw ) {
			$i = is_numeric( $raw ) ? (int) $raw : -1;
			if ( ! isset( $headings[ $i ] ) ) {
				$unknown[] = (string) $raw;
				continue;
			}
			$chosen[ $i ] = $headings[ $i ]; // A number given twice counts once.
		}
		if ( $unknown ) {
			return new \WP_Error(
				'agentimus_list_headings',
				sprintf(
					/* translators: %s: the heading numbers that do not exist. */
					__( 'No heading has the number %s on this page as it is saved now. Read the list again to get the current numbers. Nothing was saved.', 'agentimus' ),
					implode( ', ', $unknown )
				),
				array( 'status' => 400 )
			);
		}
		if ( count( $chosen ) < self::MIN_ITEMS ) {
			return new \WP_Error(
				'agentimus_list_too_short',
				sprintf(
					/* translators: %d: the fewest items a list may have. */
					__( 'A list needs at least %d different headings. Nothing was saved.', 'agentimus' ),
					self::MIN_ITEMS
				),
				array( 'status' => 400 )
			);
		}
		return array(
			'type'     => $type,
			'headings' => array_values( $chosen ),
		);
	}

	/**
	 * Check and save a list chosen by heading number, with the ids the headings
	 * already have (or those in $anchors, heading index => id, given just now).
	 *
	 * @param int    $post_id Post ID.
	 * @param string $html    The post's rendered content.
	 * @param array  $indexes Heading numbers, in list order.
	 * @param string $type    Item type ('' = the default).
	 * @param array  $by      { kind, name, user_id }.
	 * @param array  $anchors Ids just given to headings, by heading index.
	 * @return array|\WP_Error The saved list.
	 */
	public static function save_from_headings( $post_id, $html, array $indexes, $type, array $by, array $anchors = array() ) {
		$picked = self::pick( $html, $indexes, $type );
		if ( is_wp_error( $picked ) ) {
			return $picked;
		}
		$items = array();
		foreach ( $picked['headings'] as $h ) {
			$items[] = array(
				'name'   => ListDetect::item_name( $h['text'] ),
				'anchor' => '' !== $h['id'] ? $h['id'] : (string) ( $anchors[ $h['index'] ] ?? '' ),
				'link'   => $h['link'],
			);
		}
		$saved = self::save( $post_id, array( 'type' => $picked['type'], 'items' => $items ), $by );
		if ( null === $saved ) {
			return new \WP_Error( 'agentimus_list_too_short', __( 'A list needs at least two items. Nothing was saved.', 'agentimus' ), array( 'status' => 400 ) );
		}
		return $saved;
	}

	/**
	 * Forget a post's list.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function remove( $post_id ) {
		delete_post_meta( (int) $post_id, self::META );
		CachePurge::queue_page( $post_id );
	}

	/**
	 * Check each saved item against the page's headings as they are now. An item
	 * is found by its anchor (a heading with that id), else by name (a heading
	 * whose text, list number removed, is the item's name). Each heading answers
	 * for one item at most.
	 *
	 * @param array  $saved From {@see get()}.
	 * @param string $html  Rendered post content.
	 * @return array<int,array{name:string,anchor:string,link:string,found:bool,live_anchor:string,heading:int|null}>
	 */
	public static function reconcile( array $saved, $html ) {
		$headings = ListDetect::headings( (string) $html );
		$used     = array();
		$out      = array();
		foreach ( (array) ( $saved['items'] ?? array() ) as $item ) {
			$hit = null;
			if ( '' !== $item['anchor'] ) {
				foreach ( $headings as $i => $h ) {
					if ( ! isset( $used[ $i ] ) && $h['id'] === $item['anchor'] ) {
						$hit = $i;
						break;
					}
				}
			}
			if ( null === $hit ) {
				$want = self::fold( $item['name'] );
				foreach ( $headings as $i => $h ) {
					if ( ! isset( $used[ $i ] ) && self::fold( ListDetect::item_name( $h['text'] ) ) === $want ) {
						$hit = $i;
						break;
					}
				}
			}
			if ( null !== $hit ) {
				$used[ $hit ] = true;
			}
			$out[] = $item + array(
				'found'       => null !== $hit,
				'live_anchor' => null !== $hit ? $headings[ $hit ]['id'] : '',
				'heading'     => null !== $hit ? (int) $headings[ $hit ]['index'] : null,
			);
		}
		return $out;
	}

	/**
	 * The ItemList node for a post, or null when there is no saved list or fewer
	 * than MIN_ITEMS of its items are still on the page.
	 *
	 * @param array|null $saved    From {@see get()}.
	 * @param string     $html     Rendered post content.
	 * @param string     $url      The post's permalink.
	 * @param string     $page_id  @id of the node that is the page (WebPage).
	 * @param string     $name     The list's name (the post title).
	 * @return array|null
	 */
	public static function node( $saved, $html, $url, $page_id, $name ) {
		if ( ! is_array( $saved ) || empty( $saved['items'] ) ) {
			return null;
		}
		$type = in_array( (string) ( $saved['type'] ?? '' ), self::types(), true ) ? $saved['type'] : self::DEFAULT_TYPE;

		$elements = array();
		foreach ( self::reconcile( $saved, $html ) as $item ) {
			if ( ! $item['found'] ) {
				continue;
			}
			$thing = array(
				'@type' => $type,
				'name'  => $item['name'],
			);
			if ( '' !== $item['link'] ) {
				$thing['sameAs'] = $item['link'];
			}
			$element = array(
				'@type'    => 'ListItem',
				'position' => count( $elements ) + 1,
			);
			// Only a heading that really carries the id gets a jump link.
			if ( '' !== $item['live_anchor'] ) {
				$element['url'] = $url . '#' . rawurlencode( $item['live_anchor'] );
			}
			$element['item'] = $thing;
			$elements[]      = $element;
		}
		if ( count( $elements ) < self::MIN_ITEMS ) {
			return null;
		}

		return array(
			'@type'           => 'ItemList',
			'@id'             => $url . '#list',
			'name'            => (string) $name,
			'isPartOf'        => array( '@id' => (string) $page_id ),
			'numberOfItems'   => count( $elements ),
			'itemListElement' => $elements,
		);
	}

	/**
	 * An HTML id: letters, digits, hyphen and underscore only.
	 *
	 * @param string $anchor Raw.
	 * @return string
	 */
	private static function clean_anchor( $anchor ) {
		return substr( (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $anchor ), 0, self::ANCHOR_MAX );
	}

	/**
	 * An http(s) URL, or ''.
	 *
	 * @param string $link Raw.
	 * @return string
	 */
	private static function clean_link( $link ) {
		$link   = trim( $link );
		$scheme = strtolower( (string) wp_parse_url( $link, PHP_URL_SCHEME ) );
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return '';
		}
		return (string) esc_url_raw( $link, array( 'http', 'https' ) );
	}

	/**
	 * Text folded for matching: entities decoded, whitespace collapsed, lowercased.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function fold( $s ) {
		$s = html_entity_decode( (string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return mb_strtolower( trim( (string) preg_replace( '/\s+/u', ' ', $s ) ), 'UTF-8' );
	}
}
