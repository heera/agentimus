<?php
/**
 * Whether a plugin SAID if its ability only reads (review 12-06: the AI
 * plugin's "Get post details" wore a "Write" badge only because it left the
 * question open). The level stays write — safe — but the screen says
 * "Not marked" instead of claiming it writes.
 *
 * @package Agentimus
 */

namespace Agentimus\Tests;

use Agentimus\Abilities\OtherAbilities;
use PHPUnit\Framework\TestCase;

final class AbilityLevelMarkedTest extends TestCase {

	private function ability( array $annotations ) {
		return new class( $annotations ) {
			private $a;
			public function __construct( $a ) { $this->a = $a; }
			public function get_meta() { return array( 'annotations' => $this->a ); }
		};
	}

	public function test_an_ability_that_left_readonly_open_is_unmarked_but_still_needs_write() {
		$open = $this->ability( array( 'readonly' => null, 'destructive' => null ) );
		$this->assertFalse( OtherAbilities::is_marked( $open ) );
		$this->assertSame( 'write', OtherAbilities::level_of( $open ) );
	}

	public function test_a_stated_answer_is_marked() {
		$this->assertTrue( OtherAbilities::is_marked( $this->ability( array( 'readonly' => true ) ) ) );
		$this->assertTrue( OtherAbilities::is_marked( $this->ability( array( 'readonly' => false ) ) ) );
		$this->assertTrue( OtherAbilities::is_marked( $this->ability( array( 'destructive' => true ) ) ) );
	}
}
