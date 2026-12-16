<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Modules;

use Zestry\WPToolkit\Modules\FileTransients;
use Zestry\WPToolkit\Modules\Path;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Values stored as encrypted files; with the files off there is no storage at all.
 *
 * Most tests force the availability decision through the module's own filter.
 */
final class FileTransientsTest extends TestCase {

	private const FILTER = 'zestry_test_file_transients_enabled';

	public function tear_down(): void {
		$store = $this->store( true );
		$store->flush();

		// cache/ sits in the private folder, which sits in the plugin's uploads folder.
		$plugin_folder = dirname( $store->get_folder(), 2 );
		$this->remove_dir( $plugin_folder );

		parent::tear_down();
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function provide_values(): array {
		return array(
			'nested array'    => array(
				array(
					'a' => array( 1, 2, array( 'x' => 'y' ) ),
					5   => 'five',
					'b' => array(),
				),
			),
			'quotes'          => array( "it's \"quoted\" \\ back" ),
			'php tags'        => array( '<?php echo 1; ?> ?> <?= $x ?>' ),
			'null bytes'      => array( "a\0b\0" ),
			'unicode'         => array( 'żółć 日本語 😀' ),
			'int'             => array( 42 ),
			'negative int'    => array( -7 ),
			'float'           => array( 1.5 ),
			'whole float'     => array( 2.0 ),
			'true'            => array( true ),
			'false'           => array( false ),
			'null'            => array( null ),
			'empty string'    => array( '' ),
			'heredoc breaker' => array( "\nEOT;\n" ),
			'int keys'        => array( array( 1 => 'a', 5 => 'b' ) ),
			'reversed keys'   => array( array( 1 => 'a', 0 => 'b' ) ),
			'empty array'     => array( array() ),
			'list'            => array( array( 'a', 'b' ) ),
			'float in array'  => array( array( 'x' => 1.0, 'y' => 0.1, 'z' => -0.0 ) ),
			'big float'       => array( 1.0e25 ),
			'max int'         => array( PHP_INT_MAX ),
			'slashes'         => array( 'a/b\\c' ),
			'empty key'       => array( array( '' => 1 ) ),
		);
	}

	public function test_the_filter_decides_and_is_named_for_the_slug(): void {
		$this->assertTrue( $this->store( true )->is_available() );
		$this->assertFalse( $this->store( false )->is_available() );
	}

	/**
	 * @dataProvider provide_values
	 */
	public function test_values_round_trip_exactly( mixed $value ): void {
		$store = $this->store( true );

		$store->set( 'k', $value, 0 );

		$this->assertSame( $value, $store->get( 'k', 'missing' ) );
		$this->assertTrue( $store->has( 'k' ) );
	}

	public function test_has_tells_a_stored_null_from_a_missing_key(): void {
		$store = $this->store( true );

		$this->assertFalse( $store->has( 'nope' ) );
		$this->assertSame( 'fb', $store->get( 'nope', 'fb' ) );

		$store->set( 'nothing', null, 0 );

		$this->assertTrue( $store->has( 'nothing' ) );
		$this->assertNull( $store->get( 'nothing', 'fb' ) );
	}

	public function test_delete_removes_a_value_and_ignores_a_missing_one(): void {
		$store = $this->store( true );
		$store->set( 'k', array( 1 ), 0 );
		$store->delete( 'k' );
		$store->delete( 'never-there' );

		$this->assertFalse( $store->has( 'k' ) );
	}

	public function test_flush_removes_every_value_but_keeps_the_guard(): void {
		$store = $this->store( true );
		$store->set( 'a', 1, 0 );
		$store->set( 'b', 2, 0 );
		$store->flush();

		$this->assertFalse( $store->has( 'a' ) );
		$this->assertFalse( $store->has( 'b' ) );
		$this->assertSame( array( $store->get_folder() . '/index.php' ), glob( $store->get_folder() . '/*.php' ) );
		$this->assertSame( array(), glob( $store->get_folder() . '/*.bin' ) );
	}

	public function test_a_negative_ttl_is_expired_and_reading_it_deletes_the_file(): void {
		$store = $this->store( true );
		$store->set( 'old', 'x', -10 );

		$this->assertFileExists( $store->get_file( 'old' ) );
		$this->assertFalse( $store->has( 'old' ) );
		$this->assertSame( 'fb', $store->get( 'old', 'fb' ) );
		$this->assertFileDoesNotExist( $store->get_file( 'old' ) );
	}

	public function test_a_future_expiry_is_kept_and_zero_never_expires(): void {
		$store = $this->store( true );
		$store->set( 'soon', 'x', 3600 );
		$store->set( 'never', 'y', 0 );

		$this->assertEqualsWithDelta( time() + 3600, $this->expiry_of( $store->get_file( 'soon' ) ), 5 );
		$this->assertSame( 0, $this->expiry_of( $store->get_file( 'never' ) ) );
		$this->assertSame( 'x', $store->get( 'soon' ) );
	}

	public function test_prune_deletes_expired_files_and_counts_them(): void {
		$store = $this->store( true );
		$store->set( 'a', 1, -5 );
		$store->set( 'b', 2, -5 );
		$store->set( 'keep', 3, 3600 );
		$store->set( 'forever', 4, 0 );

		$this->assertSame( 2, $store->prune() );
		$this->assertSame( 0, $store->prune() );
		$this->assertSame( 3, $store->get( 'keep' ) );
		$this->assertSame( 4, $store->get( 'forever' ) );
	}

	/**
	 * A key built from what a request sent would fill the disk.
	 */
	public function test_a_new_key_past_the_cap_is_not_stored(): void {
		$store = $this->store( true );
		$store->set( 'existing', 1, 0 );
		$this->fill_to_the_cap( $store, 0 );

		$this->setExpectedIncorrectUsage( FileTransients::class . '::set' );
		$store->set( 'one-more', 1, 0 );

		$this->assertFalse( $store->has( 'one-more' ) );

		$store->set( 'existing', 2, 0 );
		$this->assertSame( 2, $store->get( 'existing' ), 'A key already stored is still replaced.' );
	}

	public function test_expired_values_make_room_past_the_cap(): void {
		$store = $this->store( true );
		$store->set( 'kept', 1, 0 );
		$this->fill_to_the_cap( $store, 1 );

		$store->set( 'one-more', 1, 0 );

		$this->assertSame( 1, $store->get( 'one-more' ) );
	}

	public function test_prune_deletes_a_file_that_does_not_open(): void {
		$store = $this->store( true );
		$store->set( 'k', 1, 0 );
		file_put_contents( $store->get_folder() . '/junk-0123456789abcdef.bin', 'plain text, not sealed' );

		$this->assertSame( 1, $store->prune() );
		$this->assertFileDoesNotExist( $store->get_folder() . '/junk-0123456789abcdef.bin' );
		$this->assertSame( 1, $store->get( 'k' ) );
	}

	public function test_prune_deletes_php_files_left_by_the_old_format_but_keeps_the_guard(): void {
		$store = $this->store( true );
		$store->set( 'k', 1, 0 );
		file_put_contents( $store->get_folder() . '/old-0123456789abcdef.php', "<?php // Expires: 0\nreturn array( 'expires' => 0, 'value' => 1 );\n" );

		$this->assertSame( 1, $store->prune() );
		$this->assertFileExists( $store->get_folder() . '/index.php' );
		$this->assertFileDoesNotExist( $store->get_folder() . '/old-0123456789abcdef.php' );
		$this->assertSame( 1, $store->get( 'k' ) );
	}

	public function test_prune_deletes_a_temp_file_only_once_it_is_stale(): void {
		$store = $this->store( true );
		$store->set( 'k', 1, 0 );

		$stale = $store->get_folder() . '/.tmp-stale';
		$fresh = $store->get_folder() . '/.tmp-fresh';
		file_put_contents( $stale, 'half' );
		file_put_contents( $fresh, 'half' );
		touch( $stale, time() - 2 * HOUR_IN_SECONDS );

		$this->assertSame( 1, $store->prune() );
		$this->assertFileDoesNotExist( $stale );
		$this->assertFileExists( $fresh );
		$this->assertSame( 1, $store->get( 'k' ) );

		unlink( $fresh );
	}

	public function test_prune_runs_with_the_daily_cleanup_of_expired_transients(): void {
		$store = $this->store( true );

		$this->assertNotFalse( has_action( 'delete_expired_transients', array( $store, 'prune' ) ) );
	}

	public function test_an_object_or_a_closure_is_refused_and_not_stored(): void {
		$this->setExpectedIncorrectUsage( FileTransients::class . '::set' );

		$store = $this->store( true );
		$store->set( 'obj', new \stdClass(), 0 );
		$store->set(
			'nested',
			array(
				'a' => static function (): int {
					return 1;
				},
			), 0
		);

		$this->assertFalse( $store->has( 'obj' ) );
		$this->assertFalse( $store->has( 'nested' ) );
		$this->assertFileDoesNotExist( $store->get_file( 'obj' ) );
		$this->assertFileDoesNotExist( $store->get_file( 'nested' ) );
	}

	public function test_a_non_finite_float_and_bad_utf8_are_refused_with_the_notice(): void {
		$this->setExpectedIncorrectUsage( FileTransients::class . '::set' );

		$store = $this->store( true );
		$store->set( 'nan', NAN, 0 );
		$store->set( 'inf', array( 'a' => INF ), 0 );
		$store->set( 'utf8', "caf\xE9", 0 );
		$store->set( 'utf8-nested', array( "k\xE9" => 1 ), 0 );

		foreach ( array( 'nan', 'inf', 'utf8', 'utf8-nested' ) as $key ) {
			$this->assertFalse( $store->has( $key ), $key );
			$this->assertFileDoesNotExist( $store->get_file( $key ), $key );
		}
	}

	public function test_the_file_on_disk_does_not_show_the_value(): void {
		$store = $this->store( true );
		$store->set( 'k', 'a-readable-secret-value', 0 );

		$this->assertStringNotContainsString( 'a-readable-secret-value', (string) file_get_contents( $store->get_file( 'k' ) ) );
	}

	public function test_a_value_edited_after_writing_is_a_miss_and_is_deleted(): void {
		$store = $this->store( true );
		$store->set( 'k', 'original', 0 );
		$file = $store->get_file( 'k' );

		$body    = (string) file_get_contents( $file );
		$body[40] = chr( ord( $body[40] ) ^ 1 );
		file_put_contents( $file, $body );

		$this->assertSame( 'fb', $store->get( 'k', 'fb' ) );
		$this->assertFileDoesNotExist( $file );
	}

	public function test_a_file_sealed_for_one_key_copied_to_another_keys_name_is_a_miss(): void {
		$store = $this->store( true );
		$store->set( 'a', 'value of a', 0 );
		$store->set( 'b', 'value of b', 0 );

		copy( $store->get_file( 'a' ), $store->get_file( 'b' ) );

		$this->assertFalse( $store->has( 'b' ) );
		$this->assertFileDoesNotExist( $store->get_file( 'b' ) );
		$this->assertSame( 'value of a', $store->get( 'a' ) );
	}

	public function test_a_file_written_by_another_plugin_is_a_miss(): void {
		$store = $this->store( true );
		$store->set( 'k', 'x', 0 );

		$other = ( new \Zestry\WPToolkit\Kernel\Plugin( $this->plugin_dir . '/other-plugin.php', 'other-slug' ) )
			->declare_multiple( array( Path::class, FileTransients::class ) );
		$path  = $other->make( Path::class );

		// A perfectly formed payload, sealed with the other plugin's key.
		$this->put_payload( $other->make( FileTransients::class )->get_file( 'k' ), 'k', 0, 'theirs', $path );
		copy( $other->make( FileTransients::class )->get_file( 'k' ), $store->get_file( 'k' ) );

		$this->assertFalse( $store->has( 'k' ) );
		$this->assertFileDoesNotExist( $store->get_file( 'k' ) );

		$this->remove_dir( dirname( $other->make( FileTransients::class )->get_folder(), 2 ) );
	}

	public function test_an_unsealed_or_misshapen_file_is_a_miss_and_is_deleted(): void {
		$store = $this->store( true );

		$this->put_payload( $store->get_file( 'wrong-shape' ), 'wrong-shape', 0, 1 );
		$this->plugin->get( Path::class )->put_private_file( 'cache/' . basename( $store->get_file( 'wrong-shape' ) ), '{"key":"wrong-shape"}' );
		$this->plugin->get( Path::class )->put_private_file( 'cache/' . basename( $store->get_file( 'not-json' ) ), 'not json' );
		file_put_contents( $store->get_file( 'plain' ), '{"key":"plain","expires":0,"value":1}' );

		foreach ( array( 'wrong-shape', 'not-json', 'plain' ) as $key ) {
			$this->assertFalse( $store->has( $key ), $key );
			$this->assertFileDoesNotExist( $store->get_file( $key ), $key );
		}
	}

	public function test_a_php_file_in_the_folder_is_never_included(): void {
		$store = $this->store( true );
		$store->set( 'k', 'x', 0 );
		$GLOBALS['zestry_ft_ran'] = false;

		$bait = "<?php \$GLOBALS['zestry_ft_ran'] = true; return array( 'expires' => 0, 'value' => 'evil' );\n";

		// Where the old format kept it, and under the new name too.
		file_put_contents( preg_replace( '/\.bin$/', '.php', $store->get_file( 'k' ) ), $bait );
		file_put_contents( $store->get_file( 'bait' ), $bait );

		$this->assertSame( 'x', $store->get( 'k' ) );
		$this->assertFalse( $store->has( 'bait' ) );
		$store->prune();
		$store->flush();

		$this->assertFalse( $GLOBALS['zestry_ft_ran'] );
		unset( $GLOBALS['zestry_ft_ran'] );
	}

	public function test_the_file_name_is_stable_and_keeps_keys_that_read_alike_apart(): void {
		$store = $this->store( true );

		$this->assertSame( $store->get_file( 'Catalog/en' ), $store->get_file( 'Catalog/en' ) );
		$this->assertNotSame( $store->get_file( 'a b' ), $store->get_file( 'a-b' ) );
		$this->assertMatchesRegularExpression( '#/catalog-en-[0-9a-f]{16}\.bin$#', $store->get_file( 'Catalog/en' ) );
		$this->assertMatchesRegularExpression( '#/[0-9a-f]{16}\.bin$#', $store->get_file( '日本語' ) );
		$this->assertSame( dirname( $store->get_file( 'x' ) ), $store->get_folder() );

		$store->set( 'a b', 1, 0 );
		$store->set( 'a-b', 2, 0 );

		$this->assertSame( 1, $store->get( 'a b' ) );
		$this->assertSame( 2, $store->get( 'a-b' ) );
	}

	public function test_a_set_leaves_no_temp_file(): void {
		$store = $this->store( true );
		$store->set( 'g', array( 'x' => 1.0 ), 0 );

		$this->assertSame( array(), glob( $store->get_folder() . '/.tmp-*' ) );
		$this->assertSame( array( 'key' => 'g', 'expires' => 0, 'value' => array( 'x' => 1.0 ) ), $this->payload_of( $store->get_file( 'g' ) ) );
	}

	public function test_the_folder_is_inside_the_plugins_private_folder_in_uploads(): void {
		$store = $this->store( true );
		$store->set( 'x', 1, 0 );

		$this->assertSame(
			$this->plugin->get( Path::class )->get_plugin_private_dir() . '/cache',
			$store->get_folder()
		);
		$this->assertStringStartsWith( wp_upload_dir()['basedir'], $store->get_folder() );
		$this->assertFileExists( $store->get_folder() . '/index.php' );
		$this->assertFileExists( dirname( $store->get_folder() ) . '/.htaccess' );

		if ( is_multisite() ) {
			$here = $store->get_folder();
			$blog = self::factory()->blog->create();

			switch_to_blog( $blog );
			$other = $store->get_folder();
			restore_current_blog();

			$this->assertNotSame( $here, $other, 'Each site has its own uploads, so its own folder.' );
		}
	}

	public function test_files_on_writes_no_option_row(): void {
		global $wpdb;

		// The private folder's name is one option row per site, made once on
		// first use. Made here, so what is counted is the rows a value adds.
		$this->plugin->get( Path::class )->get_plugin_private_dir();

		$rows_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" );

		$store = $this->store( true );
		$store->set( 'p', 1, 0 );

		$this->assertTrue( $store->has( 'p' ) );
		$this->assertSame( $rows_before, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" ) );
	}

	public function test_files_off_stores_nothing_anywhere_and_says_why(): void {
		global $wpdb;

		// The private folder's name is one option row per site, made once on
		// first use. Made here, so what is counted is the rows a value adds.
		$this->plugin->get( Path::class )->get_plugin_private_dir();

		$rows_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" );
		$store       = $this->store( false );
		$store->set( 'q', 2, 0 );

		$this->assertFalse( $store->has( 'q' ) );
		$this->assertNotSame( '', $store->get_unavailable_reason() );
		$this->assertFileDoesNotExist( $store->get_file( 'q' ) );
		$this->assertSame( $rows_before, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" ) );
	}

	public function test_files_off_get_returns_the_fallback_and_has_is_false(): void {
		$this->store( true )->set( 'q', 2, 0 );

		$store = $this->store( false );

		$this->assertSame( 'fb', $store->get( 'q', 'fb' ) );
		$this->assertNull( $store->get( 'q' ) );
		$this->assertFalse( $store->has( 'q' ) );
	}

	public function test_the_reason_names_the_filter_when_the_filter_turned_them_off(): void {
		$store = $this->store( false );

		$this->assertStringContainsString( self::FILTER, $store->get_unavailable_reason() );
	}

	public function test_the_reason_is_empty_when_the_files_are_on(): void {
		$this->assertSame( '', $this->store( true )->get_unavailable_reason() );
	}

	public function test_a_write_that_fails_stores_nothing_and_leaves_nothing_behind(): void {
		$store = $this->store( true );
		$path  = $store->get_file( 'w' );

		// A directory where the file belongs: rename() onto it fails, even as root.
		wp_mkdir_p( $path );

		// PHP's own warning about the rename is not hidden: it is caught here and checked.
		$warnings = array();
		set_error_handler(
			static function ( int $level, string $message ) use ( &$warnings ): bool {
				$warnings[] = $message;

				return true;
			},
			E_WARNING
		);

		try {
			$store->set( 'w', 1, 0 );
		} finally {
			restore_error_handler();
		}

		$this->assertNotEmpty( $warnings );
		$this->assertStringContainsString( 'rename', $warnings[0] );
		$this->assertFalse( $store->has( 'w' ) );
		$this->assertFalse( is_file( $path ) );
		$this->assertSame( array(), glob( $store->get_folder() . '/.tmp-*' ) );

		rmdir( $path );
	}

	public function test_a_second_set_replaces_the_first(): void {
		$store = $this->store( true );
		$store->set( 'k', array( 'old' ), 0 );
		$store->set( 'k', array( 'new' ), 3600 );

		$this->assertSame( array( 'new' ), $store->get( 'k' ) );
		$this->assertSame( array( 'new' ), $this->store( true )->get( 'k' ), 'A fresh instance reads the same file.' );
	}

	public function test_the_decision_is_made_once_per_instance(): void {
		$store = $this->store( true );

		add_filter( self::FILTER, '__return_false' );

		try {
			$this->assertTrue( $store->is_available() );
			$store->set( 'k', 1, 0 );
			$this->assertSame( 1, $store->get( 'k' ) );
		} finally {
			remove_filter( self::FILTER, '__return_false' );
		}
	}

	public function test_the_filter_is_handed_what_the_module_found(): void {
		$seen = null;
		$spy  = static function ( bool $found ) use ( &$seen ): bool {
			$seen = $found;

			return $found;
		};

		add_filter( self::FILTER, $spy );

		try {
			$available = $this->plugin->make( FileTransients::class )->is_available();
		} finally {
			remove_filter( self::FILTER, $spy );
		}

		$this->assertTrue( $seen );
		$this->assertSame( $seen, $available );
	}

	public function test_long_keys_that_share_a_readable_part_stay_apart(): void {
		$store  = $this->store( true );
		$prefix = str_repeat( 'catalog-', 10 );

		$store->set( $prefix . 'en', 'en', 0 );
		$store->set( $prefix . 'fr', 'fr', 0 );

		$this->assertNotSame( $store->get_file( $prefix . 'en' ), $store->get_file( $prefix . 'fr' ) );
		$this->assertSame( 'en', $store->get( $prefix . 'en' ) );
		$this->assertSame( 'fr', $store->get( $prefix . 'fr' ) );
		$this->assertLessThanOrEqual( 40 + 1 + 16 + 4, strlen( basename( $store->get_file( $prefix . 'en' ) ) ) );
	}

	public function test_a_newline_inside_a_value_does_not_fool_prune(): void {
		$store = $this->store( true );
		$store->set( 'trap', "first\n0\n", -5 );
		$store->set( 'safe', "first\n1\n", 3600 );

		$this->assertSame( 1, $store->prune() );
		$this->assertFalse( $store->has( 'trap' ) );
		$this->assertSame( "first\n1\n", $store->get( 'safe' ) );
	}

	public function test_a_resource_and_a_deeply_nested_object_are_refused(): void {
		$this->setExpectedIncorrectUsage( FileTransients::class . '::set' );

		$store    = $this->store( true );
		$resource = fopen( 'php://memory', 'rb' );

		try {
			$store->set( 'res', $resource, 0 );
			$store->set( 'deep', array( 'a' => array( 'b' => array( 'c' => new \ArrayObject() ) ) ), 0 );
		} finally {
			fclose( $resource );
		}

		$this->assertFalse( $store->has( 'res' ) );
		$this->assertFalse( $store->has( 'deep' ) );
	}

	public function test_an_expiry_of_exactly_now_has_expired(): void {
		$store = $this->store( true );
		$store->set( 'now', 'x', 0 );

		// Rewritten to expire this second: the boundary counts as gone.
		$this->put_payload( $store->get_file( 'now' ), 'now', time(), 'x' );

		$this->assertFalse( $store->has( 'now' ) );
	}

	public function test_a_folder_that_cannot_be_created_breaks_nothing(): void {
		$blocker = $this->plugin->get( Path::class )->get_plugin_uploads_dir();

		if ( is_dir( $blocker ) ) {
			$this->remove_dir( $blocker );
		}

		wp_mkdir_p( dirname( $blocker ) );
		file_put_contents( $blocker, 'a file where the folder belongs' );

		try {
			$store = $this->store( true );
			$store->set( 'k', 1, 0 );

			$this->assertNull( $store->get( 'k' ) );
			$this->assertFalse( $store->has( 'k' ) );

			$store->delete( 'k' );
			$store->flush();
			$this->assertSame( 0, $store->prune() );

			// Unforced, the module finds no folder and turns the files off itself.
			$this->assertFalse( $this->plugin->make( FileTransients::class )->is_available() );
		} finally {
			unlink( $blocker );
		}
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_empty_keys(): array {
		return array(
			'empty'      => array( '' ),
			'whitespace' => array( " \t\n" ),
		);
	}

	/**
	 * @dataProvider provide_empty_keys
	 */
	public function test_an_empty_key_throws_whichever_method_is_called( string $key ): void {
		$store = $this->store( true );
		$calls = array(
			'get'      => static fn () => $store->get( $key ),
			'set'      => static fn () => $store->set( $key, 1, 0 ),
			'has'      => static fn () => $store->has( $key ),
			'delete'   => static fn () => $store->delete( $key ),
			'get_file' => static fn () => $store->get_file( $key ),
		);

		foreach ( $calls as $method => $call ) {
			try {
				$call();
				$this->fail( "{$method}() accepted an empty key." );
			} catch ( \InvalidArgumentException $e ) {
				$this->assertStringContainsString( 'empty', $e->getMessage() );
			}
		}
	}

	public function test_an_empty_key_throws_even_with_the_files_off(): void {
		$this->expectException( \InvalidArgumentException::class );

		$this->store( false )->set( '', 1, 0 );
	}

	public function test_remember_works_a_value_out_once_and_then_reads_the_file(): void {
		$store    = $this->store( true );
		$calls    = 0;
		$callback = static function () use ( &$calls ): array {
			++$calls;

			return array( 'items' => array( 1, 2, 3 ) );
		};

		$this->assertSame( array( 'items' => array( 1, 2, 3 ) ), $store->remember( 'index', $callback, 3600 ) );
		$this->assertSame( array( 'items' => array( 1, 2, 3 ) ), $store->remember( 'index', $callback, 3600 ) );
		$this->assertSame( 1, $calls );
		$this->assertFileExists( $store->get_file( 'index' ) );
		$this->assertEqualsWithDelta( time() + 3600, $this->expiry_of( $store->get_file( 'index' ) ), 5 );
	}

	public function test_remember_keeps_a_null_answer_rather_than_asking_again(): void {
		$store    = $this->store( true );
		$calls    = 0;
		$callback = static function () use ( &$calls ): mixed {
			++$calls;

			return null;
		};

		$store->remember( 'nothing', $callback, 0 );

		$this->assertNull( $store->remember( 'nothing', $callback, 0 ) );
		$this->assertSame( 1, $calls );
	}

	public function test_remember_works_it_out_again_once_expired(): void {
		$store = $this->store( true );
		$store->set( 'old', 'stale', -5 );

		$this->assertSame( 'fresh', $store->remember( 'old', static fn (): string => 'fresh', 3600 ) );
		$this->assertSame( 'fresh', $store->get( 'old' ) );
	}

	public function test_remember_with_the_files_off_works_it_out_every_time_and_writes_nothing(): void {
		$store    = $this->store( false );
		$calls    = 0;
		$callback = static function () use ( &$calls ): int {
			return ++$calls;
		};

		$this->assertSame( 1, $store->remember( 'k', $callback, 0 ) );
		$this->assertSame( 2, $store->remember( 'k', $callback, 0 ) );
		$this->assertFileDoesNotExist( $store->get_file( 'k' ) );
	}

	public function test_remember_returns_a_value_it_cannot_store_and_says_so(): void {
		$this->setExpectedIncorrectUsage( FileTransients::class . '::set' );

		$store = $this->store( true );
		$error = new \WP_Error( 'down', 'The remote is down.' );

		$this->assertSame( $error, $store->remember( 'k', static fn (): \WP_Error => $error, 0 ) );
		$this->assertFalse( $store->has( 'k' ) );
	}

	public function test_remember_stores_nothing_when_the_callback_throws(): void {
		$store = $this->store( true );

		try {
			$store->remember(
				'k',
				static function (): never {
					throw new \RuntimeException( 'The remote is down.' );
				}, 0
			);
			$this->fail( 'The exception was swallowed.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'The remote is down.', $e->getMessage() );
		}

		$this->assertFalse( $store->has( 'k' ) );
		$this->assertFileDoesNotExist( $store->get_file( 'k' ) );
	}

	public function test_remember_with_an_empty_key_throws_before_working_anything_out(): void {
		$called = false;

		try {
			$this->store( true )->remember(
				' ',
				static function () use ( &$called ): int {
					$called = true;

					return 1;
				}, 0
			);
			$this->fail( 'An empty key was accepted.' );
		} catch ( \InvalidArgumentException $e ) {
			$this->assertFalse( $called );
		}
	}

	/**
	 * A fresh module, its once-per-request decision forced one way.
	 */
	private function store( bool $available ): FileTransients {
		$force = static fn (): bool => $available;

		add_filter( self::FILTER, $force );

		$store = $this->plugin->make( FileTransients::class );
		$store->is_available();

		remove_filter( self::FILTER, $force );

		return $store;
	}

	/**
	 * The expiry inside a file, read the way the module reads it.
	 */
	private function expiry_of( string $file ): int {
		return $this->payload_of( $file )['expires'];
	}

	/**
	 * What a file holds once opened.
	 *
	 * @return array{key: string, expires: int, value: mixed}
	 */
	private function payload_of( string $file ): array {
		$json = $this->plugin->get( Path::class )->get_private_file( 'cache/' . basename( $file ) );

		return json_decode( (string) $json, true );
	}

	/**
	 * Write a payload where the module reads it, sealed as the module seals.
	 */
	private function put_payload( string $file, string $key, int $expires, mixed $value, ?Path $path = null ): void {
		( $path ?? $this->plugin->get( Path::class ) )->put_private_file(
			'cache/' . basename( $file ),
			(string) wp_json_encode(
				array(
					'key'     => $key,
					'expires' => $expires,
					'value'   => $value,
				)
			)
		);
	}

	/**
	 * Fill the folder with as many value files as it may hold.
	 *
	 * @param FileTransients $store   The store.
	 * @param int            $expires Their expiry.
	 * @return void
	 */
	private function fill_to_the_cap( FileTransients $store, int $expires ): void {
		$folder = $store->get_folder();
		$have   = count( glob( $folder . '/*.bin' ) );

		for ( $i = $have; $i < FileTransients::MAX_FILES; $i++ ) {
			$this->put_payload( $folder . '/filler-' . $i . '.bin', 'filler-' . $i, $expires, 1 );
		}
	}
}
