<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Core;

use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Exceptions\ModuleException;
use Zestry\WPToolkit\Kernel\Layers;
use Zestry\WPToolkit\Kernel\Traits\WithFolderWalker;
use Zestry\WPToolkit\Modules\AdminPages\AdminPages;
use Zestry\WPToolkit\Modules\Ajax\Ajax;
use Zestry\WPToolkit\Modules\CLI\CLI;
use Zestry\WPToolkit\Modules\Cron\Cron;
use Zestry\WPToolkit\Modules\Fields\Fields;
use Zestry\WPToolkit\Modules\Fields\MetaType;
use Zestry\WPToolkit\Modules\IconsLibrary\IconsLibrary;
use Zestry\WPToolkit\Modules\MetaBoxes\MetaBoxes;
use Zestry\WPToolkit\Modules\Migrations\Migrations;
use Zestry\WPToolkit\Modules\PostTypes\PostTypes;
use Zestry\WPToolkit\Modules\Queue\Queue;
use Zestry\WPToolkit\Modules\SiteHealth\SiteHealth;
use Zestry\WPToolkit\Modules\Views;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Layers at their edges: malformed configs, folders, timing, the combining rules
 * in unusual orders, and each discovery module reading across layers.
 *
 * @covers \Zestry\WPToolkit\Kernel\Layers
 * @covers \Zestry\WPToolkit\Kernel\Layer
 */
final class LayerEdgeCasesTest extends TestCase {

	/**
	 * Folders made outside the plugin, removed after the test.
	 *
	 * @var string[]
	 */
	private array $outside_dirs = array();

	public function tear_down(): void {
		foreach ( $this->outside_dirs as $dir ) {
			$this->remove_dir( $dir );
		}

		unset( $GLOBALS['zestry_edge_log'] );
		$GLOBALS['admin_page_hooks'] = array();
		set_current_screen( 'front' );
		\WP_CLI::reset();

		parent::tear_down();
	}

	// ------------------------------------------------------------------
	// The config: every malformed entry is refused, naming what is wrong.
	// ------------------------------------------------------------------

	/**
	 * @dataProvider provide_refused_configs
	 *
	 * @param array<array-key, mixed>|string $config  What the config closure returns.
	 * @param string                         $message A part of the refusal.
	 */
	public function test_a_malformed_config_is_refused( $config, string $message ): void {
		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'The layer "extras" was not applied.' );
		$this->expectExceptionMessage( $message );

