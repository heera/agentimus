<?php
/**
 * What a group of jobs is CALLED on screen and in the document.
 *
 * ⭐ HIS RULE: never hide what a vendor advertises. Ability categories are
 * registered with a human label — AIOSEO publishes "AIOSEO — Posts", WooCommerce
 * "WooCommerce", FluentBoards "FluentBoards" — and this screen was printing the
 * raw slug instead, so five perfectly well-named AIOSEO groups read as five
 * lowercase slugs and looked like a bug. An earlier note in the adapter claimed
 * no honest source existed for a vendor's capitalisation. One does. It was
 * simply not looked at.
 *
 * ⛔ And the other half: a name is used only when it is THEIRS and it is
 * unambiguous. Every case where a single name would be a guess falls back to the
 * quoted slug — WordPress core's two abilities sit under "Site" and "User" at
 * once, and neither is true of the pair.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\Discovery\Adapters\AbilitiesApi;
use PHPUnit\Framework\TestCase;

final class AbilityGroupTitleTest extends TestCase {

	protected function setUp(): void {
		\_af_reset_options();
	}

	protected function tearDown(): void {
		\_af_reset_options();
		unset( $GLOBALS['_af_ability_categories'], $GLOBALS['_af_abilities'] );
	}

	/** One group member, in the shape resource_for() receives. */
	private function item( $name, $category ) {
		return array(
			'name'    => $name,
			'ability' => new class( $category ) {
				private $c;
				public function __construct( $c ) {
					$this->c = $c;
				}
				public function get_category() {
					return $this->c;
				}
				public function get_meta() {
					return array();
				}
			},
		);
	}

	private function title( $namespace, array $items ) {
		$m = new \ReflectionMethod( AbilitiesApi::class, 'group_title' );
		\_af_accessible( $m );
		return (string) $m->invoke( null, $namespace, $items );
	}

	/**
	 * ⭐ THE FIX. AIOSEO registers five categories and names every one of them.
	 * The heading is their name, not our transliteration of their slug.
	 */
	public function test_a_group_wears_the_name_its_vendor_registered() {
		$GLOBALS['_af_ability_categories'] = array( 'aioseo-posts' => 'AIOSEO — Posts' );

		$this->assertSame(
			'Tools from AIOSEO — Posts',
			$this->title( 'aioseo-posts', array(
				$this->item( 'aioseo-posts/seo-data-get', 'aioseo-posts' ),
				$this->item( 'aioseo-posts/list-missing-seo', 'aioseo-posts' ),
			) )
		);
	}

	/**
	 * ⚠️ THE CASE THAT KEEPS THE SLUG. WordPress core's abilities are all named
	 * `core/…` but belong to two different categories, "Site" and "User". Picking
	 * either would be inventing a name for the other half.
	 */
	public function test_a_group_spanning_two_categories_keeps_the_quoted_slug() {
		$GLOBALS['_af_ability_categories'] = array( 'site' => 'Site', 'user' => 'User' );

		$this->assertSame(
			'Tools from “acme”',
			$this->title( 'acme', array(
				$this->item( 'acme/site-info', 'site' ),
				$this->item( 'acme/user-info', 'user' ),
			) )
		);
	}

	public function test_a_category_registered_without_a_label_keeps_the_slug() {
		$GLOBALS['_af_ability_categories'] = array( 'shop' => '' );

		$this->assertSame( 'Tools from “shop”', $this->title( 'shop', array( $this->item( 'shop/x', 'shop' ) ) ) );
	}

	public function test_a_category_nobody_registered_keeps_the_slug() {
		$GLOBALS['_af_ability_categories'] = array( 'something-else' => 'Something Else' );

		$this->assertSame( 'Tools from “shop”', $this->title( 'shop', array( $this->item( 'shop/x', 'shop' ) ) ) );
	}

	public function test_an_ability_with_no_category_keeps_the_slug() {
		$GLOBALS['_af_ability_categories'] = array( 'shop' => 'The Shop' );

		$this->assertSame(
			'Tools from “shop”',
			$this->title( 'shop', array(
				$this->item( 'shop/x', 'shop' ),
				$this->item( 'shop/y', '' ),
			) ),
			'One member with no category means the group has no agreed name.'
		);
	}

	/** ⛔ Never ucfirst() a slug: that is how "Woocommerce" and "Ai" happened. */
	public function test_no_category_registry_at_all_still_names_the_group_honestly() {
		unset( $GLOBALS['_af_ability_categories'], $GLOBALS['_af_abilities'] );

		$this->assertSame(
			'Tools from “woocommerce”',
			$this->title( 'woocommerce', array( $this->item( 'woocommerce/orders-query', 'woocommerce' ) ) )
		);
	}
	/**
	 * ⚠️ THE ONE THAT GOT THROUGH, caught on his dev site. MailPoet registers its
	 * two abilities under WOOCOMMERCE's category. The first version of this rule
	 * only asked "do they agree on one category", so the document carried two
	 * different resources both titled "Jobs from WooCommerce" — and MailPoet's
	 * jobs wore WooCommerce's name. A name that points at two things is not a
	 * name.
	 */
	public function test_a_borrowed_category_never_names_the_borrower() {
		$GLOBALS['_af_ability_categories'] = array( 'woocommerce' => 'WooCommerce' );
		$GLOBALS['_af_abilities']          = array(
			'woocommerce/orders-query'   => 'woocommerce',
			'woocommerce/products-query' => 'woocommerce',
			'mailpoet/list-templates'    => 'woocommerce',
			'mailpoet/get-status'        => 'woocommerce',
		);

		$this->assertSame(
			'Tools from “mailpoet”',
			$this->title( 'mailpoet', array(
				$this->item( 'mailpoet/list-templates', 'woocommerce' ),
				$this->item( 'mailpoet/get-status', 'woocommerce' ),
			) ),
			'MailPoet filed under someone else\'s name; it keeps its own slug.'
		);

		$this->assertSame(
			'Tools from WooCommerce',
			$this->title( 'woocommerce', array(
				$this->item( 'woocommerce/orders-query', 'woocommerce' ),
			) ),
			'The category IS WooCommerce\'s group, so their name still stands — the borrowing does not cost them it.'
		);
	}

	/**
	 * ⭐ The other half: a plugin may name its category something other than its
	 * namespace, and that name is still theirs so long as nobody else files under
	 * it. WordPress core's readable abilities sit under "Site" this way.
	 */
	public function test_a_differently_named_category_is_used_when_nobody_else_shares_it() {
		$GLOBALS['_af_ability_categories'] = array( 'site' => 'Site' );
		$GLOBALS['_af_abilities']          = array(
			'core/get-site-info'        => 'site',
			'core/get-environment-info' => 'site',
			'shop/products-query'       => 'shop',
		);

		$this->assertSame(
			'Tools from Site',
			$this->title( 'core', array(
				$this->item( 'core/get-site-info', 'site' ),
				$this->item( 'core/get-environment-info', 'site' ),
			) )
		);
	}

	public function test_a_differently_named_category_shared_with_another_group_is_refused() {
		$GLOBALS['_af_ability_categories'] = array( 'site' => 'Site' );
		$GLOBALS['_af_abilities']          = array(
			'acme/get-site-info' => 'site',
			'other/peek'         => 'site',
		);

		$this->assertSame(
			'Tools from “acme”',
			$this->title( 'acme', array( $this->item( 'acme/get-site-info', 'site' ) ) )
		);
	}

	/** WordPress's own jobs are named WordPress, matching the Abilities screen. */
	public function test_wordpress_own_jobs_are_named_wordpress_not_core() {
		$GLOBALS['_af_ability_categories'] = array( 'site' => 'Site', 'user' => 'User' );

		$this->assertSame(
			'Tools from WordPress',
			$this->title( 'core', array(
				$this->item( 'core/get-site-info', 'site' ),
				$this->item( 'core/get-user-info', 'user' ),
			) )
		);
	}
}
