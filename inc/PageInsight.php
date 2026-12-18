<?php
/**
 * Page Insight: everything Agentimus knows about ONE post, page or custom
 * post type item, in one payload — who read it, who was sent to it, what the
 * search engines say, what an AI gets when it asks, and what to do next.
 *
 * ⭐ Nothing here is measured twice. Each block comes from the reader that
 * already owns it (PostTraffic, PageCheck, Worklist, Google\Index), so this
 * screen can never disagree with Your Content, the editor or the posts list
 * about the same page.
 *
 * @package Agentimus
 */

namespace Agentimus;

defined( 'ABSPATH' ) || exit;

final class PageInsight {

	/** Pages per screen in the page picker. */
	const PER_PAGE = 20;

	/** What the page picker can be ordered by: every column it shows. */
	const BROWSE_SORTS = array( 'title', 'type', 'bots', 'ai', 'clicks', 'modified' );

	/**
	 * One page, in full.
	 *
	 * @param \WP_Post $post     The page.
	 * @param Settings $settings Core settings.
	 * @param bool     $fresh    Ask the site again now, instead of using the answer kept for a few minutes.
	 * @return array
	 */
	public static function for_post( \WP_Post $post, Settings $settings, $fresh = false ) {
		$type     = get_post_type_object( $post->post_type );
		$url      = (string) get_permalink( $post );
		$public   = 'publish' === $post->post_status && '' === (string) $post->post_password;
		$tracked  = in_array( $post->post_type, Content::post_types(), true );
		$rows     = PageCheck::analyze( $post );
		$worklist = new Worklist( $settings );
		$coverage = $worklist->coverage_for( $post );
		$summary  = PageCheck::summary( $rows );
		$graded   = PageCheck::summarize( $rows );
		$md_url   = $public && $tracked && Endpoints::markdown_urls_work() ? Endpoints::markdown_url( $url ) : '';

		$google = new Google\Settings();
		$bing   = new Bing\Settings();
		$index  = $google->connected() && $public ? Google\Index::lookup( $url ) : array( 'status' => 'unchecked', 'row' => null );

		$description = Description::for_post( $post );
		$explicit    = '' !== trim( Description::explicit( $post->ID ) );

		$out = array(
			'post'     => array(
				'id'       => (int) $post->ID,
				'title'    => Worklist::title_of( $post ),
				'type'     => $type ? (string) $type->labels->singular_name : (string) $post->post_type,
				'status'   => (string) $post->post_status,
				// ⚠️ A draft, a private or a password page is not served to anyone
				// outside, so there is nothing for an AI or a search engine to get.
				'public'   => $public,
				// Whether this content type is one Agentimus shows to AI at all.
				'tracked'  => $tracked,
				'url'      => $url,
				'edit'     => (string) get_edit_post_link( $post->ID, 'raw' ),
				'modified' => (string) $post->post_modified_gmt,
			),
			'traffic'  => PostTraffic::for_post( (int) $post->ID ),
			'identity' => self::identity( (int) $post->ID ),
			'check'    => array(
				'summary'   => $summary,
				'checks'    => $rows,
				'coverage'  => $coverage,
				'needsWork' => $worklist->needs_work(
					array(
						'flags'    => $graded['flags'],
						'coverage' => array( 'state' => $coverage['state'] ),
					)
				),
			),
			'google'   => array(
				'connected' => (bool) $google->connected(),
				'status'    => (string) $index['status'],
				'row'       => $index['row'],
			),
			// Bing keeps no stored per-page answer: it is asked live, on a click.
			'bing'     => array( 'connected' => (bool) $bing->connected() ),
			'aiGets'   => array(
				'markdownUrl'      => $md_url,
				'description'      => $description,
				// Written by the owner, or cut from the page by Agentimus.
				'descriptionOwn'   => $explicit,
				'descriptionOn'    => Description::enabled(),
			),
		);

		// ⭐ THE PAGE OUT ON THE INTERNET: does it open, where does it rank, who
		// cites it. Each fact is measured or says it was not; none is scored.
		$out['live']      = $public ? self::live( $post, $url, $md_url, $fresh ) : array( 'page' => 0, 'pageTo' => '', 'markdown' => 0, 'at' => 0 );
		$out['ranking']   = self::ranking( (int) $post->ID );
		$out['citations'] = self::citations( $url );
		$out['bing']['issue'] = $bing->connected() ? self::bing_issue( $url, (array) $bing->get( 'crawl_issues', array() ) ) : null;
		$out['bing']['issuesAt'] = (int) $bing->get( 'crawl_issues_at', 0 );
		$out['links']     = $public ? (int) Search\Standing::inbound_links( $post ) : 0;
		$out['wild']      = self::wild( $out );
		// Whether the nightly key-page check watches this page, and what it found.
		$out['watch']     = KeyPages::for_post( (int) $post->ID );
		// What the buyers AI sent here spent — over the visitor report's days,
		// and only where the shop records the page a buyer landed on.
		$days             = \Agentimus\Activity\Referrals::clamp_range( array() );
		$out['sales']     = \Agentimus\Commerce\AiSales::for_post( (int) $post->ID, $days['from'], $days['to'] );

		$out['advice'] = self::advice( $out );
		return $out;
	}

