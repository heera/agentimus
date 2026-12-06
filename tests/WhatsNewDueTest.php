<?php
/**
 * Admin::whats_new_due() — whether the What's New card shows. It follows the
 * release whose NEWS it carries, not the installed version: a patch with no
 * news of its own (1.61.1, a look fix) must not re-show news the owner has
 * already closed, while a site coming from an older release still sees it.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use Agentimus\Admin;
use PHPUnit\Framework\TestCase;

final class WhatsNewDueTest extends TestCase {

	public function test_closed_news_stays_closed_after_a_quiet_patch() {
		$this->assertFalse( Admin::whats_new_due( '1.61.0', '1.61.0' ) );
	}

	public function test_coming_from_an_older_release_sees_the_news() {
		$this->assertTrue( Admin::whats_new_due( '1.60.0', '1.61.0' ) );
	}

	public function test_a_later_seen_version_stays_closed() {
		// Closed on 1.61.1 itself: still the same news.
		$this->assertFalse( Admin::whats_new_due( '1.61.1', '1.61.0' ) );
	}

	public function test_never_seen_shows() {
		$this->assertTrue( Admin::whats_new_due( '', '1.61.0' ) );
	}
}
