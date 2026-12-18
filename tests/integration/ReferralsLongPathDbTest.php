<?php
/**
 * Two landing paths that share their first 150 characters are two pages. The
 * old upsert key covered only path(150), so the second visit landed on the
 * first page's row: one row, two hits, the second page never shown.
 *
 * The full 190-character path fits the key on old MySQL too: utf8mb4 path is
 * 760 bytes (under InnoDB's 767-byte column-prefix limit) and the whole key
 * is 3 + 160 + 760 = 923 bytes (under 3072, and under MyISAM's 1000).
 *
 * ⚠️ install() runs DDL, which commits; each test truncates the table first.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Activity\Referrals;

final class ReferralsLongPathDbTest extends DbTestCase {

	public function set_up(): void {
		parent::set_up();
		Referrals::install();
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . Referrals::name() );
	}

	public function tear_down(): void {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . Referrals::name() );
		parent::tear_down();
	}

	private function hit( $path ) {
		$m = new \ReflectionMethod( Referrals::class, 'increment' );
		$m->setAccessible( true );
		$m->invoke( null, 'ChatGPT', $path, 0 );
	}

	/** @return array<string,int> path => hits */
	private function rows() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT path, hits FROM ' . Referrals::name(), ARRAY_A ) as $r ) {
			$out[ $r['path'] ] = (int) $r['hits'];
		}
		return $out;
	}

	private function paths() {
		$stem = '/' . str_repeat( 'a', 160 );
		return array( $stem . '/first-page', $stem . '/second-page' );
	}

	public function test_paths_sharing_150_characters_stay_two_rows() {
		list( $one, $two ) = $this->paths();
		$this->hit( $one );
		$this->hit( $two );
		$this->hit( $two );

		$this->assertSame( array( $one => 1, $two => 2 ), $this->rows() );
	}

	/** An install from before the fix gets the full key, and keeps its rows. */
	public function test_an_old_install_is_upgraded_to_the_full_key() {
		global $wpdb;
		$table = Referrals::name();
		$wpdb->query( "ALTER TABLE $table DROP INDEX uniq, ADD UNIQUE KEY uniq (day,source,path(150))" );
		$wpdb->insert( $table, array( 'day' => '2026-12-01', 'source' => 'ChatGPT', 'path' => '/kept', 'hits' => 7 ) );
		update_option( Referrals::VERSION_OPTION, '2' );

		Referrals::maybe_install();

		$sub = $wpdb->get_var( "SELECT Sub_part FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' AND INDEX_NAME = 'uniq' AND COLUMN_NAME = 'path'" );
		$this->assertNull( $sub, 'The key covers the whole path.' );
		$this->assertSame( Referrals::VERSION, get_option( Referrals::VERSION_OPTION ) );
		$this->assertSame( array( '/kept' => 7 ), $this->rows() );

		list( $one, $two ) = $this->paths();
		$this->hit( $one );
		$this->hit( $two );
		$this->assertCount( 3, $this->rows() );
	}
}
