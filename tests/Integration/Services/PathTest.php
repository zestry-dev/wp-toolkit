<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Services;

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

	public function tear_down(): void {
		// Leave wp-content as the suite found it: the protected folder sits in the plugin's folder there.
		$this->remove_dir( $this->content_folder() );

		parent::tear_down();
	}

	private function path(): Path {
		return $this->plugin->get( Path::class );
	}

	/**
	 * The plugin's own folder in wp-content.
	 */
	private function content_folder(): string {
		return untrailingslashit( WP_CONTENT_DIR ) . '/' . $this->plugin->get_slug();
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

	public function test_get_plugin_protected_dir_is_in_the_plugins_wp_content_folder_with_its_guards(): void {
		$dir       = $this->path()->get_plugin_protected_dir();
		$protected = $this->content_folder() . '/protected';

		$this->assertSame( $protected . ( is_multisite() ? '/' . get_current_blog_id() : '' ), $dir );
		$this->assertDirectoryExists( $dir );
		$this->assertStringContainsString( 'Require all denied', (string) file_get_contents( $protected . '/.htaccess' ) );
		$this->assertFileDoesNotExist( $this->content_folder() . '/.htaccess', 'The plugin folder itself may hold public files.' );

		foreach ( array( $this->content_folder(), $protected, $dir ) as $folder ) {
			$this->assertSame( "<?php\n// Silence is golden.\n", file_get_contents( $folder . '/index.php' ) );
		}
	}

	/**
	 * wp-content is shared by every site of a network, so each site gets a folder of its own.
	 */
	public function test_get_plugin_protected_dir_is_per_site_on_multisite(): void {
		if ( ! is_multisite() ) {
			$this->assertSame( $this->content_folder() . '/protected', $this->path()->get_plugin_protected_dir() );

			return;
		}

		$here = $this->path()->get_plugin_protected_dir();
		$blog = self::factory()->blog->create();

		switch_to_blog( $blog );

		try {
			$path = $this->path();
			$path->put_protected_file( 'k', 'there' );
			$other = $path->get_plugin_protected_dir();
		} finally {
			restore_current_blog();
		}

		$this->assertSame( $this->content_folder() . '/protected/' . $blog, $other );
		$this->assertNotSame( $here, $other );
		$this->assertFalse( $this->path()->has_protected_file( 'k' ), 'Another site\'s value is not read here.' );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function provide_protected_values(): array {
		return array(
			'nested array' => array(
				array(
					'a' => array( 1, 2, array( 'x' => 'y' ) ),
					5   => 'five',
					'b' => array(),
				),
			),
			'quotes'       => array( "it's \"quoted\" \\ back" ),
			'php tags'     => array( '<?php echo 1; ?> ?> <?= $x ?>' ),
			'null bytes'   => array( "a\0b\0" ),
			'unicode'      => array( 'żółć 日本語 😀' ),
			'int'          => array( 42 ),
			'negative int' => array( -7 ),
			'float'        => array( 1.5 ),
			'whole float'  => array( 2.0 ),
			'infinity'     => array( INF ),
			'-infinity'    => array( -INF ),
			'true'         => array( true ),
			'false'        => array( false ),
			'null'         => array( null ),
			'empty string' => array( '' ),
			'empty array'  => array( array() ),
		);
	}

	/**
	 * @dataProvider provide_protected_values
	 */
	public function test_a_protected_value_round_trips_exactly( mixed $value ): void {
		$this->path()->put_protected_file( 'k', $value );

		$fresh = $this->plugin->make( Path::class );

		$this->assertSame( $value, $fresh->get_protected_file( 'k', 'missing' ) );
		$this->assertTrue( $fresh->has_protected_file( 'k' ) );
	}

	public function test_nan_round_trips(): void {
		$this->path()->put_protected_file( 'k', array( 'n' => NAN ) );

		$this->assertNan( $this->path()->get_protected_file( 'k' )['n'] );
	}

	public function test_has_protected_file_tells_a_stored_null_from_a_missing_one(): void {
		$path = $this->path();

		$this->assertFalse( $path->has_protected_file( 'nothing' ) );
		$this->assertSame( 'fb', $path->get_protected_file( 'nothing', 'fb' ) );
		$this->assertNull( $path->get_protected_file( 'nothing' ) );

		$path->put_protected_file( 'nothing', null );

		$this->assertTrue( $path->has_protected_file( 'nothing' ) );
		$this->assertNull( $path->get_protected_file( 'nothing', 'fb' ) );
	}

	public function test_a_protected_file_is_named_by_the_md5_of_its_name_and_starts_with_the_guard(): void {
		$path = $this->path();
		$path->put_protected_file( 'Catalog/en', array( 'x' => 1 ) );

		$file = $path->get_plugin_protected_dir() . '/' . md5( 'Catalog/en' ) . '.php';

		$this->assertFileExists( $file );
		$this->assertSame(
			"<?php\ndefined( 'ABSPATH' ) || exit;\nreturn array( 'value' => " . var_export( array( 'x' => 1 ), true ) . " );\n",
			file_get_contents( $file )
		);
		$this->assertSame( "defined( 'ABSPATH' ) || exit;", explode( "\n", (string) file_get_contents( $file ) )[1] );
		$this->assertSame( array(), glob( $path->get_plugin_protected_dir() . '/.tmp-*' ) );
	}

	public function test_a_second_put_replaces_the_first(): void {
		$path = $this->path();
		$path->put_protected_file( 'k', array( 'old' ) );
		$path->put_protected_file( 'k', array( 'new' ) );

		$this->assertSame( array( 'new' ), $path->get_protected_file( 'k' ) );
	}

	public function test_delete_protected_file_removes_it_and_ignores_a_missing_one(): void {
		$path = $this->path();
		$path->put_protected_file( 'k', 1 );
		$path->delete_protected_file( 'k' );
		$path->delete_protected_file( 'never-there' );

		$this->assertFalse( $path->has_protected_file( 'k' ) );
		$this->assertFileDoesNotExist( $path->get_plugin_protected_dir() . '/' . md5( 'k' ) . '.php' );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_foreign_protected_files(): array {
		return array(
			'another value'   => array( '<?php return 5;' ),
			'an extra key'    => array( "<?php return array( 'value' => 1, 'more' => 2 );" ),
			'no value key'    => array( "<?php return array( 'expires' => 0 );" ),
			'returns nothing' => array( "<?php\n// Silence is golden.\n" ),
			'does not parse'  => array( "<?php return array( 'value' => " ),
			'throws'          => array( "<?php throw new \\RuntimeException( 'boom' );" ),
		);
	}

	/**
	 * @dataProvider provide_foreign_protected_files
	 */
	public function test_a_file_that_does_not_return_the_wrapper_reads_as_the_fallback( string $source ): void {
		$path = $this->path();
		file_put_contents( $path->get_plugin_protected_dir() . '/' . md5( 'k' ) . '.php', $source );

		$this->assertSame( 'fb', $path->get_protected_file( 'k', 'fb' ) );
		$this->assertFalse( $path->has_protected_file( 'k' ) );
	}

	/**
	 * @return array<string, array{mixed, string}>
	 */
	public static function provide_unexportable_values(): array {
		return array(
			'object'        => array( new \stdClass(), 'stdClass' ),
			'closure'       => array( static fn (): int => 1, 'Closure' ),
			'nested object' => array( array( 'a' => array( 'b' => new \ArrayObject() ) ), 'ArrayObject (at [a][b])' ),
		);
	}

	/**
	 * @dataProvider provide_unexportable_values
	 */
	public function test_a_value_var_export_cannot_write_back_is_refused( mixed $value, string $named ): void {
		$path = $this->path();

		try {
			$path->put_protected_file( 'k', $value );
			$this->fail( 'The value was accepted.' );
		} catch ( \InvalidArgumentException $e ) {
			$this->assertStringContainsString( $named, $e->getMessage() );
		}

		$this->assertFalse( $path->has_protected_file( 'k' ) );
	}

	public function test_a_resource_is_refused(): void {
		$resource = fopen( 'php://memory', 'rb' );

		try {
			$this->expectException( \InvalidArgumentException::class );
			$this->path()->put_protected_file( 'k', array( $resource ) );
		} finally {
			fclose( $resource );
		}
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_empty_protected_names(): array {
		return array(
			'empty'      => array( '' ),
			'whitespace' => array( " \t\n" ),
		);
	}

	/**
	 * @dataProvider provide_empty_protected_names
	 */
	public function test_an_empty_protected_name_throws_whichever_method_is_called( string $name ): void {
		$path  = $this->path();
		$calls = array(
			'put'    => static fn () => $path->put_protected_file( $name, 1 ),
			'get'    => static fn () => $path->get_protected_file( $name ),
			'has'    => static fn () => $path->has_protected_file( $name ),
			'delete' => static fn () => $path->delete_protected_file( $name ),
		);

		foreach ( $calls as $method => $call ) {
			try {
				$call();
				$this->fail( "{$method}() accepted an empty name." );
			} catch ( \InvalidArgumentException $e ) {
				$this->assertStringContainsString( 'empty', $e->getMessage() );
			}
		}
	}

	public function test_a_write_that_fails_throws_and_leaves_nothing_behind(): void {
		$path   = $this->path();
		$target = $path->get_plugin_protected_dir() . '/' . md5( 'w' ) . '.php';

		// A directory where the file belongs: rename() onto it fails, even as root.
		wp_mkdir_p( $target );

		// PHP's own warning about the rename is caught here, so only the exception is checked.
		set_error_handler( static fn (): bool => true, E_WARNING );

		try {
			$path->put_protected_file( 'w', 1 );
			$this->fail( 'The failed write was not reported.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'Could not write protected file', $e->getMessage() );
		} finally {
			restore_error_handler();
		}

		$this->assertSame( array(), glob( $path->get_plugin_protected_dir() . '/.tmp-*' ) );
		$this->assertFalse( $path->has_protected_file( 'w' ) );
	}

	public function test_get_plugin_protected_dir_creates_a_folder_inside_with_a_guard_at_each_level(): void {
		$base = $this->path()->get_plugin_protected_dir();
		$dir  = $this->path()->get_plugin_protected_dir( 'logs/2026' );

		$this->assertSame( $base . '/logs/2026', $dir );
		$this->assertDirectoryExists( $dir );

		foreach ( array( $base . '/logs', $dir ) as $folder ) {
			$this->assertSame( "<?php\n// Silence is golden.\n", file_get_contents( $folder . '/index.php' ) );
		}
	}

	public function test_get_plugin_protected_dir_normalizes_the_folder_separators(): void {
		$base = $this->path()->get_plugin_protected_dir();

		$this->assertSame( $base . '/a/b', $this->path()->get_plugin_protected_dir( 'a\\b/' ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_escaping_folders(): array {
		return array(
			'parent'        => array( '../escape' ),
			'nested parent' => array( 'logs/../../escape' ),
			'absolute'      => array( '/tmp/escape' ),
			'drive letter'  => array( 'C:\\escape' ),
			'null byte'     => array( "logs\0" ),
		);
	}

	/**
	 * @dataProvider provide_escaping_folders
	 */
	public function test_get_plugin_protected_dir_refuses_a_folder_outside_it( string $folder ): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'must stay within the protected directory' );

		$this->path()->get_plugin_protected_dir( $folder );
	}

	public function test_make_dir_creates_missing_parents_and_accepts_an_existing_directory(): void {
		$dir = $this->content_folder() . '/a/b/c';

		$this->path()->make_dir( $dir );
		$this->path()->make_dir( $dir );

		$this->assertDirectoryExists( $dir );
	}

	public function test_make_dir_throws_when_a_file_is_in_the_way(): void {
		$this->path()->write_file( $this->content_folder() . '/taken', 'x' );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Could not create directory' );

		$this->path()->make_dir( $this->content_folder() . '/taken/sub' );
	}

	public function test_write_file_creates_the_directory_and_replaces_the_contents(): void {
		$file = $this->content_folder() . '/notes/today.txt';

		$this->path()->write_file( $file, 'first' );
		$this->path()->write_file( $file, 'second' );

		$this->assertSame( 'second', $this->path()->read_file( $file ) );
	}

	public function test_append_file_creates_the_file_and_adds_to_the_end(): void {
		$file = $this->content_folder() . '/logs/today.log';

		$this->path()->append_file( $file, "one\n" );
		$this->path()->append_file( $file, "two\n" );

		$this->assertSame( "one\ntwo\n", $this->path()->read_file( $file ) );
	}

	public function test_write_file_throws_when_the_file_cannot_be_written(): void {
		$dir = $this->content_folder() . '/a-directory';
		$this->path()->make_dir( $dir );

		// PHP's own warning about the write is caught here, so only the exception is checked.
		set_error_handler( static fn (): bool => true, E_WARNING );

		try {
			$this->expectException( \RuntimeException::class );
			$this->expectExceptionMessage( 'Could not write file' );

			$this->path()->write_file( $dir, 'x' );
		} finally {
			restore_error_handler();
		}
	}

	public function test_read_file_throws_for_a_missing_file(): void {
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Could not read file' );

		$this->path()->read_file( $this->content_folder() . '/missing.txt' );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_refused_file_paths(): array {
		return array(
			'empty'     => array( '' ),
			'relative'  => array( 'logs/today.log' ),
			'parent'    => array( WP_CONTENT_DIR . '/../escape.log' ),
			'null byte' => array( WP_CONTENT_DIR . "/x\0.log" ),
		);
	}

	/**
	 * @dataProvider provide_refused_file_paths
	 */
	public function test_the_file_methods_refuse_a_path_that_is_not_plain_and_absolute( string $file ): void {
		$path  = $this->path();
		$calls = array(
			'make_dir'    => static fn () => $path->make_dir( $file ),
			'write_file'  => static fn () => $path->write_file( $file, 'x' ),
			'append_file' => static fn () => $path->append_file( $file, 'x' ),
			'read_file'   => static fn () => $path->read_file( $file ),
		);

		foreach ( $calls as $method => $call ) {
			try {
				$call();
				$this->fail( "{$method}() accepted the path." );
			} catch ( \InvalidArgumentException $e ) {
				$this->assertStringContainsString( 'must be absolute', $e->getMessage() );
			}
		}

		$this->assertFileDoesNotExist( dirname( WP_CONTENT_DIR ) . '/escape.log' );
	}

	public function test_get_plugin_protected_dir_throws_when_it_cannot_be_created(): void {
		$target = $this->content_folder();

		$this->remove_dir( $target );
		file_put_contents( $target, 'not a directory' );

		try {
			$this->expectException( \RuntimeException::class );
			$this->path()->get_plugin_protected_dir();
		} finally {
			unlink( $target );
		}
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
