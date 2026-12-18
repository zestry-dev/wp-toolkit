<?php

/**
 * Core API: ActivationHandler base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel\Abstracts;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Lock;

/**
 * Base class for plugin activation and deactivation callbacks.
 *
 * Extend it for installation and cleanup work: creating tables, seeding options,
 * flushing rewrite rules, and the teardown on deactivation. It is a {@see Module},
 * so you list it in `bootstrap.php`, under the plugin's loaded hook (see the
 * first example). `on_boot()` is already written: it registers your `activate()`
 * and `deactivate()` with WordPress.
 *
 * **Your entry file must call `run()` as it loads.** To activate a plugin,
 * WordPress includes its file and fires `activate_{plugin}` right after. That
 * request has already passed `plugins_loaded` and `init`.
 *
 * - `run()` waits for `plugins_loaded` by itself. On the activation request that
 *   hook has passed, so `run()` builds the modules at once, in time.
 * - If your entry file hooks `run()` to `plugins_loaded` or `init` itself,
 *   `activate()` never runs, and nothing warns you. The last example shows the
 *   working shape.
 * - Deactivation still works, because that hook fires on a later request.
 *
 * **On a network, activation sets up the site it runs on. Every other site sets
 * itself up on its first request afterwards.** No loop runs over the sites, so a
 * network of any size activates without a timeout.
 *
 * - A site set up on its first request runs `activate()` during a normal page
 *   load. `activate()` must not redirect or assume that wp-admin is loaded.
 * - Activating the network again runs `activate()` again on each site, on that
 *   site's first request. Make it safe to repeat.
 * - A network deactivation runs `deactivate()` for every site. On a large network
 *   (`wp_is_large_network()`, more than 10,000 sites) it runs for none. Do not
 *   rely on it to clean up there.
 *
 * @rationale
 * - Each network activation stores a generation (`{slug}_network_activated`, a
 *   UUID, because `time()` repeats within a second).
 * - A site stores the generation it was set up for (`{slug}_activated`,
 *   autoloaded, so the common request costs no query).
 * - A site whose generation differs takes the lock `{slug}_lock_activate`
 *   ({@see \Zestry\WPToolkit\Kernel\Lock}). Of two concurrent first requests,
 *   only one runs `activate()`. `add_option()` cannot claim, since it is
 *   `INSERT ... ON DUPLICATE KEY UPDATE`.
 * - Under the lock the marker is read again from the database. A request that
 *   finished meanwhile wrote it after this request's option cache was filled.
 * - A lock older than ten minutes belongs to a request that died, and the next
 *   request takes it over.
 * - A failed `activate()` keeps the lock, so the retry waits until it expires.
 *   The exception is reported as a warning, because an exception thrown on a
 *   visitor's request would fatal every page.
 * - A single-site activation writes no marker, because nothing reads it there.
 *
 * @example Writing one
 * `activate()` and `deactivate()` are both abstract, so you cannot forget either.
 * Declare the class like any other module.
 *
 * ```
 * namespace Acme\Plugin\Modules;
 *
 * use Acme\Plugin\Core\Kernel\Abstracts\ActivationHandler;
 * use Acme\Plugin\Core\Modules\Migrations\Migrations;
 *
 * class Activation extends ActivationHandler {
 *
 *     public function activate( bool $network_wide ): void {
 *         $this->with( Migrations::class )->run_pending();
 *         $this->reset_rewrite_rules();
 *     }
 *
 *     public function deactivate( bool $network_wide ): void {
 *         wp_clear_scheduled_hook( 'acme-plugin-daily' );
 *         $this->reset_rewrite_rules();
 *     }
 *
 *     private function reset_rewrite_rules(): void {
 *         if ( ms_is_switched() ) {
 *             delete_option( 'rewrite_rules' );   // rebuilt on that site's next request
 *         } else {
 *             flush_rewrite_rules();
 *         }
 *     }
 * }
 * ```
 *
 * On a network, `activate()` and `deactivate()` can run inside `switch_to_blog()`.
 * After the switch, `flush_rewrite_rules()` can write the wrong site's rules.
 * Delete the `rewrite_rules` option instead, as `reset_rewrite_rules()` does.
 *
 * List the class in `bootstrap.php` under the plugin's loaded hook. `wp zt make
 * activation` writes this entry for you:
 *
 * ```
 * // bootstrap.php
 * return array(
 *     'acme-plugin_loaded' => array( Activation::class ),
 * );
 * ```
 *
 * @example Getting the timing right
 * The entry file must run the plugin as it loads. `wp zt init` generates this
 * file, and this shape is the only one that works for activation:
 *
 * ```
 * // acme-plugin.php
 * function acme_plugin(): Plugin {
 *     static $plugin = null;
 *
 *     if ( null === $plugin ) {
 *         // Stored first, so a call during run() gets this same plugin.
 *         $plugin = ( new Plugin( __FILE__ ) )->bootstrap();
 *         $plugin->run();
 *     }
 *
 *     return $plugin;
 * }
 *
 * acme_plugin();   // <- runs now, ahead of activate_{plugin}
 *
 * // Deferring that call is what breaks it. WordPress includes the file to
 * // activate it after plugins_loaded has fired, so acme_plugin() never runs in
 * // that request. activate() never runs, and nothing reports it:
 * //
 * //     add_action( 'plugins_loaded', 'acme_plugin' );
 * ```
 *
 * @example Deactivation must not drop data
 * Deactivation runs whenever someone switches the plugin off, so the site may
 * carry on running without what you remove. Undo what costs nothing to rebuild,
 * and leave anything a user would miss.
 *
 * - During an update, `deactivate()` does not run.
 * - Deleting the plugin is a separate WordPress step that this class does not
 *   handle. Put that work in your plugin's `uninstall.php`.
 *
 * ```
 * public function deactivate( bool $network_wide ): void {
 *     wp_clear_scheduled_hook( 'acme-plugin-daily' );   // yes
 *     // $wpdb->query( 'DROP TABLE ...' );              // no -- that is uninstall's job
 * }
 * ```
 */
