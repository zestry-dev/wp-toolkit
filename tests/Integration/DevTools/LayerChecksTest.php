<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\DevTools;

use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;
use Zestry\WPToolkit\DevTools\Make\MakeLayer;
use Zestry\WPToolkit\DevTools\Make\MakeModule;
use Zestry\WPToolkit\DevTools\Make\MakeRoute;
use Zestry\WPToolkit\DevTools\RuntimePlugin;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * What doctor reports about layers inside a plugin, and what `--layer` accepts.
 *
 * Fixtures live under WP_PLUGIN_DIR and are removed in tear_down().
 *
 * @covers \Zestry\WPToolkit\DevTools\LayerApi
 * @covers \Zestry\WPToolkit\DevTools\LayerOverrides
 */
final class LayerChecksTest extends TestCase {

	private const TOOLKIT = '/var/www/html/wp-content/plugins/wp-toolkit';

	private string $target_dir = '';

	public function set_up(): void {
		parent::set_up();

		$this->target_dir = untrailingslashit( WP_PLUGIN_DIR ) . '/zestry-layer-checks-' . uniqid();
		mkdir( $this->target_dir, 0777, true );

		file_put_contents( $this->target_dir . '/plugin.php', "<?php\n/**\n * Plugin Name: Review Two\n * Version: 1.0.0\n */\n" );
		$this->write_zestry_json( 'lib' );
	}

	public function tear_down(): void {
		unset( $GLOBALS[ RuntimePlugin::REGISTRY ] );
		$this->remove_dir( $this->target_dir );
		parent::tear_down();
	}

	// ---------------------------------------------------------------- LayerApi

	/** A hook one layer fires and another listens to is named. */
	public function test_a_hook_between_two_layers_is_named(): void {
		$this->write( 'extras/resources/fire.php', "<?php\ndo_action( 'zestry-test_extras_ready' );\n" );
		$this->write( 'second/resources/listen.php', "<?php\nadd_action( 'zestry-test_extras_ready', '__return_null' );\n" );
		$this->start_two();

		$this->assertStringNotContainsString( 'zestry-test_extras_ready', $this->doctor_log() );
	}

	/** A hook a layer fires through get_namespaced_name() is named. */
	public function test_a_hook_fired_through_namespaced_name_is_named(): void {
		$this->write( 'extras/resources/fire.php', "<?php\nfunction zt_layer_checks_fire( \$plugin ) { do_action( \$plugin->get_namespaced_name( 'report_ready' ) ); }\n" );
		$this->write( 'extras/resources/listen.php', "<?php\nadd_action( 'zestry-test_report_ready', '__return_null' );\n" );
		$this->start_two();

		$this->assertStringNotContainsString( 'zestry-test_report_ready', $this->doctor_log() );
	}

	/** A hook the plugin builds by concatenation, `$slug . '_settings_saved'`, is named. */
	public function test_a_hook_built_by_concatenation_is_named(): void {
		$this->write( 'lib/Saver.php', "<?php\nfunction zt_layer_checks_save( \$slug ) { do_action( \$slug . '_settings_saved' ); }\n" );
		$this->write( 'extras/resources/listen.php', "<?php\nadd_action( 'zestry-test_settings_saved', '__return_null' );\n" );
		$this->start_two();

		$this->assertStringNotContainsString( 'zestry-test_settings_saved', $this->doctor_log() );
	}

	/** A schedule's hook is named after its file. */
	public function test_a_schedule_hook_is_named_by_its_file(): void {
		$this->write(
			'resources/schedules/nightly-digest.php',
			"<?php\nuse Zestry\\WPToolkit\\Modules\\Cron\\Schedule;\nreturn new class extends Schedule {\n"
				. "public function recurrence(): string { return 'daily'; }\npublic function run(): void {}\n};\n"
		);
		$this->write( 'extras/resources/listen.php', "<?php\nadd_action( 'zestry-test_nightly-digest', '__return_null' );\n" );
		$this->start_two();

		$this->assertStringNotContainsString( 'zestry-test_nightly-digest', $this->doctor_log() );
	}

	/** A hook WordPress builds from a taxonomy name that starts with the slug is named. */
	public function test_a_core_hook_built_from_a_taxonomy_name_is_named(): void {
		$this->write(
			'resources/taxonomies/zestry-test_genre.php',
			"<?php\nreturn new class extends \\Zestry\\WPToolkit\\Modules\\PostTypes\\Taxonomy {\n"
				. "public function singular_name(): string { return 'Genre'; }\npublic function plural_name(): string { return 'Genres'; }\n"
				. "public function object_types(): array { return array( 'post' ); }\n};\n"
		);
		$this->write( 'extras/resources/listen.php', "<?php\nadd_action( 'zestry-test_genre_add_form_fields', '__return_null' );\n" );
		$this->start_two();

		$this->assertStringNotContainsString( 'zestry-test_genre_add_form_fields', $this->doctor_log() );
	}

