<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Modules;

use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Modules\Migrations\ListMigrationsCommand;
use Zestry\WPToolkit\Modules\Migrations\Migrations;
use Zestry\WPToolkit\Modules\Migrations\RenamedMigrationException;
use Zestry\WPToolkit\Modules\Migrations\RunMigrationsCommand;
use Zestry\WPToolkit\Modules\Options;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Each layer keeps its own migrations: its own folder, record, run order and baseline.
 *
 * @covers \Zestry\WPToolkit\Modules\Migrations\Migrations
 * @covers \Zestry\WPToolkit\Modules\Migrations\ListMigrationsCommand
 * @covers \Zestry\WPToolkit\Modules\Migrations\RunMigrationsCommand
 */
final class MigrationsLayersTest extends TestCase {

	public function set_up(): void {
		parent::set_up();

		$GLOBALS['zestry_migration_log'] = array();

		if ( ! defined( 'WP_CLI' ) ) {
			define( 'WP_CLI', true );
		}

		\WP_CLI::reset();

		// No test here runs DDL, so each test's transaction rolls its record back.
		$this->plugin = $this->new_plugin();
		$this->forget_ran_migrations();
	}

	public function tear_down(): void {
		unset( $GLOBALS['zestry_migration_log'] );

		parent::tear_down();
	}

	/**
	 * The plugin's own layer runs first, whatever the timestamps say.
	 */
	public function test_each_layer_runs_its_own_migrations_into_its_own_record(): void {
		$this->write_migration( 'resources/migrations/20260301000000-a.php', 'a' );
		$this->write_migration( 'extras/resources/migrations/20260101000000-b.php', 'b' );
		$migrations = $this->with_extras()->get( Migrations::class );

		$migrations->run_pending();

		$this->assertSame( array( 'a', 'b' ), $GLOBALS['zestry_migration_log'] );
		$this->assertSame( array( '20260301000000-a' ), $migrations->get_ran_migrations() );
		$this->assertSame( array( '20260101000000-b' ), $migrations->get_ran_migrations( 'extras' ) );
		$this->assertSame( array( '20260101000000-b' ), $this->get_group()->get( 'ran:extras' ) );
	}

	public function test_one_identifier_in_two_layers_runs_in_each(): void {
		$this->write_migration( 'resources/migrations/20260101000000-a.php', 'base a' );
		$this->write_migration( 'extras/resources/migrations/20260101000000-a.php', 'extras a' );

		$this->with_extras()->get( Migrations::class )->run_pending();

		$this->assertSame( array( 'base a', 'extras a' ), $GLOBALS['zestry_migration_log'] );
	}

	/**
	 * A layer added to a site with a history starts from nothing, so its baseline runs.
	 */
	public function test_a_layer_added_to_a_site_with_a_history_runs_its_baseline(): void {
		$this->write_migration( 'resources/migrations/20260101000000-a.php', 'a' );
		$this->plugin->run();
		$this->plugin->get( Migrations::class )->run_pending();

		$this->write_migration( 'extras/resources/migrations/20260101000000-old.php', 'old' );
		$this->write_migration( 'extras/resources/migrations/20260301000000-new.php', 'new' );
		$this->write_plugin_file(
			'extras/resources/migrations/baseline.php',
			"<?php\nuse Zestry\\WPToolkit\\Modules\\Migrations\\Baseline;\nreturn new class extends Baseline {\n"
				. "    public function subsumes(): array { return array( '20260101000000-old' ); }\n"
				. "    public function up(): void { \$GLOBALS['zestry_migration_log'][] = 'baseline'; }\n};\n"
		);

		$GLOBALS['zestry_migration_log'] = array();
		$this->plugin                    = $this->new_plugin();
		$migrations                      = $this->with_extras()->get( Migrations::class );

		$migrations->run_pending();

		$this->assertSame( array( 'baseline', 'new' ), $GLOBALS['zestry_migration_log'] );
		$this->assertSame( array( '20260101000000-old', 'baseline', '20260301000000-new' ), $migrations->get_ran_migrations( 'extras' ) );
		$this->assertSame( array( '20260101000000-a' ), $migrations->get_ran_migrations() );
	}