abstract class ActivationHandler extends Module implements Bootable {

	/**
	 * How long a site waits before a failed `activate()` is tried again, in seconds.
	 *
	 * It is also how long the lock of a request that died blocks the site.
	 *
	 * @var int
	 */
	private const RETRY_DELAY = 10 * MINUTE_IN_SECONDS;

	/**
	 * Runs the plugin's activation tasks for one site.
	 *
	 * It runs for one site at a time, with WordPress switched to that site. On a
	 * network activation it runs for these sites:
	 *
	 * - the site where the activation happens
	 * - every other site, on its first request afterwards
	 * - a site created later, when the site is created
	 *
	 * It can run on a front-end request, so do not redirect and do not assume that
	 * wp-admin is loaded.
	 *
	 * If it throws on a site's first request, the page still loads. The failure is
	 * reported as a PHP warning under `WP_DEBUG`, and the site is tried again about
	 * ten minutes later. If it throws for a new site, the site is still created and
	 * its first request tries again.
	 *
	 * `$network_wide` is true when the plugin was activated for the whole network.
	 * Use it to seed something once, such as a network option. The per-site work is
	 * the same either way.
	 *
	 * @param bool $network_wide Whether the plugin was activated network-wide.
	 * @return void
	 */
	abstract public function activate( bool $network_wide ): void;

	/**
	 * Runs the plugin's deactivation tasks for one site.
	 *
	 * It is called once per site on a network deactivation. A network too large for
	 * `wp_is_large_network()` is skipped, because the request would time out
	 * part-way. Nothing can run later: the plugin is off.
	 *
	 * @param bool $network_wide Whether the plugin was deactivated network-wide.
	 * @return void
	 */
	abstract public function deactivate( bool $network_wide ): void;

	/**
	 * Runs activation for one site, by ID.
	 *
	 * A WP-CLI command calls it to set a site up by hand. It switches into the
	 * site, runs {@see activate()}, records that the site is set up, and switches
	 * back.
	 *
	 * @param int $site_id The site to set up.
	 * @return void
	 */
	public function activate_site( int $site_id ): void {
		\switch_to_blog( $site_id );

		try {
			$this->activate( true );
			$this->mark_site();
		} finally {
			\restore_current_blog();
		}
	}

