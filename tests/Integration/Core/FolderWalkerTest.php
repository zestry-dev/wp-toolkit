<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Core;

use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Traits\WithFolderWalker;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Walking a folder: what is found, what is pruned, depth and order.
 *
 * @covers \Zestry\WPToolkit\Kernel\Traits\WithFolderWalker
 */
final class FolderWalkerTest extends TestCase {

	public function test_discovers_files_and_prunes_private_directories(): void {
		$this->write_plugin_file( 'scan/a.php', '' );
		$this->write_plugin_file( 'scan/sub/b.php', '' );
		$this->write_plugin_file( 'scan/-disabled/dangerous.php', '' );
		$this->write_plugin_file( 'scan/.git/hook.php', '' );
		$this->write_plugin_file( 'scan/-old/legacy.php', '' );
		$this->write_plugin_file( 'scan/-ignored.php', '' );
		$this->write_plugin_file( 'scan/_protected.php', '' );
		$this->write_plugin_file( 'scan/c.txt', '' );

		$found = $this->walker()->walk( $this->plugin_dir . '/scan' );

		$this->assertContains( 'a.php', $found );
		$this->assertContains( 'sub/b.php', $found );

		$this->assertNotContains( '-disabled/dangerous.php', $found, 'A private directory must not be descended into.' );
		$this->assertNotContains( '.git/hook.php', $found );
		$this->assertNotContains( '-old/legacy.php', $found );
		$this->assertNotContains( '-ignored.php', $found, 'A private file must be skipped.' );
		$this->assertContains( '_protected.php', $found, 'A leading underscore is not private: WordPress uses it for protected meta.' );
		$this->assertNotContains( 'c.txt', $found, 'Non-matching extensions are excluded.' );
	}

	/**
	 * Discovery order is guaranteed here rather than by each caller.
	 *
	 * Migrations depends on it for correctness (the filename's timestamp prefix
	 * is the run order), PostTypes for admin-menu ordering among post types
	 * sharing a menu_position, and CLI for reporting a reproducible pair in its
	 * command-name collision error. Files are written in deliberately reversed
	 * order so a filesystem that happens to return creation order would fail.
	 */
	public function test_results_are_sorted_regardless_of_creation_order(): void {
		$this->write_plugin_file( 'scan/zeta.php', '' );
		$this->write_plugin_file( 'scan/20260102000000-second.php', '' );
		$this->write_plugin_file( 'scan/alpha.php', '' );
		$this->write_plugin_file( 'scan/20260101000000-first.php', '' );

		$found = $this->walker()->walk( $this->plugin_dir . '/scan' );

		// The exact expected order, not a comparison against its own sorted
		// copy -- that would pass trivially and assert nothing.
		$this->assertSame(
			array(
				'20260101000000-first.php',
				'20260102000000-second.php',
				'alpha.php',
				'zeta.php',
			),
			$found,
			'walk_folder() returns paths in sorted order, not creation order.'
		);
	}

	/**
	 * A leaf sorts before its own namespace, so nesting-sensitive callers
	 * (AdminPages' menu hierarchy, CLI's namespaces) see the same order the
	 * previously hand-sorting callers produced. `.` (46) precedes `/` (47).
	 */
	public function test_a_leaf_file_sorts_before_its_own_subdirectory(): void {
		$this->write_plugin_file( 'scan/cache/clear.php', '' );
		$this->write_plugin_file( 'scan/cache.php', '' );

		$found = $this->walker()->walk( $this->plugin_dir . '/scan' );

		$this->assertSame( array( 'cache.php', 'cache/clear.php' ), $found );
	}

	public function test_depth_one_examines_only_the_root(): void {
		$this->write_plugin_file( 'scan/top.php', '' );
		$this->write_plugin_file( 'scan/nested/deep.php', '' );

		$found = $this->walker()->walk( $this->plugin_dir . '/scan', 1 );

		$this->assertContains( 'top.php', $found );
		$this->assertNotContains( 'nested/deep.php', $found );
	}

	public function test_a_depth_counts_the_root_as_its_first_level(): void {
		$this->write_plugin_file( 'scan/one.php', '' );
		$this->write_plugin_file( 'scan/a/two.php', '' );
		$this->write_plugin_file( 'scan/a/b/three.php', '' );

		$this->assertSame( array( 'a/two.php', 'one.php' ), $this->walker()->walk( $this->plugin_dir . '/scan', 2 ) );
		$this->assertSame( array( 'a/b/three.php', 'a/two.php', 'one.php' ), $this->walker()->walk( $this->plugin_dir . '/scan', 3 ) );
		$this->assertSame( array( 'a/b/three.php', 'a/two.php', 'one.php' ), $this->walker()->walk( $this->plugin_dir . '/scan', 0 ) );
	}

