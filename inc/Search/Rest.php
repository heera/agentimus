<?php
/**
 * Search REST controller — the opportunities report the Search Opportunities
 * card renders. Read-only: setting a page aside goes through the existing
 * /optimize/ignore route, because it is the same, single per-page decision.
 *
 * @package Agentimus
 */

namespace Agentimus\Search;


defined( 'ABSPATH' ) || exit;

final class Rest {

	/** @var string REST namespace. */
	const NS = 'agentimus/v1';

	/** @var \Agentimus\Settings Core settings — holds the shared set-aside list. */
	private $core;

	/** @var \Agentimus\Score|null Lazy — only report() needs it, and only for mapped cards. */
	private $score;

	/**
	 * @param \Agentimus\Settings $core Core settings instance.
	 */
	public function __construct( \Agentimus\Settings $core ) {
		$this->core = $core;
	}

	/**
	 * Hooks only.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function routes() {
		register_rest_route( self::NS, '/search/opportunities', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( $this, 'report' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'args'                => array(
				'source' => array( 'type' => 'string', 'required' => false ),
			),
		) );

		register_rest_route( self::NS, '/search/ignore', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'ignore' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'args'                => array(
				// One of the two identities, checked in the callback (REST arg
				// validation cannot express "exactly one of"): `post` for mapped
				// pages, `url` for pages with no post behind them.
				'post'    => array( 'type' => 'integer', 'required' => false ),
				'url'     => array( 'type' => 'string', 'required' => false ),
				'ignored' => array( 'type' => 'boolean', 'required' => true ),
			),
		) );

		register_rest_route( self::NS, '/search/dismiss', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'dismiss' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'args'                => array(
				'query'     => array( 'type' => 'string', 'required' => true ),
				'dismissed' => array( 'type' => 'boolean', 'required' => true ),
			),
		) );

		register_rest_route( self::NS, '/search/apart', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'apart' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'args'                => array(
				'urls'  => array(
					'type'     => 'array',
					'items'    => array( 'type' => 'string' ),
					'required' => true,
				),
				'apart' => array( 'type' => 'boolean', 'required' => true ),
			),
		) );

		register_rest_route( self::NS, '/search/performance', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( $this, 'performance' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'args'                => array(
				'source' => array( 'type' => 'string', 'required' => false ),
			),
		) );
	}

	/**
	 * POST /search/ignore — set aside (or restore) a page from the search
	 * worklist. Its own list, not the citability one: excusing a page from
	 * "improve this for quoting" and from "improve this for search" are
	 * different calls, and each screen shows the list it owns.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function ignore( \WP_REST_Request $request ) {
		$done = ( new \Agentimus\Abilities\Triage( $this->core ) )->set_search_page_aside(
			absint( $request->get_param( 'post' ) ),
			trim( (string) $request->get_param( 'url' ) ),
			(bool) $request->get_param( 'ignored' )
		);
		if ( is_wp_error( $done ) ) {
			return $done;
		}

		return $this->report( $request ); // The worklist the caller is looking at, already refreshed.
	}

	/**
	 * POST /search/apart — keep a group of pages apart on purpose (or undo it).
	 * {@see \Agentimus\Abilities\Triage::keep_pages_apart()} holds the rules, so
	 * this screen and an agent can never disagree about them.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function apart( \WP_REST_Request $request ) {
		$done = ( new \Agentimus\Abilities\Triage( $this->core ) )->keep_pages_apart(
			array_map( 'strval', (array) $request->get_param( 'urls' ) ),
			(bool) $request->get_param( 'apart' )
		);
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		return $this->report( $request );
	}

	/**
	 * POST /search/dismiss — set aside (or restore) a SEARCH.
	 *
	 * ⭐ THE THIRD LEDGER, and the only one that is not about a page. The other
	 * two excuse a page from a kind of work; this excuses a QUESTION from being
	 * asked of any page. It exists because the alternative was worse: when the
	 * reported search is the problem — a URL somebody pasted, a phrase this site
	 * can never answer — the only lever available was setting aside the PAGE it
	 * landed on, which removes good writing from the worklist to silence a bad
	 * query. That price had already been paid once on a real site.
	 *
	 * ⛔ DISMISSING REQUIRES THE SEARCH TO BE ONE THIS SITE WAS ACTUALLY SHOWN
	 * FOR {@see Table::has_query()}. Otherwise this stops being a ledger of
	 * decisions and becomes a store of arbitrary strings — the same reason the
	 * URL-keyed list refuses an address on another host.
	 *
	 * ⭐ RESTORING IS ALWAYS ALLOWED, deliberately: an engine that stops
	 * reporting a search must never be able to strand it in the ledger with no
	 * way back. A decision has to be reversible on worse evidence than it was
	 * made on.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function dismiss( \WP_REST_Request $request ) {
		$query   = Noise::normal( (string) $request->get_param( 'query' ) );
		$dismiss = (bool) $request->get_param( 'dismissed' );

		if ( '' === $query ) {
			return new \WP_Error( 'agentimus_bad_query', __( 'No search given.', 'agentimus' ), array( 'status' => 400 ) );
		}
		if ( $dismiss && ! Table::has_query( $query ) ) {
			return new \WP_Error(
				'agentimus_unknown_query',
				__( 'No search engine has reported that search for this site, so there is nothing to set aside.', 'agentimus' ),
				array( 'status' => 400 )
			);
		}

		$all  = $this->core->all();
		$list = ( isset( $all['search_dismissed'] ) && is_array( $all['search_dismissed'] ) ) ? array_map( 'strval', $all['search_dismissed'] ) : array();
		$list = array_values( array_diff( $list, array( $query ) ) );
		if ( $dismiss ) {
			$list[] = $query;
		}
		$all['search_dismissed'] = $list;
		$this->core->update( $all );

		return $this->report( $request ); // The worklist the caller is looking at, already refreshed.
	}

	/**
	 * GET /search/performance — the whole-picture read of the same snapshot the
	 * opportunities worklist is carved from: window totals, top queries, top
	 * pages, and which sources can answer.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response
	 */
	public function performance( \WP_REST_Request $request ) {
		$state  = $this->source_state( $request );
		$out    = array(
			'sources'     => $state['sources'],
			'source'      => $state['source'],
			'performance' => null,
			'range'       => null,
			'trend'       => null,
		);

		if ( '' !== $state['source'] ) {
			$rows = Table::snapshot( $state['source'] );
			$out['performance'] = Performance::build( $rows );
			$out['performance']['top_pages'] = array_map( array( $this, 'name_page' ), $out['performance']['top_pages'] );
			// Bing's tiles: the daily series' site-wide sums where it covers
			// the window — the same swap the MCP door makes, from the same
			// producer, so the two doors keep telling one story.
			$out['performance']['totals'] = Report::apply_series_totals( $out['performance']['totals'], $state['source'] );
			if ( ! empty( $rows ) ) {
				$out['range'] = array(
					'start' => (string) $rows[0]['range_start'],
					'end'   => (string) $rows[0]['range_end'],
				);
			}
			// The trend extras from the same producer the MCP tool reads —
			// daily and week-on-week for either engine ({@see Report::extras}).
			$out['trend'] = Report::extras( $state['source'] );
		}

		return rest_ensure_response( $out );
	}

