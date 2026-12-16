<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Services;

use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Modules\Path;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Non-containment behavior of the Path module: URL/path builders, existence
 * checks, uploads directories, and base-value caching.
 *
 * Traversal / symlink / '..' rejection and URL traversal are covered by
 * PathContainmentTest and are intentionally not duplicated here.
 *
 * @covers \Zestry\WPToolkit\Modules\Path
 */
final class PathTest extends TestCase {

	private function path(): Path {
		return $this->plugin->get( Path::class );
	}

	public function test_get_plugin_url_empty_path_returns_base_url(): void {
		$expected = untrailingslashit( plugin_dir_url( $this->entry_file ) );

		$this->assertSame( $expected, $this->path()->get_plugin_url() );
	}

	public function test_get_plugin_url_builds_encoded_resource_url(): void {
		$base = untrailingslashit( plugin_dir_url( $this->entry_file ) );
		$url  = $this->path()->get_plugin_url( 'assets/app.js' );

		$this->assertSame( $base . '/assets/app.js', $url );
	}

	public function test_get_plugin_url_encodes_each_segment(): void {
		$url = $this->path()->get_plugin_url( 'sub dir/a b.js' );

		$this->assertStringContainsString( '/sub%20dir/a%20b.js', $url );
	}

	public function test_get_plugin_url_appends_query_args(): void {
		$url = $this->path()->get_plugin_url( 'assets/app.js', array( 'v' => '2' ) );

		$this->assertStringContainsString( '/assets/app.js', $url );
		$this->assertStringContainsString( 'v=2', $url );
	}

	public function test_get_plugin_url_allow_escape_skips_containment(): void {
		// With containment waived the escaping segment is encoded and appended
		// instead of throwing, exercising the $allow_escape = true branch.
		$base = untrailingslashit( plugin_dir_url( $this->entry_file ) );

		$this->assertSame(
			$base . '/../evil',
			$this->path()->get_plugin_url( '../evil', array(), true )
		);
	}

	public function test_get_plugin_upload_url_empty_path_appends_no_segment(): void {
		$upload   = wp_upload_dir();
		$expected = untrailingslashit( $upload['baseurl'] ) . '/' . $this->plugin->get_slug();

		$this->assertSame( $expected, $this->path()->get_plugin_upload_url() );
	}

	public function test_get_plugin_upload_url_appends_path_segment(): void {
		$upload   = wp_upload_dir();
		$expected = untrailingslashit( $upload['baseurl'] ) . '/' . $this->plugin->get_slug() . '/file.png';

		$this->assertSame( $expected, $this->path()->get_plugin_upload_url( 'file.png' ) );
	}

	public function test_get_plugin_upload_url_allow_escape_skips_containment(): void {
		// Waiving containment must skip the is_escaping_root() check and still encode
		// each segment, exercising the $allow_escape = true branch on this builder.
		$upload = wp_upload_dir();
		$base   = untrailingslashit( $upload['baseurl'] ) . '/' . $this->plugin->get_slug();

		$this->assertSame(
			$base . '/../evil',
			$this->path()->get_plugin_upload_url( '../evil', array(), true )
		);
	}

	public function test_get_plugin_content_dir_creates_and_returns_the_slug_directory(): void {
		$dir = $this->path()->get_plugin_content_dir();

		$this->assertSame( untrailingslashit( WP_CONTENT_DIR ) . '/' . $this->plugin->get_slug(), $dir );
		$this->assertTrue( is_dir( $dir ) );

		$this->remove_dir( $dir );
	}

	public function test_get_plugin_content_dir_nests_in_the_parent(): void {
		$dir = $this->path()->get_plugin_content_dir( 'zt-path-test/cache/' );

		$this->assertSame( untrailingslashit( WP_CONTENT_DIR ) . '/zt-path-test/cache/' . $this->plugin->get_slug(), $dir );
		$this->assertTrue( is_dir( $dir ) );

		$this->remove_dir( $dir );
		rmdir( dirname( $dir ) );
		rmdir( dirname( $dir, 2 ) );
	}

