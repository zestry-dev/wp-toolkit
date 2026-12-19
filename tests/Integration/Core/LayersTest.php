<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Core;

use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\ModuleException;
use Zestry\WPToolkit\Kernel\Layer;
use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Layers: folders that add modules to a plugin, redirect some, or remove some.
 *
 * A layer inside the plugin's folder throws when it cannot apply. A layer outside
 * it, an add-on, is skipped with an admin notice, and throws in plugin debug mode.
 */
final class LayersTest extends TestCase {

	/**
	 * Folders made for add-on layers, removed after the test.
	 *
	 * @var string[]
	 */
	private array $addon_dirs = array();

	public function set_up(): void {
		parent::set_up();

		$GLOBALS['zestry_layer_log'] = array();
	}

	public function tear_down(): void {
		foreach ( $this->addon_dirs as $dir ) {
			$this->remove_dir( $dir );
		}

		unset( $GLOBALS['zestry_layer_log'] );

		parent::tear_down();
	}

	public function test_a_layer_bootstrap_declares_more_modules(): void {
		$this->write_bootstrap( $this->plugin_dir . '/extras', array( LayerExtraOnly::class ) );

		$plugin = $this->make_plugin( 'zestry-layers' )->add_layer( 'extras', $this->plugin_dir . '/extras' );
		$plugin->run();

		$this->assertInstanceOf( LayerExtraOnly::class, $plugin->get( LayerExtraOnly::class ) );
		$this->assertSame( array( 'base', 'extras' ), array_keys( $plugin->get_layers()->get_applied() ) );
		$this->assertTrue( $plugin->has_layer( 'extras' ) );
	}

	/**
	 * The plugin's own folder is the first layer, so every layer reads one list.
	 */
	public function test_the_plugin_folder_is_the_base_layer(): void {
		$plugin = $this->make_plugin( 'zestry-base' );
		$plugin->run();

		$base = $plugin->get_layers()->get_applied()['base'];

		$this->assertInstanceOf( Layer::class, $base );
		$this->assertSame( $this->plugin_dir, $base->get_dir() );
		$this->assertTrue( $base->is_inside() );
		$this->assertTrue( $plugin->has_layer( 'base' ) );
	}

	public function test_the_name_base_is_reserved(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'The layer name "base" is the plugin\'s own folder.' );

