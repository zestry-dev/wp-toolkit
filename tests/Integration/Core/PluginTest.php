<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Core;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Exceptions\ModuleException;
use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Modules\Path;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Plugin's own metadata accessors, environment predicates, and thin delegations.
 *
 * ContainerTest exercises the deep resolution behavior of get()/make()/
 * wire()/configure()/autoload()/run() against the repository; this file
 * focuses on the members that live entirely on Plugin: get_slug(), get_entry_file(),
 * and the is_*() predicates, including their defined/undefined and ===true/!==true
 * branches. It also drives the branches that live in Plugin's own method bodies —
 * autoload()'s per-module loop and run()'s callback guard (both true and false).
 *
 * @covers \Zestry\WPToolkit\Kernel\Plugin
 */
final class PluginTest extends TestCase {

	/**
	 * Nothing pre-declared: these tests are about what declaring does.
	 *
	 * @return array<class-string>
	 */
	protected function get_toolkit_modules(): array {
		return array( Path::class );
	}

	public function test_get_slug_returns_the_configured_slug(): void {
		$this->assertSame( 'zestry-test', $this->plugin->get_slug() );
	}

	public function test_get_slug_defaults_to_the_entry_directory_name(): void {
		// When no slug is passed, the constructor derives it from the entry file's
		// parent directory name (basename( dirname( $entry ) )). This exercises the
		// falsy branch of the `$slug ? $slug : basename(...)` ternary in the constructor.
		$plugin = new Plugin( $this->plugin_dir . '/plugin.php' );

		$this->assertSame( basename( $this->plugin_dir ), $plugin->get_slug() );
	}

	/**
	 * Every name a module registers is built from the slug, and the strictest
	 * destination takes only lowercase letters, digits and single dashes. Checked
	 * once here rather than in each module that composes a name.
	 *
	 * @dataProvider provide_unusable_slugs
	 * @param string $slug   The slug to refuse.
	 * @param string $reason What makes it unusable, for the failure message.
	 * @return void
	 */
	public function test_a_slug_a_registered_name_cannot_carry_is_refused( string $slug, string $reason ): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( $slug );

		( new Plugin( $this->plugin_dir . '/plugin.php', $slug ) )->declare_multiple( $this->get_toolkit_modules() );

		$this->fail( 'Expected refusal: ' . $reason );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function provide_unusable_slugs(): array {
		return array(
			'underscore'      => array( 'acme_crm', 'an ability name and a block namespace take no underscore' ),
			'capital'         => array( 'AcmeCrm', 'both are matched lowercase' ),
			'leading digit'   => array( '2acme', 'a CSS class cannot begin with a digit' ),
			'leading dash'    => array( '-acme', '`wp -acme greet` reads it as a flag' ),
			'trailing dash'   => array( 'acme-', 'every composed name adds its own separator' ),
			'doubled dash'    => array( 'acme--crm', 'one dash joins two halves' ),
			'space'           => array( 'acme crm', 'nothing shared takes a space' ),
			'dot'             => array( 'acme.crm', 'a URL would have to encode it' ),
			'slash'           => array( 'acme/crm', 'it is the separator an ability name uses' ),
			'too long'        => array( 'a' . str_repeat( 'b', Plugin::MAX_SLUG_LENGTH ), 'it leaves no room for your own half' ),
		);
	}

	/**
	 * @return void
	 */
	public function test_the_shapes_a_registered_name_can_carry_are_accepted(): void {
		foreach ( array( 'acme', 'acme-crm', 'acme-crm2', 'a', str_repeat( 'a', Plugin::MAX_SLUG_LENGTH ) ) as $slug ) {
			$this->assertSame(
				$slug,
				( new Plugin( $this->plugin_dir . '/plugin.php', $slug ) )->get_slug(),
				$slug . ' is a usable slug.'
			);
		}
	}

	/**
	 * What `on_boot()` may do is decided by where WordPress loads plugins:
	 * `wp-settings.php` includes them, *then* requires `pluggable.php`, *then*
	 * fires `plugins_loaded`. So an entry file that calls `run()` as it loads --
	 * the documented shape, and what `ActivationHandler` requires -- boots modules
	 * before there is a current user or a nonce function to call.
	 *
	 * Asserted against WordPress's own file rather than a live boot, since the
	 * test suite has long since passed that point.
	 *
	 * @return void
	 */
	public function test_a_module_boots_before_wordpress_loads_its_pluggable_functions(): void {
		$settings = (string) file_get_contents( ABSPATH . 'wp-settings.php' );

		$plugins   = strpos( $settings, 'wp_get_active_and_valid_plugins()' );
		$pluggable = strpos( $settings, "WPINC . '/pluggable.php'" );
		$loaded    = strpos( $settings, "do_action( 'plugins_loaded' )" );

        $this->assertIsInt( $plugins );
        $this->assertIsInt( $pluggable );
        $this->assertIsInt( $loaded );

		$this->assertLessThan( $pluggable, $plugins, 'Plugins load before pluggable.php.' );
		$this->assertLessThan( $loaded, $pluggable, 'And both before plugins_loaded.' );
	}