	/**
	 * @dataProvider provide_bad_parents
	 */
	public function test_get_plugin_content_dir_rejects_a_parent_outside_wp_content( string $parent ): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->path()->get_plugin_content_dir( $parent );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_bad_parents(): array {
		return array(
			'parent segment'      => array( '../outside' ),
			'nested parent'       => array( 'a/../../b' ),
			'backslash parent'    => array( 'a\\..\\b' ),
			'absolute'            => array( '/tmp' ),
			'windows absolute'    => array( 'C:\\Windows' ),
			'windows drive'       => array( 'C:/x' ),
			'nul byte'            => array( "a\0b" ),
		);
	}

	public function test_get_plugin_content_dir_throws_when_directory_cannot_be_created(): void {
		$target = untrailingslashit( WP_CONTENT_DIR ) . '/' . $this->plugin->get_slug();

		if ( is_dir( $target ) ) {
			$this->remove_dir( $target );
		}

		file_put_contents( $target, 'not a directory' );

		try {
			$this->expectException( \RuntimeException::class );
			$this->path()->get_plugin_content_dir();
		} finally {
			unlink( $target );
		}
	}

	public function test_get_plugin_content_url_builds_from_content_url(): void {
		$slug = $this->plugin->get_slug();

		$this->assertSame( untrailingslashit( content_url() ) . '/' . $slug, $this->path()->get_plugin_content_url() );
		$this->assertSame( untrailingslashit( content_url() ) . '/cache/' . $slug, $this->path()->get_plugin_content_url( 'cache' ) );
		$this->assertSame(
			untrailingslashit( content_url() ) . '/cache/' . $slug . '/a%20b/file.css',
			$this->path()->get_plugin_content_url( 'cache/', '/a b/file.css' )
		);
	}

	public function test_get_plugin_content_url_encodes_the_parent_and_appends_query_args(): void {
		$url = $this->path()->get_plugin_content_url( 'my cache', 'x.css', array( 'v' => '1' ) );

		$this->assertSame( untrailingslashit( content_url() ) . '/my%20cache/' . $this->plugin->get_slug() . '/x.css?v=1', $url );
	}

	public function test_get_plugin_content_url_rejects_an_escaping_path(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->path()->get_plugin_content_url( 'cache', '../evil' );
	}

	public function test_get_plugin_content_url_allow_escape_skips_path_containment(): void {
		$this->assertSame(
			untrailingslashit( content_url() ) . '/' . $this->plugin->get_slug() . '/../evil',
			$this->path()->get_plugin_content_url( '', '../evil', array(), true )
		);
	}

	public function test_get_plugin_content_url_never_waives_parent_containment(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->path()->get_plugin_content_url( '../x', 'a.css', array(), true );
	}

	public function test_read_file_header_reads_a_plugin_style_header(): void {
		$this->write_plugin_file( 'style.css', "/*\nTheme Name: Acme\nVersion: 2.1.0\n*/\nbody { color: red; }\n" );
		$file = $this->path()->get_plugin_path( 'style.css' );

		$this->assertSame( '2.1.0', $this->path()->read_file_header( $file, 'Version' ) );
		$this->assertSame( 'Acme', $this->path()->read_file_header( $file, 'theme name' ), 'The name matches without regard to case.' );
	}

	public function test_read_file_header_reads_a_header_on_the_opening_php_line_without_running_the_file(): void {
		$this->write_plugin_file( 'cache.php', "<?php // Expires: 1763380000\nthrow new \\RuntimeException( 'ran' );\n" );

		$this->assertSame( '1763380000', $this->path()->read_file_header( $this->path()->get_plugin_path( 'cache.php' ), 'Expires' ) );
	}

	public function test_read_file_header_is_null_for_an_absent_header_or_a_missing_file(): void {
		$this->write_plugin_file( 'plain.php', "<?php\nreturn 1;\n" );

		$this->assertNull( $this->path()->read_file_header( $this->path()->get_plugin_path( 'plain.php' ), 'Version' ) );
		$this->assertNull( $this->path()->read_file_header( $this->plugin_dir . '/nope.php', 'Version' ) );
	}

	public function test_plugin_file_exists_is_true_for_a_created_file(): void {
		$this->write_plugin_file( 'assets/app.js', '// app' );

		$this->assertTrue( $this->path()->plugin_file_exists( 'assets/app.js' ) );
	}

	public function test_plugin_file_exists_is_false_for_a_missing_file(): void {
		$this->assertFalse( $this->path()->plugin_file_exists( 'assets/missing.js' ) );
	}

