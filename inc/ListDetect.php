<?php
/**
 * List detection: does a post read as a list of items ("10 winter perfumes",
 * "the books I reread"), and which headings are the items?
 *
 * The clues are about how the page is BUILT, never what its words say, so they
 * hold on any site and in any language:
 *   - nested:      a run of 3+ same-level headings under a parent heading
 *                  ("My picks" → one h3 per pick);
 *   - linked:      most of those headings link out to the item's own page;
 *   - numbered:    most of them start with "1.", "#1", "1)" …;
 *   - title-count: a number in the title equals the item count. A version
 *                  ("PHP 8.3", "Laravel 5.3", "Part-3") is not a count.
 * "The sections look alike" is deliberately NOT a clue: every essay's do.
 *
 * It only SUGGESTS. A result is a proposal for the owner to confirm; nothing here
 * writes anything or reaches the JSON-LD on its own. "strong" is a run with two
 * clues that rarely co-occur by accident; "hint" is one clue, worth a quiet
 * mention, never a finding.
 *
 * Pure and WP-free (like {@see Faq}): rendered HTML and the title in, a result out.
 *
 * @package Agentimus
 */

namespace Agentimus;

defined( 'ABSPATH' ) || exit;

final class ListDetect {

	/** Fewest items that make a list. */
	const MIN_ITEMS = 3;

	/** Most items kept — bounds the payload a pathological page could produce. */
	const MAX_ITEMS = 100;

	/** Headings read at most — a page with more is not scanned past this. */
	const MAX_HEADINGS = 500;

	/** Longest item name kept. */
	const NAME_MAX = 200;

	/** Share of a run that must carry a clue for the clue to count. */
	const SHARE = 0.6;

	/** Clue weights; a run's score is their sum. */
	const WEIGHTS = array(
		'numbered'    => 3,
		'linked'      => 3,
		'nested'      => 2,
		'title-count' => 3,
	);

	/** Score at which a run is a strong suggestion; a hint starts at HINT. */
	const STRONG = 5;
	const HINT   = 3;

	/** A leading list number: "1.", "1)", "1:", "1 -", "#1". */
	const NUMBER_PREFIX = '/^\s*(?:#\s*\d{1,3}|\d{1,3}\s*[.):\-–—])\s*(?=\S)/u';