	/**
	 * `bootstrap.php` is documented as booting in the order it lists, and a
	 * consumer orders it deliberately -- so the order is a guarantee, not an
	 * accident of `run_autoload()` happening to use a foreach.
	 *
	 * @return void
	 */
	public function test_modules_boot_in_the_order_the_bootstrap_file_lists_them(): void {
		$this->write_plugin_file(
			'bootstrap.php',
			"<?php\nreturn array(\n"
				. "\t'zestry-test_loaded' => array(\n"
				. "\t\t\\Zestry\\WPToolkit\\Tests\\Integration\\Core\\OrderProbeTwo::class,\n"
				. "\t\t\\Zestry\\WPToolkit\\Tests\\Integration\\Core\\OrderProbeOne::class,\n"
				. "\t),\n);\n"
		);

		$GLOBALS['zestry_boot_order'] = array();

		$this->plugin->bootstrap( $this->plugin_dir . '/bootstrap.php' )->run();

		$this->assertSame(
			array( 'two', 'one' ),
			$GLOBALS['zestry_boot_order'],
			'Listed second-then-first, so booted second-then-first.'
		);

		unset( $GLOBALS['zestry_boot_order'] );
	}

	/**
	 * `ModuleException` covers the toolkit's own failures, and nothing wraps a
	 * consumer's: `on_boot()` is called bare, so whatever it raises arrives as
	 * itself. Pinned because the docs promise it, and because a `catch
	 * ( ModuleException )` in an entry file would not see this one --
	 * `ModuleException` extends `\RuntimeException`, so the parent escapes the
	 * child.
	 *
	 * @return void
	 */
	public function test_a_modules_own_exception_is_not_reclassified_as_a_module_exception(): void {
		$this->write_plugin_file(
			'bootstrap.php',
			"<?php\nreturn array(\n"
				. "\t'zestry-test_loaded' => array( \\Zestry\\WPToolkit\\Tests\\Integration\\Core\\ForeignThrowingProbe::class ),\n);\n"
		);

		$this->plugin->bootstrap( $this->plugin_dir . '/bootstrap.php' );

		try {
			$this->plugin->run();
			$this->fail( 'run() swallowed a boot failure.' );
		} catch ( \Throwable $exception ) {
			$this->assertNotInstanceOf(
				ModuleException::class,
				$exception,
				'Wrapping a consumer exception would hide what actually broke.'
			);
			$this->assertSame( \RuntimeException::class, $exception::class );
			$this->assertSame( 'my own bug', $exception->getMessage() );
		}
	}

	/**
	 * And the other half of what the entry file has to know: a module that throws
	 * while booting takes the rest of the list with it, and the exception leaves
	 * run() rather than being swallowed.
	 *
	 * @return void
	 */
	public function test_a_module_that_throws_while_booting_stops_the_ones_after_it(): void {
		$this->write_plugin_file(
			'bootstrap.php',
			"<?php\nreturn array(\n"
				. "\t'zestry-test_loaded' => array(\n"
				. "\t\t\\Zestry\\WPToolkit\\Tests\\Integration\\Core\\ThrowingProbe::class,\n"
				. "\t\t\\Zestry\\WPToolkit\\Tests\\Integration\\Core\\OrderProbeOne::class,\n"
				. "\t),\n);\n"
		);

		$GLOBALS['zestry_boot_order'] = array();

		$this->plugin->bootstrap( $this->plugin_dir . '/bootstrap.php' );

		try {
			$this->plugin->run();
			$this->fail( 'run() swallowed a boot failure.' );
		} catch ( ModuleException $exception ) {
			$this->assertSame( 'boot refused', $exception->getMessage() );
		}

		$this->assertSame(
			array(),
			$GLOBALS['zestry_boot_order'],
			'The module listed after the failure never booted.'
		);

		unset( $GLOBALS['zestry_boot_order'] );
	}

