<?php
/**
 * Sales from AI — what the people AI assistants sent you spent.
 *
 * ⭐ NO TRACKING OF OUR OWN. Both shops already record, on every order, where
 * the buyer came from: WooCommerce 8.5+ ("Order Attribution", order meta
 * `_wc_order_attribution_referrer` / `_utm_source` / `_session_entry`) and
 * FluentCart (table `fct_order_operations`: `refer_url` as a bare domain and
 * `utm_source`). This reads those and matches them against the same AI source
 * list the visitor count uses ({@see Referrals::source_for()}), so a sale and a
 * visit are attributed by one rule.
 *
 * ⭐ A FLOOR, AND IT SAYS SO. A buyer who read an AI answer and came back later
 * by typing the address is not counted; neither is an order the shop recorded
 * no source for. Every figure is "at least".
 *
 * ⛔ NEVER ADDED ACROSS CURRENCIES. Totals are kept per currency; a store
 * selling in two currencies gets two lines, never one converted guess.
 *
 * Revenue is what was paid minus what was refunded. Test-mode FluentCart
 * orders are left out.
 *
 * @package Agentimus
 */

namespace Agentimus\Commerce;

use Agentimus\Activity\Referrals;
use Agentimus\Search\Pages;
use Agentimus\SiteDay;

defined( 'ABSPATH' ) || exit;

final class AiSales {

	/** Most orders read per shop per window: a ceiling on the work, stated when hit. */
	const CAP = 5000;

	/** How long one answer is kept: orders do not change by the minute. */
	const TTL = 900;

	const WOO = 'WooCommerce';
	const FLUENTCART = 'FluentCart';

	/**
	 * The shops on this site that record where a buyer came from.
	 *
	 * @return string[]
	 */
	public static function stores() {
		$out = array();
		if ( function_exists( 'wc_get_orders' ) && self::woo_records_sources() ) {
			$out[] = self::WOO;
		}
		if ( defined( 'FLUENTCART_VERSION' ) && self::fluentcart_tables() ) {
			$out[] = self::FLUENTCART;
		}
		return $out;
	}