	/**
	 * Give a top-page row a human name and an editor door.
	 *
	 * @param array $row A page row.
	 * @return array
	 */
	private function name_page( array $row ) {
		$id = (int) $row['page_id'];
		// Decoded, not escaped — the admin app escapes text itself.
		$row['title']    = Pages::title( $id, (string) $row['page_url'] );
		$row['edit_url'] = $id > 0 ? (string) get_edit_post_link( $id, 'raw' ) : '';
		$path            = (string) wp_parse_url( (string) $row['page_url'], PHP_URL_PATH );
		$row['path']     = '' !== $path ? $path : '/';
		if ( '' === $row['title'] ) {
			$row['title'] = $row['path'];
		}
		return $row;
	}

	/**
	 * Gate: site owners only.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * GET /search/opportunities — the report for one source, plus enough state
	 * for the card to tell its honest story (which sources are connected,
	 * which have data yet, what the last poll said).
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response
	 */
	public function report( \WP_REST_Request $request ) {
		$state   = $this->source_state( $request );
		$sources = $state['sources'];
		$source  = $state['source'];

		$out = array(
			'sources'   => $sources,
			'source'    => $source,
			'report'    => null,
			'range'     => null,
			// Always sent, even with no report: a page held back must stay visible
			// (and restorable) whatever the engines are reporting today.
			'set_aside' => $this->set_aside_rows(),
			'kept_apart' => \Agentimus\Abilities\Triage::kept_apart_rows( $this->core ),
			// Measured pages this screen is deliberately silent about, because
			// their content type is switched off for checking. Stated, never
			// silent: rows vanishing from a worklist is how somebody concludes
			// their traffic did.
			'out_of_scope' => 0,
		);

		if ( '' !== $source ) {
			// ⭐ The SAME scope filter the MCP payload and the Findings screen use.
			// This route builds its own report from its own snapshot, so without
			// this the owner's screen would list pages an assistant had been told
			// were out of scope — one site, two answers.
			$scoped = Report::in_check_scope( Table::snapshot( $source ) );
			$rows   = $scoped['rows'];
			$out['out_of_scope'] = $scoped['dropped'];
			// Built FIRST and handed to the worklist below — the search a page is
			// losing to its own sibling belongs to the split, not to the climb
			// list. Same rule, same order, as the Findings report next door.
			$collisions = Collisions::build( $rows, $this->set_aside(), $this->set_aside_urls(), $this->kept_apart() );
			$report     = Opportunities::build( $rows, $this->set_aside(), $this->set_aside_urls(), $collisions );

			$report['almost_there']    = $this->enrich_group( $report['almost_there'], Opportunities::KIND_NEAR, $source );
			$report['seen_not_chosen'] = $this->enrich_group( $report['seen_not_chosen'], Opportunities::KIND_SEEN, $source );

			// Searches several pages are splitting — same snapshot, same
			// set-aside list. The wire carries the heaviest few and the total
			// says what was held back (no silent caps).
			$report['collisions']        = array_map( array( Collisions::class, 'wire' ), array_slice( $collisions, 0, 5 ) );
			$report['collisions_total']  = count( $collisions );

			$out['report'] = $report;
			if ( ! empty( $rows ) ) {
				$out['range'] = array(
					'start' => (string) $rows[0]['range_start'],
					'end'   => (string) $rows[0]['range_end'],
				);
			}
		}

		return rest_ensure_response( $out );
	}