	public function test_only_the_requested_extensions_are_found(): void {
		$this->write_plugin_file( 'scan/view.php', '' );
		$this->write_plugin_file( 'scan/style.css', '' );
		$this->write_plugin_file( 'scan/script.js', '' );
		$this->write_plugin_file( 'scan/upper.PHP', '' );
		$this->write_plugin_file( 'scan/noext', '' );

		$this->assertSame( array( 'script.js', 'style.css' ), $this->walker()->walk( $this->plugin_dir . '/scan', 0, array( 'css', 'js' ) ) );
		$this->assertSame( array( 'view.php' ), $this->walker()->walk( $this->plugin_dir . '/scan' ) );
	}

	/**
	 * A trailing slash on the root changes nothing: paths stay relative to it.
	 */
	public function test_a_trailing_slash_on_the_root_is_ignored(): void {
		$this->write_plugin_file( 'scan/sub/a.php', '' );

		$this->assertSame( array( 'sub/a.php' ), $this->walker()->walk( $this->plugin_dir . '/scan/' ) );
	}

	/**
	 * A symlinked file is found; a symlinked directory is not walked into,
	 * which keeps a link back up the tree from looping.
	 */
	public function test_a_symlinked_directory_is_not_walked_into(): void {
		$this->write_plugin_file( 'scan/real.php', '' );
		$this->write_plugin_file( 'elsewhere/linked/inside.php', '' );
		$this->write_plugin_file( 'elsewhere/file.php', '' );
		symlink( $this->plugin_dir . '/elsewhere/linked', $this->plugin_dir . '/scan/linked' );
		symlink( $this->plugin_dir . '/elsewhere/file.php', $this->plugin_dir . '/scan/file.php' );
		symlink( $this->plugin_dir . '/scan', $this->plugin_dir . '/scan/loop' );

		$this->assertSame( array( 'file.php', 'real.php' ), $this->walker()->walk( $this->plugin_dir . '/scan' ) );
	}

	/**
	 * A name ending in the extension is taken for a file without asking the
	 * filesystem, which is what keeps the walk cheap: outside a debugging
	 * module, a directory named that way is listed, and its contents are not.
	 */
	public function test_a_directory_named_like_a_file_is_listed_as_one(): void {
		$this->write_plugin_file( 'scan/odd.php/inside.php', '' );

		$this->assertSame( array( 'odd.php' ), $this->walker()->walk( $this->plugin_dir . '/scan' ) );
	}

	/**
	 * A module's walk checks each name it takes for a file while its plugin is
	 * in debug mode -- on by itself on the local test site -- and refuses a folder by name.
	 */
	public function test_a_debugging_module_refuses_a_folder_named_like_a_file(): void {
		$this->write_plugin_file( 'scan/fine.php', '' );
		$this->write_plugin_file( 'scan/odd.php/inside.php', '' );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( '/scan/odd.php" is a folder' );

		$this->module_walker()->walk( $this->plugin_dir . '/scan' );
	}

	public function test_a_debugging_module_still_finds_its_files(): void {
		$this->write_plugin_file( 'scan/a.php', '' );
		$this->write_plugin_file( 'scan/sub/b.php', '' );

		$this->assertSame( array( 'a.php', 'sub/b.php' ), $this->module_walker()->walk( $this->plugin_dir . '/scan' ) );
	}

	public function test_a_missing_root_throws(): void {
		$this->expectException( \UnexpectedValueException::class );

		$this->walker()->walk( $this->plugin_dir . '/missing' );
	}

	/**
	 * The walker as a discovery module uses it: on a module, wired to the plugin.
	 *
	 * @return object
	 */
	private function module_walker() {
		$walker = new class() extends Module {
			use WithFolderWalker;

			public function walk( string $root ): array {
				return $this->walk_folder( $root );
			}
		};

		$this->plugin->wire( $walker );

		return $walker;
	}

	/**
	 * Expose the protected walk_folder() through a throwaway consumer.
	 *
	 * @return object
	 */
	private function walker() {
		return new class() {
			use WithFolderWalker;

			/**
			 * Deliberately returns walk_folder()'s result untouched.
			 *
			 * This helper used to sort() before returning, which made the
			 * ordering assertions below vacuous -- they passed whether or not
			 * walk_folder() guaranteed anything. Ordering is the primitive's
			 * job now, so the helper must not paper over it.
			 */
			public function walk( string $root, int $depth = 0, array $extensions = array( 'php' ) ): array {
				return $this->walk_folder( $root, $extensions, $depth );
			}
		};
	}
}