	/**
	 * Sales from AI between two days (the site's days, inclusive — the same days the visitor report counts).
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return array
	 */
	public static function summary( $from, $to ) {
		$stores = self::stores();
		if ( ! $stores ) {
			return array( 'available' => false, 'stores' => array() );
		}
		$key    = 'agentimus_ai_sales_' . md5( SiteDay::start( $from ) . '|' . SiteDay::end( $to ) . '|' . implode( ',', $stores ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$start = self::utc( SiteDay::start( $from ) );
		$end   = self::utc( SiteDay::end( $to ) ) - 1;

		$rows   = array();
		$capped = false;
		if ( in_array( self::WOO, $stores, true ) ) {
			$got    = self::woo_orders( $start, $end );
			$rows   = array_merge( $rows, $got['rows'] );
			$capped = $capped || $got['capped'];
		}
		if ( in_array( self::FLUENTCART, $stores, true ) ) {
			$got    = self::fluentcart_orders( $start, $end );
			$rows   = array_merge( $rows, $got['rows'] );
			$capped = $capped || $got['capped'];
		}

		$out = array_merge(
			array(
				'available' => true,
				'stores'    => $stores,
				'from'      => $from,
				'to'        => $to,
				'capped'    => $capped,
			),
			self::tally( $rows )
		);
		foreach ( $out['byPage'] as $i => $p ) {
			$out['byPage'][ $i ]['title'] = html_entity_decode( (string) get_the_title( (int) $p['postId'] ), ENT_QUOTES, 'UTF-8' );
		}
		set_transient( $key, $out, self::TTL );
		return $out;
	}

	/**
	 * Add orders up. PURE: no WordPress, no database.
	 *
	 * Each row: referrer (URL or bare host), utm (utm_source), total, refunded,
	 * currency, post (landing post id, 0 when unknown).
	 *
	 * @param array[] $rows Orders.
	 * @return array{totals:array,bySource:array,byPage:array,fromAi:int}
	 */
	public static function tally( array $rows ) {
		$totals = array();
		$source = array();
		$page   = array();
		$ai     = 0;
		foreach ( $rows as $r ) {
			$ref = (string) ( isset( $r['referrer'] ) ? $r['referrer'] : '' );
			if ( '' !== $ref && false === strpos( $ref, '://' ) ) {
				$ref = 'https://' . $ref; // FluentCart keeps a bare domain.
			}
			$label = Referrals::source_for( $ref, isset( $r['utm'] ) ? (string) $r['utm'] : '' );
			if ( '' === $label ) {
				continue;
			}
			$money = round( (float) $r['total'] - (float) ( isset( $r['refunded'] ) ? $r['refunded'] : 0 ), 2 );
			if ( $money <= 0 ) {
				continue; // Fully refunded: not a sale.
			}
			++$ai;
			$cur = strtoupper( (string) ( isset( $r['currency'] ) ? $r['currency'] : '' ) );

			self::add( $totals, $cur, array( 'currency' => $cur ), $money );
			self::add( $source, $label . '|' . $cur, array( 'name' => $label, 'currency' => $cur ), $money );
			$post = isset( $r['post'] ) ? (int) $r['post'] : 0;
			if ( $post > 0 ) {
				self::add( $page, $post . '|' . $cur, array( 'postId' => $post, 'currency' => $cur ), $money );
			}
		}
		// ⛔ Amounts in two currencies are not comparable, so they are never
		// sorted against each other: the currency with the most orders leads,
		// and rows are ranked by money only within their own currency.
		$totals = array_values( $totals );
		usort(
			$totals,
			static function ( $a, $b ) {
				return $b['orders'] <=> $a['orders'] ?: strcmp( $a['currency'], $b['currency'] );
			}
		);
		$rank = array_flip( array_column( $totals, 'currency' ) );
		$sort = static function ( $a, $b ) use ( $rank ) {
			return $rank[ $a['currency'] ] <=> $rank[ $b['currency'] ] ?: ( $b['revenue'] <=> $a['revenue'] ?: $b['orders'] <=> $a['orders'] );
		};
		$source = array_values( $source );
		$page   = array_values( $page );
		usort( $source, $sort );
		usort( $page, $sort );
		return array(
			'totals'   => $totals,
			'bySource' => $source,
			'byPage'   => array_slice( $page, 0, 10 ),
			'fromAi'   => $ai,
		);
	}

	/**
	 * Sales from AI that landed on one post, per currency, over a window.
	 *
	 * @param int    $post_id Post.
	 * @param string $from    Y-m-d.
	 * @param string $to      Y-m-d.
	 * @return array{available:bool,totals:array}
	 */
	public static function for_post( $post_id, $from, $to ) {
		$all = self::summary( $from, $to );
		if ( empty( $all['available'] ) ) {
			return array( 'available' => false, 'totals' => array() );
		}
		$mine = array();
		foreach ( (array) $all['byPage'] as $p ) {
			if ( (int) $p['postId'] === (int) $post_id ) {
				$mine[] = array( 'currency' => $p['currency'], 'revenue' => $p['revenue'], 'orders' => $p['orders'] );
			}
		}
		// Only WooCommerce records the landing page.
		return array( 'available' => in_array( self::WOO, (array) $all['stores'], true ), 'totals' => $mine );
	}

	private static function add( array &$bucket, $key, array $base, $money ) {
		if ( ! isset( $bucket[ $key ] ) ) {
			$bucket[ $key ] = $base + array( 'revenue' => 0.0, 'orders' => 0 );
		}
		$bucket[ $key ]['revenue'] = round( $bucket[ $key ]['revenue'] + $money, 2 );
		++$bucket[ $key ]['orders'];
	}

	/** A stored GMT datetime as a timestamp. */
	private static function utc( $when ) {
		$t = strtotime( $when . ' UTC' );
		return false === $t ? 0 : $t;
	}

	/* --------------------------------------------------------------------- *
	 *  WooCommerce
	 * --------------------------------------------------------------------- */

	/** Order Attribution exists (WooCommerce 8.5+) and the owner has not switched it off. */
	private static function woo_records_sources() {
		if ( ! class_exists( '\Automattic\WooCommerce\Internal\Orders\OrderAttributionController' ) ) {
			return false;
		}
		return 'no' !== get_option( 'woocommerce_feature_order_attribution_enabled', 'yes' );
	}

	private static function woo_orders( $start, $end ) {
		$statuses = function_exists( 'wc_get_is_paid_statuses' ) ? (array) wc_get_is_paid_statuses() : array( 'processing', 'completed' );
		$orders   = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => array_map( static function ( $s ) { return 'wc-' . $s; }, $statuses ),
				'date_created' => $start . '...' . $end,
				'limit'        => self::CAP + 1,
				'orderby'      => 'date',
				'order'        => 'DESC',
			)
		);
		$orders = is_array( $orders ) ? $orders : array();
		$capped = count( $orders ) > self::CAP;
		$rows   = array();
		foreach ( array_slice( $orders, 0, self::CAP ) as $o ) {
			if ( ! is_object( $o ) || ! method_exists( $o, 'get_meta' ) ) {
				continue;
			}
			$entry  = (string) $o->get_meta( '_wc_order_attribution_session_entry' );
			$rows[] = array(
				'referrer' => (string) $o->get_meta( '_wc_order_attribution_referrer' ),
				'utm'      => (string) $o->get_meta( '_wc_order_attribution_utm_source' ),
				'total'    => (float) $o->get_total(),
				'refunded' => (float) $o->get_total_refunded(),
				'currency' => (string) $o->get_currency(),
				'post'     => '' !== $entry ? (int) Pages::resolve( $entry ) : 0,
			);
		}
		return array( 'rows' => $rows, 'capped' => $capped );
	}