	/**
	 * Detect the best list in a post, or null when nothing reads as one.
	 *
	 * @param string $html  Rendered post content.
	 * @param string $title Post title (plain text or with entities).
	 * @return array{strength:string,level:int,clues:string[],items:array<int,array{index:int,name:string,anchor:string,link:string}>}|null
	 */
	public static function detect( $html, $title ) {
		$headings = self::headings( (string) $html );
		if ( count( $headings ) < self::MIN_ITEMS ) {
			return null;
		}
		$counts = self::title_counts( html_entity_decode( (string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

		$best = null;
		foreach ( self::runs( $headings ) as $run ) {
			$found = self::judge( $run, $counts );
			if ( $found && ( null === $best || $found['score'] > $best['score'] ) ) {
				$best = $found;
			}
		}
		if ( null === $best ) {
			return null;
		}
		unset( $best['score'] );
		return $best;
	}

	/**
	 * Every h2–h4 in document order — including those inside wrapper blocks
	 * (Group, Columns), which a walk of the top level alone would miss.
	 *
	 * Public so the editor panel can offer every heading for a hand-built list,
	 * and the schema layer can check a saved list against the page as it is now.
	 *
	 * @param string $html Rendered content.
	 * @return array<int,array{index:int,level:int,text:string,id:string,link:string}>
	 */
	public static function headings( $html ) {
		if ( '' === trim( $html ) || ! class_exists( '\DOMDocument' ) ) {
			return array();
		}
		$dom  = new \DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		$out = array();
		foreach ( ( new \DOMXPath( $dom ) )->query( '//h2|//h3|//h4' ) as $node ) {
			if ( count( $out ) >= self::MAX_HEADINGS ) {
				break;
			}
			$link = '';
			foreach ( $node->getElementsByTagName( 'a' ) as $a ) {
				$href = trim( (string) $a->getAttribute( 'href' ) );
				// A jump to a spot on this page names no item of its own.
				if ( '' !== $href && '#' !== $href[0] ) {
					$link = $href;
					break;
				}
			}
			$out[] = array(
				'index' => count( $out ),
				'level' => (int) substr( $node->nodeName, 1 ),
				'text'  => trim( (string) preg_replace( '/\s+/u', ' ', $node->textContent ) ),
				'id'    => trim( (string) $node->getAttribute( 'id' ) ),
				'link'  => $link,
			);
		}
		return $out;
	}

	/**
	 * Split headings into runs: consecutive headings of one level, broken by any
	 * heading of a higher rank (an h2 ends a run of h3s; an h4 inside does not).
	 *
	 * @param array $headings From {@see headings()}.
	 * @return array<int,array{level:int,nested:bool,items:array}>
	 */
	private static function runs( array $headings ) {
		$runs = array();
		foreach ( array( 2, 3, 4 ) as $level ) {
			$run    = array();
			$nested = false;
			$above  = false; // Has a higher-ranked heading appeared yet?
			foreach ( $headings as $h ) {
				if ( $h['level'] === $level ) {
					if ( ! $run ) {
						$nested = $above;
					}
					$run[] = $h;
				} elseif ( $h['level'] < $level ) {
					if ( $run ) {
						$runs[] = array( 'level' => $level, 'nested' => $nested, 'items' => $run );
					}
					$run   = array();
					$above = true;
				}
			}
			if ( $run ) {
				$runs[] = array( 'level' => $level, 'nested' => $nested, 'items' => $run );
			}
		}
		return $runs;
	}

	/**
	 * Score one run, or null when it is no list.
	 *
	 * @param array $run    From {@see runs()}.
	 * @param int[] $counts Counts named in the title.
	 * @return array|null
	 */
	private static function judge( array $run, array $counts ) {
		$all = $run['items'];
		$n   = count( $all );
		if ( $n < self::MIN_ITEMS ) {
			return null;
		}

		// Question headings are an FAQ — {@see Faq} owns those.
		$questions = 0;
		foreach ( $all as $h ) {
			if ( preg_match( '/[?？؟]$/u', $h['text'] ) ) {
				++$questions;
			}
		}
		if ( $questions >= self::SHARE * $n ) {
			return null;
		}

		$numbered = array_filter( $all, array( __CLASS__, 'is_numbered' ) );
		$linked   = array_filter(
			$all,
			static function ( $h ) {
				return '' !== $h['link'];
			}
		);
		$floor = max( self::MIN_ITEMS, self::SHARE * $n );
		$clues = array();
		if ( count( $numbered ) >= $floor ) {
			$clues[] = 'numbered';
		}
		if ( count( $linked ) >= $floor ) {
			$clues[] = 'linked';
		}
		if ( $run['nested'] ) {
			$clues[] = 'nested';
		}

		// When the run carries numbers or links, the headings without them are the
		// list's surroundings ("Conclusion"), not items. Otherwise keep every one and
		// let the owner untick.
		$items = $all;
		if ( $clues && array_intersect( $clues, array( 'numbered', 'linked' ) ) ) {
			$items = array_values(
				array_filter(
					$all,
					static function ( $h ) use ( $clues ) {
						return ( in_array( 'numbered', $clues, true ) && self::is_numbered( $h ) )
							|| ( in_array( 'linked', $clues, true ) && '' !== $h['link'] );
					}
				)
			);
		}
		if ( count( $items ) < self::MIN_ITEMS ) {
			return null;
		}
		if ( in_array( count( $items ), $counts, true ) || in_array( $n, $counts, true ) ) {
			$clues[] = 'title-count';
		}

		$score = 0;
		foreach ( $clues as $clue ) {
			$score += self::WEIGHTS[ $clue ];
		}
		if ( $score < self::HINT ) {
			return null;
		}

		$out = array();
		foreach ( array_slice( $items, 0, self::MAX_ITEMS ) as $h ) {
			$name = self::item_name( $h['text'] );
			if ( '' === $name ) {
				continue;
			}
			$out[] = array(
				'index'  => $h['index'],
				'name'   => mb_substr( $name, 0, self::NAME_MAX ),
				'anchor' => $h['id'],
				'link'   => $h['link'],
			);
		}
		if ( count( $out ) < self::MIN_ITEMS ) {
			return null;
		}

		return array(
			'strength' => $score >= self::STRONG ? 'strong' : 'hint',
			'level'    => $run['level'],
			'clues'    => $clues,
			'items'    => $out,
			'score'    => $score,
		);
	}

	/**
	 * A heading's text as an item name: the list's own numbering ("1.", "#1")
	 * removed, since it is the list's position, not part of the thing's name.
	 *
	 * @param string $text Heading text.
	 * @return string
	 */
	public static function item_name( $text ) {
		return trim( (string) preg_replace( self::NUMBER_PREFIX, '', trim( (string) $text ) ) );
	}

	/**
	 * Whether a heading starts with a list number.
	 *
	 * @param array $h Heading.
	 * @return bool
	 */
	private static function is_numbered( array $h ) {
		return 1 === preg_match( self::NUMBER_PREFIX, $h['text'] );
	}

	/**
	 * The counts a title names: standalone numbers of at least MIN_ITEMS, never
	 * part of a version, decimal or range ("8.3", "5.3", "Part-3", "2-3"). A year
	 * is excluded by size: no post lists a thousand items.
	 *
	 * @param string $title Plain-text title.
	 * @return int[]
	 */
	private static function title_counts( $title ) {
		preg_match_all( '/(?<![\d.\-–])(\d{1,3})(?![\d.\-–])/u', $title, $m );
		$out = array();
		foreach ( $m[1] as $num ) {
			if ( (int) $num >= self::MIN_ITEMS ) {
				$out[] = (int) $num;
			}
		}
		return $out;
	}
}