	/**
	 * A baseline in each layer is one per layer, so neither is a second baseline.
	 */
	public function test_a_baseline_in_each_layer_runs_in_each(): void {
		foreach ( array( 'resources', 'extras/resources' ) as $folder ) {
			$this->write_plugin_file(
				$folder . '/migrations/baseline.php',
				"<?php\nuse Zestry\\WPToolkit\\Modules\\Migrations\\Baseline;\nreturn new class extends Baseline {\n"
					. "    public function subsumes(): array { return array(); }\n"
					. "    public function up(): void { \$GLOBALS['zestry_migration_log'][] = '{$folder}'; }\n};\n"
			);
		}

		$migrations = $this->with_extras()->get( Migrations::class );

		$this->assertSame( 'baseline', $migrations->get_baseline( 'extras' ) );

		$migrations->run_pending();

		$this->assertSame( array( 'resources', 'extras/resources' ), $GLOBALS['zestry_migration_log'] );
	}

	/**
	 * A probable rename in any layer stops every layer before anything runs.
	 */
	public function test_a_rename_in_a_layer_stops_the_whole_run(): void {
		$this->write_migration( 'resources/migrations/20260101000000-a.php', 'a' );
		$this->write_migration( 'extras/resources/migrations/20260201000000-renamed.php', 'renamed' );
		$this->get_group()->set( 'ran:extras', array( '20260201000000-original' ) );
		$this->get_group()->save();

		$migrations = $this->with_extras()->get( Migrations::class );

		try {
			$migrations->run_pending();
			$this->fail( 'The rename did not stop the run.' );
		} catch ( RenamedMigrationException $exception ) {
			$this->assertStringContainsString( 'extras: 20260201000000-renamed looks like a rename of 20260201000000-original', $exception->getMessage() );
		}

		$this->assertSame( array(), $GLOBALS['zestry_migration_log'] );
		$this->assertSame( array( '20260201000000-renamed' => '20260201000000-original' ), $migrations->get_probable_renames( 'extras' ) );
	}

	/**
	 * An add-on's failing migration leaves the add-on for the next run, and the plugin's run completes.
	 */
	public function test_an_add_on_migration_that_throws_is_passed_over(): void {
		$this->write_migration( 'resources/migrations/20260101000000-a.php', 'a' );
		$addon = $this->make_temp_dir( 'zestry-addon-' );
		mkdir( $addon . '/resources/migrations', 0777, true );
		file_put_contents(
			$addon . '/resources/migrations/20260101000000-boom.php',
			"<?php\nreturn new class extends \\Zestry\\WPToolkit\\Modules\\Migrations\\Migration {\n"
				. "    public function up(): void { throw new \\RuntimeException( 'boom' ); }\n};\n"
		);
		$this->turn_off_plugin_debug();

		try {
			$migrations = $this->plugin->add_layer( 'addon', $addon )->run()->get( Migrations::class );

			$migrations->run_pending();

			$this->assertSame( array( 'a' ), $GLOBALS['zestry_migration_log'] );
			$this->assertSame( array(), $migrations->get_ran_migrations( 'addon' ) );
			$this->assertNull( $this->get_group()->get( 'running_since' ) );
			$this->assertStringContainsString( 'boom', $this->plugin->get_layers()->get_conflicts()['addon'][0] );
		} finally {
			$this->remove_dir( $addon );
			$this->get_group()->delete( 'ran:addon' );
			$this->get_group()->save();
		}
	}