	/* --------------------------------------------------------------------- *
	 *  FluentCart
	 * --------------------------------------------------------------------- */

	private static function fluentcart_tables() {
		global $wpdb;
		$t = $wpdb->prefix . 'fct_order_operations';
		return $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) );
	}

	private static function fluentcart_orders( $start, $end ) {
		global $wpdb;
		$orders = $wpdb->prefix . 'fct_orders';
		$ops    = $wpdb->prefix . 'fct_order_operations';
		// Amounts are kept in minor units (cents). created_at is UTC.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from $wpdb->prefix.
		$got = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.total_paid, o.total_refund, o.currency, oo.refer_url, oo.utm_source
				 FROM {$orders} o JOIN {$ops} oo ON oo.order_id = o.id
				 WHERE o.payment_status IN ('paid','partially_paid','partially_refunded')
				   AND o.mode = 'live'
				   AND o.created_at BETWEEN %s AND %s
				   AND ( oo.refer_url <> '' OR oo.utm_source <> '' )
				 ORDER BY o.id DESC LIMIT %d",
				gmdate( 'Y-m-d H:i:s', $start ),
				gmdate( 'Y-m-d H:i:s', $end ),
				self::CAP + 1
			),
			ARRAY_A
		);
		$got    = is_array( $got ) ? $got : array();
		$capped = count( $got ) > self::CAP;
		$rows   = array();
		foreach ( array_slice( $got, 0, self::CAP ) as $r ) {
			$rows[] = array(
				'referrer' => (string) $r['refer_url'],
				'utm'      => (string) $r['utm_source'],
				'total'    => (int) $r['total_paid'] / 100,
				'refunded' => (int) $r['total_refund'] / 100,
				'currency' => (string) $r['currency'],
				'post'     => 0, // FluentCart records no landing page.
			);
		}
		return array( 'rows' => $rows, 'capped' => $capped );
	}
}