	/**
	 * Which sources can answer, and which one this request reads: the asked-for
	 * source when it has data, else the richest that does (Google first — its
	 * report joins query×page natively, where Bing needs two endpoints).
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return array{sources:array,source:string}
	 */
	private function source_state( \WP_REST_Request $request ) {
		// One resolver for both doors: the admin and an agent must never be told
		// different things about the same numbers ({@see Report}).
		return Report::source_state( (string) $request->get_param( 'source' ) );
	}

	/**
	 * Groups of pages kept apart on purpose ({@see Collisions::apart_key()}).
	 *
	 * @return array<int,string>
	 */
	private function kept_apart() {
		$all  = $this->core->all();
		$list = ( isset( $all['search_kept_apart'] ) && is_array( $all['search_kept_apart'] ) ) ? $all['search_kept_apart'] : array();
		return array_map( 'strval', $list );
	}

	/**
	 * The search worklist's own set-aside list.
	 *
	 * @return array<int,int>
	 */
	private function set_aside() {
		$all  = $this->core->all();
		$list = ( isset( $all['search_ignored'] ) && is_array( $all['search_ignored'] ) ) ? $all['search_ignored'] : array();
		return array_map( 'intval', $list );
	}

	/**
	 * Its URL-keyed twin — pages held back by address because no post ID exists
	 * to hold them by.
	 *
	 * @return array<int,string>
	 */
	private function set_aside_urls() {
		$all  = $this->core->all();
		$list = ( isset( $all['search_ignored_urls'] ) && is_array( $all['search_ignored_urls'] ) ) ? $all['search_ignored_urls'] : array();
		return array_map( 'strval', $list );
	}

