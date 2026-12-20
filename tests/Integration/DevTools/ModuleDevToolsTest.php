<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\DevTools;

use Zestry\WPToolkit\DevTools\Abstracts\ModuleDevTools;
use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;
use Zestry\WPToolkit\DevTools\DevToolsMap;
use Zestry\WPToolkit\DevTools\Make\MakeDevTools;
use Zestry\WPToolkit\DevTools\Make\MakeLayer;
use Zestry\WPToolkit\DevTools\Tooling;
use Zestry\WPToolkit\DevTools\Make\MakeModule;
use Zestry\WPToolkit\DevTools\Make\MakePage;
use Zestry\WPToolkit\DevTools\Make\MakeRoute;
use Zestry\WPToolkit\DevTools\Make\MakeSchedule;
use Zestry\WPToolkit\DevTools\MakeCommands;
use Zestry\WPToolkit\DevTools\RuntimePlugin;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Modules\Cron\Cron;
use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * The DevTools map: each module's tooling, and the two commands that ask it.
 *
 * Every test runs a real plugin under WP_PLUGIN_DIR, published where the
 * commands look for a running one, with files in its own folder and in a layer.
 *
 * @covers \Zestry\WPToolkit\DevTools\DevToolsMap
 * @covers \Zestry\WPToolkit\DevTools\Abstracts\ModuleDevTools
 */
final class ModuleDevToolsTest extends TestCase {

	private string $target_dir = '';

	public function set_up(): void {
		parent::set_up();

		$this->target_dir = untrailingslashit( WP_PLUGIN_DIR ) . '/zestry-tools-test-' . uniqid();
		mkdir( $this->target_dir, 0777, true );

		file_put_contents( $this->target_dir . '/plugin.php', "<?php\n/**\n * Plugin Name: Tools Test\n * Version: 1.0.0\n */\n" );
		file_put_contents(
			$this->target_dir . '/zestry.json',
			(string) json_encode(
				array(
					'namespace'   => 'Acme\\Plugin',
					'root'        => 'lib',
					'text_domain' => 'acme-plugin',
				)
			)
		);
	}

	public function tear_down(): void {
		ToolsTestMakeReport::$stub = 'module.php.stub';
		unset( $GLOBALS[ RuntimePlugin::REGISTRY ] );
		$this->remove_dir( $this->target_dir );
		parent::tear_down();
	}

	public function test_lists_each_route_with_its_method_and_full_path(): void {
		$this->write_route( 'resources/routes/get-widgets.php', 'get', '/widgets' );
		$this->start();

		$rows = $this->registrations( 'rest-api' );

		$this->assertSame( array( 'GET /zestry-test/v1/widgets' ), array_column( $rows, 'name' ) );
		$this->assertSame( 'resources/routes/get-widgets.php', $rows[0]['file'] );
		$this->assertSame( 'base', $rows[0]['layer'] );
	}

	/**
	 * The layer is worked out from the file, so a describer never deals in layers.
	 */
	public function test_names_the_layer_a_registration_came_from(): void {
		$this->write_route( 'resources/routes/get-widgets.php', 'get', '/widgets' );
		$this->write_route( 'extras/resources/routes/save-widget.php', 'post', '/widgets' );
		$this->start( true );

		$rows = array_column( $this->registrations( 'rest-api' ), null, 'name' );

		$this->assertSame( 'extras', $rows['POST /zestry-test/v1/widgets']['layer'] );
		$this->assertSame( 'extras/resources/routes/save-widget.php', $rows['POST /zestry-test/v1/widgets']['file'] );
		$this->assertSame( 'base', $rows['GET /zestry-test/v1/widgets']['layer'] );
	}

	/**
	 * Pages are added to the menu on `admin_menu`, which WP-CLI never fires.
	 */
	public function test_lists_admin_pages_without_building_the_menu(): void {
		$this->write_page( 'resources/admin-pages/settings.php', 'Settings' );
		$this->start();

		$rows = $this->registrations( 'admin-pages' );

		$this->assertSame( array( 'zestry-test_settings' ), array_column( $rows, 'name' ) );
		$this->assertStringContainsString( '"Settings", manage_options', $rows[0]['detail'] );
		$this->assertSame( 'resources/admin-pages/settings.php', $rows[0]['file'] );
	}

	public function test_lists_schedules_actions_post_types_and_jobs(): void {
		$this->write_schedule( 'resources/schedules/sync.php' );
		$this->write(
			'resources/actions/save.php',
			"<?php\nuse Zestry\\WPToolkit\\Modules\\Ajax\\AjaxAction;\nreturn new class extends AjaxAction {\n"
				. "public function permission_check(): bool { return true; }\n"
				. "public function handle(): mixed { return null; }\n};\n"
		);
		$this->write(
			'resources/post-types/book.php',
			"<?php\nuse Zestry\\WPToolkit\\Modules\\PostTypes\\PostType;\nreturn new class extends PostType {\n"
				. "public function singular_name(): string { return 'Book'; }\n"
				. "public function plural_name(): string { return 'Books'; }\n};\n"
		);
		$plugin = $this->start();

		$this->assertSame( array( 'zestry-test_sync' ), array_column( $this->registrations( 'cron' ), 'name' ) );
		$this->assertSame( 'daily, not scheduled', $this->registrations( 'cron' )[0]['detail'] );

		$plugin->get( Cron::class )->schedule( 'sync' );
		$this->assertStringStartsWith( 'daily, next ', $this->registrations( 'cron' )[0]['detail'] );
		wp_clear_scheduled_hook( 'zestry-test_sync' );

		$this->assertSame( array( 'zestry-test_save' ), array_column( $this->registrations( 'ajax' ), 'name' ) );
		$this->assertSame( array( 'book' ), array_column( $this->registrations( 'post-types' ), 'name' ) );
	}

	/**
	 * Every module's tooling runs on a plugin with nothing in its folders.
	 */
	public function test_every_tool_runs_on_a_plugin_with_no_files(): void {
		$this->start();

		$this->describe( array( 'registrations' ), array( 'format' => 'json' ) );

		$this->assertSame( array(), $this->last_items() );
	}

	public function test_lists_fields_and_jobs(): void {
		$this->write(
			'resources/fields/_acme_secret.php',
			"<?php\nuse Zestry\\WPToolkit\\Modules\\Fields\\Field;\nreturn new class extends Field {};\n"
		);
		$this->write(
			'resources/jobs/send-receipt.php',
			"<?php\nuse Zestry\\WPToolkit\\Modules\\Queue\\Job;\nreturn new class extends Job {\n"
				. "public function handle( array \$payload ): bool|\\WP_Error { return true; }\n};\n"
		);
		$this->start();

		$fields = $this->registrations( 'fields' );
		$this->assertSame( array( '_acme_secret' ), array_column( $fields, 'name' ) );
		$this->assertSame( 'post meta, string', $fields[0]['detail'] );

		$jobs = $this->registrations( 'queue' );
		$this->assertSame( array( 'send-receipt' ), array_column( $jobs, 'name' ) );
		$this->assertSame( 'resources/jobs/send-receipt.php', $jobs[0]['file'] );
	}

	public function test_lists_migrations_as_ran_or_pending(): void {
		$this->write( 'resources/migrations/20260101000000-first.php', "<?php\nuse Zestry\\WPToolkit\\Modules\\Migrations\\Migration;\nreturn new class extends Migration { public function up(): void {} };\n" );
		$this->start();

		$rows = $this->registrations( 'migrations' );

		$this->assertSame( array( '20260101000000-first' ), array_column( $rows, 'name' ) );
		$this->assertSame( 'pending', $rows[0]['detail'] );
		$this->assertSame( 'resources/migrations/20260101000000-first.php', $rows[0]['file'] );
	}

	public function test_the_report_groups_registrations_by_module(): void {
		$this->write_route( 'resources/routes/get-widgets.php', 'get', '/widgets' );
		$this->write_route( 'extras/resources/routes/save-widget.php', 'post', '/widgets' );
		$this->start( true );

		$this->describe( array( 'registrations' ) );

		$log = implode( "\n", $this->logged() );

		$this->assertStringContainsString( "REGISTRATIONS\n  rest-api\n    route", $log );
		$this->assertMatchesRegularExpression( '#POST /zestry-test/v1/widgets\s+extras/resources/routes/save-widget\.php  \(extras\)#', $log );
	}

