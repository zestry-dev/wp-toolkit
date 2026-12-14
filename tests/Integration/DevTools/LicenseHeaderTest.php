<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\DevTools;

use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * The SPDX license header every toolkit file carries, and what copying and
 * updating do with it.
 *
 * The header is what keeps a copied file's license readable once it sits in
 * someone else's plugin under someone else's namespace, so it has to survive
 * `add` byte for byte. And because it arrived in one release across every file,
 * a plugin copied before then has to be able to take it without `update`
 * mistaking the change for an edit of its own.
 *
 * @covers \Zestry\WPToolkit\DevTools\Copier
 * @covers \Zestry\WPToolkit\DevTools\Manifest
 */
final class LicenseHeaderTest extends TestCase {

	private const HEADER = "<?php\n\n// SPDX-License-Identifier: GPL-2.0-or-later\n// Copyright (c) Zestry\n// Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit\n";

	private string $target_plugin_dir = '';

	public function set_up(): void {
		parent::set_up();

		$this->target_plugin_dir = untrailingslashit( WP_PLUGIN_DIR ) . '/zestry-license-test-' . uniqid();
		mkdir( $this->target_plugin_dir, 0777, true );

		file_put_contents(
			$this->target_plugin_dir . '/zestry.json',
			(string) json_encode(
				array(
					'namespace'   => 'Acme\\Plugin',
					'root'        => 'lib',
					'text_domain' => 'acme-plugin',
				),
				JSON_PRETTY_PRINT
			)
		);
	}

	public function tear_down(): void {
		$this->remove_dir( $this->target_plugin_dir );
		parent::tear_down();
	}

