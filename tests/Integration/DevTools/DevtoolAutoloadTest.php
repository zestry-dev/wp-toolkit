<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\DevTools;

use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Which plugin `wp zt` acts on when WP-CLI runs from outside every plugin.
 *
 * WordPress Studio's `studio wp` always starts in the site's root, so the shim
 * cannot read the plugin from the current directory there. Each case runs the
 * shim in a subprocess: it defines constants that last for the whole process,
 * and the `devtool.php` it finally requires is a stand-in that reports where
 * it was reached from.
 *
 * @coversNothing
 */
final class DevtoolAutoloadTest extends TestCase {

	private string $plugins_dir;

	public function set_up(): void {
		parent::set_up();

		$this->plugins_dir = $this->plugin_dir . '/plugins';
		mkdir( $this->plugins_dir, 0777, true );
	}

	/**
	 * Called from inside a plugin, nothing moves: a command run from a
	 * subdirectory still sees that subdirectory.
	 */
	public function test_leaves_the_directory_alone_inside_a_plugin(): void {
		$this->install( 'acme' );

		$this->assertSame( 'loaded from lib', $this->run_shim( $this->plugins_dir . '/acme/lib', array( 'acme/acme.php' ) ) );
	}

	public function test_from_outside_every_plugin_uses_the_one_active_plugin_that_requires_it(): void {
		$this->install( 'acme' );
		mkdir( $this->plugins_dir . '/other' );

		$this->assertSame( 'loaded from acme', $this->run_shim( $this->plugin_dir, array( 'other/other.php', 'acme/acme.php' ) ) );
	}

	/**
	 * An inactive plugin is not a candidate: WordPress never loads its autoloader,
	 * so `wp zt` acting on it would act on a plugin the site is not running.
	 */
	public function test_an_inactive_plugin_is_not_a_candidate(): void {
		$this->install( 'acme' );

		$this->assertStringContainsString( 'no active plugin requires', $this->run_shim( $this->plugin_dir, array() ) );
	}

	/**
	 * Any other command stays where it was started. The move lasts for the
	 * whole process, so `wp db export dump.sql` from the site root used to
	 * write the dump into the plugin.
	 */
	public function test_another_command_is_left_where_it_started(): void {
		$this->install( 'acme' );

		$this->assertSame( '', $this->run_shim( $this->plugin_dir, array( 'acme/acme.php' ), array( 'db', 'export', 'dump.sql' ) ) );
	}

	public function test_help_for_zt_uses_the_one_active_plugin(): void {
		$this->install( 'acme' );

		$this->assertSame( 'loaded from acme', $this->run_shim( $this->plugin_dir, array( 'acme/acme.php' ), array( 'help', 'zt' ) ) );
	}

	/**
	 * Two plugins on different releases: the classes come from the plugin
	 * `wp zt` runs in, whichever plugin's autoloader registered first, and
	 * still once a plugin loaded later puts its own in front. Composer alone
	 * handed out the first plugin's DevTools and the last one's commands.
	 */
	public function test_classes_come_from_the_plugin_it_runs_in(): void {
		$this->install( 'acme' );
		$this->install( 'beta' );

		file_put_contents(
			$this->plugins_dir . '/acme/vendor/zestry-dev/wp-toolkit/devtool.php',
			'<?php echo \\Zestry\\WPToolkit\\Probe::FROM;'
		);

		$beta_loader = sprintf(
			'$beta = static function ( $c ) { $f = %s . "/" . substr( $c, strlen( "Zestry\\\\WPToolkit\\\\" ) ) . ".php"; if ( is_file( $f ) ) { require $f; } };',
			var_export( realpath( $this->plugins_dir ) . '/beta/vendor/zestry-dev/wp-toolkit/src', true )
		);

		$output = $this->run_shim(
			$this->plugins_dir . '/acme',
			array( 'acme/acme.php', 'beta/beta.php' ),
			array( 'zt', 'update' ),
			$beta_loader . ' spl_autoload_register( $beta, true, true );',
			' spl_autoload_register( function ( $c ) use ( $beta ) { $beta( $c ); }, true, true );'
				. ' foreach ( $GLOBALS["zt_actions"]["plugins_loaded"] ?? array() as $cb ) { $cb(); }'
				. ' echo " ", \\Zestry\\WPToolkit\\Late::FROM;'
		);

		$this->assertSame( 'acme acme', $output );
	}