	public function test_lists_the_layers_with_what_each_changes(): void {
		$this->write_route( 'resources/routes/a.php', 'get', '/a' );
		$this->write_route( 'extras/resources/routes/a.php', 'get', '/a' );
		$this->start( true, array( 'override' => array( 'resources/routes/a.php' ) ) );

		$this->describe( array( 'layers' ), array( 'format' => 'json' ) );
		$rows = array_column( $this->last_items(), null, 'name' );

		$this->assertSame( array( 'base', 'extras' ), array_keys( $rows ) );
		$this->assertSame( 'extras', $rows['extras']['dir'] );
		$this->assertSame( 'resources/routes/a.php', $rows['extras']['override_paths'] );
		$this->assertFalse( $rows['extras']['add_on'] );

		$this->describe( array( 'layers' ) );
		$this->assertContains( '  extras         extras           priority 10, overrides 1 path', $this->logged() );
	}

	/**
	 * Only an add-on is skipped, and only with debug mode off. Inside the plugin
	 * a layer that cannot apply throws.
	 */
	public function test_a_skipped_layer_is_listed_with_its_reason(): void {
		$addon = $this->target_dir . '-addon';
		mkdir( $addon );

		try {
			$plugin = ( new Plugin( $this->target_dir . '/plugin.php', 'zestry-test' ) )->declare_multiple( $this->get_toolkit_modules() );
			( new \ReflectionProperty( Plugin::class, 'is_development_site' ) )->setValue( $plugin, false );
			$plugin->add_layer( 'extras', $addon, null, '99.0' )->run();
			$GLOBALS[ RuntimePlugin::REGISTRY ][ $this->target_dir ] = $plugin;

			$this->describe( array( 'layers' ), array( 'format' => 'json' ) );
		} finally {
			$this->remove_dir( $addon );
		}

		$this->describe( array( 'layers' ), array( 'format' => 'json' ) );
		$rows = array_column( $this->last_items(), null, 'name' );

		$this->assertFalse( $rows['extras']['applied'] );
		$this->assertStringContainsString( 'requires version 99.0', $rows['extras']['reason'] );
	}

	public function test_a_plugin_that_is_not_running_has_unknown_layers_and_registrations(): void {
		$this->describe();

		$log = $this->logged();

		$this->assertContains( '  Unknown: the plugin is not running. Activate it to see its layers.', $log );
		$this->assertContains( '  Unknown: the plugin is not running. Activate it to see what it registers.', $log );

		$this->describe( array( 'registrations' ), array( 'format' => 'json' ) );
		$this->assertSame( 'error', $this->last_call()[0] );
	}

	public function test_an_unknown_module_name_is_refused(): void {
		$this->start();

		$this->describe( array( 'registrations' ), array( 'module' => 'nope' ) );

		$this->assertSame( 'error', $this->last_call()[0] );
		$this->assertStringContainsString( '"nope"', (string) $this->last_call()[1] );
	}

	/**
	 * The machine format with no section is the module list it always was.
	 */
	public function test_a_machine_format_without_a_section_keeps_the_module_rows(): void {
		$this->start();

		$this->describe( array(), array( 'format' => 'json' ) );

		$this->assertArrayHasKey( 'reads', $this->last_items()[0] );
	}

	public function test_a_plugin_map_adds_tooling_for_its_own_module(): void {
		$this->write_config( '\\' . ToolsTestReports::class . '::class => \\' . ToolsTestReportsDevTools::class . '::class' );
		$this->start( false, array(), null, array( ToolsTestReports::class ) );

		$this->assertSame(
			array(
				array(
					'module' => 'tools-test-reports',
					'kind'   => 'report',
					'name'   => 'weekly',
					'detail' => '',
					'layer'  => '',
					'file'   => '',
				),
			),
			$this->registrations( 'tools-test-reports' )
		);
	}

	/**
	 * Keyed by the plugin's own class, an entry replaces the toolkit's tooling.
	 */
	public function test_a_plugin_map_replaces_a_toolkit_entry(): void {
		$this->write_route( 'resources/routes/a.php', 'get', '/a' );
		$this->write_config( '\\' . \Zestry\WPToolkit\Modules\RestApi\RestApi::class . '::class => \\' . ToolsTestReportsDevTools::class . '::class' );
		$this->start();

		$this->assertSame( array( 'weekly' ), array_column( $this->registrations( 'rest-api' ), 'name' ) );
	}

	public function test_a_map_naming_something_that_is_not_tooling_throws(): void {
		$this->write_config( '\\' . ToolsTestReports::class . '::class => \\' . ToolsTestReports::class . '::class' );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'which is not a class extending' );