	public function test_is_plugin_dir_is_true_for_a_directory(): void {
		$this->write_plugin_file( 'assets/app.js', '// app' );

		$this->assertTrue( $this->path()->is_plugin_dir( 'assets' ) );
	}

	public function test_is_plugin_dir_is_false_for_a_missing_path(): void {
		$this->assertFalse( $this->path()->is_plugin_dir( 'no-such-dir' ) );
	}

	public function test_is_plugin_dir_is_false_for_a_file(): void {
		$this->write_plugin_file( 'assets/app.js', '// app' );

		$this->assertFalse( $this->path()->is_plugin_dir( 'assets/app.js' ) );
	}

	public function test_get_uploads_dir_returns_a_non_empty_string(): void {
		$dir = $this->path()->get_uploads_dir();

		$this->assertIsString( $dir );
		$this->assertNotSame( '', $dir );
		$this->assertStringEndsNotWith( '/', $dir );
	}

	public function test_get_plugin_uploads_dir_creates_and_returns_the_slug_directory(): void {
		$dir = $this->path()->get_plugin_uploads_dir();

		$this->assertSame(
			$this->path()->get_uploads_dir() . '/' . $this->plugin->get_slug(),
			$dir
		);
		$this->assertTrue( is_dir( $dir ) );

		// Do not leave the created directory behind for other tests.
		$this->remove_dir( $dir );
	}

	public function test_get_plugin_uploads_dir_throws_when_directory_cannot_be_created(): void {
		// Occupy the exact target path with a regular file so wp_mkdir_p() fails,
		// exercising the RuntimeException branch. wp_mkdir_p returns false when the
		// path exists but is not a directory.
		$target = $this->path()->get_uploads_dir() . '/' . $this->plugin->get_slug();

		if ( is_dir( $target ) ) {
			$this->remove_dir( $target );
		}

		file_put_contents( $target, 'not a directory' );

		try {
			$this->expectException( \RuntimeException::class );
			$this->path()->get_plugin_uploads_dir();
		} finally {
			unlink( $target );
		}
	}

	public function test_get_plugin_private_dir_is_a_random_folder_inside_the_plugins_uploads_folder(): void {
		$dir = $this->path()->get_plugin_private_dir();

		try {
			$this->assertSame( $this->path()->get_plugin_uploads_dir(), dirname( $dir ) );
			$this->assertMatchesRegularExpression( '/^private-[a-z0-9]{24}$/', basename( $dir ) );
			$this->assertDirectoryExists( $dir );
			$this->assertStringContainsString( 'Require all denied', (string) file_get_contents( $dir . '/.htaccess' ) );
			$this->assertFileExists( $dir . '/index.php' );
		} finally {
			$this->remove_dir( dirname( $dir ) );
		}
	}

	/**
	 * The name is the guard nginx relies on, so it is made once and kept: a new
	 * one per request would scatter files across folders nothing reads again.
	 */
	public function test_get_plugin_private_dir_keeps_its_name(): void {
		$first = $this->path()->get_plugin_private_dir();

		try {
			$this->assertSame( $first, $this->plugin->make( Path::class )->get_plugin_private_dir() );
			$this->assertSame(
				basename( $first ),
				get_option( $this->plugin->get_namespaced_name( 'private_folder', '_' ) )
			);
		} finally {
			$this->remove_dir( dirname( $first ) );
		}
	}

	public function test_get_plugin_private_dir_replaces_a_stored_name_it_did_not_make(): void {
		$option = $this->plugin->get_namespaced_name( 'private_folder', '_' );
		update_option( $option, '../../escape' );

		$dir = $this->path()->get_plugin_private_dir();

		try {
			$this->assertMatchesRegularExpression( '/^private-[a-z0-9]{24}$/', basename( $dir ) );
			$this->assertSame( basename( $dir ), get_option( $option ) );
		} finally {
			$this->remove_dir( dirname( $dir ) );
		}
	}

	/**
	 * Owner-only from a web request; left alone from WP-CLI, which may run as
	 * another user than the site's PHP and would lock it out.
	 */
	public function test_get_plugin_private_dir_is_owner_only_unless_wp_cli_made_it(): void {
		$dir = $this->path()->get_plugin_private_dir();

		try {
			clearstatcache();
			$mode = fileperms( $dir ) & 0777;

			if ( $this->plugin->is_wp_cli() ) {
				$this->assertNotSame( 0700, $mode );
			} else {
				$this->assertSame( 0700, $mode );
			}
		} finally {
			$this->remove_dir( dirname( $dir ) );
		}
	}