	/**
	 * Registers this module's activation and deactivation callbacks.
	 *
	 * When `activate_{plugin}` already fired in this request, the activation callback
	 * cannot bind, and the method calls `_doing_it_wrong()`. That happens only when
	 * `run()` comes after the activation hook in the same request.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		$entry_file = $this->get_plugin()->get_entry_file();

		if ( \did_action( 'activate_' . \plugin_basename( $entry_file ) ) ) {
			$this->report_late_boot();
		} else {
			\register_activation_hook( $entry_file, $this->run_activation( ... ) );
		}

		\register_deactivation_hook( $entry_file, $this->run_deactivation( ... ) );

		// Set up a site created later too, or it is the only site on the network without the plugin's tables.
		// Use a late priority, so core finishes populating the new site before anything is written into it.
		\add_action( 'wp_initialize_site', $this->initialize_new_site( ... ), 100, 1 );

		// A site other than the one where the network was activated finishes its own setup here, on its first request.
		if ( \is_multisite() ) {
			$this->on_wp_init( $this->finish_activation( ... ) );
		}
	}

	/**
	 * Runs activation for the site it happened on, and starts it for the rest.
	 *
	 * WordPress fires the activation hook **once**, on whichever site the network
	 * admin was on. This method sets that site up and stores a new network
	 * generation.
	 *
	 * Every other site compares the generation with its own on its first request
	 * ({@see finish_activation()}). Nothing loops over the sites.
	 *
	 * @param bool $network_wide Whether the plugin was activated network-wide.
	 * @return void
	 *
	 * @internal
	 */
	protected function run_activation( bool $network_wide = false ): void {
		if ( ! $network_wide || ! \is_multisite() ) {
			$this->activate( $network_wide );

			return;
		}

		\update_site_option( $this->get_generation_option(), \wp_generate_uuid4() );

		$this->activate( true );
		$this->mark_site();
	}

	/**
	 * Runs deactivation for every site it applies to.
	 *
	 * @param bool $network_wide Whether the plugin was deactivated network-wide.
	 * @return void
	 *
	 * @internal
	 */
	protected function run_deactivation( bool $network_wide = false ): void {
		if ( ! $network_wide || ! \is_multisite() ) {
			$this->deactivate( $network_wide );

			return;
		}

		if ( \wp_is_large_network() ) {
			return;
		}

		foreach ( $this->get_network_site_ids() as $site_id ) {
			\switch_to_blog( $site_id );

			try {
				$this->deactivate( true );
			} finally {
				\restore_current_blog();
			}
		}
	}

	/**
	 * Sets this site up if the network was activated since the site last was.
	 *
	 * It runs on `init`. It reads the autoloaded marker first, so only a site that
	 * differs from the network pays for more. It takes a lock before it runs
	 * `activate()`, so two simultaneous first requests run it once.
	 *
	 * @return void
	 *
	 * @internal
	 */
	protected function finish_activation(): void {
		$generation = \get_site_option( $this->get_generation_option() );

		if ( ! \is_string( $generation ) || '' === $generation || \get_option( $this->get_marker_option() ) === $generation ) {
			return;
		}

		if ( ! $this->is_network_active() ) {
			return;
		}

		$lock = new Lock( $this->get_plugin()->get_namespaced_name( 'lock_activate' ), self::RETRY_DELAY );

		if ( ! $lock->acquire() ) {
			return;
		}

		// Another request may have finished after this request's option cache was filled, so read the database.
		$this->forget_marker();

		if ( \get_option( $this->get_marker_option() ) === $generation ) {
			$lock->release();

			return;
		}

		try {
			$this->activate( true );
		} catch ( \Throwable $e ) {
			// Keep the lock, so the next try happens when the lock expires and not on every request.
			$this->report_failed_activation( $e );

			return;
		}

		$this->mark_site();
		$lock->release();
	}