		$this->map()->get_plugin_map( $this->target_dir );
	}

	public function test_a_config_without_a_modules_array_throws(): void {
		file_put_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE, "<?php\nreturn array( 'modules' => 'nope' );\n" );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'the map under `modules`' );

		$this->map()->get_plugin_map( $this->target_dir );
	}

	public function test_doctor_reports_a_broken_map_as_a_problem(): void {
		$this->write_config( "'Nope' => 'Nothing'" );
		$this->start();

		$this->doctor();

		$this->assertStringContainsString( 'The DevTools map cannot be read.', implode( "\n", $this->logged() ) );
	}

	/**
	 * A cron event whose file is gone still fires, and nothing answers it.
	 */
	public function test_doctor_reports_a_scheduled_event_whose_file_is_gone(): void {
		$this->write_schedule( 'resources/schedules/sync.php' );
		$this->start()->get( Cron::class )->schedule( 'sync' );

		unlink( $this->target_dir . '/resources/schedules/sync.php' );
		$this->start();

		$this->doctor();

		$this->assertStringContainsString( 'The event zestry-test_sync is scheduled, but no schedule file runs it.', implode( "\n", $this->logged() ) );

		$this->plugin_for_cleanup()?->get( Cron::class )->unschedule_orphaned();
	}

	/**
	 * A switched-off schedule still has its file, so doctor must not ask to restore it.
	 */
	public function test_doctor_says_a_switched_off_schedule_is_switched_off(): void {
		$this->write_schedule( 'resources/schedules/sync.php' );
		$this->start()->get( Cron::class )->schedule( 'sync' );

		$this->write(
			'resources/schedules/sync.php',
			"<?php\nuse Zestry\\WPToolkit\\Modules\\Cron\\Schedule;\nreturn new class extends Schedule {\n"
				. "public function recurrence(): string { return 'daily'; }\n"
				. "public function is_enabled(): bool { return false; }\n"
				. "public function run(): void {}\n};\n"
		);
		$this->start();

		$this->doctor();

		$log = implode( "\n", $this->logged() );
		$this->assertStringContainsString( 'The event zestry-test_sync is scheduled, but its schedule file is switched off.', $log );
		$this->assertStringNotContainsString( 'no schedule file runs it', $log );

		wp_clear_scheduled_hook( 'zestry-test_sync' );
	}

	/**
	 * Every entry point of a declared queue throws until its table exists.
	 */
	public function test_doctor_reports_a_queue_without_its_table(): void {
		$this->start();

		$this->doctor();

		$this->assertStringContainsString( "The queue cannot be read.\n  The queue table", implode( "\n", $this->logged() ) );
	}

	public function test_doctor_is_quiet_when_every_event_has_its_file(): void {
		$this->write_schedule( 'resources/schedules/sync.php' );
		$this->start()->get( Cron::class )->schedule( 'sync' );

		$this->doctor();

		$this->assertStringNotContainsString( 'no schedule file runs it', implode( "\n", $this->logged() ) );

		wp_clear_scheduled_hook( 'zestry-test_sync' );
	}

	/**
	 * The toolkit's 25 types, each keyed by the word its class gives.
	 */
	public function test_the_toolkit_map_lists_every_make_type_once(): void {
		$commands = $this->map()->get_make_commands( null );

		$this->assertCount( 25, $commands );

		foreach ( $commands as $type => $class_name ) {
			$this->assertSame( $type, $class_name::get_type() );
		}

		$this->assertSame( MakeRoute::class, $commands['route'] );
		$this->assertSame( \Zestry\WPToolkit\DevTools\Make\MakeModule::class, $commands['module'] );
	}

	public function test_a_plugin_map_adds_its_own_make_type(): void {
		$this->write_config( '\\' . ToolsTestReports::class . '::class => \\' . ToolsTestReportsDevTools::class . '::class' );

		$commands = $this->map()->get_make_commands( $this->target_dir );

		$this->assertSame( ToolsTestMakeReport::class, $commands['report'] );
		$this->assertArrayHasKey( 'route', $commands );
	}

	/**
	 * Replacing a module's tooling replaces the types it listed.
	 */
	public function test_replacing_a_modules_tooling_replaces_its_make_types(): void {
		$this->write_config( "'Acme\\\\Plugin\\\\Core\\\\Modules\\\\RestApi\\\\RestApi' => \\" . ToolsTestReportsDevTools::class . '::class' );

		$commands = $this->map()->get_make_commands( $this->target_dir );

		$this->assertArrayNotHasKey( 'route', $commands );
		$this->assertArrayHasKey( 'report', $commands );
	}

	public function test_two_make_types_with_one_word_throw(): void {
		$this->write_config( '\\' . ToolsTestReports::class . '::class => \\' . ToolsTestDuplicateDevTools::class . '::class' );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Two `make` types are named "route"' );

		$this->map()->get_make_commands( $this->target_dir );
	}

	public function test_a_make_type_that_is_not_a_make_command_throws(): void {
		$this->write_config( '\\' . ToolsTestReports::class . '::class => \\' . ToolsTestBrokenDevTools::class . '::class' );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'which is not a class extending' );

		$this->map()->get_make_commands( $this->target_dir );
	}

	/**
	 * `wp zt make <type>` is registered from the map, the plugin's own types included.
	 */
	public function test_each_make_type_is_registered_as_a_command(): void {
		$this->write_config( '\\' . ToolsTestReports::class . '::class => \\' . ToolsTestReportsDevTools::class . '::class' );

		$names = $this->registered_make_commands();

		$this->assertContains( 'zestry-tools-devtools make route', $names );
		$this->assertContains( 'zestry-tools-devtools make report', $names );
		$this->assertCount( 26, $names );
	}

	/**
	 * A broken plugin map must not stop every `wp` command.
	 */
	public function test_a_broken_plugin_map_still_registers_the_toolkit_types(): void {
		$this->write_config( '\\' . ToolsTestReports::class . '::class => \\' . ToolsTestDuplicateDevTools::class . '::class' );

		$names = $this->registered_make_commands();

		$this->assertCount( 25, $names );
		$this->assertContains( 'warning', array_column( \WP_CLI::$calls, 0 ) );
	}

	/**
	 * The `make` column of `describe` comes from the map.
	 */
	public function test_describe_reads_each_folders_make_type_from_the_map(): void {
		$this->write_config( '\\' . ToolsTestReports::class . '::class => \\' . ToolsTestReportsDevTools::class . '::class' );

		$this->describe( array(), array( 'format' => 'json' ) );
		$rows = array_column( $this->last_items(), null, 'name' );

		$this->assertSame( 'route', $rows['rest-api']['make'] );
	}

	/**
	 * A plugin's own type renders a stub of its own, given by an absolute path.
	 */
	public function test_a_plugin_make_type_writes_from_its_own_stub(): void {
		$this->write( 'dev-tools/stubs/report.php.stub', "<?php\n// {{title}} report in {{namespace}}.\n" );
		ToolsTestMakeReport::$stub = $this->target_dir . '/dev-tools/stubs/report.php.stub';

		$this->run_make_report( 'weekly-sales' );

		$this->assertSame(
			"<?php\n// Weekly Sales report in Acme\\Plugin.\n",
			(string) file_get_contents( $this->target_dir . '/resources/reports/weekly-sales.php' )
		);
	}

	public function test_a_missing_stub_stops_before_writing(): void {
		ToolsTestMakeReport::$stub = $this->target_dir . '/dev-tools/stubs/gone.php.stub';

		$this->run_make_report( 'weekly' );

		$this->assertSame( 'error', $this->last_call()[0] );
		$this->assertStringContainsString( 'The stub of `make report` is missing', (string) $this->last_call()[1] );
		$this->assertFileDoesNotExist( $this->target_dir . '/resources/reports/weekly.php' );
	}

	/**
	 * The class, its map entry, its autoloading and its place outside the zip.
	 */
	public function test_make_devtools_writes_the_class_and_wires_it_up(): void {
		file_put_contents( $this->target_dir . '/composer.json', "{}\n" );
		file_put_contents( $this->target_dir . '/.distignore', "/src\n" );

		$this->run_make( new MakeDevTools(), 'Reports' );

		$class = (string) file_get_contents( $this->target_dir . '/dev-tools/Modules/ReportsDevTools.php' );
		$this->assertStringContainsString( "namespace Acme\\Plugin\\DevTools\\Modules;", $class );
		$this->assertStringContainsString( 'final class ReportsDevTools extends ModuleDevTools {', $class );

		$composer = json_decode( (string) file_get_contents( $this->target_dir . '/composer.json' ), true );
		$this->assertSame( 'dev-tools/', $composer['autoload-dev']['psr-4']['Acme\\Plugin\\DevTools\\'] );

		$this->assertSame( "/src\n/dev-tools\n/.dev-tools.config.php\n", (string) file_get_contents( $this->target_dir . '/.distignore' ) );

		// The generated class loads, and the map it was written into reads it.
		require_once $this->target_dir . '/dev-tools/Modules/ReportsDevTools.php';
		$this->assertSame(
			array( 'Acme\\Plugin\\Modules\\Reports' => 'Acme\\Plugin\\DevTools\\Modules\\ReportsDevTools' ),
			$this->map()->get_plugin_map( $this->target_dir )
		);

		$this->assertStringContainsString( 'No class Acme\\Plugin\\Modules\\Reports is loaded', implode( "\n", $this->logged() ) );
	}

	/**
	 * A second module goes into the map that is already there, nested as named.
	 */
	public function test_make_devtools_adds_to_an_existing_map(): void {
		$this->run_make( new MakeDevTools(), 'Reports' );
		$this->run_make( new MakeDevTools(), 'Services/Mailer' );

		$config = (string) file_get_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE );

		$this->assertStringContainsString( '\\Acme\\Plugin\\Modules\\Reports::class => \\Acme\\Plugin\\DevTools\\Modules\\ReportsDevTools::class', $config );
		$this->assertStringContainsString( '\\Acme\\Plugin\\Modules\\Services\\Mailer::class => \\Acme\\Plugin\\DevTools\\Modules\\Services\\MailerDevTools::class', $config );
		$this->assertStringContainsString(
			'namespace Acme\\Plugin\\DevTools\\Modules\\Services;',
			(string) file_get_contents( $this->target_dir . '/dev-tools/Modules/Services/MailerDevTools.php' )
		);
	}

	/**
	 * A map written another way is the plugin's own: the line to add is printed.
	 */
	public function test_make_devtools_leaves_a_map_of_another_shape_alone(): void {
		$original = "<?php\n\$modules = array();\nreturn array( 'modules' => \$modules );\n";
		file_put_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE, $original );

		$this->run_make( new MakeDevTools(), 'Reports' );

		$this->assertSame( $original, (string) file_get_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE ) );
		$this->assertStringContainsString( 'Add this line under `modules`', implode( "\n", $this->logged() ) );
	}

	/**
	 * A full class names a module anywhere, such as a toolkit module's copy.
	 */
	public function test_make_devtools_takes_any_module_class(): void {
		$this->run_make( new MakeDevTools(), 'Acme\\Plugin\\Core\\Modules\\RestApi\\RestApi' );

		$this->assertStringContainsString(
			'\\Acme\\Plugin\\Core\\Modules\\RestApi\\RestApi::class => \\Acme\\Plugin\\DevTools\\Core\\Modules\\RestApi\\RestApiDevTools::class',
			(string) file_get_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE )
		);
	}

	/**
	 * Two modules sharing a short name get a tooling class each.
	 */
	public function test_make_devtools_keeps_modules_with_one_short_name_apart(): void {
		$this->run_make( new MakeDevTools(), 'Installs/Reports' );
		$this->run_make( new MakeDevTools(), 'Activation/Reports' );

		$this->assertFileExists( $this->target_dir . '/dev-tools/Modules/Installs/ReportsDevTools.php' );
		$this->assertFileExists( $this->target_dir . '/dev-tools/Modules/Activation/ReportsDevTools.php' );

		$config = (string) file_get_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE );
		$this->assertStringContainsString( 'Modules\\Installs\\Reports::class => \\Acme\\Plugin\\DevTools\\Modules\\Installs\\ReportsDevTools::class', $config );
		$this->assertStringContainsString( 'Modules\\Activation\\Reports::class => \\Acme\\Plugin\\DevTools\\Modules\\Activation\\ReportsDevTools::class', $config );
	}

	/**
	 * A module the map already gives another class keeps it, and the command says so.
	 */
	public function test_make_devtools_leaves_another_mapping_of_the_module_alone(): void {
		$original = "<?php\nreturn array(\n\t'modules' => array(\n\t\t'Acme\\\\Plugin\\\\Modules\\\\Reports' => 'Acme\\\\Plugin\\\\DevTools\\\\Mine',\n\t),\n);\n";
		file_put_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE, $original );

		$this->run_make( new MakeDevTools(), 'Reports' );

		$this->assertSame( $original, (string) file_get_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE ) );
		$this->assertStringContainsString(
			'already maps Acme\\Plugin\\Modules\\Reports to Acme\\Plugin\\DevTools\\Mine, so the new class is not used.',
			implode( "\n", $this->logged() )
		);
	}

	/**
	 * A `DevTools` prefix already loading from another folder would never find the class.
	 */
	public function test_make_devtools_warns_when_the_prefix_loads_from_elsewhere(): void {
		file_put_contents( $this->target_dir . '/composer.json', '{"autoload-dev":{"psr-4":{"Acme\\\\Plugin\\\\DevTools\\\\":"tools/"}}}' );

		$this->run_make( new MakeDevTools(), 'Reports' );

		$this->assertStringContainsString( 'composer.json loads Acme\\Plugin\\DevTools\\ from tools/', implode( "\n", $this->logged() ) );
	}

	/**
	 * `describe` names a plugin's module by its path, so two `Reports` stay apart.
	 */
	public function test_describe_names_modules_with_one_short_name_apart(): void {
		if ( ! class_exists( 'Acme\\Plugin\\Modules\\Installs\\Reports', false ) ) {
			eval( 'namespace Acme\\Plugin\\Modules\\Installs; final class Reports extends \\' . Module::class . ' {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
			eval( 'namespace Acme\\Plugin\\Modules\\Activation; final class Reports extends \\' . Module::class . ' {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
		}

		$tools = '\\' . ToolsTestReportsDevTools::class . '::class';
		$this->write_config( "'Acme\\\\Plugin\\\\Modules\\\\Installs\\\\Reports' => {$tools}, 'Acme\\\\Plugin\\\\Modules\\\\Activation\\\\Reports' => {$tools}" );
		$this->start( false, array(), null, array( 'Acme\\Plugin\\Modules\\Installs\\Reports', 'Acme\\Plugin\\Modules\\Activation\\Reports' ) );

		$this->assertSame( array( 'weekly' ), array_column( $this->registrations( 'installs/reports' ), 'name' ) );
		$this->assertSame( array( 'installs/reports', 'activation/reports' ), array_column( $this->registrations( '' ), 'module' ) );
	}

	/**
	 * `make module --with-devtools` writes both, mapped to each other.
	 */
	public function test_make_module_with_devtools_writes_the_tooling_too(): void {
		$this->run_make( new MakeModule(), 'Installs/Reports', array( 'yes' => false, 'with-devtools' => true ) );

		$this->assertFileExists( $this->target_dir . '/lib/Modules/Installs/Reports.php' );
		$this->assertFileExists( $this->target_dir . '/dev-tools/Modules/Installs/ReportsDevTools.php' );
		$this->assertStringContainsString(
			'\\Acme\\Plugin\\Modules\\Installs\\Reports::class => \\Acme\\Plugin\\DevTools\\Modules\\Installs\\ReportsDevTools::class',
			(string) file_get_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE )
		);
	}

	public function test_make_module_without_the_flag_writes_no_tooling(): void {
		$this->run_make( new MakeModule(), 'Reports', array( 'yes' => false ) );

		$this->assertFileExists( $this->target_dir . '/lib/Modules/Reports.php' );
		$this->assertDirectoryDoesNotExist( $this->target_dir . '/dev-tools' );
	}

	/**
	 * A name that is not a class would write a map no `wp` command can read.
	 */
	public function test_make_devtools_refuses_a_name_that_is_not_a_class(): void {
		foreach ( array( 'reports-list', 'Installs/2fa' ) as $name ) {
			$this->run_make( new MakeDevTools(), $name );

			$this->assertSame( 'error', $this->last_call()[0], $name );
			$this->assertStringContainsString( 'is not a class name', (string) $this->last_call()[1] );
		}

		$this->assertFileDoesNotExist( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE );
		$this->assertDirectoryDoesNotExist( $this->target_dir . '/dev-tools' );
	}

	public function test_make_module_with_devtools_refuses_a_name_that_is_not_a_class(): void {
		$this->run_make( new MakeModule(), 'reports-list', array( 'yes' => false, 'with-devtools' => true ) );

		$this->assertFileDoesNotExist( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE );
	}

	/**
	 * A plugin set up before the map existed gets both lines; one set up since gets the folder.
	 */
	public function test_make_devtools_adds_only_the_missing_distignore_lines(): void {
		file_put_contents( $this->target_dir . '/.distignore', "/src\n.dev-tools.config.php\n" );

		$this->run_make( new MakeDevTools(), 'Reports' );

		$this->assertSame( "/src\n.dev-tools.config.php\n/dev-tools\n", (string) file_get_contents( $this->target_dir . '/.distignore' ) );
	}

	public function test_make_devtools_warns_when_the_map_does_not_parse(): void {
		file_put_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE, "<?php\nreturn array(\n" );

		$this->run_make( new MakeDevTools(), 'Reports' );

		$this->assertStringContainsString( 'cannot be read', implode( "\n", $this->logged() ) );
		$this->assertFileExists( $this->target_dir . '/dev-tools/Modules/ReportsDevTools.php' );
	}

	/**
	 * A map that does not parse is a RuntimeException, which every caller reports.
	 */
	public function test_a_map_that_does_not_parse_still_registers_the_toolkit_types(): void {
		file_put_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE, "<?php\nreturn array(\n" );

		$names = $this->registered_make_commands();

		$this->assertCount( 25, $names );
		$this->assertStringContainsString( 'cannot be read', (string) \WP_CLI::last( 'warning' )[0] );
	}

	public function test_doctor_reports_a_map_that_does_not_parse(): void {
		file_put_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE, "<?php\nreturn array(\n" );
		$this->start();

		$this->doctor();

		$this->assertStringContainsString( 'The DevTools map cannot be read.', implode( "\n", $this->logged() ) );
	}

	public function test_describe_warns_when_the_map_does_not_parse(): void {
		file_put_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE, "<?php\nreturn array(\n" );
		$this->start();

		$this->describe( array( 'registrations' ), array( 'format' => 'json' ) );

		$this->assertSame( array(), $this->last_items() );
		$this->assertStringContainsString( 'cannot be read', (string) \WP_CLI::last( 'warning' )[0] );
	}

	/**
	 * Keyed by this package's class, an entry means the plugin's copy, as in the toolkit map.
	 */
	public function test_a_package_class_key_replaces_the_copys_make_types(): void {
		$this->write_config( '\\' . \Zestry\WPToolkit\Modules\RestApi\RestApi::class . '::class => \\' . ToolsTestReportsDevTools::class . '::class' );

		$commands = $this->map()->get_make_commands( $this->target_dir );

		$this->assertArrayNotHasKey( 'route', $commands );
		$this->assertSame( ToolsTestMakeReport::class, $commands['report'] );
	}

	/**
	 * Tooling newer than the module it reads reports itself; the others still run.
	 */
	public function test_tooling_that_fails_is_reported_and_the_rest_still_run(): void {
		$this->write_route( 'resources/routes/a.php', 'get', '/a' );
		$this->write_config( '\\' . ToolsTestReports::class . '::class => \\' . ToolsTestFailingDevTools::class . '::class' );
		$this->start( false, array(), null, array( ToolsTestReports::class ) );

		$this->describe( array( 'registrations' ), array( 'format' => 'json' ) );

		$this->assertContains( 'rest-api', array_column( $this->last_items(), 'module' ) );
		$this->assertStringContainsString( 'cannot be listed', (string) \WP_CLI::last( 'warning' )[0] );

		$this->doctor();

		$log = implode( "\n", $this->logged() );
		$this->assertStringContainsString( 'cannot run', $log );

		// `wp zt update` never touches the plugin's own tooling, so it is not offered.
		$this->assertStringContainsString( 'Fix the tooling class', $log );
		$this->assertStringNotContainsString( 'wp zt update', $log );
	}

	/**
	 * `--module` narrows every part it applies to, and the report leaves the layers out.
	 */
	public function test_describe_with_a_module_shows_only_that_module(): void {
		$this->start();

		$this->describe( array(), array( 'format' => 'json', 'module' => 'cron' ) );
		$this->assertSame( array( 'cron' ), array_column( $this->last_items(), 'name' ) );

		$this->describe( array(), array( 'module' => 'cron' ) );
		$log = $this->logged();
		$this->assertContains( 'MODULES', $log );
		$this->assertContains( 'REGISTRATIONS', $log );
		$this->assertNotContains( 'LAYERS', $log );

		$this->describe( array( 'layers' ), array( 'module' => 'cron' ) );
		$this->assertContains( 'LAYERS', $this->logged() );
		$this->assertStringContainsString( '`--module` does not apply', (string) \WP_CLI::last( 'warning' )[0] );
	}

	/**
	 * An abstract `make` class cannot be built, so the map refuses it and the toolkit's types stay.
	 */
	public function test_a_make_type_that_cannot_be_built_is_refused(): void {
		$this->write_config( '\\' . ToolsTestReports::class . '::class => \\' . ToolsTestAbstractDevTools::class . '::class' );

		try {
			$this->map()->get_make_commands( $this->target_dir );
			$this->fail( 'An abstract make class was accepted.' );
		} catch ( \RuntimeException $exception ) {
			$this->assertStringContainsString( 'that can be built', $exception->getMessage() );
		}

		$this->assertCount( 25, $this->registered_make_commands() );

		$this->describe( array(), array( 'format' => 'json' ) );
		$this->assertSame( 'route', array_column( $this->last_items(), null, 'name' )['rest-api']['make'] );
	}

	/**
	 * Tooling for a toolkit module's copy keeps what the toolkit's tooling does.
	 */
	public function test_make_devtools_on_a_toolkit_copy_extends_its_tooling(): void {
		$this->run_make( new MakeDevTools(), 'Acme\\Plugin\\Core\\Modules\\Cron\\Cron' );

		$class = (string) file_get_contents( $this->target_dir . '/dev-tools/Core/Modules/Cron/CronDevTools.php' );

		$this->assertStringContainsString( 'use Zestry\\WPToolkit\\DevTools\\Tools\\CronDevTools as ToolkitCronDevTools;', $class );
		$this->assertStringContainsString( 'final class CronDevTools extends ToolkitCronDevTools {', $class );
		$this->assertStringContainsString( 'parent::get_make_commands()', $class );
		$this->assertStringContainsString( 'parent::get_problems( $module )', $class );

		// It loads, and keeps the toolkit's `make schedule`.
		require_once $this->target_dir . '/dev-tools/Core/Modules/Cron/CronDevTools.php';
		$this->assertSame( array( MakeSchedule::class ), ( new \Acme\Plugin\DevTools\Core\Modules\Cron\CronDevTools() )->get_make_commands() );
	}

	/**
	 * This package's name for a module means the plugin's copy of it.
	 */
	public function test_make_devtools_on_a_package_class_maps_the_copy(): void {
		$this->run_make( new MakeDevTools(), \Zestry\WPToolkit\Modules\Cron\Cron::class );

		$this->assertStringContainsString(
			'\\Acme\\Plugin\\Core\\Modules\\Cron\\Cron::class => \\Acme\\Plugin\\DevTools\\Core\\Modules\\Cron\\CronDevTools::class',
			(string) file_get_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE )
		);
	}

	/**
	 * A map keyed by the package's class already maps the copy, so it is kept.
	 */
	public function test_make_devtools_sees_a_package_class_key_in_the_map(): void {
		$this->write_config( '\\' . \Zestry\WPToolkit\Modules\Cron\Cron::class . '::class => \\' . ToolsTestReportsDevTools::class . '::class' );
		$original = (string) file_get_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE );

		$this->run_make( new MakeDevTools(), 'Acme\\Plugin\\Core\\Modules\\Cron\\Cron' );

		$this->assertSame( $original, (string) file_get_contents( $this->target_dir . '/' . DevToolsMap::CONFIG_FILE ) );
		$this->assertStringContainsString( 'so the new class is not used', implode( "\n", $this->logged() ) );
	}

	/**
	 * `--layer` writes into the layer's folder, as the plugin's layout mirrors there.
	 */
	public function test_make_with_a_layer_writes_into_its_folder(): void {
		mkdir( $this->target_dir . '/extras' );

		$this->run_make( new MakeRoute(), 'get-report', array( 'layer' => 'extras' ) );

		$this->assertFileExists( $this->target_dir . '/extras/resources/routes/get-report.php' );
		$this->assertFileDoesNotExist( $this->target_dir . '/resources/routes/get-report.php' );
		$this->assertSame( 'Created extras/resources/routes/get-report.php', \WP_CLI::last( 'success' )[0] );
	}

	/**
	 * A layer's module takes the layer's namespace, and the layer's bootstrap.php declares it.
	 */
	public function test_make_module_with_a_layer_declares_it_in_the_layer(): void {
		mkdir( $this->target_dir . '/extras' );
		file_put_contents( $this->target_dir . '/extras/bootstrap.php', "<?php\n\nreturn array(\n);\n" );
		file_put_contents( $this->target_dir . '/bootstrap.php', "<?php\n\nreturn array(\n);\n" );

		$this->run_make( new MakeModule(), 'Reports', array( 'yes' => false, 'layer' => 'extras', 'with-devtools' => true ) );

		$this->assertStringContainsString(
			'namespace Acme\\Plugin\\Extras\\Modules;',
			(string) file_get_contents( $this->target_dir . '/extras/lib/Modules/Reports.php' )
		);
		$this->assertStringContainsString( 'Reports::class', (string) file_get_contents( $this->target_dir . '/extras/bootstrap.php' ) );
		$this->assertSame( "<?php\n\nreturn array(\n);\n", (string) file_get_contents( $this->target_dir . '/bootstrap.php' ) );

		// The tooling mirrors the layer's class, as `make devtools` does for any class.
		$this->assertFileExists( $this->target_dir . '/dev-tools/Extras/Modules/ReportsDevTools.php' );
	}

	/**
	 * A page's template goes into the layer with it.
	 */
	public function test_make_page_with_a_layer_writes_its_template_there(): void {
		mkdir( $this->target_dir . '/extras' );

		$this->run_make( new MakePage(), 'reports', array( 'yes' => false, 'layer' => 'extras' ) );

		$this->assertFileExists( $this->target_dir . '/extras/resources/admin-pages/reports.php' );
		$this->assertFileExists( $this->target_dir . '/extras/resources/views/admin-pages/reports.php' );
		$this->assertFileDoesNotExist( $this->target_dir . '/resources/views/admin-pages/reports.php' );
	}

	public function test_make_with_a_layer_that_has_no_folder_is_refused(): void {
		$this->run_make( new MakeRoute(), 'get-report', array( 'layer' => 'extras' ) );

		$this->assertSame( 'No extras/ folder here. Run `wp zt make layer extras` first.', $this->last_call()[1] );
		$this->assertDirectoryDoesNotExist( $this->target_dir . '/resources' );
	}

	/**
	 * A test, a tooling class or a layer is the plugin's own, never a layer's.
	 */
	public function test_types_a_layer_cannot_hold_refuse_the_flag(): void {
		mkdir( $this->target_dir . '/extras' );

		foreach ( array( new MakeDevTools(), new MakeLayer() ) as $command ) {
			$this->run_make( $command, 'reports', array( 'layer' => 'extras' ) );

			$this->assertStringContainsString( 'so it takes no --layer', (string) $this->last_call()[1] );
		}
	}

	/**
	 * `--layer=base` names the plugin itself.
	 */
	public function test_the_base_layer_is_the_plugin(): void {
		$this->run_make( new MakeRoute(), 'get-report', array( 'layer' => 'base' ) );

		$this->assertFileExists( $this->target_dir . '/resources/routes/get-report.php' );
	}

	/**
	 * A layer listening to a hook the plugin no longer names is told, and one it names is not.
	 */
	public function test_doctor_reports_a_layer_hook_the_plugin_dropped(): void {
		$this->write( 'extras/resources/hooks.php', "<?php\nadd_filter( 'zestry-test_report_columns', '__return_empty_array' );\nadd_filter( 'zestry-test_report_rows', '__return_empty_array' );\nadd_action( 'zestry-test_loaded', '__return_null' );\nadd_action( 'init', '__return_null' );\n" );
		$this->write( 'lib/Reports.php', "<?php\nreturn apply_filters( 'zestry-test_report_rows', array() );\n" );
		$this->start( true );

		$this->doctor();

		$log = implode( "\n", $this->logged() );

		$this->assertStringContainsString( 'The extras layer listens to zestry-test_report_columns, which the plugin never names.', $log );
		$this->assertStringContainsString( 'extras/resources/hooks.php', $log );

		// Named by the plugin, built by the toolkit, or not the plugin's at all.
		$this->assertStringNotContainsString( 'zestry-test_report_rows', $log );
		$this->assertStringNotContainsString( 'zestry-test_loaded', $log );
		$this->assertStringNotContainsString( 'listens to init', $log );
	}

	/**
	 * A method marked as overriding one the plugin no longer has is reported.
	 */
	public function test_doctor_reports_an_override_with_nothing_to_override(): void {
		if ( PHP_VERSION_ID >= 80300 ) {
			$this->markTestSkipped( 'PHP 8.3 refuses such a class as it loads, which is louder than doctor.' );
		}

		$this->write(
			'extras/lib/ToolsTestLayerReports.php',
			"<?php\nnamespace Acme\\Plugin\\Extras;\nclass ToolsTestLayerReports extends \\" . Module::class . " implements \\Countable {\n"
				. "#[\\Override]\npublic function get_columns(): array { return array(); }\n"
				. "#[\\Override]\npublic function count(): int { return 0; }\n}\n"
		);
		require_once $this->target_dir . '/extras/lib/ToolsTestLayerReports.php';
		$this->start( true );

		$this->doctor();

		$log = implode( "\n", $this->logged() );

		$this->assertStringContainsString( "The extras layer's Acme\\Plugin\\Extras\\ToolsTestLayerReports::get_columns() is marked #[\\Override], but nothing it extends has it.", $log );
		$this->assertStringNotContainsString( 'count()', $log );
	}

	/**
	 * From PHP 8.3 a stale `#[\Override]` is an uncatchable compile error, so doctor leaves an unloaded layer class
	 * alone and still reports every other problem.
	 */
	public function test_doctor_survives_an_unloaded_stale_override_from_php_8_3(): void {
		if ( PHP_VERSION_ID < 80300 ) {
			$this->markTestSkipped( 'Before PHP 8.3 doctor loads the class and reports it.' );
		}

		$this->write(
			'extras/lib/ToolsTestLayerStale.php',
			"<?php\nnamespace Acme\\Plugin\\Extras;\nclass ToolsTestLayerStale extends \\" . Module::class . " {\n"
				. "#[\\Override]\npublic function get_columns(): array { return array(); }\n}\n"
		);
		$this->write( 'extras/resources/hooks.php', "<?php\nadd_filter( 'zestry-test_report_columns', '__return_empty_array' );\n" );

		// What the layer's own Composer autoloader does, so loading the class is one class_exists() away.
		$lib      = $this->target_dir . '/extras/lib/';
		$autoload = static function ( string $class_name ) use ( $lib ): void {
			if ( str_starts_with( $class_name, 'Acme\\Plugin\\Extras\\' ) && is_file( $lib . substr( $class_name, 19 ) . '.php' ) ) {
				require $lib . substr( $class_name, 19 ) . '.php';
			}
		};
		spl_autoload_register( $autoload );

		try {
			$this->start( true );
			$this->doctor();
		} finally {
			spl_autoload_unregister( $autoload );
		}

		$log = implode( "\n", $this->logged() );

		$this->assertFalse( class_exists( 'Acme\\Plugin\\Extras\\ToolsTestLayerStale', false ) );
		$this->assertStringContainsString( 'The extras layer listens to zestry-test_report_columns, which the plugin never names.', $log );
		$this->assertStringNotContainsString( 'get_columns()', $log );
	}

	/**
	 * A layer's script using a `HOOKS` key the plugin's `HOOKS` dropped is reported.
	 */
	public function test_doctor_reports_a_hooks_key_the_plugin_dropped(): void {
		$this->write( 'src/shared/hooks/index.js', "export const HOOKS = {\n\tsaveData: 'zestry-test.saveData',\n};\n" );
		$this->write( 'extras/src/entries/editor/index.js', "addFilter( HOOKS.saveData, 'a', f );\naddFilter( HOOKS.loadData, 'b', f );\n" );
		$this->start( true );

		$this->doctor();

		$log = implode( "\n", $this->logged() );

		$this->assertStringContainsString( "The extras layer uses HOOKS.loadData, which the plugin's HOOKS does not have.", $log );
		$this->assertStringNotContainsString( 'HOOKS.saveData', $log );
	}

	/**
	 * `doctor --overrides` prints each replacement as a chain, and what is in effect.
	 */
	public function test_doctor_overrides_reports_each_chain(): void {
		$this->start_with_overrides();

		$this->run_command( 'doctor', array(), array( 'overrides' => true ) );

		$log = $this->logged();

		$this->assertContains( 'layers  base, extras, second', $log );
		$this->assertContains( 'MODULES REPLACED', $log );
		$this->assertContains( '  ToolsTestCompiler                   ToolsTestCompiler -> extras (ToolsTestCustomCompiler)   resolves to ToolsTestCustomCompiler', $log );
		$this->assertContains( '  resources/admin-pages/settings.php  base -> extras -> second   second\'s file', $log );
		$this->assertContains( "    ! extras's file is not used.", $log );
		$this->assertContains( '  resources/admin-pages/welcome.php   removed by extras', $log );
		$this->assertNull( \WP_CLI::last( 'error' ), 'A description is not a problem, so it exits zero.' );
	}

	public function test_doctor_overrides_gives_one_row_per_link(): void {
		$this->start_with_overrides();

		$this->run_command( 'doctor', array(), array( 'overrides' => true, 'format' => 'json' ) );

		$rows = array_values(
			array_filter( $this->last_items(), static fn ( array $row ): bool => 'resources/admin-pages/settings.php' === $row['target'] )
		);

		$this->assertSame( array( 'base', 'extras', 'second' ), array_column( $rows, 'layer' ) );
		$this->assertSame( array( 0, 1, 2 ), array_column( $rows, 'position' ) );
		$this->assertSame( array( false, false, true ), array_column( $rows, 'in_effect' ) );
	}

	/**
	 * An add-on is marked, and a skipped one is listed with its reason.
	 */
	public function test_doctor_overrides_marks_add_ons_and_lists_skipped_layers(): void {
		$addon = $this->make_temp_dir( 'zestry-tools-addon-' );
		$old   = $this->make_temp_dir( 'zestry-tools-old-' );

		$plugin = ( new Plugin( $this->target_dir . '/plugin.php', 'zestry-test' ) )->declare_multiple( $this->get_toolkit_modules() );
		( new \ReflectionProperty( Plugin::class, 'is_development_site' ) )->setValue( $plugin, false );

		$plugin->add_layer( 'reports', $addon )->add_layer( 'stats', $old, null, '99.0' )->run();
		$GLOBALS[ RuntimePlugin::REGISTRY ][ $this->target_dir ] = $plugin;

		try {
			$this->run_command( 'doctor', array(), array( 'overrides' => true ) );
		} finally {
			$this->remove_dir( $addon );
			$this->remove_dir( $old );
		}

		$log = $this->logged();

		$this->assertContains( 'layers  base, reports (add-on)', $log );
		$this->assertContains( 'SKIPPED LAYERS', $log );
		$this->assertContains( '  stats  It requires version 99.0 of the plugin, and this is 1.0.0.', $log );
	}

	public function test_doctor_overrides_needs_the_plugin_running(): void {
		$this->run_command( 'doctor', array(), array( 'overrides' => true ) );

		$this->assertStringContainsString( 'The plugin is not running', (string) \WP_CLI::last( 'error' )[0] );
	}

	/**
	 * Two layers that replace one file, and one module replaced, removed files beside them.
	 *
	 * @return void
	 */
	private function start_with_overrides(): void {
		$page = "<?php\nreturn new class extends \\Zestry\\WPToolkit\\Modules\\AdminPages\\AdminPage {\n"
			. "public function title(): string { return 'Settings'; }\npublic function capability(): string { return 'manage_options'; }\npublic function render(): void {}\n};\n";

		foreach ( array( '', 'extras/', 'second/' ) as $folder ) {
			$this->write( $folder . 'resources/admin-pages/settings.php', $page );
		}

		$this->write( 'resources/admin-pages/welcome.php', $page );
		$this->write( 'extras/bootstrap.php', "<?php\nreturn array( \\" . ToolsTestCustomCompiler::class . "::class );\n" );

		$plugin = ( new Plugin( $this->target_dir . '/plugin.php', 'zestry-test' ) )
			->declare_multiple( array_merge( $this->get_toolkit_modules(), array( ToolsTestCompiler::class ) ) )
			->add_layer(
				'extras',
				$this->target_dir . '/extras',
				static fn (): array => array(
					'paths'   => array(
						'override' => array( 'resources/admin-pages/settings.php' ),
						'remove'   => array( 'resources/admin-pages/welcome.php' ),
					),
					'modules' => array( 'override' => array( ToolsTestCompiler::class => ToolsTestCustomCompiler::class ) ),
				)
			)
			->add_layer( 'second', $this->target_dir . '/second', static fn (): array => array( 'paths' => array( 'override' => array( 'resources/admin-pages/settings.php' ) ) ) )
			->run();

		$GLOBALS[ RuntimePlugin::REGISTRY ][ $this->target_dir ] = $plugin;
	}

	/**
	 * A layer's bootstrap.php loads its autoloader, and its composer.json maps its own namespace.
	 */
	public function test_make_layer_writes_the_bootstrap_and_the_autoloading(): void {
		file_put_contents( $this->target_dir . '/composer.json', "{}\n" );

		$this->run_make( new MakeLayer(), 'extras' );

		$bootstrap = (string) file_get_contents( $this->target_dir . '/extras/bootstrap.php' );
		$this->assertStringContainsString( "require_once __DIR__ . '/vendor/autoload.php';", $bootstrap );
		$this->assertStringContainsString( 'return array();', $bootstrap );
		token_get_all( $bootstrap, TOKEN_PARSE );

		$composer = json_decode( (string) file_get_contents( $this->target_dir . '/extras/composer.json' ), true );
		$this->assertSame( array( 'Acme\\Plugin\\Extras\\' => 'lib/' ), $composer['autoload']['psr-4'] );

		// Composer would give every layer one autoloader class name, a fatal once two load.
		$this->assertSame( 'AcmePluginExtras', $composer['config']['autoloader-suffix'] );
		$this->assertStringContainsString( 'Run `composer install` in its folder.', $bootstrap );
		$this->assertSame( "{}\n", (string) file_get_contents( $this->target_dir . '/composer.json' ) );

		// A plugin without a JavaScript build gets no layer build either.
		$this->assertFileDoesNotExist( $this->target_dir . '/extras/package.json' );
		$this->assertFileDoesNotExist( $this->target_dir . '/extras/webpack.config.js' );

		$logged = implode( "\n", $this->logged() );
		$this->assertStringContainsString( "->add_layer( 'extras', __DIR__ . '/extras' )", $logged );
		$this->assertStringNotContainsString( 'eslint.config.mjs', $logged );
		$this->assertSame( 'Created extras (2 files)', \WP_CLI::last( 'success' )[0] );
	}

	/**
	 * With a JavaScript build, the layer builds its own src/ and keeps the plugin's packages external.
	 */
	public function test_make_layer_sets_up_a_build_of_its_own(): void {
		file_put_contents( $this->target_dir . '/webpack.config.js', "// The plugin's build.\n" );
		file_put_contents( $this->target_dir . '/package.json', (string) json_encode( array( 'workspaces' => array( 'src/shared/*' ) ) ) );

		$this->run_make( new MakeLayer(), 'extras' );

		$this->assertStringContainsString( "const HOST_ROOTS = [ join( __dirname, '..' ) ];", (string) file_get_contents( $this->target_dir . '/extras/webpack.config.js' ) );
		$this->assertSame( "// The plugin's build.\n", (string) file_get_contents( $this->target_dir . '/webpack.config.js' ) );

		$layer_package = json_decode( (string) file_get_contents( $this->target_dir . '/extras/package.json' ), true );
		$this->assertSame( array( 'name' => basename( $this->target_dir ) . '-extras', 'private' => true ), $layer_package );

		$package = json_decode( (string) file_get_contents( $this->target_dir . '/package.json' ), true );
		$this->assertSame( array( 'src/shared/*', 'extras/src/shared/*' ), $package['workspaces'] );
		$this->assertSame( 'cd extras && ' . Tooling::BUILD_SCRIPTS['build'], $package['scripts']['build:extras'] );
		$this->assertSame( 'cd extras && ' . Tooling::BUILD_SCRIPTS['start'], $package['scripts']['start:extras'] );

		$this->assertStringContainsString( "'**/extras/**'", implode( "\n", $this->logged() ) );
	}

	public function test_make_layer_run_twice_changes_nothing(): void {
		file_put_contents( $this->target_dir . '/webpack.config.js', "// The plugin's build.\n" );
		file_put_contents( $this->target_dir . '/.distignore', "/src\n" );
		$this->run_make( new MakeLayer(), 'extras' );
		file_put_contents( $this->target_dir . '/extras/bootstrap.php', "<?php\nreturn array( 'edited' );\n" );

		$before = $this->snapshot();
		$this->run_make( new MakeLayer(), 'extras' );

		$this->assertSame( $before, $this->snapshot() );
		$this->assertSame( 'Nothing to write: every file of extras exists.', \WP_CLI::last( 'success' )[0] );
		$this->assertSame( "/src\n/extras/src\n", (string) file_get_contents( $this->target_dir . '/.distignore' ) );
	}

	public function test_make_layer_refuses_a_name_add_layer_would_refuse(): void {
		foreach ( array( 'Extras', 'base', 'extras/admin', 'my_layer', '2fa', 'src', 'vendor', 'lib' ) as $name ) {
			$this->run_make( new MakeLayer(), $name );

			$this->assertSame( 'error', $this->last_call()[0], $name );
		}

		$this->assertSame( array( '.', '..', 'plugin.php', 'zestry.json' ), scandir( $this->target_dir ) );
	}

	public function test_make_layer_refuses_a_file_with_the_folders_name(): void {
		file_put_contents( $this->target_dir . '/extras', 'a file' );

		$this->run_make( new MakeLayer(), 'extras' );

		$this->assertSame( 'error', $this->last_call()[0] );
	}

	/**
	 * Run a `make` command from the plugin's folder, answering yes.
	 *
	 * @param MakeCommand          $command    The command.
	 * @param string               $name       The name to give it.
	 * @param array<string, mixed> $assoc_args More flags.
	 * @return void
	 */
	private function run_make( MakeCommand $command, string $name, array $assoc_args = array() ): void {
		\WP_CLI::reset();

		$assoc_args = array_merge( array( 'yes' => true ), $assoc_args );
		$this->devtools()->wire( $command );

		$previous_cwd = (string) getcwd();
		chdir( $this->target_dir );

		try {
			$command->set_arguments( array( $name ), $assoc_args );
			$command->handle( array( $name ), $assoc_args );
		} finally {
			chdir( $previous_cwd );
		}
	}

	/**
	 * Every file under the plugin's folder, with its contents.
	 *
	 * @return array<string, string>
	 */
	private function snapshot(): array {
		$files    = array();
		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $this->target_dir, \FilesystemIterator::SKIP_DOTS ) );

		foreach ( $iterator as $file ) {
			$files[ substr( (string) $file, strlen( $this->target_dir ) ) ] = (string) file_get_contents( (string) $file );
		}

		ksort( $files );

		return $files;
	}

	/**
	 * Run `wp zt make report <name>` from the plugin's folder.
	 *
	 * @param string $name The report's name.
	 * @return void
	 */
	private function run_make_report( string $name ): void {
		\WP_CLI::reset();

		$command = $this->devtools()->wire( new ToolsTestMakeReport() );

		$previous_cwd = (string) getcwd();
		chdir( $this->target_dir );

		try {
			$command->set_arguments( array( $name ), array( 'yes' => true ) );
			$command->handle( array( $name ), array( 'yes' => true ) );
		} finally {
			chdir( $previous_cwd );
		}
	}

	/**
	 * Register the make commands from the plugin's folder, as WP-CLI would.
	 *
	 * @return string[] The command names registered.
	 */
	private function registered_make_commands(): array {
		\WP_CLI::reset();

		$devtools = $this->devtools();

		$previous_cwd = (string) getcwd();
		chdir( $this->target_dir );

		try {
			$devtools->get( MakeCommands::class )->register_make_commands();
		} finally {
			chdir( $previous_cwd );
		}

		$names = array();

		foreach ( \WP_CLI::$calls as $call ) {
			if ( 'add_command' === $call[0] && str_contains( (string) $call[1], ' make ' ) ) {
				$names[] = (string) $call[1];
			}
		}

		return $names;
	}

	/**
	 * Build the plugin, start it and publish it as the running one.
	 *
	 * @param bool                    $extras   Whether to add the `extras` layer.
	 * @param array<string, string[]> $paths    The layer's `paths` config.
	 * @param string|null             $requires The layer's `requires`.
	 * @param string[]                $own      The plugin's own modules to declare.
	 * @return Plugin
	 */
	private function start( bool $extras = false, array $paths = array(), ?string $requires = null, array $own = array() ): Plugin {
		$modules = $this->get_toolkit_modules();

		foreach ( $own as $class_name ) {
			$modules[] = $class_name;
		}

		$plugin = ( new Plugin( $this->target_dir . '/plugin.php', 'zestry-test' ) )->declare_multiple( $modules );

		if ( $extras ) {
			if ( ! is_dir( $this->target_dir . '/extras' ) ) {
				mkdir( $this->target_dir . '/extras' );
			}

			$plugin->add_layer( 'extras', $this->target_dir . '/extras', static fn (): array => array( 'paths' => $paths ), $requires );
		}

		$plugin->run();

		$GLOBALS[ RuntimePlugin::REGISTRY ][ $this->target_dir ] = $plugin;

		return $plugin;
	}

	/**
	 * The running plugin, if there is one.
	 *
	 * @return Plugin|null
	 */
	private function plugin_for_cleanup(): ?Plugin {
		return $GLOBALS[ RuntimePlugin::REGISTRY ][ $this->target_dir ] ?? null;
	}

	/**
	 * One module's registrations, as `describe registrations --format=json` gives them.
	 *
	 * @param string $module The module's name.
	 * @return array<int, array<string, string>>
	 */
	private function registrations( string $module ): array {
		$this->describe( array( 'registrations' ), array( 'format' => 'json', 'module' => $module ) );

		return $this->last_items();
	}

	/**
	 * Run `wp zt describe` from the plugin's folder.
	 *
	 * @param string[]             $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Flags.
	 * @return void
	 */
	private function describe( array $args = array(), array $assoc_args = array() ): void {
		$this->run_command( 'describe', $args, $assoc_args );
	}

	/**
	 * Run `wp zt doctor` from the plugin's folder.
	 *
	 * @return void
	 */
	private function doctor(): void {
		$this->run_command( 'doctor', array(), array() );
	}

	/**
	 * Wire and run one of the package's commands from the plugin's folder.
	 *
	 * @param string               $name       The command file's name.
	 * @param string[]             $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Flags.
	 * @return void
	 */
	private function run_command( string $name, array $args, array $assoc_args ): void {
		\WP_CLI::reset();

		/** @var Command $command */
		$command = require dirname( __DIR__, 3 ) . '/resources/commands/' . $name . '.php';
		$this->devtools()->wire( $command );

		$previous_cwd = (string) getcwd();
		chdir( $this->target_dir );

		try {
			$command->handle( $args, $assoc_args );
		} finally {
			chdir( $previous_cwd );
		}
	}

	/**
	 * A DevTools plugin like the one `devtool.php` builds.
	 *
	 * @return Plugin
	 */
	private function devtools(): Plugin {
		return ( new Plugin( dirname( __DIR__, 3 ) . '/plugin.php', 'zestry-tools-devtools' ) )->declare_multiple( $this->get_toolkit_modules() );
	}

	/**
	 * The DevTools map, wired.
	 *
	 * @return DevToolsMap
	 */
	private function map(): DevToolsMap {
		return $this->devtools()->get( DevToolsMap::class );
	}

	/**
	 * Write a `.dev-tools.config.php` with one map entry.
	 *
	 * @param string $entry The entry, as PHP source.
	 * @return void
	 */
	private function write_config( string $entry ): void {
		file_put_contents(
			$this->target_dir . '/' . DevToolsMap::CONFIG_FILE,
			"<?php\nreturn array( 'modules' => array( {$entry} ) );\n"
		);
	}

	/**
	 * Write a file into the plugin's folder.
	 *
	 * @param string $file     The file, relative to the plugin.
	 * @param string $contents Its contents.
	 * @return void
	 */
	private function write( string $file, string $contents ): void {
		$absolute = $this->target_dir . '/' . $file;

		if ( ! is_dir( dirname( $absolute ) ) ) {
			mkdir( dirname( $absolute ), 0777, true );
		}

		file_put_contents( $absolute, $contents );
	}

	/**
	 * Write a route file.
	 *
	 * @param string $file    The file, relative to the plugin.
	 * @param string $method  The HTTP method.
	 * @param string $pattern The URL pattern.
	 * @return void
	 */
	private function write_route( string $file, string $method, string $pattern ): void {
		$this->write(
			$file,
			"<?php\nuse Zestry\\WPToolkit\\Modules\\RestApi\\Route;\nuse Zestry\\WPToolkit\\Modules\\RestApi\\RestRoute;\n"
				. "return Route::{$method}( 'v1', '{$pattern}', new class extends RestRoute {\n"
				. "public function permission_check( \\WP_REST_Request \$request ): bool|\\WP_Error { return true; }\n"
				. "public function handle( \\WP_REST_Request \$request ): mixed { return null; }\n} );\n"
		);
	}

	/**
	 * Write an admin page file.
	 *
	 * @param string $file  The file, relative to the plugin.
	 * @param string $title The page's title.
	 * @return void
	 */
	private function write_page( string $file, string $title ): void {
		$this->write(
			$file,
			"<?php\nuse Zestry\\WPToolkit\\Modules\\AdminPages\\AdminPage;\nreturn new class extends AdminPage {\n"
				. "public function title(): string { return '{$title}'; }\n"
				. "public function capability(): string { return 'manage_options'; }\n"
				. "public function render(): void {}\n};\n"
		);
	}

	/**
	 * Write a daily schedule file.
	 *
	 * @param string $file The file, relative to the plugin.
	 * @return void
	 */
	private function write_schedule( string $file ): void {
		$this->write(
			$file,
			"<?php\nuse Zestry\\WPToolkit\\Modules\\Cron\\Schedule;\nreturn new class extends Schedule {\n"
				. "public function recurrence(): string { return 'daily'; }\n"
				. "public function run(): void {}\n};\n"
		);
	}

	/**
	 * The lines the last command logged.
	 *
	 * @return string[]
	 */
	private function logged(): array {
		$messages = array();

		foreach ( \WP_CLI::$calls as $call ) {
			if ( in_array( $call[0], array( 'log', 'warning', 'error' ), true ) ) {
				$messages[] = (string) $call[1];
			}
		}

		return $messages;
	}

	/**
	 * The last WP-CLI call.
	 *
	 * @return array<int, mixed>
	 */
	private function last_call(): array {
		$calls = \WP_CLI::$calls;

		return $calls[ count( $calls ) - 1 ];
	}

	/**
	 * The rows the last `format_items()` call printed.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function last_items(): array {
		$call = $this->last_call();

		$this->assertSame( 'format_items', $call[0], 'The command printed no rows: ' . implode( ' | ', $this->logged() ) );

		return array_values( (array) $call[2] );
	}
}

/**
 * A plugin's own module, for the plugin map.
 */
