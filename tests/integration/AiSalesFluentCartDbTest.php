<?php
/**
 * Sales from AI on FluentCart: the query against FluentCart's own two tables.
 *
 * FluentCart is not loaded in the suite, so its tables are made here with the
 * columns this reads (shapes from FluentCart 1.6.1's migrations), and the
 * private reader is called directly.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Commerce\AiSales;

final class AiSalesFluentCartDbTest extends DbTestCase {

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$wpdb->query( "CREATE TEMPORARY TABLE {$wpdb->prefix}fct_orders ( id BIGINT PRIMARY KEY AUTO_INCREMENT, total_paid BIGINT, total_refund BIGINT, currency VARCHAR(10), payment_status VARCHAR(30), mode VARCHAR(10), created_at DATETIME )" );
		$wpdb->query( "CREATE TEMPORARY TABLE {$wpdb->prefix}fct_order_operations ( id BIGINT PRIMARY KEY AUTO_INCREMENT, order_id BIGINT, refer_url VARCHAR(192) DEFAULT '', utm_source VARCHAR(192) DEFAULT '' )" );
	}

	public function tear_down(): void {
		global $wpdb;
		$wpdb->query( "DROP TEMPORARY TABLE IF EXISTS {$wpdb->prefix}fct_orders" );
		$wpdb->query( "DROP TEMPORARY TABLE IF EXISTS {$wpdb->prefix}fct_order_operations" );
		parent::tear_down();
	}

	private function order( $cents, $status, $mode, $when, $refer, $utm, $refund = 0 ) {
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'fct_orders', array( 'total_paid' => $cents, 'total_refund' => $refund, 'currency' => 'USD', 'payment_status' => $status, 'mode' => $mode, 'created_at' => $when ) );
		$wpdb->insert( $wpdb->prefix . 'fct_order_operations', array( 'order_id' => $wpdb->insert_id, 'refer_url' => $refer, 'utm_source' => $utm ) );
	}

	private function read( $from, $to ) {
		$m = new \ReflectionMethod( AiSales::class, 'fluentcart_orders' );
		$m->setAccessible( true );
		return $m->invoke( null, strtotime( $from . ' UTC' ), strtotime( $to . ' UTC' ) );
	}

	public function test_paid_live_orders_in_the_window_are_read_in_whole_money() {
		$this->order( 4500, 'paid', 'live', '2026-12-10 10:00:00', 'chatgpt.com', '' );
		$this->order( 2000, 'partially_refunded', 'live', '2026-12-11 10:00:00', '', 'perplexity', 500 );
		$this->order( 9900, 'paid', 'test', '2026-12-11 11:00:00', 'chatgpt.com', '' );   // Test mode.
		$this->order( 7700, 'failed', 'live', '2026-12-11 12:00:00', 'chatgpt.com', '' ); // Not paid.
		$this->order( 3300, 'paid', 'live', '2026-11-01 10:00:00', 'chatgpt.com', '' );  // Before the window.
		$this->order( 1100, 'paid', 'live', '2026-12-12 10:00:00', '', '' );             // No source recorded.

		$got = $this->read( '2026-12-01 00:00:00', '2026-12-14 23:59:59' );
		$this->assertFalse( $got['capped'] );
		$this->assertCount( 2, $got['rows'] );

		$t = AiSales::tally( $got['rows'] );
		$this->assertSame( 2, $t['fromAi'] );
		$this->assertSame( 60.0, $t['totals'][0]['revenue'], '45.00 + (20.00 - 5.00)' );
		$this->assertSame( array( 'ChatGPT', 'Perplexity' ), array_column( $t['bySource'], 'name' ) );
	}
}