	/**
	 * Sets up a site created after the plugin was network-activated.
	 *
	 * A failing `activate()` does not stop the site from being created. The
	 * failure is a PHP warning, and the site's first request tries again.
	 *
	 * @param \WP_Site $site The new site.
	 * @return void
	 *
	 * @internal
	 */
	protected function initialize_new_site( \WP_Site $site ): void {
		if ( ! $this->is_network_active() ) {
			return;
		}

		try {
			$this->activate_site( (int) $site->blog_id );
		} catch ( \Throwable $e ) {
			// The exception would leave wp_insert_site(), after the site was created, as a fatal error.
			// The site stays unmarked, so finish_activation() tries again on its first request.
			$this->report_failed_activation( $e, (int) $site->blog_id );
		}
	}

	/**
	 * Records that the current site is set up for the network's generation.
	 *
	 * It writes nothing when the plugin was never network-activated.
	 *
	 * @return void
	 */
	protected function mark_site(): void {
		$generation = \get_site_option( $this->get_generation_option() );

		if ( \is_string( $generation ) && '' !== $generation ) {
			\update_option( $this->get_marker_option(), $generation, true );
		}
	}

	/**
	 * Returns whether this plugin is active across the whole network.
	 *
	 * @return bool
	 */
	protected function is_network_active(): bool {
		if ( ! \is_multisite() ) {
			return false;
		}

		if ( ! \function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return \is_plugin_active_for_network( \plugin_basename( $this->get_plugin()->get_entry_file() ) );
	}

	/**
	 * Makes the next read of the site's marker go to the database.
	 *
	 * The marker autoloads, so the request's copy of every autoloaded option is
	 * dropped with it.
	 *
	 * @return void
	 */
	private function forget_marker(): void {
		$name = $this->get_marker_option();

		\wp_cache_delete( 'alloptions', 'options' );
		\wp_cache_delete( $name, 'options' );

		$missing = \wp_cache_get( 'notoptions', 'options' );

		if ( \is_array( $missing ) && isset( $missing[ $name ] ) ) {
			unset( $missing[ $name ] );
			\wp_cache_set( 'notoptions', $missing, 'options' );
		}
	}

	/**
	 * Reports a failed `activate()` as a PHP warning.
	 *
	 * WordPress shows the warning only under `WP_DEBUG`.
	 *
	 * @param \Throwable $e       What `activate()` threw.
	 * @param int|null   $site_id The site it failed for; the current site when null.
	 * @return void
	 */
	private function report_failed_activation( \Throwable $e, ?int $site_id = null ): void {
		\wp_trigger_error(
			static::class . '::activate',
			\esc_html(
				\sprintf(
					'activate() failed for site %d and will be retried: %s',
					$site_id ?? \get_current_blog_id(),
					$e->getMessage()
				)
			),
			E_USER_WARNING
		);
	}

	/**
	 * Returns the name of the network option that holds the current generation.
	 *
	 * @return string
	 */
	private function get_generation_option(): string {
		return $this->get_plugin()->get_namespaced_name( 'network_activated' );
	}

	/**
	 * Returns the site option that holds the generation this site was set up for.
	 *
	 * @return string
	 */
	private function get_marker_option(): string {
		return $this->get_plugin()->get_namespaced_name( 'activated' );
	}

	/**
	 * Returns every site ID on the current network.
	 *
	 * @return int[]
	 */
	private function get_network_site_ids(): array {
		return \array_map(
			'intval',
			\get_sites(
				array(
					'fields'     => 'ids',
					'network_id' => \get_current_network_id(),
					'number'     => 0,
				)
			)
		);
	}

	/**
	 * Reports that activation was missed.
	 *
	 * `register_activation_hook()` reports nothing when it binds too late. An entry
	 * file that defers `run()` to `plugins_loaded` never gets here on the
	 * activation request. So this report cannot cover that case.
	 *
	 * @return void
	 */
	private function report_late_boot(): void {
		\_doing_it_wrong(
			// Name what ran late and not the method that reports it.
			__CLASS__ . '::on_boot',
			\esc_html(
				\sprintf(
					// Do not translate: the Kernel is copied into your plugin
					// and has no text domain of its own.
					'%s was booted after the plugin activation hook already fired. Declare ActivationHandler subclasses in bootstrap.php and call run() as the entry file loads, so activate() can run.',
					static::class
				)
			),
			'1.0.0'
		);
	}
}