	/**
	 * The whole point: a plugin's modules are declared in one file, so its entry
	 * file stays one line however many it uses -- and `wp zt add` has somewhere
	 * to register what it copies.
	 */
	public function test_bootstrap_registers_and_queues_what_the_file_declares(): void {
		$this->write_plugin_file(
			'bootstrap.php',
			"<?php\nreturn array(\n"
				. "\t'zestry-test_loaded' => array(\n"
				. "\t\t\\Zestry\\WPToolkit\\Tests\\Integration\\Core\\BootstrapProbe::class => static function ( \\Zestry\\WPToolkit\\Tests\\Integration\\Core\\BootstrapProbe \$probe ): void {\n"
				. "\t\t\t\$GLOBALS['zestry_bootstrap_ran'] = true;\n"
				. "\t\t},\n"
				. "\t),\n);\n"
		);

		$GLOBALS['zestry_bootstrap_ran'] = false;

		$returned = $this->plugin->bootstrap( $this->plugin_dir . '/bootstrap.php' );

		$this->assertSame( $this->plugin, $returned, 'bootstrap() returns the plugin for chaining.' );
		$this->assertFalse( $GLOBALS['zestry_bootstrap_ran'], 'Declaring a module does not resolve it.' );

		$this->plugin->run();

		$this->assertTrue( $GLOBALS['zestry_bootstrap_ran'], 'run() builds the modules bootstrap() declared.' );
		unset( $GLOBALS['zestry_bootstrap_ran'] );
	}

	/**
	 * `configure()` remembers a callback against a name and nothing else.
	 * Declaring is what makes a module exist, so a configured class that was
	 * never declared is never built and its callback never runs.
	 */
	public function test_configure_alone_does_not_declare_a_module(): void {
		$GLOBALS['zestry_bootstrap_ran'] = false;

		$configurator = static function ( $module ): void {
			$GLOBALS['zestry_bootstrap_ran'] = true;
		};

		$this->plugin->configure( BootstrapProbe::class, $configurator );

		$this->plugin->run();

		$this->assertFalse( $GLOBALS['zestry_bootstrap_ran'], 'Configuring does not declare it.' );

		// A declaration after run() throws, so a second plugin declares it in time.
		( new Plugin( $this->entry_file, 'zestry-test' ) )
			->configure( BootstrapProbe::class, $configurator )
			->declare_multiple( array( 'zestry-test_loaded' => array( BootstrapProbe::class ) ) )
			->get( BootstrapProbe::class );

		$this->assertTrue( $GLOBALS['zestry_bootstrap_ran'], 'Declaring it is what runs the callback.' );
		unset( $GLOBALS['zestry_bootstrap_ran'] );
	}

	/**
	 * A module needing no configuration is written bare, so the file stays a
	 * plain list rather than demanding an empty closure each time.
	 */
	public function test_bootstrap_accepts_a_module_with_no_configuration(): void {
		$this->write_plugin_file(
			'bootstrap.php',
			"<?php\nreturn array(\n"
				. "\t'zestry-test_loaded' => array( \\Zestry\\WPToolkit\\Tests\\Integration\\Core\\BootstrapProbe::class ),\n"
				. ");\n"
		);

		BootstrapProbe::$boots = 0;

		$this->plugin->bootstrap( $this->plugin_dir . '/bootstrap.php' )->run();

		$this->assertSame( 1, BootstrapProbe::$boots, 'A bare entry is what builds the module.' );
	}

	/**
	 * Reading the file compiles none of the classes it names.
	 *
	 * Every entry means one thing -- build this module -- so nothing has to ask
	 * what a class *is*, and nothing is autoloaded to answer. The names are
	 * remembered as strings and the classes compile when `run()` builds them.
	 * An earlier design asked `is_a( $name, Module::class, true )` per entry,
	 * whose `true` compiled every declared class just to classify it.
	 */
	public function test_reading_the_bootstrap_file_compiles_nothing(): void {
		$this->write_plugin_file(
			'bootstrap.php',
			"<?php\nreturn array(\n"
				. "\t'Zestry\\WPToolkit\\\\Tests\\\\Integration\\\\Core\\\\NotLoadedProbe' => static function ( \$m ): void {},\n"
				. ");\n"
		);

		$this->plugin->bootstrap( $this->plugin_dir . '/bootstrap.php' );

		$this->assertFalse(
			class_exists( 'Zestry\\WPToolkit\\Tests\\Integration\\Core\\NotLoadedProbe', false ),
			'Declaring a class must not compile it.'
		);
	}

	/**
	 * Absent is not an error: a plugin may configure everything in its entry
	 * file, so a template can call bootstrap() unconditionally.
	 */
	public function test_bootstrap_is_a_no_op_when_the_file_does_not_exist(): void {
		$this->assertSame(
			$this->plugin,
			$this->plugin->bootstrap( $this->plugin_dir . '/nothing-here.php' )
		);
	}

