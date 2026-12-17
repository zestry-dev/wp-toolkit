<?php

/**
 * Devtool command: `wp zt debug`.
 *
 * Turns this plugin's own debug constant on and off, by writing it to
 * wp-config.php through WP-CLI's own `config` command.
 */

declare( strict_types=1 );

use Zestry\WPToolkit\DevTools\ConsumerPlugin;
use Zestry\WPToolkit\DevTools\RuntimePlugin;
use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Modules\CLI\Command;

return new class() extends Command {

	/**
	 * Turn this plugin's debug mode on or off.
	 *
	 * Your plugin has a debug switch of its own, separate from `WP_DEBUG`. It is
	 * the constant `{SLUG}_DEBUG`, such as `ACME_PLUGIN_DEBUG` for `acme-plugin`.
	 * The slug is in upper case, with dashes as underscores.
	 *
	 * `$plugin->is_plugin_debug()` reads the constant. `WP_DEBUG` does not turn
	 * it on.
	 *
	 * Turning `WP_DEBUG` on fills the screen with the notices of every plugin.
	 * This switch limits debug mode to yours.
	 *
	 * The toolkit reads the constant too. For example, the
	 * [`icons-library`](../modules/icons-library/) module checks every SVG
	 * only while it is on.
	 *
	 * Without the constant, debug mode follows the site:
	 *
	 * - It is on where the environment type is `local` or `development`. wp-env
	 *   and Local set that type.
	 * - It is off everywhere else, including a site at `localhost` without that
	 *   type.
	 *
	 * `off` on a development site writes the constant as `false`, because
	 * removing it would leave debug mode on.
	 *
	 * The command edits `wp-config.php`, through WP-CLI's `wp config`. The
	 * constant belongs to this install and never ships with the plugin. Do not
	 * run this on a production site by habit.
	 *
	 * Called with nothing, the command reports whether debug mode is on and why.
	 * It changes nothing.
	 *
	 * ## OPTIONS
	 *
	 * [<state>]
	 * : Whether debug mode should be on. Omit to report which it currently is,
	 * without writing anything.
	 * ---
	 * options:
	 *   - on
	 *   - off
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Which is it, and why?
	 *     $ wp zt debug
	 *     ACME_PLUGIN_DEBUG is on: not defined, and this is a development site.
	 *
	 *     # Turn it on for this install.
	 *     $ wp zt debug on
	 *     Success: ACME_PLUGIN_DEBUG is on.
	 *
	 *     # And off again: the line is removed, or set to false on a local site.
	 *     $ wp zt debug off
	 *     Success: ACME_PLUGIN_DEBUG is off.
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		try {
			$plugin_root = $this->with( ConsumerPlugin::class )->get_plugin_root();
		} catch ( \RuntimeException $exception ) {
			$this->error( $exception->getMessage() );
			return;
		}

		$constant = Plugin::get_debug_constant( $this->with( RuntimePlugin::class )->get_slug_or_default( $plugin_root ) );

		/*
		 * Read from this process, which loaded wp-config.php on the way in. A
		 * constant defined as anything but `true` reads as off, which is what
		 * is_plugin_debug() means by it; an undefined one follows the site.
		 */
		$is_defined  = defined( $constant );
		$development = $this->get_plugin()->is_development_site();
		$is_on       = $is_defined ? constant( $constant ) === true : $development;
		$state       = (string) ( $args[0] ?? '' );

		if ( '' === $state ) {
			$this->log( sprintf( '%s is %s: %s.', $constant, $is_on ? 'on' : 'off', $this->get_reason( $is_defined, $development ) ) );
			return;
		}

		if ( 'on' !== $state && 'off' !== $state ) {
			$this->error( sprintf( 'Say `on` or `off`, not "%s".', $state ) );
			return;
		}

		if ( ( 'on' === $state ) === $is_on ) {
			$this->success( sprintf( '%s is already %s: %s.', $constant, $state, $this->get_reason( $is_defined, $development ) ) );
			return;
		}

		/*
		 * The line is removed when the site's own default is what was asked for,
		 * and written otherwise. --raw so the value is the boolean, not the
		 * string "true", which is truthy but not what is_plugin_debug() accepts.
		 */
		if ( ( 'on' === $state ) === $development ) {
			$this->run_command( sprintf( 'config delete %s --type=constant', $constant ) );
		} else {
			$this->run_command( sprintf( 'config set %s %s --raw --type=constant', $constant, 'on' === $state ? 'true' : 'false' ) );
		}

		$this->success( sprintf( '%s is %s.', $constant, $state ) );
	}

	/**
	 * Return the reason debug mode is on or off, for a message.
	 *
	 * @param bool $is_defined  Whether wp-config.php defines the constant.
	 * @param bool $development Whether this is a development site.
	 * @return string
	 */
	private function get_reason( bool $is_defined, bool $development ): string {
		if ( $is_defined ) {
			return 'set in wp-config.php';
		}

		return $development ? 'not defined, and this is a development site' : 'not defined, and this is not a development site';
	}
};