	/**
	 * The report an agent gets: the same facts the owner's screen shows, less
	 * the two blocks that already have tools of their own (read-post-traffic
	 * for who came, check-page for how it is written).
	 *
	 * @param \WP_Post $post     The page.
	 * @param Settings $settings Core settings.
	 * @return array
	 */
	public static function for_agent( \WP_Post $post, Settings $settings ) {
		$full = self::for_post( $post, $settings );
		$row  = is_array( $full['google']['row'] ) ? $full['google']['row'] : null;
		return array(
			'post'      => array(
				'id'       => $full['post']['id'],
				'title'    => $full['post']['title'],
				'type'     => $full['post']['type'],
				'status'   => $full['post']['status'],
				'public'   => $full['post']['public'],
				'url'      => $full['post']['url'],
				'modified' => $full['post']['modified'],
			),
			'facts'     => $full['wild'],
			'ranking'   => $full['ranking'],
			'citations' => array(
				'tracked' => $full['citations']['tracked'],
				'answers' => $full['citations']['answers'],
				'total'   => $full['citations']['total'],
				'by'      => $full['citations']['by'],
			),
			'google'    => array(
				'connected'   => $full['google']['connected'],
				'asked'       => null !== $row,
				'state'       => $row ? (string) $row['state'] : '',
				'inspectedAt' => $row ? (int) $row['inspectedAt'] : 0,
			),
			'siteAskedAt' => (int) $full['live']['at'],
			'watch'     => array(
				'pinned'    => $full['watch']['pinned'],
				'watched'   => $full['watch']['watched'],
				'checkedAt' => $full['watch']['at'],
				'breaks'    => $full['watch']['breaks'],
			),
			'sales'     => $full['sales'],
			'advice'    => array_map(
				static function ( $a ) {
					return array( 'id' => $a['id'], 'kind' => 'tip' === $a['tone'] ? 'suggestion' : ( 'info' === $a['tone'] ? 'note' : 'issue' ), 'title' => $a['title'], 'detail' => $a['detail'] );
				},
				$full['advice']
			),
		);
	}

	/** How long a live answer is kept before the site is asked again. */
	const LIVE_TTL = 600;

	/**
	 * What this page answers right now, asked of the site itself: the page,
	 * and the Markdown copy AI reads.
	 *
	 * Kept for {@see LIVE_TTL}: opening the screen must not fetch the page
	 * every time. Check Now asks again.
	 *
	 * @param \WP_Post $post   The page.
	 * @param string   $url    Its address.
	 * @param string   $md_url Its Markdown copy's address, or ''.
	 * @param bool     $fresh  Ask now.
	 * @return array{page:int,pageTo:string,markdown:int,at:int} 0 = no answer.
	 */
	public static function live( \WP_Post $post, $url, $md_url, $fresh = false ) {
		$key  = 'agentimus_pin_live_' . (int) $post->ID;
		$kept = $fresh ? false : get_transient( $key );
		if ( is_array( $kept ) && isset( $kept['page'], $kept['at'] ) ) {
			return $kept;
		}
		$home = home_url( '/' );
		$page = Bing\SiteAnswer::follow( $url, $home );
		$md   = '' !== $md_url ? Bing\SiteAnswer::follow( $md_url, $home ) : array( 'final' => 0 );
		$out  = array(
			'page'     => (int) ( $page['final'] ? $page['final'] : $page['now'] ),
			// Where a redirect leaves the site, if it does.
			'pageTo'   => (string) $page['to'],
			'markdown' => (int) $md['final'],
			'at'       => time(),
		);
		// ⚠️ Only an answer is kept. A fetch that got nothing is asked again
		// next time, or one bad moment would read "not measured" for ten minutes.
		if ( $out['page'] > 0 ) {
			set_transient( $key, $out, self::LIVE_TTL );
		}
		return $out;
	}

