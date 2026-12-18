<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Core;

use Zestry\WPToolkit\Kernel\Exceptions\ModuleException;
use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Modules\Path;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * When run() does its work: on plugins_loaded, or at once once that has fired.
 *
 * The suite runs long after plugins_loaded, so the tests that need the waiting
 * branch remove the action's count and callbacks first, and put both back after.
 */
final class RunTimingTest extends TestCase {

	/**
	 * The count and the callbacks of plugins_loaded, as they were before the test.
	 *
	 * @var array{0: int, 1: mixed}
	 */
	private array $saved_plugins_loaded = array( 0, null );

	public function set_up(): void {
		parent::set_up();

		$this->saved_plugins_loaded = array(
			$GLOBALS['wp_actions']['plugins_loaded'] ?? 0,
			$GLOBALS['wp_filter']['plugins_loaded'] ?? null,
		);
	}

	public function tear_down(): void {
		$GLOBALS['wp_actions']['plugins_loaded'] = $this->saved_plugins_loaded[0];

		if ( null === $this->saved_plugins_loaded[1] ) {
			unset( $GLOBALS['wp_filter']['plugins_loaded'] );
		} else {
			$GLOBALS['wp_filter']['plugins_loaded'] = $this->saved_plugins_loaded[1];
		}

		parent::tear_down();
	}

	/**
	 * A normal request loads the entry file before plugins_loaded. run() then only
	 * schedules the work, and plugins_loaded builds the modules and fires the
	 * loaded action.
	 */
	public function test_run_waits_for_plugins_loaded_before_building_modules(): void {
		$this->forget_plugins_loaded();

		$configured = false;
		$loaded     = 0;
		$plugin     = $this->make_plugin_with_path( 'zestry-wait', $configured );

		add_action(
			'zestry-wait_loaded',
			static function () use ( &$loaded ): void {
				++$loaded;
			}
		);

		$plugin->run();

		$this->assertFalse( $configured, 'run() builds nothing before plugins_loaded.' );
		$this->assertSame( 0, $loaded, 'The loaded action waits too.' );
		$this->assertNotFalse( has_action( 'plugins_loaded' ), 'run() hooks its work to plugins_loaded.' );

		do_action( 'plugins_loaded' );

		$this->assertTrue( $configured, 'plugins_loaded builds the declared modules.' );
		$this->assertSame( 1, $loaded, 'The loaded action fires once the modules are built.' );
		$this->assertInstanceOf( Path::class, $plugin->get( Path::class ) );
	}

	/**
	 * Between run() and plugins_loaded no module is built, so get() would build one
	 * ahead of its hook. It throws and names the hook to wait for.
	 */
	public function test_get_throws_until_the_plugin_starts(): void {
		$this->forget_plugins_loaded();

		$configured = false;
		$plugin     = $this->make_plugin_with_path( 'zestry-early', $configured );
		$plugin->run();

		$this->expectException( ModuleException::class );
		$this->expectExceptionMessage( Path::class . ' was asked for before the plugin started, which happens on `plugins_loaded`. Ask for it from `zestry-early_loaded` or later.' );

		$plugin->get( Path::class );
	}

	/**
	 * Before run(), get() builds a declared module on request, as it always has.
	 * Only the window between run() and the start throws.
	 */
	public function test_get_before_run_still_builds_on_request(): void {
		$this->forget_plugins_loaded();

		$configured = false;
		$plugin     = $this->make_plugin_with_path( 'zestry-before', $configured );

		$this->assertInstanceOf( Path::class, $plugin->get( Path::class ) );
		$this->assertTrue( $configured );
	}

	/**
	 * Once plugins_loaded has fired, run() works at once. That is the activation
	 * request, WP-CLI after WordPress loads, and this test suite.
	 */
	public function test_run_works_at_once_after_plugins_loaded(): void {
		$configured = false;
		$plugin     = $this->make_plugin_with_path( 'zestry-late-start', $configured );

		$plugin->run();

		$this->assertTrue( $configured );
	}

	/**
	 * The before_run action fires first, with the plugin, before any module is
	 * built. A get() inside a listener throws like any other early call.
	 */
	public function test_the_before_run_action_fires_before_any_module_is_built(): void {
		$configured        = false;
		$received          = null;
		$configured_then   = null;
		$get_threw         = false;
		$plugin            = $this->make_plugin_with_path( 'zestry-before-run', $configured );

		add_action(
			'zestry-before-run_before_run',
			static function ( $passed ) use ( &$received, &$configured_then, &$get_threw, &$configured ): void {
				$received        = $passed;
				$configured_then = $configured;

				try {
					$passed->get( Path::class );
				} catch ( ModuleException $e ) {
					$get_threw = true;
				}
			}
		);

		$plugin->run();

		$this->assertSame( $plugin, $received, 'The action passes the plugin.' );
		$this->assertFalse( $configured_then, 'No module is built when the action fires.' );
		$this->assertTrue( $get_threw, 'get() throws inside a listener.' );
		$this->assertTrue( $configured, 'The modules are built after the action.' );
	}

	public function test_the_before_run_hook_keeps_the_slug_as_written(): void {
		$plugin = new Plugin( $this->entry_file, 'acme-crm2' );

		$this->assertSame( 'acme-crm2_before_run', $plugin->get_before_run_hook() );
		$this->assertSame( $plugin->get_namespaced_name( 'before_run' ), $plugin->get_before_run_hook() );
	}

	/**
	 * activate_plugin() defines WP_SANDBOX_SCRAPING before it includes the file.
	 * When that happens before plugins_loaded, run() still works at once, so an
	 * ActivationHandler registers its callback before activate_{plugin} fires.
	 *
	 * Its own process: WP_SANDBOX_SCRAPING cannot be undefined once set.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @return void
	 */
	public function test_run_works_at_once_when_wordpress_is_activating_the_plugin(): void {
		$this->forget_plugins_loaded();

		if ( ! defined( 'WP_SANDBOX_SCRAPING' ) ) {
			define( 'WP_SANDBOX_SCRAPING', true );
		}

		$configured = false;
		$plugin     = $this->make_plugin_with_path( 'zestry-activating', $configured );

		$plugin->run();

		$this->assertTrue( $configured );
	}

	/**
	 * Makes plugins_loaded look as if it has not fired yet, with no callbacks bound.
	 *
	 * @return void
	 */
	private function forget_plugins_loaded(): void {
		unset( $GLOBALS['wp_actions']['plugins_loaded'], $GLOBALS['wp_filter']['plugins_loaded'] );
	}

	/**
	 * A plugin declaring Path, with a configurator that records when Path is built.
	 *
	 * @param string $slug       The plugin slug.
	 * @param bool   $configured Set to true when Path is built.
	 * @return Plugin
	 */
	private function make_plugin_with_path( string $slug, bool &$configured ): Plugin {
		$plugin = ( new Plugin( $this->entry_file, $slug ) )->declare( Path::class );

		$plugin->configure(
			Path::class,
			static function () use ( &$configured ): void {
				$configured = true;
			}
		);

		return $plugin;
	}
}