	public function test_a_private_file_reads_back_what_was_written_and_is_ciphertext_on_disk(): void {
		$path = $this->path();

		try {
			$path->put_private_file( 'exports/report.csv', "id,email\n1,ana@example.com\n" );

			$this->assertSame( "id,email\n1,ana@example.com\n", $path->get_private_file( 'exports/report.csv' ) );

			$raw = (string) file_get_contents( $path->get_plugin_private_dir() . '/exports/report.csv' );

			$this->assertStringNotContainsString( 'ana@example.com', $raw, 'A downloaded file must be ciphertext.' );
			$this->assertSame( array(), glob( $path->get_plugin_private_dir() . '/exports/.tmp-*' ) );
		} finally {
			$this->remove_dir( $path->get_plugin_uploads_dir() );
		}
	}

	/**
	 * Sodium keys its hash with 16 to 64 bytes; the salt is hashed to a fixed
	 * length first, so a very short one still gives a key.
	 */
	public function test_a_short_salt_still_seals_and_opens_a_private_file(): void {
		$path  = $this->path();
		$short = static fn(): string => 'ab';
		add_filter( 'salt', $short );

		try {
			$path->put_private_file( 'note.txt', 'secret' );

			$this->assertSame( 'secret', $path->get_private_file( 'note.txt' ) );
		} finally {
			remove_filter( 'salt', $short );
			$this->remove_dir( $path->get_plugin_uploads_dir() );
		}
	}

	public function test_a_private_file_that_is_missing_or_tampered_with_reads_as_null(): void {
		$path = $this->path();

		try {
			$this->assertNull( $path->get_private_file( 'absent.txt' ) );

			$path->put_private_file( 'note.txt', 'secret' );
			$file  = $path->get_plugin_private_dir() . '/note.txt';
			$bytes = (string) file_get_contents( $file );
			file_put_contents( $file, substr( $bytes, 0, -1 ) . chr( ord( substr( $bytes, -1 ) ) ^ 1 ) );

			$this->assertNull( $path->get_private_file( 'note.txt' ) );
		} finally {
			$this->remove_dir( $path->get_plugin_uploads_dir() );
		}
	}

