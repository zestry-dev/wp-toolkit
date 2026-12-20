<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Core;

use WP_Block_Type_Registry;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Exceptions\ModuleException;
use Zestry\WPToolkit\Modules\Abilities\Abilities;
use Zestry\WPToolkit\Modules\AdminPages\AdminPages;
use Zestry\WPToolkit\Modules\Assets\Assets;
use Zestry\WPToolkit\Modules\Blocks\Blocks;
use Zestry\WPToolkit\Modules\CLI\CLI;
use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Modules\Fields\Fields;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * An add-on that conflicts with the plugin, outside plugin debug mode.
 *
 * Its conflicting part gives way and the site keeps running. Each test pins one
 * way an add-on used to take a live site down.
 *
 * @covers \Zestry\WPToolkit\Kernel\Layers
 */
final class LayerAddOnTest extends TestCase {

	/** @var string[] */
	private array $outside = array();

	public function tear_down(): void {
		foreach ( $this->outside as $dir ) {
			$this->remove_dir( $dir );
		}

		$registry = WP_Block_Type_Registry::get_instance();

		foreach ( array_keys( $registry->get_all_registered() ) as $name ) {
			if ( str_starts_with( $name, 'zestry-test/' ) ) {
				$registry->unregister( $name );
			}
		}

		$GLOBALS['admin_page_hooks'] = array();
		set_current_screen( 'front' );
		\WP_CLI::reset();
		parent::tear_down();
	}

	// ------------------------------------------------------------------
	// Files and names, as a module reads them.
	// ------------------------------------------------------------------