	/**
	 * Where this page ranks, per search engine, as each engine reported it.
	 *
	 * ⛔ Each engine speaks for itself: Google's and Bing's numbers cover their
	 * own dates and are never added together.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int,array{engine:string,source:string,clicks:int,impressions:int,position:float,queries:array}>
	 */
	public static function ranking( $post_id ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return array();
		}
		$table = Search\Table::name();
		$out   = array();
		foreach ( array( 'google' => 'Google', 'bing' => 'Bing' ) as $source => $engine ) {
			// phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- our own table; values bound.
			$rows = (array) $wpdb->get_results( $wpdb->prepare(
				"SELECT query_text, clicks, impressions, position FROM $table WHERE source = %s AND search_type = %s AND staged = 0 AND page_id = %d ORDER BY impressions DESC, clicks DESC, query_text ASC",
				$source,
				Search\Table::primary_type( $source ),
				(int) $post_id
			), ARRAY_A );
			if ( ! $rows ) {
				continue;
			}
			$clicks   = 0;
			$impr     = 0;
			$weighted = 0.0;
			$queries  = array();
			foreach ( $rows as $r ) {
				$clicks   += (int) $r['clicks'];
				$impr     += (int) $r['impressions'];
				$weighted += (float) $r['position'] * (int) $r['impressions'];
				if ( count( $queries ) < self::TOP_QUERIES && ! Search\Noise::is_noise( (string) $r['query_text'] ) ) {
					$queries[] = array(
						'query'       => (string) $r['query_text'],
						'clicks'      => (int) $r['clicks'],
						'impressions' => (int) $r['impressions'],
						'position'    => round( (float) $r['position'], 1 ),
					);
				}
			}
			$out[] = array(
				'engine'      => $engine,
				'source'      => $source,
				'clicks'      => $clicks,
				'impressions' => $impr,
				// Weighted by how often each search was shown, like the engines do.
				'position'    => $impr > 0 ? round( $weighted / $impr, 1 ) : 0.0,
				'searches'    => count( $rows ),
				'queries'     => $queries,
			);
		}
		return $out;
	}

	/** How many searches a ranking lists per engine. */
	const TOP_QUERIES = 8;

	/**
	 * AI answers that cited this page, from the citation checks.
	 *
	 * @param string $url The page's address.
	 * @return array{tracked:bool,answers:int,total:int,by:array<int,array{provider:string,answers:int}>,last:string}
	 */
	public static function citations( $url ) {
		global $wpdb;
		$out = array( 'tracked' => false, 'answers' => 0, 'total' => 0, 'by' => array(), 'last' => '' );
		if ( ! is_object( $wpdb ) ) {
			return $out;
		}
		$table = Visibility\Table::name();
		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- our own table; values bound.
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
			return $out;
		}
		$out['total'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE error = ''" );
		if ( $out['total'] < 1 ) {
			return $out;
		}
		$out['tracked'] = true;
		// ⭐ ONE PAGE, NOT ITS PREFIX. LIKE only narrows the rows: "example.com"
		// is in every answer citing any page of the site, "/foo" is in
		// "/foo-bar/". Each row's sources are then read and compared address
		// for address {@see page_key()}.
		// The stored list is JSON, so a slash is written "\/" there.
		$want   = self::page_key( $url );
		$needle = str_replace( '/', '\\/', untrailingslashit( (string) preg_replace( '#^https?://(www\.)?#i', '', self::without_query( $url ) ) ) );
		$rows   = (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT provider, sources, checked_at FROM $table WHERE error = '' AND sources LIKE %s",
			'%' . $wpdb->esc_like( $needle ) . '%'
		), ARRAY_A );
		// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$by = array();
		foreach ( $rows as $r ) {
			$cited = false;
			foreach ( Visibility\Sources::normalize( (array) ( json_decode( (string) $r['sources'], true ) ?: array() ) ) as $s ) {
				if ( '' !== $s['url'] && self::page_key( $s['url'] ) === $want ) {
					$cited = true;
					break;
				}
			}
			if ( ! $cited ) {
				continue;
			}
			$p = (string) $r['provider'];
			$by[ $p ] = ( isset( $by[ $p ] ) ? $by[ $p ] : 0 ) + 1;
			++$out['answers'];
			$out['last'] = max( $out['last'], (string) $r['checked_at'] );
		}
		// Most answers first; a tie keeps the providers in name order.
		uksort(
			$by,
			static function ( $a, $b ) use ( $by ) {
				return $by[ $b ] <=> $by[ $a ] ?: strcmp( $a, $b );
			}
		);
		foreach ( $by as $p => $n ) {
			$out['by'][] = array( 'provider' => (string) $p, 'answers' => (int) $n );
		}
		return $out;
	}

	/**
	 * Whether Bing lists a crawl issue for this page, from the stored list.
	 *
	 * @param string $url  The page's address.
	 * @param array  $rows Stored {@see Bing\Settings::record_crawl_issues()} rows.
	 * @return array{code:int,now:int}|null Null when Bing lists nothing for it.
	 */
	public static function bing_issue( $url, array $rows ) {
		$want = self::bare( $url );
		foreach ( $rows as $r ) {
			if ( is_array( $r ) && isset( $r['url'] ) && self::bare( (string) $r['url'] ) === $want ) {
				$final = (int) ( isset( $r['final'] ) ? $r['final'] : 0 );
				$now   = (int) ( isset( $r['now'] ) ? $r['now'] : 0 );
				return array( 'code' => (int) ( isset( $r['code'] ) ? $r['code'] : 0 ), 'now' => $final ? $final : $now );
			}
		}
		return null;
	}

	/**
	 * Which page an address names: {@see bare()} without the query or fragment.
	 * Engines add their own tracking query to a cited link (`?utm_source=…`),
	 * and a fragment is a spot on the same page.
	 */
	private static function page_key( $url ) {
		return self::bare( self::without_query( $url ) );
	}

	/** An address up to its query or fragment. */
	private static function without_query( $url ) {
		return (string) preg_replace( '/[?#].*$/s', '', (string) $url );
	}

	/** An address without scheme, www. or trailing slash, lowercased. */
	private static function bare( $url ) {
		return strtolower( untrailingslashit( (string) preg_replace( '#^https?://(www\.)?#i', '', (string) $url ) ) );
	}

	/**
	 * The page out on the internet, as rows: each one a measured fact.
	 *
	 * ⭐ PURE: built from the payload alone. ⛔ NO SCORE. Rank, reach and
	 * citations are what the engines and the log reported; averaging them into
	 * one number would be a number nobody measured. A row that could not be
	 * measured says `unmeasured` — never a pass, never a zero.
	 *
	 * @param array $p A {@see for_post()} payload.
	 * @return array<int,array{id:string,group:string,label:string,status:string,value:string,detail:string}>
	 *         group: search | ai. status: pass | warn | fail | unmeasured.
	 */
	public static function wild( array $p ) {
		$rows = array();
		$add  = static function ( $id, $group, $label, $status, $value, $detail ) use ( &$rows ) {
			$rows[] = compact( 'id', 'group', 'label', 'status', 'value', 'detail' );
		};
		if ( empty( $p['post']['public'] ) ) {
			return $rows;
		}

		// -- Search engines ------------------------------------------------
		$live = isset( $p['live'] ) ? (array) $p['live'] : array();
		$code = (int) ( isset( $live['page'] ) ? $live['page'] : 0 );
		if ( $code < 1 ) {
			$add( 'opens', 'search', __( 'The page opens', 'agentimus' ), 'unmeasured', __( 'Not measured', 'agentimus' ), __( 'This site could not fetch its own page just now, so its answer is unknown.', 'agentimus' ) );
		} elseif ( 200 === $code ) {
			$add( 'opens', 'search', __( 'The page opens', 'agentimus' ), 'pass', 'HTTP 200', __( 'Visitors, search engines and AI bots get the page.', 'agentimus' ) );
		} elseif ( $code >= 300 && $code < 400 ) {
			/* translators: 1: HTTP status code, 2: address. */
			$add( 'opens', 'search', __( 'The page opens', 'agentimus' ), 'warn', 'HTTP ' . $code, sprintf( __( 'The address answers %1$d and sends visitors to %2$s.', 'agentimus' ), $code, (string) ( isset( $live['pageTo'] ) ? $live['pageTo'] : '' ) ) );
		} else {
			/* translators: %d: HTTP status code. */
			$add( 'opens', 'search', __( 'The page opens', 'agentimus' ), 'fail', 'HTTP ' . $code, sprintf( __( 'The page answers %d, so nobody outside gets it.', 'agentimus' ), $code ) );
		}

		$g   = isset( $p['google'] ) ? (array) $p['google'] : array();
		$row = isset( $g['row'] ) && is_array( $g['row'] ) ? $g['row'] : null;
		if ( empty( $g['connected'] ) ) {
			$add( 'google', 'search', __( 'In Google', 'agentimus' ), 'unmeasured', __( 'Not connected', 'agentimus' ), __( 'Connect Google Search Console to know whether Google holds this page.', 'agentimus' ) );
		} elseif ( ! $row ) {
			$add( 'google', 'search', __( 'In Google', 'agentimus' ), 'unmeasured', __( 'Not asked yet', 'agentimus' ), __( 'Google has not been asked about this page. Check Now asks it.', 'agentimus' ) );
		} elseif ( 'pass' === ( isset( $row['verdict'] ) ? $row['verdict'] : '' ) || ! empty( $row['healedAt'] ) ) {
			$add( 'google', 'search', __( 'In Google', 'agentimus' ), 'pass', __( 'Indexed', 'agentimus' ), (string) ( isset( $row['state'] ) ? $row['state'] : '' ) );
		} else {
			$add( 'google', 'search', __( 'In Google', 'agentimus' ), 'fail', __( 'Not shown', 'agentimus' ), (string) ( isset( $row['state'] ) ? $row['state'] : '' ) );
		}

		$b = isset( $p['bing'] ) ? (array) $p['bing'] : array();
		if ( empty( $b['connected'] ) ) {
			$add( 'bing', 'search', __( 'Bing crawl', 'agentimus' ), 'unmeasured', __( 'Not connected', 'agentimus' ), __( 'Connect Bing Webmaster Tools to know whether Bing flags this page.', 'agentimus' ) );
		} elseif ( empty( $b['issuesAt'] ) ) {
			$add( 'bing', 'search', __( 'Bing crawl', 'agentimus' ), 'unmeasured', __( 'Not fetched yet', 'agentimus' ), __( 'Bing’s list of flagged pages has not been fetched yet.', 'agentimus' ) );
		} elseif ( ! empty( $b['issue'] ) && (int) $b['issue']['code'] >= 400 && (int) $b['issue']['now'] >= 400 ) {
			/* translators: %d: HTTP status code. */
			$add( 'bing', 'search', __( 'Bing crawl', 'agentimus' ), 'fail', 'HTTP ' . (int) $b['issue']['code'], sprintf( __( 'Bing flags this page: it got %d when it crawled it.', 'agentimus' ), (int) $b['issue']['code'] ) );
		} else {
			$add( 'bing', 'search', __( 'Bing crawl', 'agentimus' ), 'pass', __( 'Not flagged', 'agentimus' ), __( 'Bing lists no crawl problem for this page.', 'agentimus' ) );
		}

		$ranking = isset( $p['ranking'] ) ? (array) $p['ranking'] : array();
		$seen    = array();
		foreach ( $ranking as $r ) {
			$seen[ $r['source'] ] = true;
			$pos   = (float) $r['position'];
			/* translators: 1: clicks, 2: times shown, 3: number of searches. */
			$said  = sprintf( __( '%1$s clicks from %2$s showings across %3$s searches, over the engine’s own dates.', 'agentimus' ), number_format_i18n( $r['clicks'] ), number_format_i18n( $r['impressions'] ), number_format_i18n( $r['searches'] ) );
			/* translators: %s: average position. */
			$value = sprintf( __( 'Position %s', 'agentimus' ), number_format_i18n( $pos, 1 ) );
			// Page one is positions 1–10; page two is seldom opened.
			$add( 'rank-' . $r['source'], 'search', /* translators: %s: search engine. */ sprintf( __( 'Rank in %s', 'agentimus' ), $r['engine'] ), $pos <= 10 ? 'pass' : ( $pos <= 20 ? 'warn' : 'fail' ), $value, $said );
		}
		foreach ( array( 'google' => 'Google', 'bing' => 'Bing' ) as $source => $engine ) {
			if ( isset( $seen[ $source ] ) ) {
				continue;
			}
			$on = 'google' === $source ? ! empty( $g['connected'] ) : ! empty( $b['connected'] );
			/* translators: %s: search engine. */
			$label = sprintf( __( 'Rank in %s', 'agentimus' ), $engine );
			if ( $on ) {
				/* translators: %s: search engine. */
				$add( 'rank-' . $source, 'search', $label, 'warn', __( 'No searches', 'agentimus' ), sprintf( __( '%s has reported no search that showed this page.', 'agentimus' ), $engine ) );
			} else {
				$add( 'rank-' . $source, 'search', $label, 'unmeasured', __( 'Not connected', 'agentimus' ), '' );
			}
		}

		$links = (int) ( isset( $p['links'] ) ? $p['links'] : 0 );
		$add(
			'links',
			'search',
			__( 'Links from your own pages', 'agentimus' ),
			$links > 0 ? 'pass' : 'warn',
			number_format_i18n( $links ),
			$links > 0 ? __( 'Other pages on this site link here, which is how crawlers find it.', 'agentimus' ) : __( 'No other page on this site links here, so crawlers reach it only through the sitemap.', 'agentimus' )
		);

		// -- AI ------------------------------------------------------------
		$ai_url = isset( $p['aiGets']['markdownUrl'] ) ? (string) $p['aiGets']['markdownUrl'] : '';
		$md     = (int) ( isset( $live['markdown'] ) ? $live['markdown'] : 0 );
		if ( '' === $ai_url ) {
			$add( 'ai-copy', 'ai', __( 'AI copy opens', 'agentimus' ), 'unmeasured', __( 'No AI copy', 'agentimus' ), __( 'This page has no Markdown copy for AI.', 'agentimus' ) );
		} elseif ( $md < 1 ) {
			$add( 'ai-copy', 'ai', __( 'AI copy opens', 'agentimus' ), 'unmeasured', __( 'Not measured', 'agentimus' ), __( 'This site could not fetch the Markdown copy just now.', 'agentimus' ) );
		} else {
			/* translators: %d: HTTP status code. */
			$add( 'ai-copy', 'ai', __( 'AI copy opens', 'agentimus' ), 200 === $md ? 'pass' : 'fail', 'HTTP ' . $md, 200 === $md ? __( 'AI bots asking for the Markdown copy get it.', 'agentimus' ) : sprintf( __( 'The Markdown copy answers %d, so AI bots asking for it get nothing.', 'agentimus' ), $md ) );
		}

		$t    = isset( $p['traffic'] ) ? (array) $p['traffic'] : array();
		$days = (int) ( isset( $t['window'] ) ? $t['window'] : 30 );
		if ( empty( $t['recording'] ) ) {
			$add( 'ai-bots', 'ai', __( 'Read by AI bots', 'agentimus' ), 'unmeasured', __( 'Not recorded', 'agentimus' ), __( 'Visits are not being recorded.', 'agentimus' ) );
			$add( 'ai-sent', 'ai', __( 'People sent by AI', 'agentimus' ), 'unmeasured', __( 'Not recorded', 'agentimus' ), __( 'Visits are not being recorded.', 'agentimus' ) );
		} else {
			$bots  = (int) $t['bots']['total'];
			$kinds = count( (array) $t['bots']['byBot'] ) + (int) $t['bots']['more'];
			/* translators: 1: number of bots, 2: days. */
			$add( 'ai-bots', 'ai', __( 'Read by AI bots', 'agentimus' ), $bots > 0 ? 'pass' : 'warn', number_format_i18n( $bots ), $bots > 0 ? sprintf( _n( 'Read by %1$s bot in the last %2$d days.', 'Read by %1$s different bots in the last %2$d days.', $kinds, 'agentimus' ), number_format_i18n( $kinds ), $days ) : sprintf( /* translators: %d: days. */ __( 'No bot has read this page in the last %d days.', 'agentimus' ), $days ) );
			$sent = (int) $t['ai']['total'];
			$add( 'ai-sent', 'ai', __( 'People sent by AI', 'agentimus' ), $sent > 0 ? 'pass' : 'warn', number_format_i18n( $sent ), $sent > 0 ? sprintf( /* translators: %d: days. */ __( 'AI assistants sent these readers in the last %d days.', 'agentimus' ), $days ) : sprintf( /* translators: %d: days. */ __( 'No AI assistant has sent anyone here in the last %d days.', 'agentimus' ), $days ) );
		}

		$c = isset( $p['citations'] ) ? (array) $p['citations'] : array();
		if ( empty( $c['tracked'] ) ) {
			$add( 'ai-cited', 'ai', __( 'Cited in AI answers', 'agentimus' ), 'unmeasured', __( 'Not checked', 'agentimus' ), __( 'No citation check has run yet. Set them up under Visibility.', 'agentimus' ) );
		} else {
			$n = (int) $c['answers'];
			/* translators: 1: answers citing this page, 2: answers checked. */
			$add( 'ai-cited', 'ai', __( 'Cited in AI answers', 'agentimus' ), $n > 0 ? 'pass' : 'warn', number_format_i18n( $n ), sprintf( __( '%1$s of the %2$s AI answers checked named this page as a source.', 'agentimus' ), number_format_i18n( $n ), number_format_i18n( (int) $c['total'] ) ) );
		}

		$cov = isset( $p['check']['coverage'] ) ? (array) $p['check']['coverage'] : array();
		if ( empty( $cov['measured'] ) || ! empty( $cov['setAside'] ) ) {
			$add( 'ai-answers', 'ai', __( 'Answers its search', 'agentimus' ), 'unmeasured', __( 'Not measured', 'agentimus' ), (string) ( isset( $cov['detail'] ) ? $cov['detail'] : '' ) );
		} else {
			$state = (string) $cov['state'];
			$add( 'ai-answers', 'ai', __( 'Answers its search', 'agentimus' ), Search\Coverage::ANSWERED === $state ? 'pass' : ( Search\Coverage::MISSING === $state ? 'fail' : 'warn' ), (string) $cov['label'], '“' . (string) $cov['query'] . '”: ' . (string) $cov['detail'] );
		}

		return $rows;
	}

	/**
	 * Who this page's bot requests really came from, over the traffic window.
	 *
	 * ⛔ Same rule as the Dashboard's Top Clients split
	 * ({@see Activity\Repository::identity_split()}): verified and unchecked
	 * count reads; spoofed counts every disproven request, served or refused.
	 *
	 * @param int $post_id Post ID.
	 * @return array{verified:int,unchecked:int,spoofed:int,spoofedRefused:int}
	 */
	public static function identity( $post_id ) {
		global $wpdb;
		$out = array( 'verified' => 0, 'unchecked' => 0, 'spoofed' => 0, 'spoofedRefused' => 0 );
		if ( ! is_object( $wpdb ) ) {
			return $out;
		}
		$table = Activity\Table::name();
		$since = SiteDay::start( SiteDay::since( PostTraffic::window() ) );
		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefix-derived table name; values are bound.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT SUM( verdict = 1 AND refused = 0 ) AS verified, SUM( verdict = 0 AND refused = 0 ) AS unchecked, SUM( verdict = 2 ) AS spoofed, SUM( verdict = 2 AND refused = 1 ) AS spoofed_refused FROM $table WHERE post_id = %d AND hit_at >= %s",
				(int) $post_id,
				$since
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter
		if ( is_array( $row ) ) {
			$out['verified']       = (int) $row['verified'];
			$out['unchecked']      = (int) $row['unchecked'];
			$out['spoofed']        = (int) $row['spoofed'];
			$out['spoofedRefused'] = (int) $row['spoofed_refused'];
		}
		return $out;
	}

	/**
	 * What to do about this page, most important first.
	 *
	 * ⭐ PURE: built from the payload alone, so the order can be tested without
	 * a site. ⛔ It only repeats what a check above already found — it never
	 * invents a finding of its own, so the advice and the detail cannot
	 * disagree.
	 *
	 * Order: can anyone reach it → does it open → is Google holding it → does
	 * Bing flag it → does it answer what it is found for. Those are ISSUES
	 * (`bad` / `warn`): something out on the internet is wrong.
	 *
	 * ⭐ Content checks come last and only as SUGGESTIONS (`tip`) — his ruling,
	 * 2026-12-13: this screen reports the page in the wild; how it is written
	 * is advice for when something is needed, never a verdict.
	 *
	 * @param array $p A {@see for_post()} payload (without `advice`).
	 * @return array<int,array{id:string,tone:string,title:string,detail:string,action:string}>
	 *         tone: bad | warn | info | tip. action: edit | settings | google | ''.
	 */
	public static function advice( array $p ) {
		$out  = array();
		$post = isset( $p['post'] ) ? (array) $p['post'] : array();

		if ( empty( $post['public'] ) ) {
			$out[] = array(
				'id'     => 'not-public',
				'tone'   => 'info',
				'title'  => __( 'This page is not public', 'agentimus' ),
				'detail' => __( 'Nobody outside can open it, so no AI assistant or search engine can read it. Publish it first; the rest of this advice is about the page as written.', 'agentimus' ),
				'action' => 'edit',
			);
		} elseif ( empty( $post['tracked'] ) ) {
			$out[] = array(
				'id'     => 'not-tracked',
				'tone'   => 'info',
				'title'  => __( 'This content type is not shown to AI', 'agentimus' ),
				'detail' => __( 'Agentimus publishes no AI copy of it and keeps it out of your AI files. Add the content type in Settings if you want it included.', 'agentimus' ),
				'action' => 'settings',
			);
		}

		// What the in-the-wild rows found broken: the page itself, the AI copy,
		// Bing's crawl. (Google and the search it answers are worded below.)
		foreach ( isset( $p['wild'] ) ? (array) $p['wild'] : array() as $w ) {
			if ( ! is_array( $w ) || ! in_array( $w['id'], array( 'opens', 'ai-copy', 'bing' ), true ) || ! in_array( $w['status'], array( 'fail', 'warn' ), true ) ) {
				continue;
			}
			$out[] = array(
				'id'     => 'wild-' . $w['id'],
				'tone'   => 'fail' === $w['status'] ? 'bad' : 'warn',
				'title'  => $w['label'] . ': ' . $w['value'],
				'detail' => (string) $w['detail'],
				'action' => '',
			);
		}

		$row = isset( $p['google']['row'] ) && is_array( $p['google']['row'] ) ? $p['google']['row'] : null;
		if ( $row ) {
			if ( ! empty( $row['noindex'] ) ) {
				$out[] = array(
					'id'     => 'google-noindex',
					'tone'   => 'bad',
					'title'  => __( 'Google is told not to index this page', 'agentimus' ),
					'detail' => __( 'The page carries a noindex instruction, so Google keeps it out of search. Remove it if you want the page found.', 'agentimus' ),
					'action' => 'edit',
				);
			} elseif ( ! empty( $row['robotsBlocked'] ) ) {
				$out[] = array(
					'id'     => 'google-robots',
					'tone'   => 'bad',
					'title'  => __( 'robots.txt blocks Google from this page', 'agentimus' ),
					'detail' => __( 'Google is not allowed to fetch it, so it cannot index what the page says.', 'agentimus' ),
					'action' => 'google',
				);
			} elseif ( isset( $row['verdict'] ) && 'pass' !== $row['verdict'] && '' !== $row['verdict'] && empty( $row['healedAt'] ) ) {
				$out[] = array(
					'id'     => 'google-not-indexed',
					'tone'   => 'bad',
					'title'  => __( 'Google is not showing this page', 'agentimus' ),
					'detail' => '' !== (string) $row['state']
						/* translators: %s: Google's own wording for the page's index state. */
						? sprintf( __( 'Google says: “%s”.', 'agentimus' ), (string) $row['state'] )
						: __( 'Google has not put this page in its index.', 'agentimus' ),
					'action' => 'google',
				);
			}
		}

		$cov = isset( $p['check']['coverage'] ) ? (array) $p['check']['coverage'] : array();
		if ( ! empty( $cov['measured'] ) && isset( $cov['state'] ) && Search\Coverage::ANSWERED !== $cov['state'] && empty( $cov['setAside'] ) ) {
			$out[] = array(
				'id'     => 'coverage',
				'tone'   => Search\Coverage::MISSING === $cov['state'] ? 'bad' : 'warn',
				/* translators: %s: a search phrase. */
				'title'  => sprintf( __( 'The page does not fully answer “%s”', 'agentimus' ), (string) $cov['query'] ),
				'detail' => (string) $cov['detail'],
				'action' => 'edit',
				// Where in the editor: "This page is for", the search it is measured on.
				'target' => 'focus',
			);
		}

		$checks = isset( $p['check']['checks'] ) ? (array) $p['check']['checks'] : array();
		foreach ( array( 'fail', 'warn' ) as $status ) {
			foreach ( $checks as $c ) {
				if ( ! is_array( $c ) || ! isset( $c['status'] ) || $status !== $c['status'] ) {
					continue;
				}
				$out[] = array(
					'id'     => 'check-' . (string) ( isset( $c['id'] ) ? $c['id'] : '' ),
					'tone'   => 'tip',
					'title'  => (string) ( isset( $c['label'] ) ? $c['label'] : '' ),
					'detail' => (string) ( isset( $c['detail'] ) ? $c['detail'] : '' ),
					'action' => 'edit',
					// Where in the editor: that check's own row in the Readability tab.
					'target' => 'check:' . (string) ( isset( $c['id'] ) ? $c['id'] : '' ),
				);
			}
		}

		$ai = isset( $p['aiGets'] ) ? (array) $p['aiGets'] : array();
		if ( ! empty( $post['public'] ) && ! empty( $ai['descriptionOn'] ) && empty( $ai['descriptionOwn'] ) ) {
			$out[] = array(
				'id'     => 'description',
				'tone'   => 'tip',
				'title'  => __( 'Write your own description for AI', 'agentimus' ),
				'detail' => __( 'AI assistants are given a description cut from the page. One you write yourself says what the page is for in your words.', 'agentimus' ),
				'action' => 'edit',
				// Where in the editor: the description field itself.
				'target' => 'description',
			);
		}

		return $out;
	}

	/**
	 * Find pages for the picker: by title when something is typed, else every
	 * published page, busiest first. The first screen of {@see browse()}.
	 *
	 * @param string $q What was typed; '' for every page.
	 * @return array<int,array{id:int,title:string,type:string,status:string,bots:int,ai:int,clicks:int|null,modified:string}>
	 */
	public static function find( $q ) {
		return self::browse( $q )['pages'];
	}

	/**
	 * The picker's list: every post, page and custom-type item, a screen at a
	 * time, ordered by any column and narrowed by type or by traffic.
	 *
	 * ⭐ Ordered and counted in ONE query against the whole site, never by
	 * re-sorting the screen already shown — "From AI" must bring up the pages AI
	 * sent people to, not reorder the ten pages bots happen to read most.
	 *
	 * Nothing typed: published pages only, busiest (bot reads) first. Something
	 * typed: drafts and private pages too, by TITLE or ADDRESS — never a word in
	 * the body (his ruling, 2026-12-13) — title matches first unless a column
	 * was chosen. Words typed with spaces match an address written with hyphens;
	 * a pasted ID or address finds its page.
	 *
	 * @param string $q    What was typed.
	 * @param array  $opts sort (one of {@see BROWSE_SORTS}; '' = the default), dir (asc|desc),
	 *                     type (a post type; '' = all), has (bots|ai|clicks; '' = any), page (1-based).
	 * @return array{pages:array,total:int,page:int,per:int,sort:string,dir:string,type:string,has:string,types:array}
	 */
	public static function browse( $q, array $opts = array() ) {
		global $wpdb;
		$q     = trim( (string) $q );
		$types = Content::post_types();
		$sort  = isset( $opts['sort'] ) && in_array( $opts['sort'], self::BROWSE_SORTS, true ) ? (string) $opts['sort'] : '';
		$dir   = isset( $opts['dir'] ) && 'asc' === $opts['dir'] ? 'asc' : 'desc';
		$type  = isset( $opts['type'] ) && in_array( $opts['type'], $types, true ) ? (string) $opts['type'] : '';
		$has   = isset( $opts['has'] ) && in_array( $opts['has'], PostTraffic::SORTS, true ) ? (string) $opts['has'] : '';
		$page  = isset( $opts['page'] ) ? max( 1, (int) $opts['page'] ) : 1;
		$per   = self::PER_PAGE;

		// Nothing typed and nothing chosen: the busiest first, as before.
		if ( '' === $sort && '' === $q ) {
			$sort = 'bots';
			$dir  = 'desc';
		}

		$out = array(
			'pages' => array(),
			'total' => 0,
			'page'  => $page,
			'per'   => $per,
			'sort'  => $sort,
			'dir'   => $dir,
			'type'  => $type,
			'has'   => $has,
			'types' => array(),
		);
		foreach ( $types as $slug ) {
			$obj            = get_post_type_object( $slug );
			$out['types'][] = array(
				'slug'  => $slug,
				'label' => $obj ? (string) $obj->labels->name : $slug,
			);
		}
		if ( ! is_object( $wpdb ) || ! $types ) {
			return $out;
		}

		$in       = static function ( array $values ) {
			return implode( ',', array_fill( 0, count( $values ), '%s' ) );
		};
		$look     = '' === $type ? $types : array( $type );
		$statuses = '' === $q ? array( 'publish' ) : array( 'publish', 'draft', 'pending', 'future', 'private' );

		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
		$where = $wpdb->prepare(
			"p.post_type IN ({$in( $look )}) AND p.post_status IN ({$in( $statuses )})",
			array_merge( array_values( $look ), $statuses )
		);
		$first = '';
		if ( '' !== $q ) {
			// The address half: the last part of a pasted path, spaces as hyphens.
			$path   = trim( (string) preg_replace( '#^https?://[^/]+#i', '', $q ), "/ \t" );
			$slug   = sanitize_title( basename( $path ) );
			$title  = '%' . $wpdb->esc_like( $q ) . '%';
			$by_url = ctype_digit( $q ) ? (int) $q : (int) url_to_postid( $q );
			$match  = $wpdb->prepare( 'p.post_title LIKE %s', $title );
			if ( '' !== $slug ) {
				$match .= $wpdb->prepare( ' OR p.post_name LIKE %s', '%' . $wpdb->esc_like( $slug ) . '%' );
			}
			if ( $by_url > 0 ) {
				$match .= $wpdb->prepare( ' OR p.ID = %d', $by_url );
				$first  = $wpdb->prepare( '( p.ID = %d ) DESC, ', $by_url );
			}
			$where .= " AND ( $match )";
			// Relevance when no column was chosen: the pasted page, then title matches.
			if ( '' === $sort ) {
				$first .= $wpdb->prepare( '( p.post_title LIKE %s ) DESC, ', $title );
			}
		}

		// The traffic numbers each query joins: one to narrow by, one to order by.
		$join = '';
		if ( '' !== $has ) {
			$join  .= PostTraffic::join_sql( $has, 'p.ID', 'hf' );
			$where .= ' AND hf.n > 0';
		}
		$by  = 'desc' === $dir ? 'DESC' : 'ASC';
		$tie = 'p.post_modified_gmt DESC, p.ID DESC';
		switch ( $sort ) {
			case 'title':
				$order = "p.post_title $by, p.ID $by";
				break;
			case 'type':
				$order = "p.post_type $by, $tie";
				break;
			case 'modified':
				$order = "p.post_modified_gmt $by, p.ID $by";
				break;
			case 'bots':
			case 'ai':
			case 'clicks':
				$join .= PostTraffic::join_sql( $sort, 'p.ID', 'ps' );
				// No number (a dash, or none counted) sits below every real zero.
				$order = "COALESCE(ps.n, -1) $by, $tie";
				break;
			default:
				$order = $tie;
		}

		$out['total'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p$join WHERE $where" );
		$ids          = array_map(
			'intval',
			(array) $wpdb->get_col(
				$wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p$join WHERE $where ORDER BY $first$order LIMIT %d, %d", ( $page - 1 ) * $per, $per )
			)
		);
		// phpcs:enable

		// Each row's three numbers, from the reader the posts list uses — one
		// grouped query, never one per row.
		$totals = $ids ? PostTraffic::totals_for( $ids ) : array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post instanceof \WP_Post || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$obj            = get_post_type_object( $post->post_type );
			$t              = isset( $totals[ $id ] ) ? $totals[ $id ] : array( 'ai' => 0, 'bots' => 0, 'clicks' => null );
			$out['pages'][] = array(
				'id'       => (int) $id,
				'title'    => Worklist::title_of( $post ),
				'type'     => $obj ? (string) $obj->labels->singular_name : (string) $post->post_type,
				'status'   => (string) $post->post_status,
				// Machines, people, and the engine's own report: three columns, never summed.
				'bots'     => (int) $t['bots'],
				'ai'       => (int) $t['ai'],
				// Null = no engine reported this page, which is not zero clicks.
				'clicks'   => null === $t['clicks'] ? null : (int) $t['clicks'],
				'modified' => (string) $post->post_modified_gmt,
			);
		}
		return $out;
	}
}