	public function test_bootstrap_defaults_to_the_file_beside_the_entry_file(): void {
		$this->write_plugin_file(
			'bootstrap.php',
			"<?php\nreturn array(\n"
				. "\t'zestry-test_loaded' => array( \\Zestry\\WPToolkit\\Tests\\Integration\\Core\\BootstrapProbe::class ),\n"
				. ");\n"
		);

		BootstrapProbe::$boots = 0;

		// No path given: it looks beside $this->entry_file, which TestCase puts
		// in the same directory.
		$this->plugin->bootstrap()->run();

		$this->assertSame( 1, BootstrapProbe::$boots );
	}

	public function test_bootstrap_rejects_a_file_that_returns_no_array(): void {
		$this->write_plugin_file( 'bootstrap.php', "<?php\nreturn 'not an array';\n" );

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( 'Bootstrap file must return an array' );

		$this->plugin->bootstrap( $this->plugin_dir . '/bootstrap.php' );
	}

	/**
	 * A class entry's value is the callback that configures it, so anything else
	 * is refused rather than quietly ignored -- and the message names both the
	 * shape to write and where timing goes, since the old array shape is the
	 * thing someone is most likely to reach for.
	 */
	public function test_bootstrap_rejects_a_class_entry_that_is_not_a_configurator(): void {
		$this->write_plugin_file(
			'bootstrap.php',
			"<?php\nreturn array(\n"
				. "\t\\Zestry\\WPToolkit\\Tests\\Integration\\Core\\BootstrapProbe::class => array( 'boots_on' => 'init' ),\n"
				. ");\n"
		);

		try {
			$this->plugin->bootstrap( $this->plugin_dir . '/bootstrap.php' );
			$this->fail( 'An array value must be refused.' );
		} catch ( ModuleException $exception ) {
			$this->assertStringContainsString(
				'is array',
				$exception->getMessage(),
				'The message names what the entry is instead.'
			);
			$this->assertStringContainsString(
				'static function',
				$exception->getMessage(),
				'The message names the shape to write.'
			);
			$this->assertStringContainsString(
				"'init' => array(",
				$exception->getMessage(),
				'And where timing goes now.'
			);
		}
	}

	/**
	 * A callable value is the configured shape, and is what the file takes.
	 */
	public function test_bootstrap_accepts_a_bare_callable_as_configuration(): void {
		$this->write_plugin_file(
			'bootstrap.php',
			"<?php\nreturn array(\n"
				. "\t'zestry-test_loaded' => array(\n"
				. "\t\t\\Zestry\\WPToolkit\\Tests\\Integration\\Core\\BootstrapProbe::class => static function ( \$probe ): void {\n"
				. "\t\t\t\$GLOBALS['zestry_configured'] = true;\n"
				. "\t\t},\n"
				. "\t),\n);\n"
		);

		$GLOBALS['zestry_configured'] = false;

		$this->plugin->bootstrap( $this->plugin_dir . '/bootstrap.php' )->run();

		$this->assertTrue( $GLOBALS['zestry_configured'], 'The value is the configurator.' );
		unset( $GLOBALS['zestry_configured'] );
	}

	/**
	 * A hook key holds every module under it back until its hook, and the rest of
	 * the file keeps working alongside it.
	 */
	public function test_bootstrap_defers_a_module_listed_under_a_heading(): void {
		$this->write_plugin_file(
			'bootstrap.php',
			"<?php\nreturn array(\n"
				. "\t'zestry_test_boot_hook' => array(\n"
				. "\t\t\\Zestry\\WPToolkit\\Tests\\Integration\\Core\\BootstrapProbe::class,\n"
				. "\t),\n);\n"
		);

		BootstrapProbe::$boots = 0;

		$this->plugin->bootstrap( $this->plugin_dir . '/bootstrap.php' )->run();

		$this->assertSame( 0, BootstrapProbe::$boots, 'run() leaves it for the hook.' );

		do_action( 'zestry_test_boot_hook' );

		$this->assertSame( 1, BootstrapProbe::$boots, 'The hook is what builds it.' );
	}

	public function test_get_entry_file_returns_the_entry_path(): void {
		$this->assertSame( $this->entry_file, $this->plugin->get_entry_file() );
	}

	/**
	 * The registered path is observed through WP_Textdomain_Registry, which is
	 * what load_plugin_textdomain() writes to -- it does not load a file, so
	 * there is no loaded translation to assert on.
	 */
	public function test_set_languages_path_registers_the_directory_for_the_slug(): void {
		global $wp_textdomain_registry;

		$returned = $this->plugin->set_languages_path( 'languages' );

		$this->assertSame( $this->plugin, $returned, 'set_languages_path() returns the plugin for chaining.' );

		$paths = new \ReflectionProperty( $wp_textdomain_registry, 'custom_paths' );
		$paths->setAccessible( true );
		$registered = $paths->getValue( $wp_textdomain_registry );

		$this->assertArrayHasKey( 'zestry-test', $registered, 'The text domain defaults to the plugin slug.' );
		$this->assertStringEndsWith(
			basename( $this->plugin_dir ) . '/languages',
			$registered['zestry-test'],
			"The path is resolved against the plugin's own directory."
		);
	}

