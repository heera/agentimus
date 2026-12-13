<?php
/**
 * Sales from AI: orders added up by the same rule that counts AI visitors.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\Commerce\AiSales;
use PHPUnit\Framework\TestCase;

final class AiSalesTallyTest extends TestCase {

	private function order( $referrer, $utm, $total, $currency = 'USD', $refunded = 0, $post = 0 ) {
		return compact( 'referrer', 'utm', 'total', 'currency', 'refunded', 'post' );
	}

	public function test_only_orders_from_ai_assistants_are_counted() {
		$t = AiSales::tally(
			array(
				$this->order( 'https://chatgpt.com/', '', 40 ),
				$this->order( '', 'chatgpt.com', 20 ),        // ChatGPT strips the referrer but stamps utm_source.
				$this->order( 'https://www.perplexity.ai/search', '', 15 ),
				$this->order( 'https://www.google.com/', 'google', 99 ),
				$this->order( '', '', 50 ),
			)
		);
		$this->assertSame( 3, $t['fromAi'] );
		$this->assertSame( array( array( 'currency' => 'USD', 'revenue' => 75.0, 'orders' => 3 ) ), $t['totals'] );
		$this->assertSame( 'ChatGPT', $t['bySource'][0]['name'] );
		$this->assertSame( 60.0, $t['bySource'][0]['revenue'] );
		$this->assertSame( 2, $t['bySource'][0]['orders'] );
		$this->assertSame( 'Perplexity', $t['bySource'][1]['name'] );
	}

	public function test_a_bare_domain_referrer_is_read_like_an_address() {
		// FluentCart keeps the referrer as a bare domain.
		$t = AiSales::tally( array( $this->order( 'perplexity.ai', '', 12.5, 'EUR' ) ) );
		$this->assertSame( 'Perplexity', $t['bySource'][0]['name'] );
	}

	public function test_currencies_are_never_added_together() {
		$t = AiSales::tally(
			array(
				$this->order( 'https://chatgpt.com/', '', 10, 'USD' ),
				$this->order( 'https://chatgpt.com/', '', 1000, 'BDT' ),
			)
		);
		$this->assertCount( 2, $t['totals'] );
		$this->assertCount( 2, $t['bySource'] );
		$this->assertEqualsCanonicalizing( array( 'USD', 'BDT' ), array_column( $t['totals'], 'currency' ) );
	}

	public function test_the_currency_with_more_orders_leads_whatever_the_amounts() {
		// 500 EUR is not "more" than 90 USD in any sense the screen can claim.
		$t = AiSales::tally(
			array(
				$this->order( 'https://claude.ai/', '', 500, 'EUR' ),
				$this->order( 'https://chatgpt.com/', '', 40, 'USD' ),
				$this->order( 'https://chatgpt.com/', '', 50, 'USD' ),
				$this->order( 'https://perplexity.ai/', '', 60, 'USD' ),
			)
		);
		$this->assertSame( array( 'USD', 'EUR' ), array_column( $t['totals'], 'currency' ) );
		$this->assertSame( array( 'ChatGPT', 'Perplexity', 'Claude' ), array_column( $t['bySource'], 'name' ) );
	}

	public function test_refunds_come_off_and_a_full_refund_is_no_sale() {
		$t = AiSales::tally(
			array(
				$this->order( 'https://claude.ai/', '', 100, 'USD', 30 ),
				$this->order( 'https://claude.ai/', '', 50, 'USD', 50 ),
			)
		);
		$this->assertSame( 1, $t['fromAi'] );
		$this->assertSame( 70.0, $t['totals'][0]['revenue'] );
	}

	public function test_the_landing_page_is_kept_when_known() {
		$t = AiSales::tally(
			array(
				$this->order( 'https://chatgpt.com/', '', 30, 'USD', 0, 12 ),
				$this->order( 'https://chatgpt.com/', '', 20, 'USD', 0, 12 ),
				$this->order( 'https://chatgpt.com/', '', 99, 'USD', 0, 0 ),
			)
		);
		$this->assertSame( array( array( 'postId' => 12, 'currency' => 'USD', 'revenue' => 50.0, 'orders' => 2 ) ), $t['byPage'] );
	}
}