	/**
	 * Keyed by slug, so two plugins built on the toolkit cannot read each other's files.
	 */
	public function test_another_plugin_cannot_read_a_private_file(): void {
		$path = $this->path();

		try {
			$path->put_private_file( 'note.txt', 'secret' );
			$file = $path->get_plugin_private_dir() . '/note.txt';

			$other      = ( new Plugin( $this->entry_file, 'zestry-other' ) )->declare_multiple( $this->get_toolkit_modules() );
			$other_path = $other->get( Path::class );

			try {
				copy( $file, $other_path->get_plugin_private_dir() . '/note.txt' );

				$this->assertNull( $other_path->get_private_file( 'note.txt' ) );
			} finally {
				$this->remove_dir( $other_path->get_plugin_uploads_dir() );
			}
		} finally {
			$this->remove_dir( $path->get_plugin_uploads_dir() );
		}
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_bad_private_names(): array {
		return array(
			'empty'   => array( '' ),
			'slashes' => array( '//' ),
			'parent'  => array( '../escape.txt' ),
			'nested'  => array( 'a/../../escape.txt' ),
			'nul'     => array( "a\0b" ),
		);
	}

	/**
	 * @dataProvider provide_bad_private_names
	 */
	public function test_a_private_file_name_must_stay_inside_the_private_directory( string $name ): void {
		$this->expectException( \InvalidArgumentException::class );

		$this->path()->put_private_file( $name, 'x' );
	}

	public function test_get_plugin_path_empty_returns_base_dir(): void {
		$expected = untrailingslashit( plugin_dir_path( $this->entry_file ) );

		$this->assertSame( $expected, $this->path()->get_plugin_path() );
	}

	public function test_base_dir_is_cached_across_calls(): void {
		$path = $this->path();

		// Second call hits the cached ( property already set ) branch.
		$this->assertSame( $path->get_plugin_path(), $path->get_plugin_path() );
	}

	public function test_base_url_is_cached_across_calls(): void {
		$path = $this->path();

		// Second call hits the cached ( property already set ) branch.
		$this->assertSame( $path->get_plugin_url(), $path->get_plugin_url() );
	}

	public function test_containment_skips_the_symlink_check_when_the_base_dir_is_gone(): void {
		// If the plugin base directory cannot be resolved (realpath() === false), the
		// symlink-containment step has no root to compare against and is skipped; the
		// lexical '..' guard still protects traversal. Build a Path bound to a temp
		// plugin dir, then delete that dir so realpath(base) returns false.
		$dir = $this->make_temp_dir( 'zestry-gone-' );
		file_put_contents( $dir . '/plugin.php', "<?php\n" );
		$plugin = ( new \Zestry\WPToolkit\Kernel\Plugin( $dir . '/plugin.php', 'zestry-gone' ) )->declare_multiple( $this->get_toolkit_modules() );
		$path   = $plugin->get( \Zestry\WPToolkit\Modules\Path::class );

		$this->remove_dir( $dir );

		// A plain relative path still builds (no exception): is_resolved_escaping_root()
		// returns false early because the base dir no longer resolves.
		$built = $path->get_plugin_path( 'resources/views/x.php' );
		$this->assertStringEndsWith( '/resources/views/x.php', $built );

		// The lexical traversal guard is unaffected.
		$this->expectException( \InvalidArgumentException::class );
		$path->get_plugin_path( '../escape' );
	}


	/**
	 * A PHP file that is data rather than a class produces two things, and PHP
	 * throws one away depending on how you call it. Keeping both is what lets one
	 * file be a picture and say what it is called.
	 */
	public function test_include_file_keeps_both_halves(): void {
		$file = $this->write_plugin_file(
			'components/arrow.php',
			"<svg><path d=\"M5 12h14\" /></svg>\n<?php\nreturn array( 'label' => 'Arrow' );"
		);

		$included = $this->path()->include_file( $file );

		$this->assertSame( array( 'label' => 'Arrow' ), $included['returned'] );
		$this->assertStringContainsString( '<svg><path d="M5 12h14" /></svg>', $included['buffer'] );
	}

	/**
	 * PHP's own answer for a file that returns nothing, handed back as it is: a
	 * caller checks the type it expected rather than reading a key out of `1`.
	 */
	public function test_include_file_reports_phps_own_answer_for_no_return(): void {
		$file = $this->write_plugin_file( 'components/bare.php', 'JUST MARKUP' );

		$this->assertSame( 1, $this->path()->include_file( $file )['returned'] );
	}

	/**
	 * Not trimmed: whitespace is the caller's to judge, and a view is rendered
	 * exactly as written.
	 */
	public function test_include_file_leaves_the_buffer_exactly_as_printed(): void {
		$file = $this->write_plugin_file( 'components/spaced.php', "\n  SPACED  \n" );

		$this->assertSame( "\n  SPACED  \n", $this->path()->include_file( $file )['buffer'] );
	}

	public function test_include_file_turns_data_keys_into_local_variables(): void {
		$file = $this->write_plugin_file( 'components/badge.php', '<?php echo esc_html( $label );' );

		$this->assertSame( 'New', $this->path()->include_file( $file, array( 'label' => 'New' ) )['buffer'] );
	}

	/**
	 * `$this` is whatever the caller says it is, which is how a template rendered
	 * through Views reaches Views rather than this service.
	 */
	public function test_include_file_binds_this_to_the_given_scope(): void {
		$file  = $this->write_plugin_file( 'components/scoped.php', '<?php echo get_class( $this );' );
		$scope = new \stdClass();

		$this->assertSame(
			\stdClass::class,
			$this->path()->include_file( $file, array(), $scope )['buffer']
		);
	}

	/**
	 * The buffer is discarded rather than left open. Left open, the message would
	 * be swallowed into it and the fatal reaching the screen would have nothing in
	 * it to read.
	 */
	public function test_include_file_does_not_leave_a_buffer_open_on_a_throw(): void {
		$file  = $this->write_plugin_file(
			'components/broken.php',
			"PARTIAL<?php throw new \\RuntimeException( 'template failed' );"
		);
		$depth = ob_get_level();

		try {
			$this->path()->include_file( $file );
			$this->fail( 'The file should have thrown.' );
		} catch ( \RuntimeException $exception ) {
			$this->assertSame( 'template failed', $exception->getMessage() );
		}

		$this->assertSame( $depth, ob_get_level(), 'The output buffer was left open.' );
	}
}