	public function test_set_languages_path_prefers_the_text_domain_header_to_the_slug(): void {
		global $wp_textdomain_registry;

		file_put_contents( $this->entry_file, "<?php\n/**\n * Plugin Name: Zestry Test\n * Text Domain: acme-header\n */\n" );

		$this->plugin->set_languages_path( 'languages' );

		$paths = new \ReflectionProperty( $wp_textdomain_registry, 'custom_paths' );
		$paths->setAccessible( true );
		$registered = $paths->getValue( $wp_textdomain_registry );

		$this->assertArrayHasKey( 'acme-header', $registered );
	}

	public function test_get_text_domain_prefers_the_header_to_the_slug(): void {
		$this->assertSame( 'zestry-test', $this->plugin->get_text_domain() );

		file_put_contents( $this->entry_file, "<?php\n/**\n * Plugin Name: Zestry Test\n * Text Domain: acme-header\n */\n" );
		$this->assertSame( 'acme-header', ( new Plugin( $this->entry_file, 'zestry-test' ) )->get_text_domain() );
	}

	/**
	 * A header is read from disk once per plugin, not on every call: `Assets`
	 * asks for the text domain and version on every request. The upgrade case
	 * is why the first value stands -- it describes the code in memory.
	 */
	public function test_get_header_reads_the_entry_file_once(): void {
		file_put_contents( $this->entry_file, "<?php\n/**\n * Plugin Name: Zestry Test\n * Version: 1.0.0\n */\n" );
		$this->assertSame( '1.0.0', $this->plugin->get_version() );

		file_put_contents( $this->entry_file, "<?php\n/**\n * Plugin Name: Zestry Test\n * Version: 2.0.0\n */\n" );
		$this->assertSame( '1.0.0', $this->plugin->get_version() );
	}

	/**
	 * The first call reads every standard header, so a second one asked for
	 * later is already known: rewriting the file in between changes nothing.
	 */
	public function test_get_header_reads_the_standard_headers_together(): void {
		file_put_contents( $this->entry_file, "<?php\n/**\n * Plugin Name: Zestry Test\n * Version: 1.0.0\n * Text Domain: first-read\n */\n" );
		$this->plugin->get_version();

		file_put_contents( $this->entry_file, "<?php\n/**\n * Plugin Name: Zestry Test\n * Version: 1.0.0\n * Text Domain: second-read\n */\n" );

		$this->assertSame( 'first-read', $this->plugin->get_text_domain() );
	}

	/**
	 * A header outside the standard set is read when it is first asked for.
	 */
	public function test_get_header_reads_a_custom_header_when_asked(): void {
		file_put_contents( $this->entry_file, "<?php\n/**\n * Plugin Name: Zestry Test\n * Version: 1.0.0\n */\n" );
		$this->plugin->get_version();

		file_put_contents( $this->entry_file, "<?php\n/**\n * Plugin Name: Zestry Test\n * Version: 2.0.0\n * Acme Channel: beta\n */\n" );

		$this->assertSame( 'beta', $this->plugin->get_header( 'Acme Channel' ) );
		$this->assertSame( '1.0.0', $this->plugin->get_version(), 'A later read does not replace a remembered header.' );
	}

	/**
	 * A header registered through `extra_plugin_headers` comes with the first
	 * read, the same way it reaches `get_plugin_data()`.
	 */
	public function test_get_header_reads_extra_plugin_headers_with_the_first_read(): void {
		$extra = static function ( array $headers ): array {
			return array_merge( $headers, array( 'Acme Channel' ) );
		};
		add_filter( 'extra_plugin_headers', $extra );

		try {
			file_put_contents( $this->entry_file, "<?php\n/**\n * Plugin Name: Zestry Test\n * Acme Channel: stable\n */\n" );
			$this->plugin->get_version();

			file_put_contents( $this->entry_file, "<?php\n/**\n * Plugin Name: Zestry Test\n * Acme Channel: beta\n */\n" );

			// A miss reads the file again, filtered headers included.
			$this->plugin->get_header( 'Acme Other' );

			$this->assertSame( 'stable', $this->plugin->get_header( 'Acme Channel' ), 'The miss did not replace it.' );
		} finally {
			remove_filter( 'extra_plugin_headers', $extra );
		}
	}