final class ToolsTestReports extends Module {
}

/**
 * The tooling of {@see ToolsTestReports}.
 */
final class ToolsTestReportsDevTools extends ModuleDevTools {

	/**
	 * One report row.
	 *
	 * @param object $module The module.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		unset( $module );

		return array( $this->row( 'report', 'weekly' ) );
	}

	/**
	 * One make type of its own.
	 *
	 * @return array<int, class-string<MakeCommand>>
	 */
	public function get_make_commands(): array {
		return array( ToolsTestMakeReport::class );
	}
}

/**
 * A `make` type a plugin adds.
 */
final class ToolsTestMakeReport extends MakeCommand {

	/**
	 * Generate a report.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	/**
	 * The word after `make`.
	 *
	 * @return string
	 */
	public static function get_type(): string {
		return 'report';
	}

	/**
	 * The stub a test points the type at.
	 *
	 * @var string
	 */
	public static string $stub = 'module.php.stub';

	/**
	 * The stub.
	 *
	 * @return string
	 */
	protected function get_stub(): string {
		return self::$stub;
	}

	/**
	 * Where reports go.
	 *
	 * @param array $config The project's zestry.json.
	 * @return string
	 */
	protected function get_default_dir( array $config ): string {
		unset( $config );

		return 'resources/reports';
	}
}