	/**
	 * The set-aside pages as rows the UI can list and restore — shown inside the
	 * Search Opportunities section, so a page held back is always visible where
	 * the decision was made.
	 *
	 * @return array<int,array>
	 */
	private function set_aside_rows() {
		$rows = array();
		foreach ( $this->set_aside() as $id ) {
			$title = html_entity_decode( (string) get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
			if ( '' === $title ) {
				continue; // A deleted post keeps no row (the id stays harmlessly in the list).
			}
			$rows[] = array(
				'id'       => $id,
				'title'    => $title,
				'url'      => (string) get_permalink( $id ),
				'edit_url' => (string) get_edit_post_link( $id, 'raw' ),
			);
		}
		// URL-keyed entries wear their card's name ({@see Pages::title()}) and
		// offer no editor door, exactly like the card didn't.
		foreach ( $this->set_aside_urls() as $url ) {
			$rows[] = array(
				'id'       => 0,
				'title'    => Pages::title( 0, $url ),
				'url'      => $url,
				'edit_url' => '',
			);
		}
		return $rows;
	}

	/**
	 * Dress a page card for the UI: the post's real title and edit address.
	 * Unmapped pages (an archive, a gone permalink) keep their URL as the name
	 * and simply offer no editor door.
	 *
	 * @param array $card An engine page card.
	 * @return array
	 */
	/**
	 * One worklist group, enriched — and told which of its cards are finished.
	 *
	 * The state is decided by {@see \Agentimus\Focus} and nowhere else. This card
	 * and the Findings screen describe the same page to the same person on the
	 * same day; a second opinion computed here would eventually disagree with the
	 * front door, and the owner would have to decide which screen to believe.
	 *
	 * @param array  $cards  Raw cards.
	 * @param string $kind   Opportunities::KIND_NEAR or ::KIND_SEEN.
	 * @param string $source Source key, for the waiting-since date.
	 * @return array<int,array>
	 */
	private function enrich_group( array $cards, $kind, $source ) {
		$done = Standing::map( Standing::card_ids( $cards ), $kind );
		$gaps = Opportunities::KIND_NEAR === $kind ? Standing::near_gaps_map( Standing::card_ids( $cards ) ) : array();

		$out = array();
		foreach ( $cards as $card ) {
			$card    = $this->enrich( $card );
			$page_id = (int) $card['page_id'];
			// A page with no post behind it can never be judged finished: there is
			// no body to measure and no title field to read. "We cannot tell" must
			// never render as "nothing left to do".
			$card['waiting'] = $page_id > 0 && ! empty( $done[ $page_id ] );
			$card['since']   = $card['waiting']
				? Progress::since( $source, $kind, $page_id, (string) $card['page_url'] )
				: 0;
			if ( Opportunities::KIND_NEAR === $kind ) {
				$card['missing'] = isset( $gaps[ $page_id ] ) ? $gaps[ $page_id ] : null;
			}
			$out[] = $card;
		}
		return $out;
	}

	private function enrich( array $card ) {
		$id = (int) $card['page_id'];
		if ( $id > 0 ) {
			// Decoded, not escaped: get_the_title() returns HTML entities, and the
			// admin app escapes text itself — leaving them encoded renders the
			// literal "isn&#8217;t" on screen.
			$card['title'] = html_entity_decode( (string) get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
			// One door per fix, each landing on the box that holds it: the SEO
			// title + AI description live in the sidebar box (agentimus-topics),
			// the link suggester in its own box, the readability grades in the
			// tabbed panel. A button that names the fix beats a generic "open".
			$edit             = (string) get_edit_post_link( $id, 'raw' );
			$card['edit_url'] = $edit . '#agentimus-topics';
			$card['links_url'] = $edit . '#agentimus-internal-links';
			$card['read_url']  = $edit . '#agentimus-panel';
			// The same editor with no fix attached — for a card whose work is
			// done. Every link above lands ON a field and therefore asks for an
			// edit; a finished card must still open, but it must not ask.
			$card['open_url'] = $edit;
			// The same citability verdicts the Optimize worklist gives, asked for
			// THIS page — so the "Also in Optimize" flag doesn't depend on the
			// page happening to sit in the recency sample ({@see Score::page_flags}).
			$card['optimize_flags'] = $this->score()->page_flags( $id );
		} else {
			$card['title']    = Pages::title( 0, (string) $card['page_url'] );
			$card['edit_url'] = '';
		}
		$path         = (string) wp_parse_url( (string) $card['page_url'], PHP_URL_PATH );
		$card['path'] = '' !== $path ? $path : '/';
		if ( ! (int) $card['page_id'] ) {
			// WHICH doorless case this is, so the card can instruct instead of
			// shrug — and only where the instruction is true. The homepage's
			// title really is the site title + tagline (that is what core
			// prints for the front page). A term archive is built from the
			// posts that carry the term, and its title from the term's name —
			// so its door is the term's edit screen. A gone permalink or a
			// date archive has no such lever, and naming one would be a lie.
			$term = Pages::term( (string) $card['page_url'] );
			if ( Pages::is_home_path( $card['path'] ) ) {
				$card['doorless']    = 'home';
				$card['general_url'] = admin_url( 'options-general.php' );
			} elseif ( $term ) {
				$tax                = get_taxonomy( $term->taxonomy );
				$card['doorless']   = 'term';
				$card['term_label'] = $tax && ! empty( $tax->labels->singular_name ) ? (string) $tax->labels->singular_name : (string) $term->taxonomy;
				$card['term_name']  = html_entity_decode( (string) $term->name, ENT_QUOTES, 'UTF-8' );
				$card['term_url']   = Pages::term_edit_url( (string) $card['page_url'] );
			} else {
				$card['doorless'] = 'generic';
			}
		}
		unset( $card['all_queries'] ); // Counted in `counts`; the wire carries only what renders.
		return $card;
	}

	/**
	 * The grader behind the per-card citability flags — one instance per
	 * request, so its per-post memo holds across both groups' cards.
	 *
	 * @return \Agentimus\Score
	 */
	private function score() {
		if ( null === $this->score ) {
			$this->score = new \Agentimus\Score( $this->core );
		}
		return $this->score;
	}
}