	public function test_an_add_on_block_named_like_the_plugins_gives_way(): void {
		$json = (string) wp_json_encode( array( 'apiVersion' => 3, 'name' => 'zestry-test/notice', 'title' => 'N', 'category' => 'widgets' ) );
		$this->write_plugin_file( 'build/blocks/notice/block.json', $json );
		$addon = $this->outside_dir();
		$this->put( $addon . '/build/blocks/notice-more/block.json', $json );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'addon', $addon )->run();
		$this->plugin->get( Blocks::class );
		do_action( 'init' );

		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'zestry-test/notice' ) );
		$this->assertStringContainsString( 'build/blocks/notice-more/block.json', $this->plugin->get_layers()->get_conflicts()['addon'][0] );
	}

	public function test_an_add_on_entry_named_like_the_plugins_gives_way(): void {
		$this->write_plugin_file( 'build/assets-manifest.php', $this->manifest( 'v1' ) );
		$addon = $this->outside_dir();
		$this->put( $addon . '/build/assets-manifest.php', $this->manifest( 'v2' ) );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'addon', $addon )->run();

		$this->assertSame( 'v1', $this->plugin->get( Assets::class )->get_build_manifest()['zestry-test_admin']['version'] );
		$this->assertArrayHasKey( 'addon', $this->plugin->get_layers()->get_conflicts() );
	}

	public function test_an_add_on_manifest_from_an_older_build_is_left_out(): void {
		$this->write_plugin_file( 'build/assets-manifest.php', $this->manifest( 'v1' ) );
		$addon = $this->outside_dir();
		$this->put( $addon . '/build/assets-manifest.php', "<?php return array( 'entries/report' => array( 'asset' => array() ) );" );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'addon', $addon )->run();

		$this->assertSame( array( 'zestry-test_admin' ), array_keys( $this->plugin->get( Assets::class )->get_build_manifest() ) );
		$this->assertStringContainsString( 'cannot be read by this version', $this->plugin->get_layers()->get_conflicts()['addon'][0] );
	}

	public function test_an_add_on_field_with_the_plugins_meta_key_gives_way(): void {
		$this->write_plugin_file( 'resources/fields/rating.php', $this->field( 'plugin' ) );
		$addon = $this->outside_dir();
		$this->put( $addon . '/resources/fields/more/rating.php', $this->field( 'addon' ) );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'addon', $addon )->run();

		$this->assertSame( 'plugin', $this->plugin->get( Fields::class )->get_discovered_fields()['post']['post']['rating']->description() );
		$this->assertArrayHasKey( 'addon', $this->plugin->get_layers()->get_conflicts() );
	}

	public function test_an_add_on_field_left_out_is_not_registered(): void {
		$this->write_plugin_file( 'resources/fields/rating.php', $this->field( 'plugin', 'false' ) );
		$addon = $this->outside_dir();
		// Sorts after the plugin's file, and disagrees about protection.
		$this->put( $addon . '/resources/fields/zz/rating.php', $this->field( 'addon', 'true' ) );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'addon', $addon )->run();

		$fields = $this->plugin->get( Fields::class );

		$this->assertCount( 1, $fields->get_all_fields() );
		$this->assertSame( 'plugin', get_registered_meta_keys( 'post', 'post' )['rating']['description'] );
		$this->assertFalse( is_protected_meta( 'rating', 'post' ) );
		$this->assertArrayHasKey( 'addon', $this->plugin->get_layers()->get_conflicts() );

		unregister_meta_key( 'post', 'rating', 'post' );
	}

	public function test_an_add_on_block_whose_name_another_plugin_took_is_left_out(): void {
		register_block_type( 'zestry-test/taken', array( 'title' => 'Taken' ) );
		// WordPress reports the second registration itself.
		$this->setExpectedIncorrectUsage( 'WP_Block_Type_Registry::register' );
		$addon = $this->outside_dir();
		$this->put( $addon . '/build/blocks/taken/block.json', (string) wp_json_encode( array( 'apiVersion' => 3, 'name' => 'zestry-test/taken', 'title' => 'T', 'category' => 'widgets' ) ) );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'addon', $addon )->run();
		$this->plugin->get( Blocks::class );
		do_action( 'init' );

		$this->assertSame( 'Taken', WP_Block_Type_Registry::get_instance()->get_registered( 'zestry-test/taken' )->title );
		$this->assertStringContainsString( 'build/blocks/taken/block.json', $this->plugin->get_layers()->get_conflicts()['addon'][0] );
	}

	/**
	 * A file of an add-on that returns the wrong value is left out, in each module that reads one.
	 *
	 * @dataProvider provide_broken_add_on_files
	 *
	 * @param string $folder What the module reads.
	 * @param string $module The module's class.
	 */
	public function test_an_add_on_file_that_returns_the_wrong_value_is_left_out( string $folder, string $module ): void {
		$addon = $this->outside_dir();
		$this->put( $addon . '/' . $folder . '/broken.php', "<?php\nreturn 42;\n" );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'addon', $addon )->run();
		$instance = $this->plugin->get( $module );

		if ( $instance instanceof Fields ) {
			$this->assertSame( array(), $instance->get_all_fields() );
		} elseif ( $instance instanceof \Zestry\WPToolkit\Modules\PostTypes\PostTypes ) {
			$this->assertFalse( post_type_exists( 'broken' ) );
		} elseif ( $instance instanceof Abilities ) {
			$this->assertSame( array(), $instance->get_discovered_abilities() );
		} elseif ( $instance instanceof \Zestry\WPToolkit\Modules\RestApi\RestApi ) {
			$this->assertSame( array(), $instance->get_discovered_routes() );
		} elseif ( $instance instanceof AdminPages ) {
			$this->assertSame( array(), $instance->get_discovered_pages() );
		} elseif ( $instance instanceof \Zestry\WPToolkit\Modules\Queue\Queue ) {
			$this->assertSame( array(), $instance->get_discovered_jobs() );
		}

		$this->assertStringContainsString( 'broken.php', $this->plugin->get_layers()->get_conflicts()['addon'][0] );
	}

	/**
	 * The folders and modules for the test above.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function provide_broken_add_on_files(): array {
		return array(
			'field'     => array( 'resources/fields', Fields::class ),
			'post type' => array( 'resources/post-types', \Zestry\WPToolkit\Modules\PostTypes\PostTypes::class ),
			'ability'   => array( 'resources/abilities', Abilities::class ),
			'route'     => array( 'resources/routes', \Zestry\WPToolkit\Modules\RestApi\RestApi::class ),
			'page'      => array( 'resources/admin-pages', AdminPages::class ),
			'job'       => array( 'resources/jobs', \Zestry\WPToolkit\Modules\Queue\Queue::class ),
			'schedule'  => array( 'resources/schedules', \Zestry\WPToolkit\Modules\Cron\Cron::class ),
		);
	}

	/**
	 * Add-ons that remove the plugin's files leave a later layer's folder entry what it met.
	 *
	 * @dataProvider provide_files_beside_the_removed_one
	 *
	 * @param array<string, string> $plugin_files The plugin's files under the folder.
	 * @param string[]              $removed      What each add-on removes, one add-on each.
	 */
	public function test_add_ons_removing_files_never_leave_a_later_entry_with_nothing( array $plugin_files, array $removed ): void {
		foreach ( $plugin_files as $file => $contents ) {
			$this->write_plugin_file( 'resources/x/sub/' . $file, $contents );
		}

		mkdir( $this->plugin_dir . '/extras' );
		$this->turn_off_plugin_debug();

		foreach ( $removed as $index => $path ) {
			$this->plugin->add_layer( 'addon' . $index, $this->outside_dir(), static fn (): array => array( 'paths' => array( 'remove' => array( $path ) ) ), null, 5 + $index );
		}

		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/sub' ) ) ) )->run();

		$this->assertSame( array(), $this->plugin->get_layers()->get_skipped() );
		$this->assertSame( array(), $this->plugin->get_layers()->find_files( 'resources/x', array( 'php' ), 0 ) );
	}

	/**
	 * The cases for the test above.
	 *
	 * @return array<string, array{0: array<string, string>, 1: string[]}>
	 */
	public static function provide_files_beside_the_removed_one(): array {
		return array(
			'two add-ons'          => array( array( 'a.php' => '<?php', 'b.php' => '<?php' ), array( 'resources/x/sub/a.php', 'resources/x/sub/b.php' ) ),
			'a pruned file'        => array( array( 'a.php' => '<?php', '-draft.php' => '<?php' ), array( 'resources/x/sub/a.php' ) ),
			'another extension'    => array( array( 'a.php' => '<?php', 'notes.txt' => 'n' ), array( 'resources/x/sub/a.php' ) ),
		);
	}

	public function test_an_add_on_meta_box_that_returns_the_wrong_value_is_left_out_on_save(): void {
		$addon = $this->outside_dir();
		$this->put( $addon . '/resources/meta-boxes/broken.php', "<?php\nreturn 42;\n" );
		$this->turn_off_plugin_debug();
		$this->plugin->add_layer( 'addon', $addon )->run();
		$this->plugin->get( \Zestry\WPToolkit\Modules\MetaBoxes\MetaBoxes::class );

		$this->assertIsInt( wp_insert_post( array( 'post_title' => 'x', 'post_status' => 'publish' ) ) );
		$this->assertStringContainsString( 'broken.php', $this->plugin->get_layers()->get_conflicts()['addon'][0] );
	}

	public function test_an_add_on_array_field_without_items_is_left_out(): void {
		$addon = $this->outside_dir();
		$this->put(
			$addon . '/resources/fields/tags.php',
			"<?php\nreturn new class extends \\Zestry\\WPToolkit\\Modules\\Fields\\Field {\n"
				. "public function subtypes(): array { return array( 'post' ); }\n"
				. "public function type(): string { return 'array'; }\n"
				. "public function is_shown_in_rest(): bool|array { return true; }\n};\n"
		);
		$this->turn_off_plugin_debug();
		$this->plugin->add_layer( 'addon', $addon )->run();
		$this->plugin->get( Fields::class );

		$this->assertArrayNotHasKey( 'tags', get_registered_meta_keys( 'post', 'post' ) );
		$this->assertStringContainsString( 'tags.php', $this->plugin->get_layers()->get_conflicts()['addon'][0] );
	}

	public function test_an_add_on_post_type_wordpress_refuses_is_left_out(): void {
		$addon = $this->outside_dir();
		$this->put(
			$addon . '/resources/post-types/a-very-long-post-type-name.php',
			"<?php\nreturn new class extends \\Zestry\\WPToolkit\\Modules\\PostTypes\\PostType {\n"
				. "public function singular_name(): string { return 'Thing'; }\n"
				. "public function plural_name(): string { return 'Things'; }\n};\n"
		);
		$this->turn_off_plugin_debug();
		$this->plugin->add_layer( 'addon', $addon )->run();

		// WordPress reports the refused name itself.
		$this->setExpectedIncorrectUsage( 'register_post_type' );
		$this->plugin->get( \Zestry\WPToolkit\Modules\PostTypes\PostTypes::class );

		$this->assertStringContainsString( 'a-very-long-post-type-name.php', $this->plugin->get_layers()->get_conflicts()['addon'][0] );
	}

	public function test_an_add_on_route_with_an_unbound_token_is_left_out(): void {
		$addon = $this->outside_dir();
		$this->put(
			$addon . '/resources/routes/widgets.php',
			"<?php\nuse Zestry\\WPToolkit\\Modules\\RestApi\\Route;\nuse Zestry\\WPToolkit\\Modules\\RestApi\\RestRoute;\n"
				. "return Route::get( 'v1', '/widgets/{id}', new class extends RestRoute {\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( array() ); }\n"
				. "} );\n"
		);
		$this->turn_off_plugin_debug();
		$this->plugin->add_layer( 'addon', $addon )->run();

		$this->plugin->get( \Zestry\WPToolkit\Modules\RestApi\RestApi::class )->register_routes();

		$this->assertStringContainsString( 'widgets.php', $this->plugin->get_layers()->get_conflicts()['addon'][0] );
	}

	public function test_an_add_on_broken_job_leaves_the_plugins_dispatch_working(): void {
		$this->write_plugin_file(
			'resources/jobs/send.php',
			"<?php\nreturn new class extends \\Zestry\\WPToolkit\\Modules\\Queue\\Job {\n"
				. "public function handle( array \$payload ): bool|\\WP_Error { return true; }\n};\n"
		);
		$addon = $this->outside_dir();
		$this->put( $addon . '/resources/jobs/broken.php', "<?php\nreturn 42;\n" );
		$this->turn_off_plugin_debug();
		$this->plugin->add_layer( 'addon', $addon )->run();

		$this->assertSame( array( 'send' ), array_keys( $this->plugin->get( \Zestry\WPToolkit\Modules\Queue\Queue::class )->get_discovered_jobs() ) );
	}

	public function test_an_add_on_ability_named_like_the_plugins_gives_way(): void {
		$this->write_plugin_file( 'resources/abilities/pages/compose.php', $this->ability() );
		$addon = $this->outside_dir();
		$this->put( $addon . '/resources/abilities/more/compose.php', $this->ability() );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'addon', $addon )->run();
		$abilities = $this->plugin->make( Abilities::class );

		$this->assertCount( 1, $abilities->get_discovered_abilities() );
		$this->assertArrayHasKey( 'addon', $this->plugin->get_layers()->get_conflicts() );
	}

	/**
	 * Two folders of one plugin reaching one ability used to replace one another without a word.
	 */
	public function test_two_ability_files_of_the_plugin_with_one_name_throw(): void {
		$this->write_plugin_file( 'resources/abilities/pages/compose.php', $this->ability() );
		$this->write_plugin_file( 'resources/abilities/posts/compose.php', $this->ability() );
		$this->plugin->run();

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'Two abilities resolve to the name "zestry-test/compose"' );

		$this->plugin->make( Abilities::class )->get_discovered_abilities();
	}

	/**
	 * WP-CLI throws for every command when a leaf gains a subcommand.
	 */
	public function test_an_add_on_command_named_like_a_plugin_folder_gives_way(): void {
		$this->write_plugin_file( 'resources/commands/cache/clear.php', $this->command() );
		$addon = $this->outside_dir();
		$this->put( $addon . '/resources/commands/cache.php', $this->command() );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'addon', $addon )->run();
		$this->plugin->get( CLI::class )->register_commands();

		$this->assertSame( array( 'zestry-test cache clear' ), $this->added_commands() );
		$this->assertArrayHasKey( 'addon', $this->plugin->get_layers()->get_conflicts() );
	}

	public function test_an_add_on_command_named_like_a_modules_command_gives_way(): void {
		$addon = $this->outside_dir();
		$this->put( $addon . '/resources/commands/migrations/run.php', $this->command() );
		$this->turn_off_plugin_debug();
		$this->plugin->add_layer( 'addon', $addon )->run();

		$cli = $this->plugin->get( CLI::class );
		$cli->register_command(
			'migrations run',
			new class() extends Command {
				public function handle( array $args, array $assoc_args ): void {}
			}
		);
		$cli->register_commands();

		$this->assertSame( array( 'zestry-test migrations run' ), $this->added_commands() );
	}

	public function test_an_add_on_command_registered_in_php_with_a_plugin_files_name_gives_way(): void {
		$this->write_plugin_file( 'resources/commands/report.php', $this->command() );
		$addon = $this->outside_dir();
		$this->put( $addon . '/lib/report.php', $this->command() );
		$this->turn_off_plugin_debug();
		$this->plugin->add_layer( 'addon', $addon )->run();

		$this->plugin->get( CLI::class )->register_commands();
		CLI::register_command_for( $this->plugin, 'report', require $addon . '/lib/report.php' );

		$this->assertSame( array( 'zestry-test report' ), $this->added_commands() );
		$this->assertArrayHasKey( 'addon', $this->plugin->get_layers()->get_conflicts() );
	}

	public function test_an_add_on_command_named_like_a_modules_command_namespace_gives_way(): void {
		$addon = $this->outside_dir();
		$this->put( $addon . '/resources/commands/migrations.php', $this->command() );
		$this->turn_off_plugin_debug();
		$this->plugin->add_layer( 'addon', $addon )->run();

		$cli = $this->plugin->get( CLI::class );
		$cli->register_command(
			'migrations run',
			new class() extends Command {
				public function handle( array $args, array $assoc_args ): void {}
			}
		);
		$cli->register_commands();

		$this->assertSame( array( 'zestry-test migrations run' ), $this->added_commands() );
	}

	/**
	 * Of two add-ons, the later gives way, whichever file sorts first.
	 */
	public function test_of_two_add_ons_reaching_one_page_the_later_gives_way(): void {
		set_current_screen( 'dashboard' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$first  = $this->outside_dir();
		$second = $this->outside_dir();
		$this->put( $first . '/resources/admin-pages/reports/index.php', $this->page( 'First' ) );
		$this->put( $second . '/resources/admin-pages/reports.php', $this->page( 'Second' ) );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'first', $first )->add_layer( 'second', $second )->run();
		$pages = $this->plugin->get( AdminPages::class )->get_discovered_pages();

		$this->assertSame( 'First', $pages['zestry-test_reports']->title() );
		$this->assertSame( array( 'second' ), array_keys( $this->plugin->get_layers()->get_conflicts() ) );
	}

	/**
	 * An add-on's override whose file is used lost nothing, so nothing is reported.
	 */
	public function test_an_add_on_override_whose_file_is_used_is_no_conflict(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$one = $this->outside_dir();
		$two = $this->outside_dir();
		$this->put( $two . '/resources/x/a.php', '<?php' );
		$this->turn_off_plugin_debug();

		$this->plugin
			->add_layer( 'one', $one, static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/a.php' ) ) ) )
			->add_layer( 'two', $two, static fn (): array => array( 'paths' => array( 'override' => array( 'resources/x/a.php' ) ) ) )
			->run();

		$this->assertSame( array( 'a.php' => $two . '/resources/x/a.php' ), $this->plugin->get_layers()->find_files( 'resources/x' ) );
		$this->assertArrayNotHasKey( 'two', $this->plugin->get_layers()->get_conflicts() );
	}

	// ------------------------------------------------------------------
	// An add-on against a later layer of the plugin itself: refused as it applies.
	// ------------------------------------------------------------------

	public function test_an_add_on_removing_one_file_of_a_folder_a_later_layer_removes_applies(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		$this->write_plugin_file( 'resources/x/b.php', '<?php' );
		mkdir( $this->plugin_dir . '/extras' );
		$addon = $this->outside_dir();
		$this->turn_off_plugin_debug();

		$this->plugin
			->add_layer( 'addon', $addon, static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/a.php' ) ) ), null, 5 )
			->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x' ) ) ) )
			->run();

		$this->assertSame( array(), $this->plugin->get_layers()->get_skipped() );
		$this->assertArrayHasKey( 'addon', $this->plugin->get_layers()->get_applied() );
	}

	public function test_an_add_on_removing_the_only_file_of_a_folder_a_later_layer_removes_applies(): void {
		$this->write_plugin_file( 'resources/x/a.php', '<?php' );
		mkdir( $this->plugin_dir . '/extras' );
		$addon = $this->outside_dir();
		$this->turn_off_plugin_debug();

		$this->plugin
			->add_layer( 'addon', $addon, static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x/a.php' ) ) ), null, 5 )
			->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'paths' => array( 'remove' => array( 'resources/x' ) ) ) )
			->run();

		$this->assertSame( array(), $this->plugin->get_layers()->get_skipped() );
		$this->assertSame( array(), $this->plugin->get_layers()->find_files( 'resources/x', array( 'php' ), 0 ) );
	}

	public function test_an_add_on_folder_override_without_the_plugins_file_is_skipped(): void {
		$this->write_plugin_file( 'resources/x/settings.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/settings.php', '<?php' );
		$addon = $this->outside_dir();
		$this->put( $addon . '/resources/x/other.php', '<?php' );
		$this->turn_off_plugin_debug();

		$this->plugin
			->add_layer( 'addon', $addon, static fn (): array => array( 'paths' => array( 'override' => array( 'resources/x' ) ) ), null, 5 )
			->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'paths' => array( 'override' => array( 'resources/x/settings.php' ) ) ) )
			->run();

		$this->assertSame( array( 'addon' ), array_column( $this->plugin->get_layers()->get_skipped(), 'name' ) );
		$this->assertSame( array( 'settings.php' => $this->plugin_dir . '/extras/resources/x/settings.php' ), $this->plugin->get_layers()->find_files( 'resources/x' ) );
	}

	/**
	 * A folder override that has the file the plugin's layer lists is a chain, not a conflict.
	 */
	public function test_an_add_on_folder_override_with_the_plugins_file_applies(): void {
		$this->write_plugin_file( 'resources/x/settings.php', '<?php' );
		$this->write_plugin_file( 'extras/resources/x/settings.php', '<?php' );
		$addon = $this->outside_dir();
		$this->put( $addon . '/resources/x/settings.php', '<?php' );
		$this->turn_off_plugin_debug();

		$this->plugin
			->add_layer( 'addon', $addon, static fn (): array => array( 'paths' => array( 'override' => array( 'resources/x' ) ) ), null, 5 )
			->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'paths' => array( 'override' => array( 'resources/x/settings.php' ) ) ) )
			->run();

		$this->assertSame( array(), $this->plugin->get_layers()->get_skipped() );
		$this->assertSame( $this->plugin_dir . '/extras/resources/x/settings.php', $this->plugin->get_layers()->locate( 'resources/x/settings.php' ) );
	}

	public function test_an_add_on_removing_a_module_a_later_layer_removes_is_skipped(): void {
		mkdir( $this->plugin_dir . '/extras' );
		$remove = static fn (): array => array( 'modules' => array( 'remove' => array( LayerWelcome::class ) ) );
		$this->turn_off_plugin_debug();

		$this->plugin
			->declare( LayerWelcome::class )
			->add_layer( 'addon', $this->outside_dir(), $remove, null, 5 )
			->add_layer( 'extras', $this->plugin_dir . '/extras', $remove )
			->run();

		$this->assertSame( array( 'addon' ), array_column( $this->plugin->get_layers()->get_skipped(), 'name' ) );
		$this->assertArrayHasKey( 'extras', $this->plugin->get_layers()->get_applied() );
	}

	public function test_an_add_on_overriding_a_module_a_later_layer_removes_is_skipped(): void {
		mkdir( $this->plugin_dir . '/extras' );
		$addon = $this->outside_dir();
		$this->put( $addon . '/bootstrap.php', "<?php\nreturn array( \\" . LayerCustomCompiler::class . "::class );\n" );
		$this->turn_off_plugin_debug();

		$this->plugin
			->declare( LayerCompiler::class )
			->add_layer( 'addon', $addon, static fn (): array => array( 'modules' => array( 'override' => array( LayerCompiler::class => LayerCustomCompiler::class ) ) ), null, 5 )
			->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'modules' => array( 'remove' => array( LayerCompiler::class ) ) ) )
			->run();

		$this->assertSame( array( 'addon' ), array_column( $this->plugin->get_layers()->get_skipped(), 'name' ) );
	}

	public function test_an_add_on_configuring_a_module_built_before_run_is_skipped(): void {
		$addon = $this->outside_dir();
		$this->put( $addon . '/bootstrap.php', "<?php\nreturn array( \\" . LayerWelcome::class . "::class => static function ( \$m ): void {} );\n" );
		$this->turn_off_plugin_debug();
		$this->plugin->declare( LayerWelcome::class );
		$this->plugin->get( LayerWelcome::class );

		$this->plugin->add_layer( 'addon', $addon )->run();

		$this->assertStringContainsString( 'which is already built', $this->plugin->get_layers()->get_skipped()[0]['reason'] );
	}

	// ------------------------------------------------------------------
	// An add-on's own setup mistakes.
	// ------------------------------------------------------------------

	public function test_an_invalid_add_layer_from_another_plugin_is_skipped(): void {
		$addon  = $this->outside_dir();
		$plugin = $this->plugin;
		$this->turn_off_plugin_debug();

		add_action(
			$plugin->get_before_run_hook(),
			static function () use ( $plugin, $addon ): void {
				$plugin->add_layer( 'Not_Valid', $addon );
				$plugin->add_layer( 'relative', 'addon/folder' );
			}
		);
		$plugin->run();

		$this->assertSame( array( 'Not_Valid', 'relative' ), array_column( $plugin->get_layers()->get_skipped(), 'name' ) );
		$this->assertNotFalse( has_action( 'admin_notices' ) );
	}

	public function test_an_invalid_add_layer_from_another_plugin_throws_in_debug(): void {
		$plugin = $this->plugin;

		add_action(
			$plugin->get_before_run_hook(),
			static function () use ( $plugin ): void {
				$plugin->add_layer( 'Not_Valid', '/tmp' );
			}
		);

		$this->expectException( \InvalidArgumentException::class );

		$plugin->run();
	}

	/**
	 * The plugin's own entry file still throws: the release carries the mistake.
	 */
	public function test_an_add_on_layer_added_after_the_plugin_started_is_skipped(): void {
		$addon = $this->outside_dir();
		$this->turn_off_plugin_debug();
		$this->plugin->run();

		$this->plugin->add_layer( 'addon', $addon );

		$this->assertSame( 'addon', $this->plugin->get_layers()->get_skipped()[0]['name'] );
		$this->assertStringContainsString( 'added too late', $this->plugin->get_layers()->get_skipped()[0]['reason'] );
	}

	public function test_a_layer_of_the_plugin_added_after_run_throws(): void {
		$this->turn_off_plugin_debug();
		$this->plugin->run();

		$this->expectException( \LogicException::class );

		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras' );
	}

	public function test_an_invalid_add_layer_in_the_entry_file_throws(): void {
		$this->turn_off_plugin_debug();

		$this->expectException( \InvalidArgumentException::class );

		$this->plugin->add_layer( 'Not_Valid', $this->outside_dir() );
	}

	public function test_an_add_on_whose_config_throws_is_skipped(): void {
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'addon', $this->outside_dir(), static function (): array { throw new \RuntimeException( 'boom' ); } )->run();

		$this->assertStringContainsString( 'threw: boom', $this->plugin->get_layers()->get_skipped()[0]['reason'] );
	}

	public function test_an_add_on_whose_bootstrap_does_not_parse_is_skipped(): void {
		$addon = $this->outside_dir();
		$this->put( $addon . '/bootstrap.php', "<?php\nreturn array(\n" );
		$this->turn_off_plugin_debug();

		$this->plugin->add_layer( 'addon', $addon )->run();

		$this->assertSame( array( 'addon' ), array_column( $this->plugin->get_layers()->get_skipped(), 'name' ) );
	}

	public function test_an_add_on_whose_config_throws_throws_in_debug(): void {
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'boom' );

		$this->plugin->add_layer( 'addon', $this->outside_dir(), static function (): array { throw new \RuntimeException( 'boom' ); } )->run();
	}

	public function test_a_layer_of_the_plugin_whose_config_throws_throws(): void {
		mkdir( $this->plugin_dir . '/extras' );
		$this->turn_off_plugin_debug();

		$this->expectException( \RuntimeException::class );

		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras', static function (): array { throw new \RuntimeException( 'boom' ); } )->run();
	}

	// ------------------------------------------------------------------
	// Helpers.
	// ------------------------------------------------------------------

	/**
	 * A folder outside the plugin, for an add-on.
	 *
	 * @return string
	 */
	private function outside_dir(): string {
		$dir             = $this->make_temp_dir( 'zestry-addon-' );
		$this->outside[] = $dir;

		return $dir;
	}

	/**
	 * Writes a file, making its folder.
	 *
	 * @param string $file     The file, absolute.
	 * @param string $contents Its contents.
	 * @return void
	 */
	private function put( string $file, string $contents ): void {
		if ( ! is_dir( dirname( $file ) ) ) {
			mkdir( dirname( $file ), 0777, true );
		}

		file_put_contents( $file, $contents );
	}

	/**
	 * A build manifest with one `admin` entry.
	 *
	 * @param string $version The entry's version, to tell two apart.
	 * @return string
	 */
	private function manifest( string $version ): string {
		$row = array(
			'zestry-test_admin' => array(
				'source'       => 'entry',
				'name'         => 'admin',
				'kind'         => 'script',
				'js'           => 'entries/admin.js',
				'dependencies' => array(),
				'version'      => $version,
			),
		);

		return '<?php return ' . var_export( $row, true ) . ';';
	}

	/**
	 * A post field, described so two can be told apart.
	 *
	 * @param string $description Its description.
	 * @param string $protected   What is_protected() returns, as PHP.
	 * @return string
	 */
	private function field( string $description, string $protected = 'null' ): string {
		return "<?php\nreturn new class extends \\Zestry\\WPToolkit\\Modules\\Fields\\Field {\n"
			. "public function subtypes(): array { return array( 'post' ); }\n"
			. "public function is_protected(): ?bool { return {$protected}; }\n"
			. "public function description(): string { return '{$description}'; }\n};\n";
	}

	/**
	 * An ability file.
	 *
	 * @return string
	 */
	private function ability(): string {
		return "<?php\nreturn new class extends \\Zestry\\WPToolkit\\Modules\\Abilities\\Ability {\n"
			. "public function label(): string { return 'Compose'; }\n"
			. "public function description(): string { return 'Composes.'; }\n"
			. "public function effect(): \\Zestry\\WPToolkit\\Modules\\Abilities\\Effect { return \\Zestry\\WPToolkit\\Modules\\Abilities\\Effect::Read; }\n"
			. "public function permission_check( mixed \$input ): bool { return true; }\n"
			. "public function handle( mixed \$input ): mixed { return null; }\n};\n";
	}

	/**
	 * A command file.
	 *
	 * @return string
	 */
	private function command(): string {
		return "<?php\nreturn new class extends \\Zestry\\WPToolkit\\Modules\\CLI\\Command {\n"
			. "public function handle( array \$args, array \$assoc_args ): void {}\n};\n";
	}

	/**
	 * An admin page with a title.
	 *
	 * @param string $title The title.
	 * @return string
	 */
	private function page( string $title ): string {
		return "<?php\nreturn new class extends \\Zestry\\WPToolkit\\Modules\\AdminPages\\AdminPage {\n"
			. "public function title(): string { return '{$title}'; }\n"
			. "public function capability(): string { return 'manage_options'; }\n"
			. "public function render(): void {}\n};\n";
	}

	/**
	 * The names WP-CLI was given.
	 *
	 * @return string[]
	 */
	private function added_commands(): array {
		return array_values( array_column( array_filter( \WP_CLI::$calls, static fn ( array $call ): bool => 'add_command' === $call[0] ), 1 ) );
	}
}