	/**
	 * A standard header answers to the key `get_plugin_data()` uses for it as
	 * well as to the text the file writes.
	 */
	public function test_get_header_takes_a_standard_header_by_its_wordpress_key(): void {
		file_put_contents( $this->entry_file, "<?php\n/**\n * Plugin Name: Zestry Test\n * Text Domain: acme-header\n * Requires at least: 6.9\n */\n" );

		$this->assertSame( 'Zestry Test', $this->plugin->get_header( 'Name' ) );
		$this->assertSame( 'Zestry Test', $this->plugin->get_header( 'Plugin Name' ) );
		$this->assertSame( 'acme-header', $this->plugin->get_header( 'TextDomain' ) );
		$this->assertSame( '6.9', $this->plugin->get_header( 'RequiresWP' ) );
	}

	public function test_get_header_reads_a_declared_header(): void {
		file_put_contents( $this->entry_file, "<?php\n/**\n * Plugin Name: Zestry Test\n * Version: 1.2.3\n */\n" );

		$this->assertSame( '1.2.3', $this->plugin->get_header( 'Version' ) );
	}

	public function test_get_header_returns_null_for_an_absent_header(): void {
		$this->assertNull( $this->plugin->get_header( 'Version' ) );
	}

	public function test_get_version_is_shorthand_for_the_version_header(): void {
		file_put_contents( $this->entry_file, "<?php\n/**\n * Plugin Name: Zestry Test\n * Version: 4.5.6\n */\n" );

		$this->assertSame( '4.5.6', $this->plugin->get_version() );
	}

	public function test_get_version_returns_null_when_no_version_header_is_declared(): void {
		$this->assertNull( $this->plugin->get_version() );
	}

	public function test_is_wp_debug_reflects_the_wp_debug_constant(): void {
		// .wp-env.test.json defines WP_DEBUG => true, so both sub-conditions of
		// ( defined( 'WP_DEBUG' ) && WP_DEBUG === true ) are satisfied.
		$this->assertTrue( defined( 'WP_DEBUG' ), 'Test environment must define WP_DEBUG.' );
		$this->assertTrue( WP_DEBUG === true, 'Test environment must set WP_DEBUG to boolean true.' );
		$this->assertTrue( $this->plugin->is_wp_debug() );
	}

	public function test_is_wp_cli_is_false_in_the_phpunit_web_context(): void {
		// The WP_CLI *constant* is intentionally NOT defined here (tests only stub the
		// WP_CLI *class*); defining the constant would leak process-wide. This exercises
		// the short-circuit (false) branch of the defined() guard.
		$this->assertFalse( defined( 'WP_CLI' ), 'WP_CLI must not be defined in this context.' );
		$this->assertFalse( $this->plugin->is_wp_cli() );
	}

	/**
	 * Without its constant, debug mode follows the site: on here, since the
	 * test site is wp-env, which says its environment type is local.
	 */
	public function test_is_plugin_debug_follows_the_site_when_the_slug_constant_is_undefined(): void {
		$this->assertFalse( defined( 'ZESTRY_TEST_DEBUG' ), 'ZESTRY_TEST_DEBUG must not be defined.' );
		$this->assertSame( 'local', wp_get_environment_type(), 'wp-env sets the environment type to local.' );
		$this->assertTrue( $this->plugin->is_development_site() );
		$this->assertTrue( $this->plugin->is_plugin_debug() );
	}

	/**
	 * The answer is worked out once per request.
	 */
	public function test_whether_this_is_a_development_site_is_kept_for_the_request(): void {
		( new \ReflectionProperty( Plugin::class, 'is_development_site' ) )->setValue( $this->plugin, false );

		$this->assertFalse( $this->plugin->is_development_site() );
		$this->assertFalse( $this->plugin->is_plugin_debug() );
	}

	public function test_is_plugin_debug_is_true_when_the_slug_constant_is_defined_true(): void {
		// Build a plugin whose slug maps to a test-owned constant defined as true,
		// exercising the fully-true path: defined() && constant() === true.
		// The '-' -> '_' and uppercase transforms are covered by the slug shape:
		// strtoupper('zestry-plugintest-true') then str_replace('-','_') -> ZESTRY_PLUGINTEST_TRUE.
		$constant = 'ZESTRY_PLUGINTEST_TRUE_DEBUG';
		if ( ! defined( $constant ) ) {
			define( $constant, true );
		}

		$plugin = ( new Plugin( $this->entry_file, 'zestry-plugintest-true' ) )->declare_multiple( $this->get_toolkit_modules() );

		$this->assertSame( 'zestry-plugintest-true', $plugin->get_slug() );
		$this->assertTrue( $plugin->is_plugin_debug() );
	}

