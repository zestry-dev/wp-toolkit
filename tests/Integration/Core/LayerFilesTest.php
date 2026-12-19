<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Core;

use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Layers;
use Zestry\WPToolkit\Modules\AdminPages\AdminPages;
use Zestry\WPToolkit\Modules\CLI\CLI;
use Zestry\WPToolkit\Modules\Migrations\Migrations;
use Zestry\WPToolkit\Modules\PostTypes\PostTypes;
use Zestry\WPToolkit\Modules\Views;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Files across layers: Layers::find_files(), locate() and locate_all(), and the
 * modules reading through them.
 *
 * A file in a later layer adds to the earlier ones. Replacing one takes
 * `paths.override`, hiding one takes `paths.remove`, and a file in two layers
 * with neither throws.
 *
 * @covers \Zestry\WPToolkit\Kernel\Layers
 */
final class LayerFilesTest extends TestCase {

	public function tear_down(): void {
		$GLOBALS['admin_page_hooks'] = array();
		set_current_screen( 'front' );

		parent::tear_down();
	}

	public function test_layer_paths_list_the_plugin_first_then_each_layer(): void {
		$path = $this->with_extras();

		$this->assertSame(
			array(
				'base' => $this->plugin_dir . '/resources/actions',
				'extras'  => $this->plugin_dir . '/extras/resources/actions',
			),
			$path->get_paths( 'resources/actions' )
		);
	}

	public function test_find_files_adds_a_layers_files_to_the_plugins(): void {
		$this->write_plugin_file( 'resources/actions/save.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/actions/export.php', '<?php' );

		$files = $this->with_extras()->find_files( 'resources/actions', array( 'php' ), 1 );

		$this->assertSame(
			array(
				'export.php' => $this->plugin_dir . '/extras/resources/actions/export.php',
				'save.php'   => $this->plugin_dir . '/resources/actions/save.php',
			),
			$files
		);
	}

	/**
	 * One sorted list, so a layer's file nests and sorts as if it sat in the plugin's folder.
	 */
	public function test_find_files_sorts_the_combined_list_like_one_folder(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'resources/x/b.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/a/child.php', '<?php' );

		$files = $this->with_extras()->find_files( 'resources/x' );