	/**
	 * Every PHP file in `src/` opens with the header, then a file docblock.
	 *
	 * The docblock half is here because phpcs can no longer check it: Squiz's
	 * file comment sniff stops at the first comment after `<?php`, which is now
	 * the header, so `WrongStyle` is excluded and its `Missing` check goes with it.
	 */
	public function test_every_source_file_opens_with_the_header_and_a_file_docblock(): void {
		$source = dirname( __DIR__, 3 ) . '/src';
		$files  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $source, \FilesystemIterator::SKIP_DOTS ) );
		$count  = 0;

		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}

			$contents = (string) file_get_contents( $file->getPathname() );
			$relative = substr( $file->getPathname(), strlen( $source ) + 1 );

			$this->assertStringStartsWith( self::HEADER . "\n/**\n", $contents, $relative . ' opens with the license header and a file docblock.' );
			++$count;
		}

		$this->assertGreaterThan( 100, $count, 'The walk found the source tree.' );
	}

	/**
	 * `add` writes the header exactly as the source has it, into every file it
	 * copies -- a directory module, the modules it depends on, and the kernel --
	 * and the file still runs: the header is a comment, so
	 * `declare( strict_types=1 )` is still its first statement.
	 */
	public function test_a_copied_module_keeps_the_header(): void {
		$this->run_command( 'add.php', array( 'ajax' ), array() );

		$copied = $this->target_plugin_dir . '/lib/Core';
		$files  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $copied, \FilesystemIterator::SKIP_DOTS ) );
		$seen   = array();

		foreach ( $files as $file ) {
			$contents = (string) file_get_contents( $file->getPathname() );
			$relative = substr( $file->getPathname(), strlen( $this->target_plugin_dir ) + 1 );

			$this->assertStringStartsWith( self::HEADER, $contents, $relative . ' keeps the header.' );
			$this->assertStringContainsString( 'namespace Acme\\Plugin\\Core\\', $contents, $relative . ' was still rewritten.' );
			$this->assertSame( T_DECLARE, $this->get_first_statement( $contents ), $relative . ' still declares strict types first.' );

			$seen[] = $relative;
		}

		$this->assertContains( 'lib/Core/Modules/Ajax/Ajax.php', $seen );
		$this->assertContains( 'lib/Core/Modules/Path.php', $seen, 'A dependency is copied with the header too.' );
	}

	/**
	 * A file copied before the header existed, and never touched since, is an
	 * upstream change and nothing else: `update` replaces it without `--force`.
	 *
	 * The lock records the hash of what was written, so an untouched file still
	 * matches its entry, and only the toolkit's side has moved.
	 */
	public function test_an_untouched_file_copied_without_the_header_is_updated(): void {
		$this->run_command( 'add.php', array( 'path' ), array() );
		$this->pretend_copied_before_the_header( 'lib/Core/Modules/Path.php' );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertStringContainsString( '1 file to update.', $this->stdout() );
		$this->assertStringNotContainsString( 'edited', $this->stdout() );
		$this->assertStringNotContainsString( 'conflict', $this->stdout() );
		$this->assertStringContainsString( 'Updated 1 file.', (string) \WP_CLI::last( 'success' )[0] );
		$this->assertStringStartsWith( self::HEADER, (string) file_get_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php' ) );

		// Recorded as written, so there is nothing left for a second run.
		$this->run_command( 'update.php', array(), array( 'yes' => true ) );
		$this->assertStringContainsString( 'Already up to date', (string) \WP_CLI::last( 'success' )[0] );
	}

	/**
	 * A file edited after it was copied without the header is a conflict, and
	 * is kept: the header is a real upstream change, and a kept file does not
	 * take upstream changes without `--force`.
	 */
	public function test_an_edited_file_copied_without_the_header_is_kept(): void {
		$this->run_command( 'add.php', array( 'path' ), array() );
		$this->pretend_copied_before_the_header( 'lib/Core/Modules/Path.php' );
		file_put_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php', "<?php\n// hand-edited\n" );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertStringContainsString( 'conflict  lib/Core/Modules/Path.php', $this->stdout() );
		$this->assertSame( "<?php\n// hand-edited\n", (string) file_get_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php' ) );
	}

	/**
	 * Make a copied file look as an earlier release left it: on disk without the
	 * header, and recorded in the lock under the hash of exactly those bytes.
	 *
	 * @param string $relative Plugin-relative path of a copied file.
	 * @return void
	 */
	private function pretend_copied_before_the_header( string $relative ): void {
		$path     = $this->target_plugin_dir . '/' . $relative;
		$contents = (string) file_get_contents( $path );
		$before   = "<?php\n" . substr( $contents, strlen( self::HEADER ) );

		$this->assertNotSame( $contents, $before, 'The copy had a header to remove.' );
		file_put_contents( $path, $before );

		$manifest                       = (array) json_decode( (string) file_get_contents( $this->target_plugin_dir . '/zestry.lock.json' ), true );
		$manifest['files'][ $relative ] = array(
			'hash' => hash( 'sha256', $before ),
			'from' => '0.3.0',
		);

		file_put_contents(
			$this->target_plugin_dir . '/zestry.lock.json',
			(string) json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES )
		);
	}

	/**
	 * The token type of a file's first statement, skipping the open tag,
	 * whitespace and comments.
	 *
	 * @param string $contents PHP source.
	 * @return int|string
	 */
	private function get_first_statement( string $contents ) {
		foreach ( token_get_all( $contents, TOKEN_PARSE ) as $token ) {
			if ( is_array( $token ) && in_array( $token[0], array( T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}

			return is_array( $token ) ? $token[0] : $token;
		}

		return '';
	}

	/**
	 * Run one devtool command against the throwaway plugin.
	 *
	 * @param string               $file       Path under `commands/`.
	 * @param string[]             $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Flags.
	 * @return void
	 */
	private function run_command( string $file, array $args, array $assoc_args ): void {
		\WP_CLI::reset();

		$package_plugin = ( new Plugin( dirname( __DIR__, 3 ) . '/plugin.php', 'zestry-license-test' ) )->declare_multiple( $this->get_toolkit_modules() );

		/** @var Command $command */
		$command = require dirname( __DIR__, 3 ) . '/resources/commands/' . $file;
		$package_plugin->wire( $command );
		$command->set_arguments( $args, $assoc_args );

		$previous_cwd = (string) getcwd();
		chdir( $this->target_plugin_dir );

		try {
			$command->handle( $args, $assoc_args );
		} finally {
			chdir( $previous_cwd );
		}
	}

	/**
	 * Everything the run wrote to STDOUT, as one string.
	 *
	 * @return string
	 */
	private function stdout(): string {
		$lines = array();

		foreach ( \WP_CLI::$calls as $call ) {
			if ( 'log' === $call[0] ) {
				$lines[] = (string) $call[1];
			}
		}

		return implode( "\n", $lines );
	}
}
