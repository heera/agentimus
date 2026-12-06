<?php
/**
 * The site's own calls (WordPress's loopbacks: cron, site health) filled the
 * top of the Request Log (review 12-06). They are recognised by the user agent
 * WordPress itself sends — "WordPress/<version>; <home URL>" — and hidden by
 * default, with a switch to show them.
 *
 * @package Agentimus
 */

namespace Agentimus\Tests;

use Agentimus\Activity\Repository;
use PHPUnit\Framework\TestCase;

final class RequestLogSelfCallsTest extends TestCase {

	public function test_the_pattern_matches_wordpress_own_user_agent_for_this_site() {
		$this->assertSame( 'WordPress/%; https://wpftest.test%', Repository::self_ua_like( 'https://wpftest.test/' ) );
	}

	public function test_like_wildcards_in_the_address_are_escaped() {
		$this->assertSame( 'WordPress/%; https://my\\_site.test/a\\%b%', Repository::self_ua_like( 'https://my_site.test/a%b' ) );
	}
}