/**
 * Tooling listing a type whose word the toolkit already uses.
 */
final class ToolsTestDuplicateDevTools extends ModuleDevTools {

	/**
	 * A second `route`.
	 *
	 * @return array<int, class-string<MakeCommand>>
	 */
	public function get_make_commands(): array {
		return array( MakeRoute::class );
	}
}

/**
 * Tooling listing a class that is not a `make` type.
 */
final class ToolsTestBrokenDevTools extends ModuleDevTools {

	/**
	 * Not a MakeCommand.
	 *
	 * @return array<int, string>
	 */
	public function get_make_commands(): array {
		return array( ToolsTestReports::class );
	}
}

/**
 * Tooling calling a method its module does not have, as with an older copy.
 */
final class ToolsTestFailingDevTools extends ModuleDevTools {

	/**
	 * Calls what the module lacks.
	 *
	 * @param object $module The module.
	 * @return array<int, array<string, string>>
	 */
	public function get_registrations( object $module ): array {
		return $module->get_discovered_reports();
	}

	/**
	 * Calls what the module lacks.
	 *
	 * @param object $module The module.
	 * @return array<int, array<string, string>>
	 */
	public function get_problems( object $module ): array {
		return $module->get_discovered_reports();
	}
}

/**
 * A `make` class that cannot be built.
 */
abstract class ToolsTestAbstractMake extends MakeCommand {

	/**
	 * The word after `make`.
	 *
	 * @return string
	 */
	public static function get_type(): string {
		return 'abstract-report';
	}
}

/**
 * Tooling listing a `make` class that cannot be built.
 */
final class ToolsTestAbstractDevTools extends ModuleDevTools {

	/**
	 * An abstract class.
	 *
	 * @return array<int, class-string<MakeCommand>>
	 */
	public function get_make_commands(): array {
		return array( ToolsTestAbstractMake::class );
	}
}

/**
 * A plugin's module that a layer replaces.
 */
class ToolsTestCompiler extends Module {
}

/**
 * The layer's class for {@see ToolsTestCompiler}.
 */
final class ToolsTestCustomCompiler extends ToolsTestCompiler {
}
