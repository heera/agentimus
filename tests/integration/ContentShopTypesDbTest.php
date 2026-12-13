<?php
/**
 * A shop's products stay advertised after the plugin describers left core
 * (2026-12-14): the providers used to fold `product` in; Content does now.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Content;
use Agentimus\Settings;

final class ContentShopTypesDbTest extends DbTestCase {

	public function tear_down(): void {
		unregister_post_type( 'product' );
		parent::tear_down();
	}

	public function test_a_public_product_type_is_advertised_and_the_owner_veto_still_wins() {
		$this->assertNotContains( 'product', Content::post_types() );

		register_post_type( 'product', array( 'public' => true ) );
		$this->assertContains( 'product', Content::post_types() );

		( new Settings() )->update( array( 'post_types_vetoed' => array( 'product' ) ) );
		$this->assertNotContains( 'product', Content::post_types() );
	}
}