	/** A file whose name only starts a hook does not name it, unless the file's name carries the slug. */
	public function test_a_page_named_like_the_start_of_a_dropped_hook_does_not_hide_it(): void {
		$this->write( 'resources/admin-pages/settings.php', "<?php\nreturn null;\n" );
		$this->write( 'extras/resources/listen.php', "<?php\nadd_action( 'zestry-test_settings_saved', '__return_null' );\n" );
		$this->start_two();

		$this->assertStringContainsString( 'The extras layer listens to zestry-test_settings_saved, which the plugin never names.', $this->doctor_log() );
	}

	/** A nested object in HOOKS keeps the keys after it. */
	public function test_hooks_with_a_nested_object_keeps_later_keys(): void {
		$this->write( 'src/shared/hooks/index.js', "export const HOOKS = {\n\teditor: { save: 'zestry-test.editor.save' },\n\tloadData: 'zestry-test.loadData',\n};\n" );
		$this->write( 'extras/src/entries/editor/index.js', "addFilter( HOOKS.loadData, 'a', f );\n" );
		$this->start_two();

		$this->assertStringNotContainsString( 'HOOKS.loadData', $this->doctor_log() );
	}

	/** A typed HOOKS in TypeScript is read. */
	public function test_typed_hooks_in_typescript_is_read(): void {
		$this->write( 'src/shared/hooks/index.ts', "export const HOOKS: Record<string, string> = {\n\tsaveData: 'zestry-test.saveData',\n};\n" );
		$this->write( 'extras/src/entries/editor/index.ts', "addFilter( HOOKS.loadData, 'a', f );\n" );
		$this->start_two();

		$this->assertStringContainsString( "The extras layer uses HOOKS.loadData, which the plugin's HOOKS does not have.", $this->doctor_log() );
	}

	/** An #[\Override] over a private parent method is reported, as PHP 8.3 refuses it. */
	public function test_override_of_a_private_parent_method_is_reported(): void {
		if ( PHP_VERSION_ID >= 80300 ) {
			$this->markTestSkipped( 'PHP refuses the class itself from 8.3.' );
		}

		$this->write(
			'extras/lib/LayerChecksChild.php',
			"<?php\nnamespace Acme\\Plugin\\Extras;\nclass LayerChecksChild extends \\" . LayerChecksPrivateParent::class . " {\n#[\\Override]\npublic function hidden(): void {}\n}\n"
		);
		require_once $this->target_dir . '/extras/lib/LayerChecksChild.php';
		$this->start_two();

		$this->assertStringContainsString( 'hidden() is marked #[\\Override], but nothing it extends has it.', $this->doctor_log() );
	}

	// ------------------------------------------------------ doctor --overrides

	/** A layer adding files to a folder an earlier layer overrode is in use. */
	public function test_overrides_counts_a_folder_that_adds_files_as_used(): void {
		$page = "<?php\nreturn new class extends \\Zestry\\WPToolkit\\Modules\\AdminPages\\AdminPage {\n"
			. "public function title(): string { return 'T'; }\npublic function capability(): string { return 'manage_options'; }\npublic function render(): void {}\n};\n";
		$this->write( 'resources/admin-pages/a.php', $page );
		$this->write( 'extras/resources/admin-pages/b.php', $page );
		$this->write( 'second/resources/admin-pages/c.php', $page );

		$plugin = ( new Plugin( $this->target_dir . '/plugin.php', 'zestry-test' ) )
			->declare_multiple( $this->get_toolkit_modules() )
			->add_layer( 'extras', $this->target_dir . '/extras', static fn (): array => array( 'paths' => array( 'override' => array( 'resources/admin-pages' ) ) ) )
			->add_layer( 'second', $this->target_dir . '/second' )
			->run();
		$GLOBALS[ RuntimePlugin::REGISTRY ][ $this->target_dir ] = $plugin;

		$used = $plugin->get_layers()->locate( 'resources/admin-pages/c.php' );
		$this->assertSame( $this->target_dir . '/second/resources/admin-pages/c.php', $used, "second's file is in use" );

		$this->run_command( 'doctor', array(), array( 'overrides' => true ) );
		$log = implode( "\n", $this->logged() );

		$this->assertStringNotContainsString( "! second's folder is not used.", $log );
		$this->assertStringContainsString( "extras's folder, second's folder", $log );
	}

	/** A later layer removing both sides of an override ends the chain. */
	public function test_overrides_does_not_resolve_a_removed_module(): void {
		$this->write( 'extras/bootstrap.php', "<?php\nreturn array( \\" . LayerChecksCustomCompiler::class . "::class );\n" );
		mkdir( $this->target_dir . '/second' );

		$plugin = ( new Plugin( $this->target_dir . '/plugin.php', 'zestry-test' ) )
			->declare_multiple( array_merge( $this->get_toolkit_modules(), array( LayerChecksCompiler::class ) ) )
			->add_layer( 'extras', $this->target_dir . '/extras', static fn (): array => array( 'modules' => array( 'override' => array( LayerChecksCompiler::class => LayerChecksCustomCompiler::class ) ) ) )
			->add_layer( 'second', $this->target_dir . '/second', static fn (): array => array( 'modules' => array( 'remove' => array( LayerChecksCompiler::class, LayerChecksCustomCompiler::class ) ) ) )
			->run();
		$GLOBALS[ RuntimePlugin::REGISTRY ][ $this->target_dir ] = $plugin;

		$this->run_command( 'doctor', array(), array( 'overrides' => true ) );
		$log = implode( "\n", $this->logged() );

		$this->assertStringNotContainsString( 'resolves to', $log );
		$this->assertStringContainsString( 'removed by second', $log );
	}

