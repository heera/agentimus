<?php
/**
 * FluentCart's Product node is tied to the WebPage Agentimus printed for the
 * same page — and only then.
 *
 * FluentCart 2.x prints a Product with no @id on its product pages; ours prints
 * the WebPage. Seen side by side, unlinked, on a real 2.3.5 shop (2026-12-14).
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Schema;
use Agentimus\Settings;

final class SchemaShopProductLinkDbTest extends DbTestCase {

	private $schema;

	public function set_up(): void {
		parent::set_up();
		register_post_type( 'fluent-products', array( 'public' => true, 'rewrite' => array( 'slug' => 'item' ) ) );
		( new Settings() )->update( array( 'enable_schema' => true ) );
		$this->schema = new Schema( new Settings() );
		$this->forget_printed();
	}

	public function tear_down(): void {
		$this->forget_printed();
		unregister_post_type( 'fluent-products' );
		parent::tear_down();
	}

	private function forget_printed() {
		$p = new \ReflectionProperty( Schema::class, 'printed_page' );
		$p->setAccessible( true );
		$p->setValue( null, '' );
	}

	private function product( $title ) {
		return (int) self::factory()->post->create( array( 'post_type' => 'fluent-products', 'post_status' => 'publish', 'post_title' => $title ) );
	}

	private function print_page( $id ) {
		$this->go_to( get_permalink( $id ) );
		ob_start();
		$this->schema->output();
		return (string) ob_get_clean();
	}

	private function theirs() {
		return array( '@context' => 'https://schema.org', '@type' => 'Product', 'name' => 'Amber Oud Attar' );
	}

	public function test_the_product_points_at_the_page_this_graph_printed() {
		$id   = $this->product( 'Amber Oud Attar' );
		$html = $this->print_page( $id );
		$this->assertStringContainsString( 'application/ld+json', $html, 'Our graph printed on the product page.' );

		$url = get_permalink( $id );
		$out = $this->schema->link_shop_product( $this->theirs(), array( 'post_id' => $id ) );
		$this->assertSame( $url . '#product', $out['@id'] );
		$this->assertSame( array( '@id' => $url ), $out['mainEntityOfPage'] );
		$this->assertSame( 'Amber Oud Attar', $out['name'], 'Their node is otherwise untouched.' );
	}

	public function test_nothing_is_added_when_no_page_node_was_printed() {
		$id  = $this->product( 'Amber Oud Attar' );
		$out = $this->schema->link_shop_product( $this->theirs(), array( 'post_id' => $id ) );
		$this->assertSame( $this->theirs(), $out );
	}

	public function test_another_products_node_is_left_alone() {
		$printed = $this->product( 'Printed' );
		$other   = $this->product( 'Other' );
		$this->print_page( $printed );
		$this->assertSame( $this->theirs(), $this->schema->link_shop_product( $this->theirs(), array( 'post_id' => $other ) ) );
	}

	public function test_a_suppressed_product_stays_suppressed_and_their_own_id_wins() {
		$id = $this->product( 'Amber Oud Attar' );
		$this->print_page( $id );
		$this->assertSame( array(), $this->schema->link_shop_product( array(), array( 'post_id' => $id ) ) );
		$mine = $this->theirs() + array( '@id' => 'https://shop.example/p/1' );
		$this->assertSame( 'https://shop.example/p/1', $this->schema->link_shop_product( $mine, array( 'post_id' => $id ) )['@id'] );
	}
}