		$this->assertSame( array( 'a.php', 'a/child.php', 'b.php' ), array_keys( $files ) );
	}

	public function test_a_folder_no_layer_has_finds_nothing(): void {
		$this->assertSame( array(), $this->with_extras()->find_files( 'resources/none' ) );
	}

	public function test_a_file_in_two_layers_without_an_override_throws(): void {
		$this->write_plugin_file( 'resources/actions/save.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/actions/save.php', '<?php' );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'Two layers have the file resources/actions/save.php' );
		$this->expectExceptionMessage( 'under `paths.override` in the layer `extras`' );

		$this->with_extras()->find_files( 'resources/actions' );
	}

	public function test_an_override_uses_the_layers_file(): void {
		$this->write_plugin_file( 'resources/actions/save.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/actions/save.php', '<?php' );

		$files = $this->with_extras( array( 'override' => array( 'resources/actions/save.php' ) ) )->find_files( 'resources/actions' );

		$this->assertSame( array( 'save.php' => $this->plugin_dir . '/extras/resources/actions/save.php' ), $files );
	}

	/**
	 * A path is compared in one spelling, however the config wrote it.
	 */
	public function test_a_listed_path_is_read_with_either_slash(): void {
		$this->write_plugin_file( 'resources/actions/save.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/actions/save.php', '<?php' );

		$files = $this->with_extras( array( 'override' => array( 'resources\\actions\\save.php' ) ) )->find_files( 'resources/actions/' );

		$this->assertSame( array( 'save.php' => $this->plugin_dir . '/extras/resources/actions/save.php' ), $files );
	}

	public function test_a_remove_hides_the_plugins_file(): void {
		$this->write_plugin_file( 'resources/actions/save.php', '<?php' );
		$this->write_plugin_file( 'resources/actions/welcome.php', '<?php' );

		$files = $this->with_extras( array( 'remove' => array( 'resources/actions/welcome.php' ) ) )->find_files( 'resources/actions' );

		$this->assertSame( array( 'save.php' ), array_keys( $files ) );
	}

	public function test_removing_a_path_the_layer_has_a_file_at_throws(): void {
		$this->write_plugin_file( 'resources/actions/save.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/actions/save.php', '<?php' );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'the layer has its own file there. List it under `paths.override` instead.' );

		$this->with_extras( array( 'remove' => array( 'resources/actions/save.php' ) ) )->find_files( 'resources/actions' );
	}

	/**
	 * A misspelt entry is reported by the walk that would have found it.
	 */
	public function test_removing_a_file_no_layer_has_throws(): void {
		$this->write_plugin_file( 'resources/actions/save.php', '<?php' );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'The layer `extras` lists resources/actions/svae.php under `paths.remove`, but no earlier layer has that file.' );

		$this->with_extras( array( 'remove' => array( 'resources/actions/svae.php' ) ) )->find_files( 'resources/actions' );
	}

	public function test_overriding_without_a_file_of_its_own_throws(): void {
		$this->write_plugin_file( 'resources/actions/save.php', '<?php' );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'the layer has no file there.' );

		$this->with_extras( array( 'override' => array( 'resources/actions/save.php' ) ) )->find_files( 'resources/actions' );
	}

	public function test_overriding_a_file_no_earlier_layer_has_throws(): void {
		$this->write_plugin_file( 'extras/resources/actions/save.php', '<?php' );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'under `paths.override`, but no earlier layer has that file.' );

		$this->with_extras( array( 'override' => array( 'resources/actions/save.php' ) ) )->find_files( 'resources/actions' );
	}

	/**
	 * Another walk reads that path, so this one leaves it alone.
	 */
	public function test_a_listed_path_this_walk_cannot_find_is_not_checked(): void {
		$config = array(
			'remove' => array(
				'resources/actions/missing.js',
				'resources/actions/deep/missing.php',
				'resources/other/missing.php',
			),
		);

		$this->assertSame( array(), $this->with_extras( $config )->find_files( 'resources/actions', array( 'php' ), 1 ) );
	}

	public function test_locate_finds_a_file_in_whichever_layer_has_it(): void {
		$this->write_plugin_file( 'extras/resources/config.php', '<?php' );

		$path = $this->with_extras();

		$this->assertSame( $this->plugin_dir . '/extras/resources/config.php', $path->locate( 'resources/config.php' ) );
		$this->assertNull( $path->locate( 'resources/none.php' ) );
	}

	public function test_locate_follows_override_and_remove(): void {
		$this->write_plugin_file( 'resources/a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/a.php', '<?php' );
		$this->write_plugin_file( 'resources/b.php', '<?php' );

		$path = $this->with_extras(
			array(
				'override' => array( 'resources/a.php' ),
				'remove'   => array( 'resources/b.php' ),
			)
		);

		$this->assertSame( $this->plugin_dir . '/extras/resources/a.php', $path->locate( 'resources/a.php' ) );
		$this->assertNull( $path->locate( 'resources/b.php' ) );
	}

	public function test_locate_throws_for_a_file_in_two_layers_without_an_override(): void {
		$this->write_plugin_file( 'resources/a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/a.php', '<?php' );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'Two layers have the file resources/a.php' );

		$this->with_extras()->locate( 'resources/a.php' );
	}

	public function test_locate_refuses_a_path_leaving_the_plugin(): void {
		$this->expectException( \InvalidArgumentException::class );

		$this->with_extras()->locate( '../outside.php' );
	}

	/**
	 * One file of many entries: each layer's copy is merged, in layer order.
	 */
	public function test_locate_all_returns_every_copy_in_layer_order(): void {
		$this->write_plugin_file( 'resources/defaults.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/defaults.php', '<?php' );

		$this->assertSame(
			array(
				'base' => $this->plugin_dir . '/resources/defaults.php',
				'extras'  => $this->plugin_dir . '/extras/resources/defaults.php',
			),
			$this->with_extras()->locate_all( 'resources/defaults.php' )
		);
	}

	public function test_locate_all_drops_the_earlier_copies_for_an_override_or_a_remove(): void {
		$this->write_plugin_file( 'resources/a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/a.php', '<?php' );
		$this->write_plugin_file( 'resources/b.php', '<?php' );

		$path = $this->with_extras(
			array(
				'override' => array( 'resources/a.php' ),
				'remove'   => array( 'resources/b.php' ),
			)
		);

		$this->assertSame( array( 'extras' => $this->plugin_dir . '/extras/resources/a.php' ), $path->locate_all( 'resources/a.php' ) );
		$this->assertSame( array(), $path->locate_all( 'resources/b.php' ) );
	}

	/**
	 * Later layers chain: an add-on may replace what extras already replaced.
	 */
	public function test_a_later_layer_overrides_what_an_earlier_one_replaced(): void {
		$this->write_plugin_file( 'resources/a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/a.php', '<?php' );
		$this->write_plugin_file( 'agency/resources/a.php', '<?php' );

		$override = static fn (): array => array( 'paths' => array( 'override' => array( 'resources/a.php' ) ) );

		$this->plugin
			->add_layer( 'extras', $this->plugin_dir . '/extras', $override )
			->add_layer( 'agency', $this->plugin_dir . '/agency', $override, priority: 20 )
			->run();

		$this->assertSame( $this->plugin_dir . '/agency/resources/a.php', $this->plugin->get_layers()->locate( 'resources/a.php' ) );
	}

	/**
	 * Extras's page sits under the plugin's own folder page, as if both were in one folder.
	 */
	public function test_a_layers_admin_page_nests_under_the_plugins_folder_page(): void {
		$this->be_in_admin();
		$this->write_page( 'resources/admin-pages/settings/index.php', 'Settings' );
		$this->write_page( 'extras/resources/admin-pages/settings/account.php', 'Account' );

		$this->with_extras();
		do_action( 'admin_menu' );

		global $submenu;
		$this->assertContains( 'zestry-test_settings-account', array_column( $submenu['zestry-test_settings'] ?? array(), 2 ) );
	}

	/**
	 * An overridden page keeps its slug, so its URL and menu place stay the same.
	 */
	public function test_an_overridden_admin_page_keeps_its_slug(): void {
		$this->be_in_admin();
		$this->write_page( 'resources/admin-pages/account.php', 'Base Account' );
		$this->write_page( 'extras/resources/admin-pages/account.php', 'Extras Account' );

		$this->with_extras( array( 'override' => array( 'resources/admin-pages/account.php' ) ) );
		do_action( 'admin_menu' );

		$page = $this->plugin->get( AdminPages::class )->get_page( 'account' );

		$this->assertNotNull( $page );
		$this->assertSame( 'Extras Account', $page->title() );
	}

	/**
	 * Two paths reaching one slug throw across layers, even with one of them listed.
	 */
	public function test_two_admin_page_paths_reaching_one_slug_across_layers_throw(): void {
		$this->be_in_admin();
		$this->write_page( 'resources/admin-pages/reports.php', 'Reports' );
		$this->write_page( 'extras/resources/admin-pages/reports/index.php', 'Extras Reports' );

		$this->with_extras();

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'reports.php and reports/index.php' );

		do_action( 'admin_menu' );
	}

	public function test_a_view_comes_from_whichever_layer_has_it(): void {
		$this->write_plugin_file( 'extras/resources/views/extras-card.php', '<?php echo "extras card";' );

		$this->with_extras();

		$this->assertSame( 'extras card', $this->plugin->get( Views::class )->get( 'extras-card' ) );
	}

	public function test_an_overridden_view_renders_the_layers_template(): void {
		$this->write_plugin_file( 'resources/views/card.php', '<?php echo "base card";' );
		$this->write_plugin_file( 'extras/resources/views/card.php', '<?php echo "extras card";' );

		$this->with_extras( array( 'override' => array( 'resources/views/card.php' ) ) );

		$this->assertSame( 'extras card', $this->plugin->get( Views::class )->get( 'card' ) );
	}

	public function test_a_removed_view_does_not_exist(): void {
		$this->write_plugin_file( 'resources/views/welcome.php', '<?php echo "welcome";' );
		$this->write_plugin_file( 'extras/resources/views/card.php', '<?php echo "extras card";' );

		$this->with_extras( array( 'remove' => array( 'resources/views/welcome.php' ) ) );

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'View file does not exist: welcome' );

		$this->plugin->get( Views::class )->get( 'welcome' );
	}

	/**
	 * A layer's migrations are its own, never merged into the plugin's sequence.
	 */
	public function test_a_layers_migrations_are_kept_apart_from_the_plugins(): void {
		$this->write_plugin_file( 'resources/migrations/20260101000000-a.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/migrations/20260201000000-b.php', '<?php' );
		$this->write_plugin_file( 'resources/migrations/20260301000000-c.php', '<?php' );

		$this->with_extras();
		$migrations = $this->plugin->get( Migrations::class );

		$this->assertSame( array( 'base', 'extras' ), $migrations->get_migration_layers() );
		$this->assertSame( array( '20260101000000-a', '20260301000000-c' ), $migrations->get_discovered_migrations() );
		$this->assertSame( array( '20260201000000-b' ), $migrations->get_discovered_migrations( 'extras' ) );
	}

	/**
	 * The leaf-or-namespace check reads one combined list, so it sees across layers.
	 */
	public function test_a_layers_command_under_a_plugin_command_name_throws(): void {
		$this->write_plugin_file( 'resources/commands/sync.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/commands/sync/run.php', '<?php' );

		$this->with_extras();

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'Command name collision' );

		$this->plugin->get( CLI::class )->register_commands();
	}

	public function test_a_layer_overrides_a_post_type_under_the_same_name(): void {
		$this->write_post_type( 'resources/post-types/book.php', 'Book' );
		$this->write_post_type( 'extras/resources/post-types/book.php', 'Extras Book' );
		$this->write_post_type( 'extras/resources/post-types/author.php', 'Author' );

		$this->with_extras( array( 'override' => array( 'resources/post-types/book.php' ) ) );

		$types = $this->plugin->get( PostTypes::class )->get_discovered_post_types();

		$this->assertSame( array( 'author', 'book' ), array_keys( $types ) );
		$this->assertSame( 'Extras Book', $types['book']->singular_name() );
	}

	/**
	 * Adds the layer `extras` at `{plugin}/extras` with the given `paths` lists, runs the plugin and returns its layers.
	 *
	 * @param array<string, string[]> $paths The layer's `paths` config.
	 * @return Layers
	 */
	private function with_extras( array $paths = array() ): Layers {
		if ( ! is_dir( $this->plugin_dir . '/extras' ) ) {
			mkdir( $this->plugin_dir . '/extras' );
		}

		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'paths' => $paths ) )->run();

		return $this->plugin->get_layers();
	}

	/**
	 * Writes a top-level admin page file returning an AdminPage with that title.
	 *
	 * @param string $file  The file, relative to the plugin.
	 * @param string $title The page's title.
	 * @return void
	 */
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

	/**
	 * Writes a post type file with that singular name.
	 *
	 * @param string $file The file, relative to the plugin.
	 * @param string $name The singular name.
	 * @return void
	 */
	private function write_post_type( string $file, string $name ): void {
		$this->write_plugin_file(
			$file,
			"<?php\nuse Zestry\\WPToolkit\\Modules\\PostTypes\\PostType;\n"
				. "return new class extends PostType {\n"
				. "public function singular_name(): string { return '{$name}'; }\n"
				. "public function plural_name(): string { return '{$name}s'; }\n};\n"
		);
	}

	/**
	 * Looks like an admin request from an administrator, so AdminPages registers on `admin_menu`.
	 *
	 * @return void
	 */
	private function be_in_admin(): void {
		set_current_screen( 'dashboard' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}
}
