<?php
/**
 * What an ability group is called on the Abilities screen.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\Abilities\OtherAbilities;
use PHPUnit\Framework\TestCase;

final class AbilityGroupNameTest extends TestCase {

	public function test_wordpress_own_abilities_are_named_wordpress_not_core() {
		$this->assertSame( 'WordPress', OtherAbilities::group_title( 'core', '' ) );
	}

	public function test_a_plugin_without_a_label_keeps_its_namespace() {
		$this->assertSame( 'fluent-crm', OtherAbilities::group_title( 'fluent-crm', '' ) );
	}

	public function test_a_category_label_always_wins() {
		$this->assertSame( 'WooCommerce', OtherAbilities::group_title( 'woocommerce', 'WooCommerce' ) );
		$this->assertSame( 'Site', OtherAbilities::group_title( 'core', 'Site' ) );
	}
}