		$this->apply_extras( static fn () => $config );
	}

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function provide_refused_configs(): array {
		return array(
			'not an array'                  => array( 'paths', 'returned string, not an array' ),
			'an unknown group'              => array( array( 'routes' => array() ), 'The keys are `paths` and `modules`' ),
			'a group that is not an array'  => array( array( 'paths' => 'x' ), 'The config key `paths` holds string' ),
			'an unknown intent'             => array( array( 'paths' => array( 'replace' => array() ) ), 'The keys under `paths` are `override` and `remove`' ),
			'a list that is not an array'   => array( array( 'paths' => array( 'remove' => 'a.php' ) ), '`paths.remove` holds string, not an array' ),
			'a path that is not a string'   => array( array( 'paths' => array( 'remove' => array( 7 ) ) ), '`paths.remove` holds int, not a string' ),
			'an empty path'                 => array( array( 'paths' => array( 'remove' => array( '' ) ) ), '`paths.remove` holds an empty path or class name' ),
			'a path of slashes only'        => array( array( 'paths' => array( 'remove' => array( '//' ) ) ), 'holds an empty path or class name' ),
			'an empty class'                => array( array( 'modules' => array( 'remove' => array( '' ) ) ), '`modules.remove` holds an empty path or class name' ),
			'a leading slash'               => array( array( 'paths' => array( 'remove' => array( '/resources/a.php' ) ) ), 'without a leading slash' ),
			'a leading backslash'           => array( array( 'paths' => array( 'remove' => array( '\\resources\\a.php' ) ) ), 'without a leading slash' ),
			'a parent segment'              => array( array( 'paths' => array( 'remove' => array( 'resources/../a.php' ) ) ), 'cannot leave the folder of the plugin' ),
			'a parent segment by backslash' => array( array( 'paths' => array( 'remove' => array( 'resources\\..\\a.php' ) ) ), 'cannot leave the folder of the plugin' ),
			'a dot segment'                 => array( array( 'paths' => array( 'remove' => array( './resources/a.php' ) ) ), 'without `.` segments or doubled slashes' ),
			'a doubled slash'               => array( array( 'paths' => array( 'remove' => array( 'resources//a.php' ) ) ), 'without `.` segments or doubled slashes' ),
			'a path under src'              => array( array( 'paths' => array( 'remove' => array( 'src/entries/welcome' ) ) ), 'a release has no `src/`' ),
			'src by backslash'              => array( array( 'paths' => array( 'remove' => array( 'src\\entries\\welcome' ) ) ), 'a release has no `src/`' ),
			'src itself'                    => array( array( 'paths' => array( 'remove' => array( 'src' ) ) ), 'a release has no `src/`' ),
			'a module override as a list'   => array( array( 'modules' => array( 'override' => array( 'Acme\\Compiler' ) ) ), 'must map a class to the class replacing it' ),
			'a path both overridden and removed' => array(
				array(
					'paths' => array(
						'override' => array( 'resources/a.php' ),
						'remove'   => array( 'resources\\a.php' ),
					),
				),
				'lists `resources/a.php` under both `override` and `remove`',
			),
			'a module both overridden and removed' => array(
				array(
					'modules' => array(
						'override' => array( 'Acme\\Compiler' => 'Acme\\ExtendedCompiler' ),
						'remove'   => array( '\\Acme\\Compiler' ),
					),
				),
				'lists `Acme\\Compiler` under both `override` and `remove`',
			),
		);
	}

	/**
	 * Only a leading `src` segment is the source folder: `srcset/` is a folder like any other.
	 */
	public function test_a_folder_whose_name_starts_with_src_is_not_refused(): void {
		$this->write_plugin_file( 'srcset/a.php', '<?php' );
		$this->write_plugin_file( 'extras/srcset/a.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'override' => array( 'srcset/a.php' ) ) ) );

		$this->assertSame( $this->plugin_dir . '/extras/srcset/a.php', $layers->locate( 'srcset/a.php' ) );
	}

	/**
	 * A trailing slash on a file is the same file.
	 */
	public function test_a_trailing_slash_on_a_listed_path_is_dropped(): void {
		$this->write_plugin_file( 'resources/actions/a.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/actions/a.php/' ) ) ) );

		$this->assertSame( array(), $layers->find_files( 'resources/actions' ) );
	}

	public function test_an_empty_config_applies_the_layer(): void {
		$this->write_plugin_file( 'extras/resources/actions/a.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array() );

		$this->assertSame( array( 'a.php' ), array_keys( $layers->find_files( 'resources/actions' ) ) );
	}

	public function test_a_layer_without_a_config_closure_applies(): void {
		mkdir( $this->plugin_dir . '/extras' );

		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras' )->run();

		$this->assertTrue( $this->plugin->has_layer( 'extras' ) );
	}

	/**
	 * A zip without the folder: the closure naming the layer's classes never runs.
	 */
	public function test_the_config_closure_does_not_run_when_the_folder_is_missing(): void {
		$GLOBALS['zestry_edge_log'] = array();

		$this->plugin->add_layer(
			'extras',
			$this->plugin_dir . '/extras',
			static function (): array {
				$GLOBALS['zestry_edge_log'][] = 'called';

				return array();
			}
		)->run();

		$this->assertSame( array(), $GLOBALS['zestry_edge_log'] );
	}

	public function test_the_config_closure_of_a_second_layer_with_one_name_does_not_run(): void {
		$GLOBALS['zestry_edge_log'] = array();
		mkdir( $this->plugin_dir . '/extras' );
		$other = $this->make_outside_dir();

		$this->plugin
			->add_layer( 'extras', $this->plugin_dir . '/extras' )
			->add_layer(
				'extras',
				$other,
				static function (): array {
					$GLOBALS['zestry_edge_log'][] = 'called';

					return array();
				}
			);

		$this->turn_off_plugin_debug();
		$this->plugin->run();

		$this->assertSame( array(), $GLOBALS['zestry_edge_log'] );
		$this->assertSame( $this->plugin_dir . '/extras', $this->plugin->get_layers()->get_applied()['extras']->get_dir() );
	}

	// ------------------------------------------------------------------
	// Names and folders.
	// ------------------------------------------------------------------

	/**
	 * @dataProvider provide_invalid_layer_names
	 *
	 * @param string $name The name.
	 */
	public function test_an_invalid_layer_name_throws( string $name ): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'is not valid' );

		$this->plugin->add_layer( $name, $this->plugin_dir . '/extras' );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provide_invalid_layer_names(): array {
		return array(
			'a capital'          => array( 'Extras' ),
			'an underscore'      => array( 'bad_x' ),
			'a leading digit'    => array( '9pro' ),
			'a doubled dash'     => array( 'extras--x' ),
			'a trailing dash'    => array( 'extras-' ),
			'a dot'              => array( 'extras.x' ),
			'a slash'            => array( 'extras/x' ),
			'empty'              => array( '' ),
		);
	}

	public function test_a_name_with_single_dashes_and_digits_is_valid(): void {
		mkdir( $this->plugin_dir . '/extras' );

		$this->plugin->add_layer( 'extras-2', $this->plugin_dir . '/extras' )->run();

		$this->assertTrue( $this->plugin->has_layer( 'extras-2' ) );
	}

	/**
	 * A relative folder would be read from whatever directory the request runs in.
	 */
	public function test_a_relative_folder_throws(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'The folder "extras" of the layer "extras" is not an absolute path.' );

		$this->plugin->add_layer( 'extras', 'extras' );
	}

	public function test_a_folder_with_a_trailing_slash_is_the_same_folder(): void {
		$this->write_plugin_file( 'extras/resources/actions/a.php', '<?php' );

		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras/' )->run();

		$this->assertSame(
			array( 'a.php' => $this->plugin_dir . '/extras/resources/actions/a.php' ),
			$this->plugin->get_layers()->find_files( 'resources/actions' )
		);
	}

	public function test_a_layer_in_the_plugins_own_folder_is_refused_in_debug_mode(): void {
		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'Its folder is the folder of the layer `base` too.' );

		$this->plugin->add_layer( 'extras', $this->plugin_dir )->run();
	}

	public function test_two_layers_in_one_folder_are_refused_in_debug_mode(): void {
		mkdir( $this->plugin_dir . '/extras' );

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'The layer "copy" was not applied. Its folder is the folder of the layer `extras` too.' );

		$this->plugin
			->add_layer( 'extras', $this->plugin_dir . '/extras' )
			->add_layer( 'copy', $this->plugin_dir . '/extras/' )
			->run();
	}

	/**
	 * Without debug mode the folder check is skipped, and the first shared file throws instead.
	 */
	public function test_two_layers_in_one_folder_collide_on_a_file_without_debug_mode(): void {
		$this->write_plugin_file( 'extras/resources/actions/a.php', '<?php' );
		$this->turn_off_plugin_debug();

		$this->plugin
			->add_layer( 'extras', $this->plugin_dir . '/extras' )
			->add_layer( 'copy', $this->plugin_dir . '/extras' )
			->run();

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'Two layers have the file resources/actions/a.php' );

		$this->plugin->get_layers()->find_files( 'resources/actions' );
	}

	/**
	 * An add-on that cannot apply throws in debug mode, as every add-on refusal does.
	 */
	public function test_an_add_on_in_another_add_ons_folder_throws_in_debug_mode(): void {
		$addon = $this->make_outside_dir();

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'The layer "seo-copy" was not applied. Its folder is the folder of the layer `seo` too.' );

		$this->plugin->add_layer( 'seo', $addon )->add_layer( 'seo-copy', $addon )->run();
	}

	// ------------------------------------------------------------------
	// When files may be looked up.
	// ------------------------------------------------------------------

	public function test_a_lookup_before_the_layers_apply_throws(): void {
		mkdir( $this->plugin_dir . '/extras' );
		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras' );

		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( 'A file was looked up before the layers applied' );

		$this->plugin->get_layers()->find_files( 'resources/actions' );
	}

	/**
	 * @dataProvider provide_lookups
	 *
	 * @param string $method The Layers method.
	 */
	public function test_every_lookup_refuses_to_run_before_the_layers_apply( string $method ): void {
		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras' );

		$this->expectException( \LogicException::class );

		$this->plugin->get_layers()->{$method}( 'resources/a.php' );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provide_lookups(): array {
		return array(
			'get_paths'  => array( 'get_paths' ),
			'find_files' => array( 'find_files' ),
			'locate'     => array( 'locate' ),
			'locate_all' => array( 'locate_all' ),
		);
	}

	/**
	 * With no layer added, there is nothing to miss.
	 */
	public function test_a_lookup_before_run_without_layers_reads_the_plugin(): void {
		$this->write_plugin_file( 'resources/actions/a.php', '<?php' );

		$this->assertSame( array( 'a.php' ), array_keys( $this->plugin->get_layers()->find_files( 'resources/actions' ) ) );
	}

	/**
	 * A layer whose folder is missing still counts as added: whether it applies is decided on start.
	 */
	public function test_a_lookup_before_run_throws_even_when_the_layer_folder_is_missing(): void {
		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras' );

		$this->expectException( \LogicException::class );

		$this->plugin->get_layers()->locate( 'resources/a.php' );
	}

	public function test_a_lookup_from_before_run_throws(): void {
		mkdir( $this->plugin_dir . '/extras' );
		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras' );

		$plugin = $this->plugin;
		add_action(
			$plugin->get_before_run_hook(),
			static function () use ( $plugin ): void {
				$plugin->get_layers()->find_files( 'resources/actions' );
			}
		);

		$this->expectException( \LogicException::class );

		$plugin->run();
	}

	/**
	 * A module built before run() must not read its files then, or it would miss the layers.
	 */
	public function test_a_view_rendered_before_the_layers_apply_throws(): void {
		$this->write_plugin_file( 'resources/views/card.php', '<?php echo "card";' );
		mkdir( $this->plugin_dir . '/extras' );
		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras' );

		$views = $this->plugin->get( Views::class );

		$this->expectException( \LogicException::class );

		$views->get( 'card' );
	}

	public function test_the_lookups_see_the_layer_once_it_applies(): void {
		$this->write_plugin_file( 'extras/resources/actions/a.php', '<?php' );

		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras' )->run();

		$this->assertSame( array( 'a.php' ), array_keys( $this->plugin->get_layers()->find_files( 'resources/actions' ) ) );
	}

	/**
	 * A refused add-on still counts as handled, so lookups work after start.
	 */
	public function test_the_lookups_work_after_every_layer_was_skipped(): void {
		$this->write_plugin_file( 'resources/actions/a.php', '<?php' );
		$addon = $this->make_outside_dir();
		$this->write_file( $addon . '/resources/actions/b.php', '<?php' );
		$this->set_plugin_version( '2.1.0' );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'seo', $addon, null, '99.0' )->run();

		$this->assertSame( array( 'a.php' ), array_keys( $this->plugin->get_layers()->find_files( 'resources/actions' ) ) );
	}

	// ------------------------------------------------------------------
	// The walk inside each layer.
	// ------------------------------------------------------------------

	public function test_a_layers_private_files_and_folders_are_skipped(): void {
		$this->write_plugin_file( 'extras/resources/actions/a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/actions/-draft.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/actions/.hidden.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/actions/-off/b.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/actions/.off/c.php', '<?php' );

		$layers = $this->apply_extras();

		$this->assertSame( array( 'a.php' ), array_keys( $layers->find_files( 'resources/actions' ) ) );
	}

	public function test_a_layers_files_follow_the_depth_asked_for(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/b.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/deep/c.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/deep/deeper/d.php', '<?php' );

		$layers = $this->apply_extras();

		$this->assertSame( array( 'a.php', 'b.php' ), array_keys( $layers->find_files( 'resources/x', array( 'php' ), 1 ) ) );
		$this->assertSame( array( 'a.php', 'b.php', 'deep/c.php' ), array_keys( $layers->find_files( 'resources/x', array( 'php' ), 2 ) ) );
		$this->assertSame( array( 'a.php', 'b.php', 'deep/c.php', 'deep/deeper/d.php' ), array_keys( $layers->find_files( 'resources/x' ) ) );
	}

	public function test_a_layers_files_follow_the_extensions_asked_for(): void {
		$this->write_plugin_file( 'resources/icons/a.svg', '<svg/>' );
		$this->write_plugin_file( 'extras/resources/icons/b.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/icons/c.txt', 'x' );

		$layers = $this->apply_extras();

		$this->assertSame( array( 'a.svg', 'b.php' ), array_keys( $layers->find_files( 'resources/icons', array( 'php', 'svg' ) ) ) );
		$this->assertSame( array( 'b.php' ), array_keys( $layers->find_files( 'resources/icons' ) ) );
	}

	/**
	 * The combined order is exactly what one folder holding every file would give.
	 */
	public function test_the_combined_order_matches_one_folders_walk(): void {
		$base = array( '10.php', 'a.php', 'a/b.php', 'B.php', '_meta.php' );
		$extras  = array( '9.php', 'a-b.php', 'A.php', 'a/a.php', 'b/z.php' );

		foreach ( $base as $file ) {
			$this->write_plugin_file( 'resources/x/' . $file, '<?php' );
			$this->write_plugin_file( 'all/' . $file, '<?php' );
		}

		foreach ( $extras as $file ) {
			$this->write_plugin_file( 'extras/resources/x/' . $file, '<?php' );
			$this->write_plugin_file( 'all/' . $file, '<?php' );
		}

		$walker = new class() {
			use WithFolderWalker {
				walk_folder as public;
			}
		};

		$this->assertSame( $walker->walk_folder( $this->plugin_dir . '/all' ), array_keys( $this->apply_extras()->find_files( 'resources/x' ) ) );
	}

	/**
	 * A key PHP would read as a number stays the file's name.
	 */
	public function test_a_file_named_with_digits_keeps_a_string_key(): void {
		$this->write_plugin_file( 'extras/resources/x/123.php', '<?php' );

		$files = $this->apply_extras()->find_files( 'resources/x' );

		$this->assertSame( array( '123.php' ), array_keys( $files ) );
	}

	public function test_a_folder_named_like_a_file_in_a_layer_throws_in_debug_mode(): void {
		mkdir( $this->plugin_dir . '/extras/resources/actions/oops.php', 0777, true );

		$layers = $this->apply_extras();

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'is a folder, but its name ends like a file' );

		$layers->find_files( 'resources/actions' );
	}

	public function test_a_folder_named_like_a_file_is_not_checked_without_debug_mode(): void {
		mkdir( $this->plugin_dir . '/extras/resources/actions/oops.php', 0777, true );
		$this->turn_off_plugin_debug();

		$this->assertSame( array( 'oops.php' ), array_keys( $this->apply_extras()->find_files( 'resources/actions' ) ) );
	}

	/**
	 * @dataProvider provide_escaping_folders
	 *
	 * @param string $dir The folder asked for.
	 */
	public function test_a_folder_leaving_the_plugin_throws( string $dir ): void {
		$layers = $this->apply_extras();

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'Resource path must stay within the plugin directory.' );

		$layers->find_files( $dir );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provide_escaping_folders(): array {
		return array(
			'a parent'              => array( '..' ),
			'a parent inside'       => array( 'resources/../../x' ),
			'a parent by backslash' => array( 'resources\\..\\..\\x' ),
			'a NUL byte'            => array( "resources/x\0" ),
		);
	}

	public function test_get_paths_without_a_path_lists_each_layers_folder(): void {
		$this->assertSame(
			array(
				'base' => $this->plugin_dir,
				'extras'  => $this->plugin_dir . '/extras',
			),
			$this->apply_extras()->get_paths()
		);
	}

	public function test_a_path_with_backslashes_and_outer_slashes_reads_as_one(): void {
		$this->write_plugin_file( 'extras/resources/x/a.php', '<?php' );

		$layers = $this->apply_extras();

		$this->assertSame( $this->plugin_dir . '/extras/resources/x/a.php', $layers->locate( '/resources\\x\\a.php' ) );
		$this->assertSame( array( 'a.php' ), array_keys( $layers->find_files( '\\resources\\x\\' ) ) );
	}

	// ------------------------------------------------------------------
	// The combining rules, in unusual orders.
	// ------------------------------------------------------------------

	/**
	 * Removed is gone. A later layer adding the file again is a new file, not a replacement.
	 */
	public function test_a_later_layer_may_add_a_file_an_earlier_one_removed(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'second/resources/x/a.php', '<?php' );

		$layers = $this->apply_two(
			array( 'remove' => array( 'resources/x/a.php' ) ),
			array()
		);

		$this->assertSame( array( 'a.php' => $this->plugin_dir . '/second/resources/x/a.php' ), $layers->find_files( 'resources/x' ) );
	}

	public function test_removing_a_file_an_earlier_layer_removed_throws(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );

		$layers = $this->apply_two(
			array( 'remove' => array( 'resources/x/a.php' ) ),
			array( 'remove' => array( 'resources/x/a.php' ) )
		);

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'The layer `second` lists resources/x/a.php under `paths.remove`, but no earlier layer has that file.' );

		$layers->find_files( 'resources/x' );
	}

	public function test_overriding_a_file_an_earlier_layer_removed_throws(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'second/resources/x/a.php', '<?php' );

		$layers = $this->apply_two(
			array( 'remove' => array( 'resources/x/a.php' ) ),
			array( 'override' => array( 'resources/x/a.php' ) )
		);

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'The layer `second` lists resources/x/a.php under `paths.override`, but no earlier layer has that file.' );

		$layers->find_files( 'resources/x' );
	}

	/**
	 * The file to replace may come from any earlier layer, not only the plugin.
	 */
	public function test_a_layer_overrides_a_file_only_an_earlier_layer_has(): void {
		$this->write_plugin_file( 'extras/resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'second/resources/x/a.php', '<?php' );

		$layers = $this->apply_two( array(), array( 'override' => array( 'resources/x/a.php' ) ) );

		$this->assertSame( array( 'a.php' => $this->plugin_dir . '/second/resources/x/a.php' ), $layers->find_files( 'resources/x' ) );
	}

	public function test_a_layer_removes_a_file_only_an_earlier_layer_has(): void {
		$this->write_plugin_file( 'extras/resources/x/a.php', '<?php' );
		mkdir( $this->plugin_dir . '/second' );

		$layers = $this->apply_two( array(), array( 'remove' => array( 'resources/x/a.php' ) ) );

		$this->assertSame( array(), $layers->find_files( 'resources/x' ) );
	}

	/**
	 * Priority, not call order, decides which override is last.
	 */
	public function test_the_higher_priority_override_wins_whatever_the_call_order(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'second/resources/x/a.php', '<?php' );

		$override = static fn (): array => array( 'paths' => array( 'override' => array( 'resources/x/a.php' ) ) );

		$this->plugin
			->add_layer( 'extras', $this->plugin_dir . '/extras', $override, priority: 20 )
			->add_layer( 'second', $this->plugin_dir . '/second', $override, priority: 5 )
			->run();

		$this->assertSame( array( 'base', 'second', 'extras' ), array_keys( $this->plugin->get_layers()->get_applied() ) );
		$this->assertSame( $this->plugin_dir . '/extras/resources/x/a.php', $this->plugin->get_layers()->locate( 'resources/x/a.php' ) );
	}

	/**
	 * Two layers adding one new file: neither replaces the other, so the second throws.
	 */
	public function test_two_layers_adding_one_new_file_collide(): void {
		$this->write_plugin_file( 'extras/resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'second/resources/x/a.php', '<?php' );

		$layers = $this->apply_two( array(), array() );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage(
			sprintf(
				'Two layers have the file resources/x/a.php: %1$s/extras/resources/x/a.php and %1$s/second/resources/x/a.php. To use the second, list resources/x/a.php under `paths.override` in the layer `second`.',
				$this->plugin_dir
			)
		);

		$layers->find_files( 'resources/x' );
	}

	/**
	 * A collision is a collision even when one copy switches itself off: hiding takes `remove`.
	 */
	public function test_a_file_in_two_layers_collides_whatever_it_returns(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php return false;' );
		$this->write_plugin_file( 'extras/resources/x/a.php', '<?php' );

		$this->expectException( DiscoveryException::class );

		$this->apply_extras()->find_files( 'resources/x' );
	}

	public function test_removing_a_private_file_throws_as_the_walk_never_sees_it(): void {
		$this->write_plugin_file( 'resources/x/-draft.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/-draft.php' ) ) ) );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'no earlier layer has that file' );

		$layers->find_files( 'resources/x' );
	}

	/**
	 * Paths compare as written, so a wrong case is a misspelling that is reported.
	 */
	public function test_a_listed_path_in_another_case_is_reported(): void {
		$this->write_plugin_file( 'resources/x/Account.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/account.php' ) ) ) );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'resources/x/account.php under `paths.remove`, but no earlier layer has that file' );

		$layers->find_files( 'resources/x' );
	}

	/**
	 * `resources/x-old/` starts with `resources/x` but is another folder.
	 */
	public function test_a_listed_path_in_a_sibling_folder_is_left_to_its_own_walk(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x-old/a.php' ) ) ) );

		$this->assertSame( array( 'a.php' ), array_keys( $layers->find_files( 'resources/x' ) ) );
	}

	// ------------------------------------------------------------------
	// An entry may name a folder.
	// ------------------------------------------------------------------

	public function test_removing_a_folder_hides_every_file_in_it(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'resources/x/welcome/b.php', '<?php' );
		$this->write_plugin_file( 'resources/x/welcome/deep/c.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/welcome' ) ) ) );

		$this->assertSame( array( 'a.php' ), array_keys( $layers->find_files( 'resources/x' ) ) );
		$this->assertNull( $layers->locate( 'resources/x/welcome/b.php' ) );
		$this->assertSame( array(), $layers->locate_all( 'resources/x/welcome/deep/c.php' ) );
	}

	/**
	 * `welcome` is a folder, so the entry does not reach `welcome-old.php` beside it.
	 */
	public function test_a_folder_entry_does_not_reach_a_sibling_sharing_its_prefix(): void {
		$this->write_plugin_file( 'resources/x/welcome/a.php', '<?php' );
		$this->write_plugin_file( 'resources/x/welcome-old.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/welcome' ) ) ) );

		$this->assertSame( array( 'welcome-old.php' ), array_keys( $layers->find_files( 'resources/x' ) ) );
	}

	public function test_removing_a_folder_the_layer_has_a_file_in_throws(): void {
		$this->write_plugin_file( 'resources/x/welcome/a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/welcome/b.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/welcome' ) ) ) );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'The layer `extras` lists resources/x/welcome under `paths.remove`, but the layer has its own file resources/x/welcome/b.php in it.' );

		$layers->find_files( 'resources/x' );
	}

	/**
	 * A folder only a later layer fills was not removed by this one.
	 */
	public function test_removing_a_folder_no_earlier_layer_fills_throws(): void {
		$this->write_plugin_file( 'second/resources/x/welcome/a.php', '<?php' );

		$layers = $this->apply_two( array( 'remove' => array( 'resources/x/welcome' ) ), array() );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'lists resources/x/welcome under `paths.remove`, but no earlier layer has a file in that folder.' );

		$layers->find_files( 'resources/x' );
	}

	/**
	 * A folder no layer has is not found by any walk, so nothing reports it.
	 */
	public function test_a_folder_entry_no_layer_has_is_not_checked(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/upsel' ) ) ) );

		$this->assertSame( array( 'a.php' ), array_keys( $layers->find_files( 'resources/x' ) ) );
	}

	/**
	 * Overriding a folder replaces it whole: the earlier layer's files there are gone.
	 */
	public function test_overriding_a_folder_replaces_it_whole(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'resources/x/account/old.php', '<?php' );
		$this->write_plugin_file( 'resources/x/account/shared.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/account/shared.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/account/new.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'override' => array( 'resources/x/account' ) ) ) );

		$this->assertSame(
			array(
				'a.php'              => $this->plugin_dir . '/resources/x/a.php',
				'account/new.php'    => $this->plugin_dir . '/extras/resources/x/account/new.php',
				'account/shared.php' => $this->plugin_dir . '/extras/resources/x/account/shared.php',
			),
			$layers->find_files( 'resources/x' )
		);
	}

	public function test_overriding_a_folder_drops_a_file_only_the_earlier_layer_has_for_locate_too(): void {
		$this->write_plugin_file( 'resources/x/account/old.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/account/new.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'override' => array( 'resources/x/account' ) ) ) );

		$this->assertNull( $layers->locate( 'resources/x/account/old.php' ) );
		$this->assertSame( $this->plugin_dir . '/extras/resources/x/account/new.php', $layers->locate( 'resources/x/account/new.php' ) );
		$this->assertSame( array(), $layers->locate_all( 'resources/x/account/old.php' ) );
	}

	public function test_overriding_a_folder_the_layer_has_no_file_in_throws(): void {
		$this->write_plugin_file( 'resources/x/account/old.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'override' => array( 'resources/x/account' ) ) ) );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'lists resources/x/account under `paths.override`, but the layer has no file in that folder.' );

		$layers->find_files( 'resources/x' );
	}

	public function test_overriding_a_folder_no_earlier_layer_fills_throws(): void {
		$this->write_plugin_file( 'extras/resources/x/account/new.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'override' => array( 'resources/x/account' ) ) ) );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'lists resources/x/account under `paths.override`, but no earlier layer has a file in that folder.' );

		$layers->find_files( 'resources/x' );
	}

	/**
	 * A folder entry around the folder walked acts on it, and is judged by a walk of its own.
	 */
	public function test_a_folder_entry_around_the_walked_folder_acts_but_is_not_judged(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'resources/y/b.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'override' => array( 'resources' ) ) ) );

		// The layer has no file under resources/, but this walk sees only resources/y.
		$this->assertSame( array(), $layers->find_files( 'resources/y' ) );
	}

	public function test_removing_the_walked_folder_itself_hides_all_of_it(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'resources/x/sub/b.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x' ) ) ) );

		$this->assertSame( array(), $layers->find_files( 'resources/x' ) );
		$this->assertSame( array(), $layers->find_files( 'resources/x/sub' ) );
	}

	/**
	 * A file entry and a folder entry in one list both apply.
	 */
	public function test_a_file_entry_inside_a_removed_folder_is_still_its_own_entry(): void {
		$this->write_plugin_file( 'resources/x/sub/a.php', '<?php' );

		$layers = $this->apply_extras(
			static fn (): array => array(
				'paths' => array( 'remove' => array( 'resources/x/sub', 'resources/x/sub/a.php' ) ),
			)
		);

		$this->assertSame( array(), $layers->find_files( 'resources/x' ) );
	}

	public function test_a_removed_view_folder_hides_its_views(): void {
		$this->write_plugin_file( 'resources/views/welcome/banner.php', '<?php echo "banner";' );
		$this->write_plugin_file( 'resources/views/card.php', '<?php echo "card";' );
		$this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/views/welcome' ) ) ) );

		$views = $this->plugin->get( Views::class );
		$this->assertSame( 'card', $views->get( 'card' ) );

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'View file does not exist: welcome/banner' );

		$views->get( 'welcome/banner' );
	}

	// ------------------------------------------------------------------
	// choose_layer(): the rules, for something that is not a file of its own.
	// The paths belong to no module, so no module checks them as the plugin starts.
	// ------------------------------------------------------------------

	public function test_choose_layer_returns_the_only_copy(): void {
		$this->assertSame( 'extras', $this->apply_extras()->choose_layer( 'resources/feeds/toolbar', array( 'extras' => 'extras toolbar' ) ) );
	}

	public function test_choose_layer_returns_the_overriding_layer(): void {
		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'override' => array( 'resources/feeds/toolbar' ) ) ) );

		$this->assertSame(
			'extras',
			$layers->choose_layer(
				'resources/feeds/toolbar',
				array(
					'base' => 'base toolbar',
					'extras'  => 'extras toolbar',
				)
			)
		);
	}

	public function test_choose_layer_throws_for_two_copies_without_an_override(): void {
		$layers = $this->apply_extras();

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'Two layers have the file resources/feeds/toolbar: base toolbar and extras toolbar.' );

		$layers->choose_layer(
			'resources/feeds/toolbar',
			array(
				'base' => 'base toolbar',
				'extras'  => 'extras toolbar',
			)
		);
	}

	public function test_choose_layer_returns_null_for_a_removed_path(): void {
		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/feeds/welcome' ) ) ) );

		$this->assertNull( $layers->choose_layer( 'resources/feeds/welcome', array( 'base' => 'base welcome' ) ) );
	}

	public function test_choose_layer_reports_an_override_with_no_copy_of_its_own(): void {
		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'override' => array( 'resources/feeds/toolbar' ) ) ) );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'the layer has no file there' );

		$layers->choose_layer( 'resources/feeds/toolbar', array( 'base' => 'base toolbar' ) );
	}

	public function test_choose_layer_follows_a_folder_entry_around_the_path(): void {
		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/feeds' ) ) ) );

		$this->assertNull( $layers->choose_layer( 'resources/feeds/toolbar', array( 'base' => 'base toolbar' ) ) );
	}

	public function test_an_override_listed_twice_is_one_override(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/a.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'override' => array( 'resources/x/a.php', 'resources\\x\\a.php' ) ) ) );

		$this->assertSame( array( 'a.php' => $this->plugin_dir . '/extras/resources/x/a.php' ), $layers->find_files( 'resources/x' ) );
	}

	/**
	 * locate() honours what find_files() honours, path by path.
	 */
	public function test_locate_reports_a_wrong_entry_for_the_path_it_is_asked(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/a.php', '<?php' );

		$layers = $this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/a.php' ) ) ) );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'the layer has its own file there' );

		$layers->locate( 'resources/x/a.php' );
	}

	public function test_locate_all_returns_nothing_for_a_file_no_layer_has(): void {
		$this->assertSame( array(), $this->apply_extras()->locate_all( 'resources/none.php' ) );
	}

	public function test_locate_all_keeps_a_later_copy_after_an_override(): void {
		$this->write_plugin_file( 'resources/defaults.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/defaults.php', '<?php' );
		$this->write_plugin_file( 'second/resources/defaults.php', '<?php' );

		$layers = $this->apply_two( array( 'override' => array( 'resources/defaults.php' ) ), array() );

		$this->assertSame(
			array(
				'extras'    => $this->plugin_dir . '/extras/resources/defaults.php',
				'second' => $this->plugin_dir . '/second/resources/defaults.php',
			),
			$layers->locate_all( 'resources/defaults.php' )
		);
	}

	public function test_locate_all_keeps_a_later_copy_after_a_remove(): void {
		$this->write_plugin_file( 'resources/defaults.php', '<?php' );
		$this->write_plugin_file( 'second/resources/defaults.php', '<?php' );

		$layers = $this->apply_two( array( 'remove' => array( 'resources/defaults.php' ) ), array() );

		$this->assertSame( array( 'second' => $this->plugin_dir . '/second/resources/defaults.php' ), $layers->locate_all( 'resources/defaults.php' ) );
	}

	/**
	 * A folder is not a file, so locate() does not return one.
	 */
	public function test_locate_returns_null_for_a_folder(): void {
		mkdir( $this->plugin_dir . '/resources/x', 0777, true );

		$this->assertNull( $this->apply_extras()->locate( 'resources/x' ) );
	}

	// ------------------------------------------------------------------
	// Add-ons: layers outside the plugin's folder.
	// ------------------------------------------------------------------

	public function test_an_add_on_outside_the_plugin_adds_files(): void {
		$this->write_plugin_file( 'resources/actions/a.php', '<?php' );
		$addon = $this->make_outside_dir();
		$this->write_file( $addon . '/resources/actions/b.php', '<?php' );

		$this->plugin->add_layer( 'seo', $addon )->run();

		$this->assertFalse( $this->plugin->get_layers()->get_applied()['seo']->is_inside() );
		$this->assertSame(
			array(
				'a.php' => $this->plugin_dir . '/resources/actions/a.php',
				'b.php' => $addon . '/resources/actions/b.php',
			),
			$this->plugin->get_layers()->find_files( 'resources/actions' )
		);
	}

	public function test_a_skipped_add_ons_files_and_lists_are_not_read(): void {
		$this->write_plugin_file( 'resources/actions/a.php', '<?php' );
		$addon = $this->make_outside_dir();
		$this->write_file( $addon . '/resources/actions/b.php', '<?php' );
		$this->set_plugin_version( '2.1.0' );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer(
			'seo',
			$addon,
			static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/actions/a.php' ) ) ),
			'99.0'
		)->run();

		$this->assertSame( array( 'a.php' ), array_keys( $this->plugin->get_layers()->find_files( 'resources/actions' ) ) );
	}

	/**
	 * A plugin with no version, or a development one, fits every `requires`.
	 *
	 * @dataProvider provide_versions_that_fit_anything
	 *
	 * @param string $header The entry file's version header, or empty for none.
	 */
	public function test_requires_is_not_checked_without_a_numeric_plugin_version( string $header ): void {
		if ( '' !== $header ) {
			$this->set_plugin_version( $header );
		}

		$this->plugin->add_layer( 'seo', $this->make_outside_dir(), null, '99.0' )->run();

		$this->assertTrue( $this->plugin->has_layer( 'seo' ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provide_versions_that_fit_anything(): array {
		return array(
			'no version'          => array( '' ),
			'a development build' => array( 'dev-main' ),
		);
	}

	public function test_requires_compares_with_the_plugin_version(): void {
		$this->set_plugin_version( '2.3.0' );

		$this->plugin
			->add_layer( 'fits', $this->make_outside_dir(), null, '2.3' )
			->add_layer( 'equal', $this->make_outside_dir(), null, '2.3.0' );
		$this->plugin->run();

		$this->assertTrue( $this->plugin->has_layer( 'fits' ) );
		$this->assertTrue( $this->plugin->has_layer( 'equal' ) );
	}

	public function test_requires_newer_than_the_plugin_throws_for_the_plugins_own_layer(): void {
		$this->set_plugin_version( '2.1.0' );
		mkdir( $this->plugin_dir . '/extras' );

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'It requires version 2.2 of the plugin, and this is 2.1.0.' );

		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras', null, '2.2' )->run();
	}

	public function test_a_views_from_an_add_on_outside_the_plugin_renders(): void {
		$addon = $this->make_outside_dir();
		$this->write_file( $addon . '/resources/views/seo-box.php', '<?php echo "seo box";' );

		$this->plugin->add_layer( 'seo', $addon )->run();

		$this->assertSame( 'seo box', $this->plugin->get( Views::class )->get( 'seo-box' ) );
	}

	// ------------------------------------------------------------------
	// Each module reading across layers.
	// ------------------------------------------------------------------

	public function test_views_in_two_layers_without_an_override_throw_when_rendered(): void {
		$this->write_plugin_file( 'resources/views/card.php', '<?php echo "a";' );
		$this->write_plugin_file( 'extras/resources/views/card.php', '<?php echo "b";' );
		$this->apply_extras();

		$this->expectException( DiscoveryException::class );

		$this->plugin->get( Views::class )->get( 'card' );
	}

	public function test_a_view_name_leaving_the_views_folder_throws(): void {
		$this->write_plugin_file( 'extras/resources/views/card.php', '<?php echo "b";' );
		$this->apply_extras();

		$this->expectException( \InvalidArgumentException::class );

		$this->plugin->get( Views::class )->get( '../../plugin' );
	}

	public function test_views_with_no_layer_holding_the_folder_report_the_folder(): void {
		$this->apply_extras();

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'Views root directory does not exist: resources/views' );

		$this->plugin->get( Views::class )->get( 'card' );
	}

	public function test_a_view_with_php_in_its_name_is_found_in_a_layer(): void {
		$this->write_plugin_file( 'extras/resources/views/account/card.php', '<?php echo "extras";' );
		$this->apply_extras();

		$this->assertSame( 'extras', $this->plugin->get( Views::class )->get( 'account/card.php' ) );
	}

	public function test_a_removed_admin_page_is_not_registered(): void {
		$this->be_in_admin();
		$this->write_page( 'resources/admin-pages/tour.php', 'Tour' );
		$this->write_page( 'resources/admin-pages/dashboard.php', 'Dashboard' );
		$this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/admin-pages/tour.php' ) ) ) );

		do_action( 'admin_menu' );

		$pages = $this->plugin->get( AdminPages::class );
		$this->assertNull( $pages->get_page( 'tour' ) );
		$this->assertNotNull( $pages->get_page( 'dashboard' ) );
	}

	/**
	 * Listing the pages first, as `wp zt describe` does, keeps one instance per page.
	 */
	public function test_pages_listed_before_the_menu_are_the_ones_it_shows(): void {
		$this->be_in_admin();
		$this->write_page( 'resources/admin-pages/dashboard.php', 'Dashboard' );
		$this->apply_extras();

		$pages  = $this->plugin->get( AdminPages::class );
		$listed = $pages->get_discovered_pages();

		do_action( 'admin_menu' );

		$this->assertSame( $listed['zestry-test_dashboard'], $pages->get_page( 'dashboard' ) );
	}

	public function test_a_layers_command_registers_under_the_plugin_slug(): void {
		\WP_CLI::reset();
		$this->write_plugin_file( 'resources/commands/sync.php', $this->command_file() );
		$this->write_plugin_file( 'extras/resources/commands/account/check.php', $this->command_file() );
		$this->apply_extras();

		$this->plugin->get( CLI::class )->register_commands();

		$names = array_column( array_filter( \WP_CLI::$calls, static fn ( array $call ): bool => 'add_command' === $call[0] ), 1 );
		$this->assertContains( 'zestry-test sync', $names );
		$this->assertContains( 'zestry-test account check', $names );
	}

	public function test_a_command_file_in_two_layers_is_a_layer_collision(): void {
		$this->write_plugin_file( 'resources/commands/sync.php', $this->command_file() );
		$this->write_plugin_file( 'extras/resources/commands/sync.php', $this->command_file() );
		$this->apply_extras();

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'Two layers have the file resources/commands/sync.php' );

		$this->plugin->get( CLI::class )->register_commands();
	}

	public function test_a_layers_rest_route_registers_under_the_plugin_namespace(): void {
		$this->write_route( 'resources/routes/widgets.php', '/widgets' );
		$this->write_route( 'extras/resources/routes/account.php', '/account' );
		$this->apply_extras();

		$this->plugin->get( \Zestry\WPToolkit\Modules\RestApi\RestApi::class );
		do_action( 'rest_api_init', $GLOBALS['wp_rest_server'] );

		$routes = $GLOBALS['wp_rest_server']->get_routes();
		$this->assertArrayHasKey( '/zestry-test/v1/widgets', $routes );
		$this->assertArrayHasKey( '/zestry-test/v1/account', $routes );
	}

	public function test_a_layers_ajax_actions_join_and_a_removed_one_leaves(): void {
		$this->write_action( 'resources/actions/save.php' );
		$this->write_action( 'resources/actions/dismiss-welcome.php' );
		$this->write_action( 'extras/resources/actions/activate.php' );
		$this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/actions/dismiss-welcome.php' ) ) ) );

		$this->assertSame( array( 'activate', 'save' ), array_keys( $this->plugin->get( Ajax::class )->get_discovered_actions() ) );
	}

	public function test_a_requested_ajax_action_loads_the_overriding_layers_file(): void {
		$this->write_action( 'resources/actions/save.php', 'base' );
		$this->write_action( 'extras/resources/actions/save.php', 'extras' );
		$this->apply_extras( static fn (): array => array( 'paths' => array( 'override' => array( 'resources/actions/save.php' ) ) ) );

		$_REQUEST['action'] = 'zestry-test_save';

		try {
			$ajax = $this->plugin->make( Ajax::class );
			$ajax->register_actions();
		} finally {
			unset( $_REQUEST['action'] );
		}

		$this->assertSame( 'extras', $GLOBALS['zestry_edge_log'][0] ?? null );
	}

	public function test_a_requested_ajax_action_that_a_layer_removed_is_not_loaded(): void {
		$this->write_action( 'resources/actions/welcome.php', 'base' );
		$this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/actions/welcome.php' ) ) ) );

		$_REQUEST['action'] = 'zestry-test_welcome';

		try {
			$this->plugin->make( Ajax::class )->register_actions();
		} finally {
			unset( $_REQUEST['action'] );
		}

		$this->assertArrayNotHasKey( 'zestry_edge_log', $GLOBALS );
		$this->assertFalse( has_action( 'wp_ajax_zestry-test_welcome' ) );
	}

	public function test_a_layers_schedule_runs_by_name(): void {
		$this->write_schedule( 'extras/resources/schedules/sync-accounts.php', 'extras' );
		$this->apply_extras();

		$this->plugin->get( Cron::class )->run_now( 'sync-accounts' );

		$this->assertSame( array( 'extras' ), $GLOBALS['zestry_edge_log'] );
	}

	public function test_a_schedule_a_layer_removed_cannot_be_run_by_name(): void {
		$this->write_schedule( 'resources/schedules/welcome.php', 'base' );
		$this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/schedules/welcome.php' ) ) ) );

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'No schedule file found for "welcome": no layer has resources/schedules/welcome.php.' );

		$this->plugin->get( Cron::class )->run_now( 'welcome' );
	}

	public function test_a_layers_job_joins_the_queue(): void {
		$this->write_job( 'resources/jobs/send-receipt.php' );
		$this->write_job( 'extras/resources/jobs/renew-account.php' );
		$this->apply_extras();

		$this->assertSame(
			array( 'renew-account', 'send-receipt' ),
			array_keys( $this->plugin->get( Queue::class )->get_discovered_jobs() )
		);
	}

	public function test_a_layers_field_joins_the_plugins(): void {
		$this->write_field( 'resources/fields/rating.php' );
		$this->write_field( 'extras/resources/fields/account_key.php' );
		$this->apply_extras();

		$this->assertSame(
			array( 'account_key', 'rating' ),
			array_keys( $this->sorted( $this->plugin->get( Fields::class )->get_fields_of( MetaType::Post, 'post' ) ) )
		);
	}

	/**
	 * Two paths giving one meta key are caught by the module's own guard, on the combined list.
	 */
	public function test_two_layers_fields_claiming_one_key_throw(): void {
		$this->write_field( 'resources/fields/rating.php' );
		$this->write_field( 'extras/resources/fields/extras/rating.php' );
		$this->apply_extras();

		$this->expectException( DiscoveryException::class );

		$this->plugin->get( Fields::class )->get_discovered_fields();
	}

	public function test_a_layers_meta_box_joins_the_plugins(): void {
		$this->write_box( 'resources/meta-boxes/details.php' );
		$this->write_box( 'extras/resources/meta-boxes/account.php' );
		$this->apply_extras();

		$this->assertSame(
			array( 'zestry-test_account', 'zestry-test_details' ),
			array_keys( $this->sorted( $this->plugin->get( MetaBoxes::class )->get_discovered_boxes()['post'] ?? array() ) )
		);
	}

	public function test_a_layers_health_check_joins_the_plugins(): void {
		$this->write_check( 'resources/health-checks/cache.php' );
		$this->write_check( 'extras/resources/health-checks/account.php' );
		$this->apply_extras();

		$this->assertCount( 2, $this->plugin->get( SiteHealth::class )->get_discovered_checks() );
	}

	/**
	 * The icons module boots as the plugin starts, so the collision throws from run().
	 */
	public function test_icons_named_alike_across_layers_collide(): void {
		if ( ! function_exists( 'wp_register_icon' ) ) {
			$this->markTestSkipped( 'Requires the Icons API, added in WordPress 7.1.' );
		}

		$this->write_plugin_file( 'resources/svg-icons/arrow.svg', '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0h1"/></svg>' );
		$this->write_plugin_file( 'extras/resources/svg-icons/arrow.php', '<?php' );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'Two icons resolve to the name "arrow": arrow.php and arrow.svg.' );

		$this->apply_extras();
	}

	public function test_a_layers_icon_joins_the_plugins(): void {
		if ( ! function_exists( 'wp_register_icon' ) ) {
			$this->markTestSkipped( 'Requires the Icons API, added in WordPress 7.1.' );
		}

		$this->write_plugin_file( 'resources/svg-icons/arrow.svg', '<svg/>' );
		$this->write_plugin_file( 'extras/resources/svg-icons/crown.svg', '<svg/>' );
		$this->apply_extras();

		$this->assertSame(
			array(
				'arrow' => $this->plugin_dir . '/resources/svg-icons/arrow.svg',
				'crown' => $this->plugin_dir . '/extras/resources/svg-icons/crown.svg',
			),
			$this->plugin->get( IconsLibrary::class )->get_discovered_icons()
		);
	}

	public function test_a_layers_taxonomy_joins_the_plugins(): void {
		$this->write_taxonomy( 'resources/taxonomies/genre.php' );
		$this->write_taxonomy( 'extras/resources/taxonomies/tier.php' );
		$this->apply_extras();

		$this->assertSame( array( 'genre', 'tier' ), array_keys( $this->plugin->get( PostTypes::class )->get_discovered_taxonomies() ) );
	}

	public function test_a_removed_post_type_is_not_discovered(): void {
		$this->write_plugin_file( 'resources/post-types/banner.php', '<?php' );
		$this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/post-types/banner.php' ) ) ) );

		$this->assertSame( array(), $this->plugin->get( PostTypes::class )->get_discovered_post_types() );
	}

	/**
	 * A migration that ran stays run, so no layer may remove another layer's.
	 */
	public function test_removing_a_migration_throws(): void {
		$this->write_plugin_file( 'resources/migrations/20260101000000-a.php', '<?php' );
		$this->write_plugin_file( 'resources/migrations/20260102000000-b.php', '<?php' );
		$this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/migrations/20260102000000-b.php' ) ) ) );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'each layer keeps its own migrations' );

		$this->plugin->get( Migrations::class )->get_discovered_migrations();
	}

	public function test_overriding_the_migrations_folder_throws(): void {
		$this->apply_extras( static fn (): array => array( 'paths' => array( 'override' => array( 'resources/migrations' ) ) ) );

		$this->expectException( DiscoveryException::class );

		$this->plugin->get( Migrations::class )->get_discovered_migrations( 'extras' );
	}

	/**
	 * A folder entry around the migrations folder leaves the migrations alone.
	 */
	public function test_a_wider_folder_entry_leaves_migrations_alone(): void {
		$this->write_plugin_file( 'resources/migrations/20260101000000-a.php', '<?php' );
		$this->apply_extras( static fn (): array => array( 'paths' => array( 'override' => array( 'resources' ) ) ) );

		$this->assertSame( array( '20260101000000-a' ), $this->plugin->get( Migrations::class )->get_discovered_migrations() );
	}

	/**
	 * One identifier in two layers is two migrations, one in each layer's record.
	 */
	public function test_one_migration_name_in_two_layers_is_two_migrations(): void {
		$this->write_plugin_file( 'resources/migrations/20260101000000-a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/migrations/20260101000000-a.php', '<?php' );
		$this->apply_extras();

		$migrations = $this->plugin->get( Migrations::class );

		$this->assertSame( array( '20260101000000-a' ), $migrations->get_discovered_migrations() );
		$this->assertSame( array( '20260101000000-a' ), $migrations->get_discovered_migrations( 'extras' ) );
	}

	/**
	 * A migration named with digits only stays a string identifier.
	 */
	public function test_a_migration_named_with_digits_keeps_a_string_identifier(): void {
		$this->write_plugin_file( 'extras/resources/migrations/20260101000000.php', '<?php' );
		$this->apply_extras();

		$this->assertSame( array( '20260101000000' ), $this->plugin->get( Migrations::class )->get_discovered_migrations( 'extras' ) );
	}

	// ------------------------------------------------------------------
	// One spelling per path, and modules two layers both change.
	// ------------------------------------------------------------------

	/**
	 * `./` and `//` name the same file, so they meet the same `paths.remove`.
	 */
	public function test_a_dot_segment_does_not_reach_a_removed_view(): void {
		$this->write_plugin_file( 'resources/views/admin/upgrade.php', 'BASE VIEW' );
		$this->apply_extras( static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/views/admin/upgrade.php' ) ) ) );

		$views = $this->plugin->get( Views::class );

		foreach ( array( 'admin/./upgrade', 'admin//upgrade', './admin/upgrade' ) as $view ) {
			try {
				$views->get( $view );
				$this->fail( $view . ' reached a removed view.' );
			} catch ( \InvalidArgumentException $exception ) {
				$this->assertStringContainsString( 'View file does not exist', $exception->getMessage() );
			}
		}
	}

	/**
	 * Two layers naming the same override is one override, not a class replacing itself.
	 */
	public function test_two_layers_with_one_module_override_build_it(): void {
		mkdir( $this->plugin_dir . '/second' );
		$this->write_plugin_file( 'extras/bootstrap.php', "<?php\nreturn array( \\" . LayerCustomCompiler::class . "::class );\n" );
		$override = static fn (): array => array( 'modules' => array( 'override' => array( LayerCompiler::class => LayerCustomCompiler::class ) ) );

		$this->plugin
			->declare( LayerCompiler::class )
			->add_layer( 'extras', $this->plugin_dir . '/extras', $override )
			->add_layer( 'second', $this->plugin_dir . '/second', $override, null, 20 )
			->run();

		$this->assertInstanceOf( LayerCustomCompiler::class, $this->plugin->get( LayerCompiler::class ) );
	}

	/**
	 * Removing the class an override points at would leave the overridden one pointing at nothing.
	 */
	public function test_removing_one_side_of_an_earlier_override_throws(): void {
		mkdir( $this->plugin_dir . '/second' );
		$this->write_plugin_file( 'extras/bootstrap.php', "<?php\nreturn array( \\" . LayerCustomCompiler::class . "::class );\n" );

		$this->plugin
			->declare( LayerCompiler::class )
			->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'modules' => array( 'override' => array( LayerCompiler::class => LayerCustomCompiler::class ) ) ) )
			->add_layer( 'second', $this->plugin_dir . '/second', static fn (): array => array( 'modules' => array( 'remove' => array( LayerCustomCompiler::class ) ) ), null, 20 );

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'List both under `modules.remove`, or neither.' );

		$this->plugin->run();
	}

	/**
	 * Removing both sides removes the module, and the override with it.
	 */
	public function test_removing_both_sides_of_an_override_removes_the_module(): void {
		mkdir( $this->plugin_dir . '/second' );
		$this->write_plugin_file( 'extras/bootstrap.php', "<?php\nreturn array( \\" . LayerCustomCompiler::class . "::class );\n" );
		$both = array( LayerCompiler::class, LayerCustomCompiler::class );

		$this->plugin
			->declare( LayerCompiler::class )
			->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'modules' => array( 'override' => array( LayerCompiler::class => LayerCustomCompiler::class ) ) ) )
			->add_layer( 'second', $this->plugin_dir . '/second', static fn (): array => array( 'modules' => array( 'remove' => $both ) ), null, 20 )
			->run();

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( LayerCompiler::class . ' is not declared' );

		$this->plugin->get( LayerCompiler::class );
	}

	/**
	 * A module asked for before `run()` is already handed out, so a layer cannot take it back.
	 */
	public function test_removing_a_module_built_before_run_is_refused(): void {
		$this->plugin->declare( LayerCompiler::class );
		$this->plugin->get( LayerCompiler::class );

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'which is already built' );

		$this->apply_extras( static fn (): array => array( 'modules' => array( 'remove' => array( LayerCompiler::class ) ) ) );
	}

	public function test_overriding_a_module_built_before_run_is_refused(): void {
		$this->write_plugin_file( 'extras/bootstrap.php', "<?php\nreturn array( \\" . LayerCustomCompiler::class . "::class );\n" );
		$this->plugin->declare( LayerCompiler::class );
		$this->plugin->get( LayerCompiler::class );

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'which is already built' );

		$this->apply_extras( static fn (): array => array( 'modules' => array( 'override' => array( LayerCompiler::class => LayerCustomCompiler::class ) ) ) );
	}

	/**
	 * Off debug an add-on is skipped, not fatal, and the module it would remove stays.
	 */
	public function test_an_add_on_removing_a_built_module_is_skipped(): void {
		$this->plugin->declare( LayerCompiler::class );
		$built = $this->plugin->get( LayerCompiler::class );
		$this->turn_off_plugin_debug();

		$this->plugin
			->add_layer( 'addon', $this->make_outside_dir(), static fn (): array => array( 'modules' => array( 'remove' => array( LayerCompiler::class ) ) ) )
			->run();

		$this->assertSame( $built, $this->plugin->get( LayerCompiler::class ) );
		$this->assertSame( array( 'addon' ), array_column( $this->plugin->get_layers()->get_skipped(), 'name' ) );
	}

	// ------------------------------------------------------------------
	// An add-on's conflict, outside plugin debug mode: its part gives way.
	// The site keeps running, and the conflict is reported.
	// ------------------------------------------------------------------

	public function test_an_add_on_file_the_plugin_also_has_gives_way(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$addon = $this->make_outside_dir();
		$this->write_file( $addon . '/resources/x/a.php', '<?php' );
		$this->write_file( $addon . '/resources/x/b.php', '<?php' );

		$layers = $this->apply_addon( $addon );

		$this->assertSame(
			array(
				'a.php' => $this->plugin_dir . '/resources/x/a.php',
				'b.php' => $addon . '/resources/x/b.php',
			),
			$layers->find_files( 'resources/x' )
		);
		$this->assertStringContainsString( 'Its file resources/x/a.php is also in the plugin', $layers->get_conflicts()['addon'][0] );
		$this->assertNotFalse( has_action( 'admin_notices' ) );
	}

	public function test_of_two_add_ons_with_one_file_the_later_gives_way(): void {
		$first  = $this->make_outside_dir();
		$second = $this->make_outside_dir();
		$this->write_file( $first . '/resources/x/a.php', '<?php' );
		$this->write_file( $second . '/resources/x/a.php', '<?php' );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'first', $first )->add_layer( 'second', $second )->run();
		$layers = $this->plugin->get_layers();

		$this->assertSame( $first . '/resources/x/a.php', $layers->locate( 'resources/x/a.php' ) );
		$this->assertSame( array( 'second' ), array_keys( $layers->get_conflicts() ) );
	}

	/**
	 * An add-on ordered before a layer of the plugin still loses the file to it.
	 */
	public function test_an_add_on_file_gives_way_to_a_later_layer_of_the_plugin(): void {
		$addon = $this->make_outside_dir();
		$this->write_file( $addon . '/resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/a.php', '<?php' );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'addon', $addon, null, null, 5 )->add_layer( 'extras', $this->plugin_dir . '/extras' )->run();
		$layers = $this->plugin->get_layers();

		$this->assertSame( $this->plugin_dir . '/extras/resources/x/a.php', $layers->locate( 'resources/x/a.php' ) );
		$this->assertSame( array( 'addon' ), array_keys( $layers->get_conflicts() ) );
	}

	public function test_an_add_on_conflict_throws_in_plugin_debug_mode(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$addon = $this->make_outside_dir();
		$this->write_file( $addon . '/resources/x/a.php', '<?php' );
		$this->plugin->add_layer( 'addon', $addon )->run();

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'Two layers have the file resources/x/a.php' );

		$this->plugin->get_layers()->find_files( 'resources/x' );
	}

	/**
	 * Two layers of the plugin's own still throw: the release carries the mistake.
	 */
	public function test_two_layers_of_the_plugin_collide_outside_debug_too(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/a.php', '<?php' );
		$this->turn_off_plugin_debug();
		$layers = $this->apply_extras();

		$this->expectException( DiscoveryException::class );

		$layers->find_files( 'resources/x' );
	}

	public function test_an_add_on_removing_a_file_it_ships_changes_nothing_there(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$addon = $this->make_outside_dir();
		$this->write_file( $addon . '/resources/x/a.php', '<?php' );

		$layers = $this->apply_addon( $addon, static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/a.php' ) ) ) );

		$this->assertSame( $this->plugin_dir . '/resources/x/a.php', $layers->locate( 'resources/x/a.php' ) );
		$this->assertArrayHasKey( 'addon', $layers->get_conflicts() );
	}

	public function test_an_add_on_overriding_a_file_it_lacks_keeps_the_plugins(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );

		$layers = $this->apply_addon( $this->make_outside_dir(), static fn (): array => array( 'paths' => array( 'override' => array( 'resources/x/a.php' ) ) ) );

		$this->assertSame( $this->plugin_dir . '/resources/x/a.php', $layers->locate( 'resources/x/a.php' ) );
		$this->assertStringContainsString( 'but has no file there', $layers->get_conflicts()['addon'][0] );
	}

	public function test_an_add_on_removing_what_nothing_has_is_reported(): void {
		$this->write_plugin_file( 'resources/x/b.php', '<?php' );

		$layers = $this->apply_addon( $this->make_outside_dir(), static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/a.php' ) ) ) );

		$this->assertSame( array( 'b.php' ), array_keys( $layers->find_files( 'resources/x' ) ) );
		$this->assertStringContainsString( 'but no earlier layer has a file there', $layers->get_conflicts()['addon'][0] );
	}

	/**
	 * An add-on removing what the plugin's own layer lists would make that layer throw, so it is not applied.
	 */
	public function test_an_add_on_removing_what_a_later_layer_lists_is_skipped(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/a.php', '<?php' );
		$this->turn_off_plugin_debug();

		$this->plugin
			->add_layer( 'addon', $this->make_outside_dir(), static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x' ) ) ), null, 5 )
			->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'paths' => array( 'override' => array( 'resources/x/a.php' ) ) ) )
			->run();
		$layers = $this->plugin->get_layers();

		$this->assertSame( array( 'addon' ), array_column( $layers->get_skipped(), 'name' ) );
		$this->assertStringContainsString( 'which the layer `extras` of the plugin itself lists after it', $layers->get_skipped()[0]['reason'] );
		$this->assertSame( $this->plugin_dir . '/extras/resources/x/a.php', $layers->locate( 'resources/x/a.php' ) );
	}

	public function test_an_add_on_removing_what_a_later_layer_lists_throws_in_debug(): void {
		mkdir( $this->plugin_dir . '/extras' );

		$this->plugin
			->add_layer( 'addon', $this->make_outside_dir(), static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/a.php' ) ) ), null, 5 )
			->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/a.php' ) ) ) );

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'It removes resources/x/a.php' );

		$this->plugin->run();
	}

	/**
	 * Two files reaching one name, in a module that reads them as the plugin starts.
	 */
	public function test_an_add_on_icon_named_like_the_plugins_gives_way(): void {
		if ( ! function_exists( 'wp_register_icon' ) ) {
			$this->markTestSkipped( 'Requires the Icons API, added in WordPress 7.1.' );
		}

		$this->write_plugin_file( 'resources/svg-icons/compass.svg', '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0h1"/></svg>' );
		$addon = $this->make_outside_dir();
		$this->write_file( $addon . '/resources/svg-icons/compass.php', '<?php' );

		$this->apply_addon( $addon );

		$this->assertSame( array( 'compass' => $this->plugin_dir . '/resources/svg-icons/compass.svg' ), $this->plugin->get( IconsLibrary::class )->get_discovered_icons() );
		$this->assertArrayHasKey( 'addon', $this->plugin->get_layers()->get_conflicts() );
	}

	public function test_an_add_on_page_reaching_the_plugins_page_gives_way(): void {
		$this->be_in_admin();
		$this->write_page( 'resources/admin-pages/reports.php', 'Reports' );
		$addon = $this->make_outside_dir();
		$this->write_file( $addon . '/resources/admin-pages/reports/index.php', (string) file_get_contents( $this->plugin_dir . '/resources/admin-pages/reports.php' ) );
		$this->write_page( 'resources/admin-pages/tour.php', 'Tour' );
		rename( $this->plugin_dir . '/resources/admin-pages/tour.php', $addon . '/resources/admin-pages/tour.php' );

		$this->apply_addon( $addon );
		do_action( 'admin_menu' );

		$pages = $this->plugin->get( AdminPages::class );
		$this->assertSame( array( 'zestry-test_reports', 'zestry-test_tour' ), array_keys( $pages->get_discovered_pages() ) );
		$this->assertSame( 'Reports', $pages->get_page( 'reports' )->title() );
	}

	/**
	 * A module's command, registered in code, keeps its name against an add-on's file.
	 */
	public function test_an_add_on_command_file_gives_way_to_a_modules_command(): void {
		\WP_CLI::reset();
		$addon = $this->make_outside_dir();
		$this->write_file( $addon . '/resources/commands/sync.php', $this->command_file() );
		$this->apply_addon( $addon );

		$command = new class() extends \Zestry\WPToolkit\Modules\CLI\Command {
			public function handle( array $args, array $assoc_args ): void {}
		};
		CLI::register_command_for( $this->plugin, 'sync', $command );
		$this->plugin->get( CLI::class )->register_commands();

		$added = array_values( array_filter( \WP_CLI::$calls, static fn ( array $call ): bool => 'add_command' === $call[0] ) );
		$this->assertCount( 1, $added );
		$this->assertSame( $command, ( new \ReflectionFunction( $added[0][2] ) )->getClosureThis() );
		$this->assertStringContainsString( 'reaches the name zestry-test sync', $this->plugin->get_layers()->get_conflicts()['addon'][0] );
	}

	public function test_an_add_on_command_reaching_the_plugins_name_gives_way(): void {
		\WP_CLI::reset();
		$this->write_plugin_file( 'resources/commands/sync.php', $this->command_file() );
		$addon = $this->make_outside_dir();
		$this->write_file( $addon . '/resources/commands/Sync.php', $this->command_file() );

		$this->apply_addon( $addon );
		$this->plugin->get( CLI::class )->register_commands();

		$names = array_column( array_filter( \WP_CLI::$calls, static fn ( array $call ): bool => 'add_command' === $call[0] ), 1 );
		$this->assertSame( array( 'zestry-test sync' ), $names );
		$this->assertArrayHasKey( 'addon', $this->plugin->get_layers()->get_conflicts() );
	}

	// ------------------------------------------------------------------
	// Helpers.
	// ------------------------------------------------------------------

	/**
	 * Adds `extras` at `{plugin}/extras` with the config, runs the plugin and returns its layers.
	 *
	 * @param \Closure|null $config The config closure.
	 * @return Layers
	 */
	private function apply_extras( ?\Closure $config = null ): Layers {
		if ( ! is_dir( $this->plugin_dir . '/extras' ) ) {
			mkdir( $this->plugin_dir . '/extras' );
		}

		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras', $config )->run();

		return $this->plugin->get_layers();
	}

	/**
	 * Adds an add-on with the config, outside plugin debug mode, runs the plugin and returns its layers.
	 *
	 * @param string        $dir    The add-on's folder, outside the plugin.
	 * @param \Closure|null $config The config closure.
	 * @return Layers
	 */
	private function apply_addon( string $dir, ?\Closure $config = null ): Layers {
		$this->turn_off_plugin_debug();
		$this->plugin->add_layer( 'addon', $dir, $config )->run();

		return $this->plugin->get_layers();
	}

	/**
	 * Adds `extras` and then `second`, with the `paths` lists of each, and runs the plugin.
	 *
	 * @param array<string, string[]> $extras    Extras's `paths`.
	 * @param array<string, string[]> $second The second layer's `paths`.
	 * @return Layers
	 */
	private function apply_two( array $extras, array $second ): Layers {
		foreach ( array( 'extras', 'second' ) as $name ) {
			if ( ! is_dir( $this->plugin_dir . '/' . $name ) ) {
				mkdir( $this->plugin_dir . '/' . $name );
			}
		}

		$this->plugin
			->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'paths' => $extras ) )
			->add_layer( 'second', $this->plugin_dir . '/second', static fn (): array => array( 'paths' => $second ) )
			->run();

		return $this->plugin->get_layers();
	}

	/**
	 * Gives the entry file a `Version:` header.
	 *
	 * @param string $version The version.
	 * @return void
	 */
	private function set_plugin_version( string $version ): void {
		file_put_contents( $this->entry_file, "<?php\n/*\nPlugin Name: Zestry Test\nVersion: {$version}\n*/\n" );
	}

	/**
	 * A folder outside the plugin, for an add-on.
	 *
	 * @return string
	 */
	private function make_outside_dir(): string {
		$dir                  = $this->make_temp_dir( 'zestry-addon-' );
		$this->outside_dirs[] = $dir;

		return $dir;
	}

	/**
	 * Writes a file at an absolute path, creating its folders.
	 *
	 * @param string $file     The file.
	 * @param string $contents The contents.
	 * @return void
	 */
	private function write_file( string $file, string $contents ): void {
		if ( ! is_dir( dirname( $file ) ) ) {
			mkdir( dirname( $file ), 0777, true );
		}

		file_put_contents( $file, $contents );
	}

	/**
	 * An array sorted by key, to compare without depending on discovery order.
	 *
	 * @param array<string, mixed> $values The values.
	 * @return array<string, mixed>
	 */
	private function sorted( array $values ): array {
		ksort( $values );

		return $values;
	}

	private function command_file(): string {
		return "<?php\nuse Zestry\\WPToolkit\\Modules\\CLI\\Command;\n"
			. "return new class extends Command {\n"
			. "    public function handle( array \$args, array \$assoc_args ): void {}\n"
			. "};\n";
	}

	private function write_route( string $file, string $pattern ): void {
		$this->write_plugin_file(
			$file,
			"<?php\nuse Zestry\\WPToolkit\\Modules\\RestApi\\Route;\nuse Zestry\\WPToolkit\\Modules\\RestApi\\RestRoute;\n"
				. "return Route::get( 'v1', '{$pattern}', new class extends RestRoute {\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( array() ); }\n"
				. "} );\n"
		);
	}

	/**
	 * Writes an AJAX action whose constructor-base body logs a word when its file is loaded.
	 *
	 * @param string $file The file, relative to the plugin.
	 * @param string $word Logged into `$GLOBALS['zestry_edge_log']` when the file loads, or nothing.
	 * @return void
	 */
	private function write_action( string $file, string $word = '' ): void {
		$log = '' === $word ? '' : "\$GLOBALS['zestry_edge_log'][] = '{$word}';\n";

		$this->write_plugin_file(
			$file,
			"<?php\nuse Zestry\\WPToolkit\\Modules\\Ajax\\AjaxAction;\n{$log}return new class extends AjaxAction {\n"
				. "public function permission_check(): bool { return true; }\n"
				. "public function handle(): mixed { return null; }\n};\n"
		);
	}

	private function write_schedule( string $file, string $word ): void {
		$this->write_plugin_file(
			$file,
			"<?php\nuse Zestry\\WPToolkit\\Modules\\Cron\\Schedule;\nreturn new class extends Schedule {\n"
				. "public function recurrence(): string { return 'hourly'; }\n"
				. "public function run(): void { \$GLOBALS['zestry_edge_log'][] = '{$word}'; }\n};\n"
		);
	}

	private function write_job( string $file ): void {
		$this->write_plugin_file(
			$file,
			"<?php\nuse Zestry\\WPToolkit\\Modules\\Queue\\Job;\nreturn new class extends Job {\n"
				. "public function handle( array \$payload ): bool|\\WP_Error { return true; }\n};\n"
		);
	}

	private function write_field( string $file ): void {
		$this->write_plugin_file(
			$file,
			"<?php\nreturn new class extends \\Zestry\\WPToolkit\\Modules\\Fields\\Field {\n"
				. "public function subtypes(): array { return array( 'post' ); }\n};\n"
		);
	}

	private function write_box( string $file ): void {
		$this->write_plugin_file(
			$file,
			"<?php\nuse Zestry\\WPToolkit\\Modules\\MetaBoxes\\MetaBox;\nreturn new class extends MetaBox {\n"
				. "public function title(): string { return 'Box'; }\n"
				. "public function render( object \$edited ): void {}\n"
				. "public function save( object \$edited ): void {}\n};\n"
		);
	}

	private function write_check( string $file ): void {
		$this->write_plugin_file(
			$file,
			"<?php\nuse Zestry\\WPToolkit\\Modules\\SiteHealth\\HealthCheck;\nreturn new class extends HealthCheck {\n"
				. "public function label(): string { return 'Check'; }\n"
				. "public function run(): array { return array(); }\n};\n"
		);
	}

	private function write_taxonomy( string $file ): void {
		$this->write_plugin_file(
			$file,
			"<?php\nuse Zestry\\WPToolkit\\Modules\\PostTypes\\Taxonomy;\nreturn new class extends Taxonomy {\n"
				. "public function singular_name(): string { return 'Term'; }\n"
				. "public function plural_name(): string { return 'Terms'; }\n"
				. "public function object_types(): array { return array( 'post' ); }\n};\n"
		);
	}

	private function write_page( string $file, string $title ): void {
		$this->write_plugin_file(
			$file,
			"<?php\nuse Zestry\\WPToolkit\\Modules\\AdminPages\\AdminPage;\n"
				. "return new class extends AdminPage {\n"
				. "public function title(): string { return '{$title}'; }\n"
				. "public function capability(): string { return 'manage_options'; }\n"
				. "public function render(): void {}\n};\n"
		);
	}

	private function be_in_admin(): void {
		set_current_screen( 'dashboard' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}
}
