<?php
/**
 * GET /agentimus/v1/activity/log — the request-log endpoint's HTTP contract: validation
 * rejects malformed input with a 400 rather than silently dropping the filter, and the
 * payload carries the paging + retention metadata the UI needs to describe its own limits.
 *
 * The permission surface itself is covered by {@see RestPermissionTest}, which dispatches
 * every registered route as a non-admin.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Activity\Table;

final class ActivityLogRestTest extends RestTestCase {

	const ROUTE = '/agentimus/v1/activity/log';

	public function set_up(): void {
		parent::set_up();
		Table::install();
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . Table::name() );
		wp_set_current_user( $this->admin );
	}

	private function get( array $params = array() ) {
		$request = new \WP_REST_Request( 'GET', self::ROUTE );
		foreach ( $params as $k => $v ) {
			$request->set_param( $k, $v );
		}
		return rest_get_server()->dispatch( $request );
	}

	private function hit( $agent = 'GPTBot', $ua = 'GPTBot/1.0' ) {
		global $wpdb;
		$wpdb->insert(
			Table::name(),
			array(
				'endpoint' => 'discovery.json',
				'agent'    => $agent,
				'ua'       => $ua,
				'hit_at'   => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%s' )
		);
	}

	/** One hit that carried a Web Bot Auth signature. */
	private function signed_hit( $signer ) {
		global $wpdb;
		$wpdb->insert(
			Table::name(),
			array(
				'endpoint' => 'llms.txt',
				'agent'    => 'Agent',
				'ua'       => 'Agent/1.0',
				'verdict'  => 1,
				'signer'   => $signer,
				'hit_at'   => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s' )
		);
	}

	public function test_admin_gets_the_paging_and_retention_envelope() {
		$this->hit();

		$resp = $this->get();
		$this->assertSame( 200, $resp->get_status() );

		$data = (array) $resp->get_data();
		foreach ( array( 'rows', 'total', 'perPage', 'cursor', 'hasMore', 'retentionDays' ) as $key ) {
			$this->assertArrayHasKey( $key, $data, "the payload must carry `$key`" );
		}
		$this->assertSame( 1, $data['total'] );
		$this->assertSame( 30, $data['retentionDays'] );
		$this->assertFalse( $data['hasMore'] );
	}

	/**
	 * A typo'd date must be a 400. If it were ignored, the endpoint would quietly return the
	 * whole window and the operator would read it as "no requests that day".
	 */
	public function test_a_malformed_date_is_rejected_not_ignored() {
		foreach ( array( '2026-7-9', '09-07-2026', 'yesterday', '2026-07-09T00:00:00' ) as $bad ) {
			$resp = $this->get( array( 'from' => $bad ) );
			$this->assertSame( 400, $resp->get_status(), "`$bad` must not be accepted as a date" );
			$this->assertSame( 'agentimus_bad_date', $resp->get_data()['code'] );
		}
	}

	public function test_an_inverted_date_range_is_rejected() {
		$resp = $this->get( array( 'from' => '2026-07-09', 'to' => '2026-07-01' ) );

		$this->assertSame( 400, $resp->get_status() );
		$this->assertSame( 'agentimus_bad_range', $resp->get_data()['code'] );
	}

	public function test_an_out_of_range_verdict_is_rejected() {
		$this->assertSame( 400, $this->get( array( 'verdict' => 7 ) )->get_status() );
		$this->assertSame( 400, $this->get( array( 'verdict' => -1 ) )->get_status() );
		// 0, 1 and 2 are the real domain (unchecked / verified / spoofed).
		foreach ( array( 0, 1, 2 ) as $ok ) {
			$this->assertSame( 200, $this->get( array( 'verdict' => $ok ) )->get_status() );
		}
	}

	/** per_page is clamped, not trusted: a caller cannot ask for the whole table. */
	public function test_per_page_is_clamped() {
		for ( $i = 0; $i < 5; $i++ ) {
			$this->hit( 'GPTBot', 'UA-' . $i );
		}

		$this->assertSame( 200, $this->get( array( 'per_page' => 100000 ) )->get_data()['perPage'] );
		$this->assertSame( 1, $this->get( array( 'per_page' => 0 ) )->get_data()['perPage'] );
	}

	/** The facets endpoint feeds the filter dropdowns; it must be admin-only and well-shaped. */
	public function test_facets_endpoint_returns_the_four_lists() {
		$this->hit( 'GPTBot', 'GPTBot/1.0' );
		$this->hit( 'Googlebot', 'Googlebot/2.1' );

		$request = new \WP_REST_Request( 'GET', '/agentimus/v1/activity/log/facets' );
		$resp    = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $resp->get_status() );
		$data = (array) $resp->get_data();
		foreach ( array( 'agents', 'endpoints', 'networks', 'signers' ) as $key ) {
			$this->assertArrayHasKey( $key, $data );
			$this->assertIsArray( $data[ $key ] );
		}
		$this->assertContains( 'GPTBot', $data['agents'] );
		$this->assertContains( 'discovery.json', $data['endpoints'] );
		$this->assertSame( array(), $data['signers'], 'nothing has signed, and the screen is told so rather than left guessing' );
	}

	/**
	 * The wildcard travels over the wire — `*` percent-encodes, and a filter the
	 * screen can set has to survive the round trip to mean anything.
	 */
	public function test_the_signature_filter_survives_the_query_string() {
		$this->hit( 'GPTBot', 'GPTBot/1.0' );
		$this->signed_hit( 'OpenAI agent' );

		$resp = $this->get( array( 'signer' => '*' ) );

		$this->assertSame( 200, $resp->get_status() );
		$data = (array) $resp->get_data();
		$this->assertSame( 1, $data['total'] );
		$this->assertSame( 'OpenAI agent', $data['rows'][0]['signer'] );
	}

	/** One hit on a page, with every column a search reads. */
	private function page_hit( $agent, $ua, $path, $network = '' ) {
		global $wpdb;
		$wpdb->insert(
			Table::name(),
			array(
				'endpoint' => 'page',
				'agent'    => $agent,
				'ua'       => $ua,
				'path'     => $path,
				'network'  => $network,
				'hit_at'   => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * A typed search (12-06, his ask): words found anywhere in the client, the
	 * address, the user agent or the network, case ignored. Every word must
	 * match, each in any of those places.
	 */
	public function test_search_finds_words_in_client_address_user_agent_or_network() {
		$this->page_hit( 'GPTBot', 'Mozilla/5.0 GPTBot/1.2', '/perfume-notes/' );
		$this->page_hit( 'ClaudeBot', 'ClaudeBot/1.0', '/about/' );
		$this->page_hit( 'Script/tool', 'curl/8.7.1', '/perfume-notes/', 'Hetzner Online' );

		$by_path = (array) $this->get( array( 'q' => 'perfume' ) )->get_data();
		$this->assertSame( 2, $by_path['total'], 'the address' );

		$by_client = (array) $this->get( array( 'q' => 'claudebot' ) )->get_data();
		$this->assertSame( 1, $by_client['total'], 'the client, any case' );

		$by_ua = (array) $this->get( array( 'q' => 'curl' ) )->get_data();
		$this->assertSame( 1, $by_ua['total'], 'the user agent' );

		$by_net = (array) $this->get( array( 'q' => 'hetzner' ) )->get_data();
		$this->assertSame( 1, $by_net['total'], 'the network' );

		$two_words = (array) $this->get( array( 'q' => 'perfume gptbot' ) )->get_data();
		$this->assertSame( 1, $two_words['total'], 'every word must match' );
	}

	/** A % or _ typed in the box is a character, never a wildcard. */
	public function test_search_treats_like_wildcards_as_plain_text() {
		$this->page_hit( 'GPTBot', 'GPTBot/1.0', '/a/' );
		$data = (array) $this->get( array( 'q' => '%' ) )->get_data();
		$this->assertSame( 0, $data['total'] );
	}

	/** The cursor walks backwards and the endpoint reports when it has run out. */
	public function test_cursor_paging_over_http() {
		for ( $i = 0; $i < 3; $i++ ) {
			$this->hit( 'GPTBot', 'UA-' . $i );
		}

		$first = $this->get( array( 'per_page' => 2 ) )->get_data();
		$this->assertTrue( $first['hasMore'] );
		$this->assertNotNull( $first['cursor'] );

		$second = $this->get( array( 'per_page' => 2, 'before' => $first['cursor'] ) )->get_data();
		$this->assertFalse( $second['hasMore'] );
		$this->assertNull( $second['cursor'] );
		$this->assertSame( 3, $second['total'], 'total stays the size of the filtered set' );
	}
}