	// ------------------------------------------------------------ make --layer

	/** `--layer` refuses the plugin's own folders. */
	public function test_layer_flag_refuses_folders_that_are_no_layer(): void {
		mkdir( $this->target_dir . '/lib' );
		mkdir( $this->target_dir . '/resources' );

		$this->run_make( new MakeModule(), 'Foo', array( 'layer' => 'lib' ) );
		$this->assertStringContainsString( 'lib/ is a folder the plugin uses already, not a layer.', implode( "\n", $this->logged() ) );

		$this->run_make( new MakeRoute(), 'get-foo', array( 'layer' => 'resources' ) );
		$this->assertStringContainsString( 'resources/ is a folder the plugin uses already, not a layer.', implode( "\n", $this->logged() ) );

		$this->assertFileDoesNotExist( $this->target_dir . '/lib/lib/Modules/Foo.php' );
		$this->assertFileDoesNotExist( $this->target_dir . '/resources/resources/routes/get-foo.php' );
	}

	/** A layer's classes go to its lib/, which its composer.json maps, whatever the plugin's root. */
	public function test_layer_module_follows_the_layer_autoload_not_the_plugin_root(): void {
		$this->write_zestry_json( 'includes' );

		$this->run_make( new MakeLayer(), 'extras' );
		$this->run_make( new MakeModule(), 'Foo', array( 'layer' => 'extras' ) );

		$composer = json_decode( (string) file_get_contents( $this->target_dir . '/extras/composer.json' ), true );

		$this->assertSame( array( 'Acme\\Plugin\\Extras\\' => 'lib/' ), $composer['autoload']['psr-4'] );
		$this->assertFileExists( $this->target_dir . '/extras/lib/Modules/Foo.php' );
		$this->assertFileDoesNotExist( $this->target_dir . '/extras/includes/Modules/Foo.php' );
	}

	// ----------------------------------------------------------------- helpers

	private function write_zestry_json( string $root ): void {
		file_put_contents(
			$this->target_dir . '/zestry.json',
			(string) json_encode( array( 'namespace' => 'Acme\\Plugin', 'root' => $root, 'text_domain' => 'acme-plugin' ) )
		);
	}

	private function start_two(): Plugin {
		foreach ( array( 'extras', 'second' ) as $layer ) {
			if ( ! is_dir( $this->target_dir . '/' . $layer ) ) {
				mkdir( $this->target_dir . '/' . $layer );
			}
		}

		$plugin = ( new Plugin( $this->target_dir . '/plugin.php', 'zestry-test' ) )
			->declare_multiple( $this->get_toolkit_modules() )
			->add_layer( 'extras', $this->target_dir . '/extras' )
			->add_layer( 'second', $this->target_dir . '/second' )
			->run();

		$GLOBALS[ RuntimePlugin::REGISTRY ][ $this->target_dir ] = $plugin;

		return $plugin;
	}

	private function doctor_log(): string {
		$this->run_command( 'doctor', array(), array() );

		return implode( "\n", $this->logged() );
	}

	private function run_command( string $name, array $args, array $assoc_args ): void {
		\WP_CLI::reset();

		/** @var Command $command */
		$command = require self::TOOLKIT . '/resources/commands/' . $name . '.php';
		$this->devtools()->wire( $command );

		$previous_cwd = (string) getcwd();
		chdir( $this->target_dir );

		try {
			$command->handle( $args, $assoc_args );
		} finally {
			chdir( $previous_cwd );
		}
	}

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

	private function devtools(): Plugin {
		return ( new Plugin( self::TOOLKIT . '/plugin.php', 'zestry-tools-devtools' ) )->declare_multiple( $this->get_toolkit_modules() );
	}

	private function write( string $file, string $contents ): void {
		$absolute = $this->target_dir . '/' . $file;

		if ( ! is_dir( dirname( $absolute ) ) ) {
			mkdir( dirname( $absolute ), 0777, true );
		}

		file_put_contents( $absolute, $contents );
	}

	private function logged(): array {
		$messages = array();

		foreach ( \WP_CLI::$calls as $call ) {
			if ( in_array( $call[0], array( 'log', 'warning', 'error', 'success' ), true ) ) {
				$messages[] = (string) $call[1];
			}
		}

		return $messages;
	}
}

class LayerChecksCompiler extends Module {
}

final class LayerChecksCustomCompiler extends LayerChecksCompiler {
}

class LayerChecksPrivateParent {
	private function hidden(): void {
	}
}