	/**
	 * A probable rename in an add-on leaves that add-on out of the run, and the rest runs.
	 */
	public function test_a_rename_in_an_add_on_leaves_the_add_on_out(): void {
		$this->write_migration( 'resources/migrations/20260101000000-a.php', 'a' );
		$addon = $this->make_temp_dir( 'zestry-addon-' );
		mkdir( $addon . '/resources/migrations', 0777, true );
		file_put_contents(
			$addon . '/resources/migrations/20260201000000-renamed.php',
			"<?php\nreturn new class extends \\Zestry\\WPToolkit\\Modules\\Migrations\\Migration {\n"
				. "    public function up(): void { \$GLOBALS['zestry_migration_log'][] = 'renamed'; }\n};\n"
		);
		$this->get_group()->set( 'ran:addon', array( '20260201000000-original' ) );
		$this->get_group()->save();
		$this->turn_off_plugin_debug();

		try {
			$this->plugin->add_layer( 'addon', $addon )->run()->get( Migrations::class )->run_pending();

			$this->assertSame( array( 'a' ), $GLOBALS['zestry_migration_log'] );
			$this->assertStringContainsString( 'looks like a rename', $this->plugin->get_layers()->get_conflicts()['addon'][0] );
		} finally {
			$this->remove_dir( $addon );
			$this->get_group()->delete( 'ran:addon' );
			$this->get_group()->save();
		}
	}

	public function test_the_list_names_each_rows_layer(): void {
		$this->write_migration( 'resources/migrations/20260101000000-a.php', 'a' );
		$this->write_migration( 'extras/resources/migrations/20260101000000-a.php', 'a' );
		$plugin = $this->with_extras();
		$plugin->get( Migrations::class )->run_pending();
		$this->write_migration( 'extras/resources/migrations/20260201000000-b.php', 'b' );

		$command = $plugin->wire( new ListMigrationsCommand() );
		$command->handle( array(), array() );

		$this->assertSame(
			array(
				'table',
				array(
					array(
						'layer'      => 'base',
						'identifier' => '20260101000000-a',
						'status'     => 'ran',
					),
					array(
						'layer'      => 'extras',
						'identifier' => '20260101000000-a',
						'status'     => 'ran',
					),
					array(
						'layer'      => 'extras',
						'identifier' => '20260201000000-b',
						'status'     => 'pending',
					),
				),
				array( 'layer', 'identifier', 'status' ),
			),
			\WP_CLI::last( 'format_items' )
		);
	}

	public function test_the_run_command_counts_every_layer(): void {
		$this->write_migration( 'resources/migrations/20260101000000-a.php', 'a' );
		$this->write_migration( 'extras/resources/migrations/20260101000000-b.php', 'b' );

		$command = $this->with_extras()->wire( new RunMigrationsCommand() );
		$command->handle( array(), array() );

		$this->assertSame( array( 'Ran 2 pending migrations.' ), \WP_CLI::last( 'success' ) );
	}

	/**
	 * Builds the plugin under the slug the toolkit modules' hook key names.
	 *
	 * @return Plugin
	 */
	private function new_plugin(): Plugin {
		return ( new Plugin( $this->entry_file, 'zestry-test' ) )->declare_multiple( $this->get_toolkit_modules() );
	}

	/**
	 * Adds the `extras` layer and runs the plugin.
	 *
	 * @return Plugin
	 */
	private function with_extras(): Plugin {
		if ( ! is_dir( $this->plugin_dir . '/extras' ) ) {
			mkdir( $this->plugin_dir . '/extras' );
		}

		return $this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras' )->run();
	}

	/**
	 * Writes a migration that logs a word when it runs.
	 *
	 * @param string $file The file, relative to the plugin.
	 * @param string $word What it logs.
	 * @return void
	 */
	private function write_migration( string $file, string $word ): void {
		$this->write_plugin_file(
			$file,
			"<?php\nuse Zestry\\WPToolkit\\Modules\\Migrations\\Migration;\nreturn new class extends Migration {\n"
				. "    public function up(): void { \$GLOBALS['zestry_migration_log'][] = '{$word}'; }\n};\n"
		);
	}

	/**
	 * The Options group the record of what ran lives in.
	 *
	 * @return Options
	 */
	private function get_group(): Options {
		return $this->plugin->get( Options::class )->group( Migrations::OPTIONS_GROUP_NAME );
	}

	/**
	 * Makes the site look like one that has never migrated, in every layer.
	 *
	 * @return void
	 */
	private function forget_ran_migrations(): void {
		$options = $this->get_group();

		foreach ( array( 'ran', 'ran:extras', 'running_since' ) as $key ) {
			$options->delete( $key );
		}

		$options->save();
	}
}