	/**
	 * A shim from before 0.5.1 requires the target's devtool.php without
	 * putting a loader for it in front. devtool.php then does it itself, through
	 * devtool-loader.php, so the classes still come from the copy the commands
	 * come from.
	 */
	public function test_the_target_puts_its_own_loader_in_front_under_an_older_shim(): void {
		$this->install( 'acme' );
		$this->install( 'beta' );

		$acme = realpath( $this->plugins_dir ) . '/acme/vendor/zestry-dev/wp-toolkit';
		copy( dirname( __DIR__, 3 ) . '/devtool-loader.php', $acme . '/devtool-loader.php' );

		$beta_loader = sprintf(
			'$beta = static function ( $c ) { $f = %s . "/" . substr( $c, strlen( "Zestry\\\\WPToolkit\\\\" ) ) . ".php"; if ( is_file( $f ) ) { require $f; } };',
			var_export( realpath( $this->plugins_dir ) . '/beta/vendor/zestry-dev/wp-toolkit/src', true )
		);

		$script = 'function add_action( $h, $cb ) { $GLOBALS["zt_actions"][ $h ][] = $cb; }'
			. $beta_loader . ' spl_autoload_register( $beta, true, true );'
			. ' require ' . var_export( $acme . '/devtool-loader.php', true ) . ';'
			. ' echo \\Zestry\\WPToolkit\\Probe::FROM;'
			. ' spl_autoload_register( function ( $c ) use ( $beta ) { $beta( $c ); }, true, true );'
			. ' foreach ( $GLOBALS["zt_actions"]["plugins_loaded"] ?? array() as $cb ) { $cb(); }'
			. ' echo " ", \\Zestry\\WPToolkit\\Late::FROM;';

		$output = array();
		exec( sprintf( '%s -r %s 2>&1', escapeshellarg( PHP_BINARY ), escapeshellarg( $script ) ), $output );

		$this->assertSame( 'acme acme', trim( implode( "\n", $output ) ) );
	}

	public function test_names_every_candidate_when_several_could_be_meant(): void {
		$this->install( 'acme' );
		$this->install( 'beta' );

		$output = $this->run_shim( $this->plugin_dir, array( 'acme/acme.php', 'beta/beta.php' ) );

		$this->assertStringContainsString( 'several active plugins require zestry-dev/wp-toolkit: acme, beta', $output );
		$this->assertStringNotContainsString( 'loaded from', $output );
	}

	/**
	 * Give a plugin a stand-in for this package's `devtool.php`.
	 *
	 * @param string $folder The plugin's directory name.
	 */
	private function install( string $folder ): void {
		$dir = $this->plugins_dir . '/' . $folder . '/vendor/zestry-dev/wp-toolkit';
		mkdir( $dir, 0777, true );
		mkdir( $this->plugins_dir . '/' . $folder . '/lib' );

		file_put_contents( $dir . '/devtool.php', '<?php echo "loaded from " . basename( getcwd() );' );

		// Two classes that say which copy they came from: one loaded while the
		// shim runs, one once every plugin has loaded.
		mkdir( $dir . '/src' );
		foreach ( array( 'Probe', 'Late' ) as $class ) {
			file_put_contents( $dir . "/src/{$class}.php", "<?php namespace Zestry\\WPToolkit; class {$class} { const FROM = '{$folder}'; }" );
		}
	}

	/**
	 * Run the shim from a directory with the given plugins active.
	 *
	 * @param string   $cwd       Where WP-CLI was started.
	 * @param string[] $active    The `active_plugins` option.
	 * @param string[] $arguments The command WP-CLI was asked to run.
	 * @param string   $before    PHP to run before the shim.
	 * @param string   $after     PHP to run after it.
	 * @return string What the shim printed, debug lines included.
	 */
	private function run_shim( string $cwd, array $active, array $arguments = array( 'zt', 'describe' ), string $before = '', string $after = '' ): string {
		$script = sprintf(
			'define( "WP_CLI", true ); define( "WP_PLUGIN_DIR", %1$s );'
				. ' class WP_CLI { public static function debug( $m ) { echo $m; }'
				. ' public static function get_runner() { return (object) array( "arguments" => %5$s ); } }'
				. ' function trailingslashit( $p ) { return rtrim( $p, "/" ) . "/"; }'
				. ' function wp_normalize_path( $p ) { return $p; }'
				. ' function get_option( $n, $d = false ) { return %2$s; }'
				. ' function add_action( $h, $cb ) { $GLOBALS["zt_actions"][ $h ][] = $cb; }'
				. ' chdir( %3$s ); %6$s require %4$s; %7$s',
			var_export( realpath( $this->plugins_dir ), true ),
			var_export( $active, true ),
			var_export( realpath( $cwd ), true ),
			var_export( dirname( __DIR__, 3 ) . '/devtool-autoload.php', true ),
			var_export( $arguments, true ),
			$before,
			$after
		);

		$output = array();
		$status = 0;

		exec( sprintf( '%s -r %s 2>&1', escapeshellarg( PHP_BINARY ), escapeshellarg( $script ) ), $output, $status );

		$this->assertSame( 0, $status, implode( "\n", $output ) );

		return trim( implode( "\n", $output ) );
	}
}