		$this->make_plugin( 'zestry-base' )->add_layer( 'base', $this->plugin_dir . '/extras' );
	}

	/**
	 * A zip without `extras/`: the layer is then neither applied nor reported.
	 */
	public function test_a_layer_whose_folder_is_missing_is_left_out_quietly(): void {
		$plugin = $this->make_plugin( 'zestry-base' )->add_layer( 'extras', $this->plugin_dir . '/extras' );
		$plugin->run();

		$this->assertSame( array( 'base' ), array_keys( $plugin->get_layers()->get_applied() ) );
		$this->assertSame( array(), $plugin->get_layers()->get_skipped() );
		$this->assertFalse( $plugin->has_layer( 'extras' ) );
	}

	public function test_configurators_run_in_layer_order_the_plugin_first(): void {
		$this->write_bootstrap(
			$this->plugin_dir . '/extras',
			array( LayerWelcome::class => "static function (): void { \$GLOBALS['zestry_layer_log'][] = 'extras'; }" )
		);

		$plugin = $this->make_plugin( 'zestry-config' )
			->declare( LayerWelcome::class )
			->configure( LayerWelcome::class, static function (): void { $GLOBALS['zestry_layer_log'][] = 'base'; } )
			->add_layer( 'extras', $this->plugin_dir . '/extras' );
		$plugin->run();

		$this->assertSame( array( 'base', 'extras' ), $GLOBALS['zestry_layer_log'] );
	}

	public function test_modules_remove_drops_a_declaration(): void {
		mkdir( $this->plugin_dir . '/extras' );

		$plugin = $this->make_plugin( 'zestry-remove' )
			->declare( LayerWelcome::class )
			->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'modules' => array( 'remove' => array( LayerWelcome::class ) ) ) );
		$plugin->run();

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'is not declared' );

		$plugin->get( LayerWelcome::class );
	}

	public function test_removing_a_module_nothing_declares_throws_for_the_plugins_own_layer(): void {
		mkdir( $this->plugin_dir . '/extras' );

		$plugin = $this->make_plugin( 'zestry-remove' )
			->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'modules' => array( 'remove' => array( LayerWelcome::class ) ) ) );

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'The layer "extras" was not applied. The config key `modules.remove` names ' . LayerWelcome::class . ', which no bootstrap file declares.' );

		$plugin->run();
	}

	/**
	 * An override only redirects: asking for the base class returns the extras one. The
	 * base class is never built, so its configurator does not run.
	 */
	public function test_modules_override_redirects_the_base_class_to_the_layers_class(): void {
		$this->write_extras_override( LayerExtendedCompiler::class );

		$plugin = $this->make_plugin( 'zestry-override' )
			->declare( LayerCompiler::class )
			->configure( LayerCompiler::class, static function (): void { $GLOBALS['zestry_layer_log'][] = 'base'; } )
			->add_layer( 'extras', $this->plugin_dir . '/extras', $this->override_config( LayerExtendedCompiler::class ) );
		$this->turn_off_debug( $plugin );
		$plugin->run();

		$this->assertInstanceOf( LayerExtendedCompiler::class, $plugin->get( LayerCompiler::class ) );
		$this->assertSame( $plugin->get( LayerCompiler::class ), $plugin->get( LayerExtendedCompiler::class ), 'One instance, two names.' );
		$this->assertSame( array( 'extras' ), $GLOBALS['zestry_layer_log'], 'Only the extras class is built and configured.' );
		$this->assertInstanceOf( LayerExtendedCompiler::class, $plugin->make( LayerCompiler::class ) );
	}

	public function test_an_override_under_another_hook_key_throws(): void {
		$this->write_bootstrap( $this->plugin_dir . '/extras', array( 'init' => array( LayerExtendedCompiler::class ) ) );

		$plugin = $this->make_plugin( 'zestry-override' )
			->declare( LayerCompiler::class )
			->add_layer( 'extras', $this->plugin_dir . '/extras', $this->override_config( LayerExtendedCompiler::class ) );

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'Declare ' . LayerExtendedCompiler::class . ' under the same hook key as ' . LayerCompiler::class . '.' );

		$plugin->run();
	}

	/**
	 * In debug mode, a configurator the override leaves unused is reported.
	 */
	public function test_a_configurator_an_override_leaves_unused_is_reported_in_debug(): void {
		$this->write_extras_override( LayerExtendedCompiler::class );

		$plugin = $this->make_plugin( 'zestry-override' )
			->declare( LayerCompiler::class )
			->configure( LayerCompiler::class, static function (): void {} )
			->add_layer( 'extras', $this->plugin_dir . '/extras', $this->override_config( LayerExtendedCompiler::class ) );

		$notices = array();
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- catches the notice under test.
			static function ( int $level, string $message ) use ( &$notices ): bool {
				$notices[] = $message;
				return true;
			},
			E_USER_NOTICE
		);

		try {
			$plugin->run();
		} finally {
			restore_error_handler();
		}

		$this->assertStringContainsString( LayerCompiler::class . ' is replaced by ' . LayerExtendedCompiler::class . ', so its configurator does not run.', implode( "\n", $notices ) );
	}

	/**
	 * Inside the plugin, applying loads no class. The chain is checked as the
	 * plugin builds its modules, even when nothing asks for the redirected class.
	 */
	public function test_an_override_that_does_not_extend_the_class_throws_as_the_plugin_starts(): void {
		$this->write_extras_override( LayerWelcome::class );

		$plugin = $this->make_plugin( 'zestry-override' )
			->declare( LayerCompiler::class )
			->add_layer( 'extras', $this->plugin_dir . '/extras', $this->override_config( LayerWelcome::class ) );

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( LayerWelcome::class . ' replaces ' . LayerCompiler::class . ', but does not extend it.' );

		$plugin->run();
	}

	/**
	 * A later layer builds on an earlier one: its class extends the one the base
	 * class resolves to now, and every name resolves to it.
	 */
	public function test_an_addon_override_chains_on_the_extras_override(): void {
		$this->write_extras_override( LayerExtendedCompiler::class );
		$addon = $this->make_addon( array( LayerAddonCompiler::class ) );

		$plugin = $this->make_plugin( 'zestry-chain' )
			->declare( LayerCompiler::class )
			->add_layer( 'extras', $this->plugin_dir . '/extras', $this->override_config( LayerExtendedCompiler::class ) )
			->add_layer( 'addon', $addon, $this->override_config( LayerAddonCompiler::class ), null, 20 );
		$this->turn_off_debug( $plugin );
		$plugin->run();

		$this->assertInstanceOf( LayerAddonCompiler::class, $plugin->get( LayerCompiler::class ) );
		$this->assertSame( $plugin->get( LayerCompiler::class ), $plugin->get( LayerExtendedCompiler::class ) );
		$this->assertSame( array( 'base', 'extras', 'addon' ), array_keys( $plugin->get_layers()->get_applied() ) );
	}

	/**
	 * An add-on whose class extends only the base class would leave extras's code with a
	 * second compiler. It is skipped, with an admin notice, and extras keeps working.
	 */
	public function test_an_addon_that_does_not_extend_the_current_class_is_skipped_with_a_notice(): void {
		$this->write_extras_override( LayerExtendedCompiler::class );
		$addon = $this->make_addon( array( LayerOtherCompiler::class ) );

		$plugin = $this->make_plugin( 'zestry-skip-addon' )
			->declare( LayerCompiler::class )
			->add_layer( 'extras', $this->plugin_dir . '/extras', $this->override_config( LayerExtendedCompiler::class ) )
			->add_layer( 'other', $addon, $this->override_config( LayerOtherCompiler::class ), null, 20 );
		$this->turn_off_debug( $plugin );
		$plugin->run();

		$this->assertSame( array( 'base', 'extras' ), array_keys( $plugin->get_layers()->get_applied() ) );
		$this->assertInstanceOf( LayerExtendedCompiler::class, $plugin->get( LayerCompiler::class ) );

		$skipped = $plugin->get_layers()->get_skipped();

		$this->assertCount( 1, $skipped );
		$this->assertSame( 'other', $skipped[0]['name'] );
		$this->assertStringContainsString( LayerOtherCompiler::class . ' does not extend ' . LayerExtendedCompiler::class, $skipped[0]['reason'] );

		$this->log_in_as_administrator();
		$this->expectOutputRegex( '/Zestry Test: the add-on layer &quot;other&quot; was not loaded\./' );

		do_action( 'admin_notices' );
	}

	public function test_in_plugin_debug_an_addon_that_cannot_apply_throws(): void {
		$addon = $this->make_addon( array() );

		$plugin = $this->make_plugin( 'zestry-debug-addon' )
			->add_layer( 'broken', $addon, static fn (): array => array( 'modules' => array( 'remove' => array( LayerWelcome::class ) ) ) );

		$this->assertTrue( $plugin->is_plugin_debug(), 'Guard: the test site is a development site.' );
		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'The layer "broken" was not applied.' );

		$plugin->run();
	}

	/**
	 * An add-on placed before extras must not change what extras overrides. Extras's own
	 * override would otherwise fail its check because of the add-on.
	 */
	public function test_an_addon_cannot_change_what_the_plugins_own_layer_overrides_after_it(): void {
		$this->write_extras_override( LayerExtendedCompiler::class );
		$addon = $this->make_addon( array( LayerOtherCompiler::class ) );

		$plugin = $this->make_plugin( 'zestry-before-extras' )
			->declare( LayerCompiler::class )
			->add_layer( 'extras', $this->plugin_dir . '/extras', $this->override_config( LayerExtendedCompiler::class ) )
			->add_layer( 'early', $addon, $this->override_config( LayerOtherCompiler::class ), null, 5 );
		$this->turn_off_debug( $plugin );
		$plugin->run();

		$this->assertSame( array( 'base', 'extras' ), array_keys( $plugin->get_layers()->get_applied() ) );
		$this->assertStringContainsString( 'which the layer `extras` of the plugin itself overrides after it', $plugin->get_layers()->get_skipped()[0]['reason'] );
		$this->assertInstanceOf( LayerExtendedCompiler::class, $plugin->get( LayerCompiler::class ) );
	}

	public function test_layers_apply_by_priority_and_ties_keep_the_order_they_were_added_in(): void {
		foreach ( array( 'late', 'first', 'second' ) as $name ) {
			mkdir( $this->plugin_dir . '/' . $name );
		}

		$plugin = $this->make_plugin( 'zestry-order' )
			->add_layer( 'late', $this->plugin_dir . '/late', null, null, 20 )
			->add_layer( 'first', $this->plugin_dir . '/first' )
			->add_layer( 'second', $this->plugin_dir . '/second' );
		$plugin->run();

		$this->assertSame( array( 'base', 'first', 'second', 'late' ), array_keys( $plugin->get_layers()->get_applied() ) );
	}

	/**
	 * An `extras` folder and an `extras` add-on on one site: the first `extras` added wins,
	 * and the entry file's layers are added first.
	 */
	public function test_a_layer_name_is_added_once(): void {
		mkdir( $this->plugin_dir . '/extras' );
		$addon = $this->make_addon( array() );

		$plugin = $this->make_plugin( 'zestry-once' )
			->add_layer( 'extras', $this->plugin_dir . '/extras' )
			->add_layer( 'extras', $addon );
		$this->turn_off_debug( $plugin );
		$plugin->run();

		$this->assertSame( $this->plugin_dir . '/extras', $plugin->get_layers()->get_applied()['extras']->get_dir() );
		$this->assertSame( $addon, $plugin->get_layers()->get_skipped()[0]['dir'] );
	}

	public function test_the_skip_constant_switches_a_layer_off(): void {
		mkdir( $this->plugin_dir . '/extras' );
		define( 'ZESTRY_SKIP_TEST_SKIP_LAYERS', 'other, extras' );

		$plugin = $this->make_plugin( 'zestry-skip-test' )->add_layer( 'extras', $this->plugin_dir . '/extras' );
		$plugin->run();

		$this->assertFalse( $plugin->has_layer( 'extras' ) );
		$this->assertSame( 'The constant ZESTRY_SKIP_TEST_SKIP_LAYERS switches it off.', $plugin->get_layers()->get_skipped()[0]['reason'] );
	}

	public function test_an_addon_that_requires_a_newer_plugin_is_skipped(): void {
		file_put_contents( $this->entry_file, "<?php\n/*\nPlugin Name: Zestry Test\nVersion: 2.1.0\n*/\n" );
		$addon = $this->make_addon( array() );

		$plugin = $this->make_plugin( 'zestry-requires' )->add_layer( 'seo', $addon, null, '2.3' );
		$this->turn_off_debug( $plugin );
		$plugin->run();

		$this->assertFalse( $plugin->has_layer( 'seo' ) );
		$this->assertSame( 'It requires version 2.3 of the plugin, and this is 2.1.0.', $plugin->get_layers()->get_skipped()[0]['reason'] );
	}

	public function test_an_unknown_config_key_throws_for_the_plugins_own_layer(): void {
		mkdir( $this->plugin_dir . '/extras' );

		$plugin = $this->make_plugin( 'zestry-keys' )
			->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'module' => array() ) );

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'The config has the key `module`. The keys are `paths` and `modules`.' );

		$plugin->run();
	}

	public function test_a_path_under_src_is_refused(): void {
		mkdir( $this->plugin_dir . '/extras' );

		$plugin = $this->make_plugin( 'zestry-src' )
			->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'paths' => array( 'remove' => array( 'src/entries/welcome' ) ) ) );

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'a release has no `src/`' );

		$plugin->run();
	}

	/**
	 * Another plugin adds its layer from the before-run action, whatever order
	 * WordPress loaded the plugins in.
	 */
	public function test_an_addon_adds_its_layer_from_the_before_run_action(): void {
		$addon = $this->make_addon( array( LayerExtraOnly::class ) );

		add_action(
			'zestry-hooked_before_run',
			static function ( Plugin $host ) use ( $addon ): void {
				$host->add_layer( 'seo', $addon );
			}
		);

		$plugin = $this->make_plugin( 'zestry-hooked' );
		$plugin->run();

		$this->assertTrue( $plugin->has_layer( 'seo' ) );
		$this->assertFalse( $plugin->get_layers()->get_applied()['seo']->is_inside() );
		$this->assertInstanceOf( LayerExtraOnly::class, $plugin->get( LayerExtraOnly::class ) );
	}

	public function test_adding_a_layer_after_the_plugin_started_throws(): void {
		$plugin = $this->make_plugin( 'zestry-late-layer' );
		$plugin->run();

		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( 'zestry-late-layer: the layer `extras` was added too late.' );

		$plugin->add_layer( 'extras', $this->plugin_dir . '/extras' );
	}

	/**
	 * A config closure can ask which layers apply, so an add-on can fit either toolbar.
	 */
	public function test_a_config_closure_sees_the_layers_about_to_apply(): void {
		mkdir( $this->plugin_dir . '/extras' );
		$addon = $this->make_addon( array() );
		$seen  = null;

		$plugin = $this->make_plugin( 'zestry-sees' )
			->add_layer( 'extras', $this->plugin_dir . '/extras' )
			->add_layer(
				'seo',
				$addon,
				static function () use ( &$seen, &$plugin ): array {
					$seen = $plugin->has_layer( 'extras' );

					return array();
				}
			);
		$plugin->run();

		$this->assertTrue( $seen );
	}

	/**
	 * A plugin whose entry file is the test's own, with plugin debug on as the test site has it.
	 *
	 * @param string $slug The plugin slug.
	 * @return Plugin
	 */
	private function make_plugin( string $slug ): Plugin {
		return new Plugin( $this->entry_file, $slug );
	}

	/**
	 * Writes a layer's `bootstrap.php` returning the given entries.
	 *
	 * A string value is PHP source for a configurator.
	 *
	 * @param string               $dir     The layer's folder.
	 * @param array<array-key, mixed> $entries The entries.
	 * @return void
	 */
	private function write_bootstrap( string $dir, array $entries ): void {
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir, 0777, true );
		}

		file_put_contents( $dir . '/bootstrap.php', "<?php\nreturn " . $this->export_entries( $entries ) . ";\n" );
	}

	/**
	 * Writes `extras/bootstrap.php` declaring the class extras redirects LayerCompiler to, with a configurator that logs `extras`.
	 *
	 * @param string $to The extras class.
	 * @return void
	 */
	private function write_extras_override( string $to ): void {
		$this->write_bootstrap( $this->plugin_dir . '/extras', array( $to => "static function (): void { \$GLOBALS['zestry_layer_log'][] = 'extras'; }" ) );
	}

	/**
	 * A config closure redirecting LayerCompiler.
	 *
	 * @param string $to The class to redirect to.
	 * @return \Closure
	 */
	private function override_config( string $to ): \Closure {
		return static fn (): array => array( 'modules' => array( 'override' => array( LayerCompiler::class => $to ) ) );
	}

	/**
	 * Makes an add-on's layer folder outside the plugin, with a `bootstrap.php` declaring the given classes.
	 *
	 * @param string[] $classes The classes to declare at the top level.
	 * @return string The folder.
	 */
	private function make_addon( array $classes ): string {
		$dir                = $this->make_temp_dir( 'zestry-addon' );
		$this->addon_dirs[] = $dir;

		$this->write_bootstrap( $dir, $classes );

		return $dir;
	}

	/**
	 * Turns plugin debug off for one plugin, so an add-on that cannot apply is skipped.
	 *
	 * @param Plugin $plugin The plugin.
	 * @return void
	 */
	private function turn_off_debug( Plugin $plugin ): void {
		( new \ReflectionProperty( Plugin::class, 'is_development_site' ) )->setValue( $plugin, false );
	}

	/**
	 * Logs in a user who may manage plugins, on a single site or a network.
	 *
	 * @return void
	 */
	private function log_in_as_administrator(): void {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );

		if ( is_multisite() ) {
			grant_super_admin( $user );
		}

		wp_set_current_user( $user );
	}

	/**
	 * Exports bootstrap entries as PHP source, with string values written as code.
	 *
	 * @param array<array-key, mixed> $entries The entries.
	 * @return string
	 */
	private function export_entries( array $entries ): string {
		$parts = array();

		foreach ( $entries as $key => $value ) {
			$code = is_array( $value ) ? $this->export_entries( $value ) : ( is_int( $key ) ? var_export( $value, true ) : $value );

			$parts[] = is_int( $key ) ? $code : var_export( $key, true ) . ' => ' . $code;
		}

		return 'array( ' . implode( ', ', $parts ) . ' )';
	}
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound

/**
 * The base module a layer redirects.
 */
class LayerCompiler extends Module {}

/**
 * Extras's replacement, extending the base module.
 */
class LayerExtendedCompiler extends LayerCompiler {}

/**
 * An add-on's replacement, extending extras's.
 */
class LayerAddonCompiler extends LayerExtendedCompiler {}

/**
 * An add-on's replacement that extends only the base module.
 */
class LayerOtherCompiler extends LayerCompiler {}

/**
 * A base module a layer removes.
 */
final class LayerWelcome extends Module {}

/**
 * A module only a layer declares.
 */
final class LayerExtraOnly extends Module {}
