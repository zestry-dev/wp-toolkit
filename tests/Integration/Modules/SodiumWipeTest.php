<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Modules;

use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Every key wipe is guarded by the extension it needs.
 *
 * WordPress loads sodium_compat where the sodium extension is missing, and its
 * `sodium_memzero()` throws rather than pretend to clear memory from PHP: an
 * unguarded wipe made every cookie and every private file fail on such a host.
 * The test site has the extension, so the failure itself cannot run here; this
 * reads the source instead.
 *
 * @coversNothing
 */
final class SodiumWipeTest extends TestCase {

	public function test_every_wipe_checks_for_the_extension_first(): void {
		$unguarded = array();
		$checked   = 0;
		$files     = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 3 ) . '/src', \FilesystemIterator::SKIP_DOTS ) );

		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}

			$lines = file( $file->getPathname() );

			foreach ( $lines as $index => $line ) {
				if ( ! str_contains( $line, 'sodium_memzero(' ) ) {
					continue;
				}

				++$checked;

				if ( ! str_contains( $lines[ $index - 1 ] ?? '', "extension_loaded( 'sodium' )" ) ) {
					$unguarded[] = $file->getFilename() . ':' . ( $index + 1 );
				}
			}
		}

		$this->assertGreaterThan( 0, $checked, 'The scan found the wipes it is meant to check.' );
		$this->assertSame( array(), $unguarded );
	}
}