	public function test_is_plugin_debug_is_false_when_the_slug_constant_is_defined_non_true(): void {
		// Constant is defined but not identical to true, exercising the
		// constant( $name ) === true comparison's false branch (not the defined() guard).
		$constant = 'ZESTRY_PLUGINTEST_FALSE_DEBUG';
		if ( ! defined( $constant ) ) {
			define( $constant, false );
		}

		$plugin = ( new Plugin( $this->entry_file, 'zestry-plugintest-false' ) )->declare_multiple( $this->get_toolkit_modules() );

		$this->assertTrue( defined( $constant ) );
		$this->assertFalse( $plugin->is_plugin_debug() );
	}

	public function test_delegations_return_expected_values_and_are_fluent(): void {
		// Light re-assertion of the thin delegations owned by Plugin: configure()
		// and autoload() return $this for chaining; get()/make()/has() delegate
		// to the repository. Deep behavior is covered by ContainerTest.
		$this->assertSame(
			$this->plugin,
			$this->plugin->configure( Path::class, static function ( Path $path ): void {} ),
			'configure() returns the plugin for chaining.'
		);
		$this->assertSame(
			$this->plugin,
			$this->plugin->declare_multiple( array() ),
			'autoload() returns the plugin for chaining.'
		);

		$this->assertInstanceOf( Path::class, $this->plugin->get( Path::class ) );
		$this->assertInstanceOf( Path::class, $this->plugin->make( Path::class ) );
	}

	public function test_make_runs_the_configurator_before_returning(): void {
		// Exercises make()'s optional-configurator argument (the non-null default) so the
		// callback path through Plugin::make() is driven, not just the null-configurator
		// call in the delegations test.
		$seen = null;

		$instance = $this->plugin->make(
			Path::class,
			function ( Path $path, Plugin $plugin ) use ( &$seen ): void {
				$seen = $plugin;
			}
		);

		$this->assertInstanceOf( Path::class, $instance );
		$this->assertSame( $this->plugin, $seen, 'make() passes this plugin to the configurator.' );
	}

	public function test_autoload_queues_each_listed_module(): void {
		// A non-empty list drives the body of autoload()'s foreach loop (the empty-array
		// call in the delegations test never enters the loop). Queuing is observed
		// through run(), which resolves what was queued -- the initializer only runs
		// for a module that actually got queued.
		$initialized = false;

		$this->plugin->configure(
			Path::class,
			function ( Path $path ) use ( &$initialized ): void {
				$initialized = true;
			}
		);

		$returned = $this->plugin->declare_multiple( array( Path::class ) );

		$this->assertSame( $this->plugin, $returned, 'autoload() returns the plugin for chaining.' );
		$this->assertFalse( $initialized, 'autoload() queues without resolving.' );

		$this->plugin->run();

		$this->assertTrue( $initialized, 'run() resolves what autoload() queued.' );
	}

	public function test_run_without_a_callback_returns_the_plugin(): void {
		// Covers run()'s null-callback branch (the if ( $on_boot_callback ) guard is skipped).
		$this->assertSame( $this->plugin, $this->plugin->run() );
	}

	public function test_run_announces_the_plugin_on_its_own_action(): void {
		// The replacement for a ready callback: anything that wants to act once
		// the plugin is up listens for this, and so can another plugin.
		$received = null;

		add_action(
			'zestry-test_loaded',
			static function ( $plugin ) use ( &$received ): void {
				$received = $plugin;
			}
		);

		$returned = $this->plugin->run();

		$this->assertSame( $this->plugin, $received, 'run() passes this plugin to its listeners.' );
		$this->assertSame( $this->plugin, $returned, 'run() returns the plugin for chaining.' );
	}

	/**
	 * One rule for every name the plugin builds: the slug as written, `_`, then
	 * the name. A dashed slug used to be underscored in the loaded hook only.
	 */
	public function test_the_loaded_hook_keeps_the_slug_as_written(): void {
		$plugin = new Plugin( $this->entry_file, 'acme-crm2' );

		$this->assertSame( 'acme-crm2_loaded', $plugin->get_loaded_hook() );
		$this->assertSame( $plugin->get_namespaced_name( 'loaded' ), $plugin->get_loaded_hook() );
		$this->assertSame( $plugin->get_loaded_hook(), Plugin::get_loaded_hook_of( 'acme-crm2' ) );
	}

	public function test_a_second_run_throws(): void {
		$plugin = new Plugin( $this->entry_file, 'zestry-run-twice' );
		$plugin->run();

		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( 'zestry-run-twice: run() was called a second time.' );

		$plugin->run();
	}

