<?php
/**
 * A single-quoted PHP string does not decode `\u2019`: the six characters
 * reach the reader as written, so an agent reads "check\u2019s". Every such
 * string in inc/ must carry the real character instead.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests;

use PHPUnit\Framework\TestCase;

final class NoLiteralUnicodeEscapeTest extends TestCase {

	public function test_no_single_quoted_string_carries_a_literal_unicode_escape() {
		$found = array();
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__ ) . '/inc' ) );
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			foreach ( token_get_all( (string) file_get_contents( $file->getPathname() ) ) as $tok ) {
				if ( is_array( $tok ) && T_CONSTANT_ENCAPSED_STRING === $tok[0] && "'" === $tok[1][0]
					&& preg_match( '/\\\\u\{?[0-9a-fA-F]{4}/', $tok[1] ) ) {
					$found[] = basename( $file->getPathname() ) . ':' . $tok[2];
				}
			}
		}
		$this->assertSame( array(), $found, 'Literal \\uXXXX in a single-quoted string: ' . implode( ', ', $found ) );
	}
}