	/**
	 * run() schedules each module once. A module declared afterwards would never
	 * boot on its hook, and a get() would build it ahead of that hook.
	 */
	public function test_a_declaration_after_run_throws(): void {
		$plugin = new Plugin( $this->entry_file, 'zestry-late' );
		$plugin->run();

		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( 'zestry-late: ' . BootstrapProbe::class . ' was declared after run().' );

		$plugin->declare( BootstrapProbe::class, 'admin_init' );
	}

	public function test_a_list_declared_after_run_throws(): void {
		$plugin = new Plugin( $this->entry_file, 'zestry-late' );
		$plugin->run();

		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( 'declared after run()' );

		$plugin->declare_multiple( array( 'init' => array( BootstrapProbe::class => static function (): void {} ) ) );
	}

	public function test_configuring_a_module_that_is_already_built_throws(): void {
		$plugin = ( new Plugin( $this->entry_file, 'zestry-late' ) )->declare( Path::class );
		$plugin->run();

		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( Path::class . ' is already built' );

		$plugin->configure( Path::class, static function (): void {} );
	}

	public function test_configuring_a_declared_module_before_its_build_still_works(): void {
		$plugin = ( new Plugin( $this->entry_file, 'zestry-late' ) )->declare( BootstrapProbe::class, 'zestry-late-not-yet' );
		$plugin->run();

		$ran = false;
		$plugin->configure(
			BootstrapProbe::class,
			static function () use ( &$ran ): void {
				$ran = true;
			}
		);

		do_action( 'zestry-late-not-yet' );

		$this->assertTrue( $ran, 'A module still waiting for its hook takes a configurator.' );
	}

	/**
	 * The documented accessor keeps the plugin before running it, so a
	 * listener on the loaded hook that calls it gets the plugin being run
	 * rather than starting another, which used to recurse until PHP ran out of
	 * memory.
	 */
	public function test_the_documented_accessor_survives_a_call_while_the_plugin_runs(): void {
		$built = 0;

		$accessor = function () use ( &$accessor, &$built ): Plugin {
			static $plugin = null;

			if ( null === $plugin ) {
				++$built;
				$plugin = new Plugin( $this->entry_file, 'zestry-accessor' );
				$plugin->run();
			}

			return $plugin;
		};

		$listener = static function () use ( &$accessor ): void {
			$accessor();
		};
		add_action( 'zestry-accessor_loaded', $listener );

		try {
			$plugin = $accessor();
		} finally {
			remove_action( 'zestry-accessor_loaded', $listener );
		}

		$this->assertSame( 1, $built );
		$this->assertSame( 'zestry-accessor', $plugin->get_slug() );
	}
}

/**
 * A module for the bootstrap test to declare: being a Module is what makes
 * run() build it, which is the behaviour under test.
 */
final class BootstrapProbe extends \Zestry\WPToolkit\Kernel\Abstracts\Module implements \Zestry\WPToolkit\Kernel\Contracts\Bootable {

	/**
	 * How many times boot() has run across the whole test run.
	 *
	 * Counted rather than flagged, so a test can tell "never built" from
	 * "built once" from "built twice".
	 *
	 * @var int
	 */
	public static int $boots = 0;

	public function on_boot(): void {
		++self::$boots;
	}
}

/**
 * Two modules that record the order they booted in, for the ordering test.
 */
final class OrderProbeOne extends \Zestry\WPToolkit\Kernel\Abstracts\Module implements \Zestry\WPToolkit\Kernel\Contracts\Bootable {

	public function on_boot(): void {
		$GLOBALS['zestry_boot_order'][] = 'one';
	}
}

/**
 * The second of the pair.
 */
final class OrderProbeTwo extends \Zestry\WPToolkit\Kernel\Abstracts\Module implements \Zestry\WPToolkit\Kernel\Contracts\Bootable {

	public function on_boot(): void {
		$GLOBALS['zestry_boot_order'][] = 'two';
	}
}

/**
 * A module whose boot fails, for the blast-radius test.
 */
final class ThrowingProbe extends \Zestry\WPToolkit\Kernel\Abstracts\Module implements \Zestry\WPToolkit\Kernel\Contracts\Bootable {

	public function on_boot(): void {
		throw new \Zestry\WPToolkit\Kernel\Exceptions\ModuleException( 'boot refused' );
	}
}

/**
 * A module whose boot throws something the toolkit does not own, for the test
 * that a consumer's own exception is not reclassified on its way out.
 */
final class ForeignThrowingProbe extends \Zestry\WPToolkit\Kernel\Abstracts\Module implements \Zestry\WPToolkit\Kernel\Contracts\Bootable {

	public function on_boot(): void {
		throw new \RuntimeException( 'my own bug' );
	}
}
