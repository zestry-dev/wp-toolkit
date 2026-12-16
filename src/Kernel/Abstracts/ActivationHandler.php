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

/**
 * Base class for plugin activation and deactivation lifecycle callbacks.
 *
 * Extend this for installation or cleanup work -- creating tables, seeding
 * options, flushing rewrite rules on activation, and their teardown on
 * deactivation -- rather than for ordinary per-request bootstrapping. It is a
 * {@see Module}, so it is declared in `bootstrap.php` like any
 * other, and `on_boot()` is already written: it registers your `activate()` and
 * `deactivate()` with WordPress.
 *
 * **The timing constraint is about `run()`, not about how you declare it.**
 * WordPress fires `activate_{plugin}` during the activation request, right after
 * the plugin file loads. `register_activation_hook()` has to have been called by
 * then, and WordPress does not re-fire a past action for a late subscriber -- so
 * a plugin whose entry file defers `run()` to `plugins_loaded` or `init` has
 * already missed the window, and `activate()` can never run for that request.
 *
 * There is no error to notice, so `on_boot()` detects the late boot and emits
 * `_doing_it_wrong()` rather than binding a hook that will silently never fire.
 * Deactivation is still registered, since that hook fires on a later request.
 *
 * The fix is always the same: call `run()` as the entry file loads.
 *
 * **On a network, activation sets up the site it runs on, and every other site
 * sets itself up on its first request afterwards.** There is no loop over the
 * sites, so a network of any size activates without a timeout and none is
 * skipped. The consequence for your code: `activate()` can run on a front-end
 * request, so it must not redirect, and must not assume wp-admin is loaded.
 *
 * Deactivation has no such form, since the plugin no longer loads. A network
 * deactivation runs `deactivate()` for every site, except on a network large
 * enough for `wp_is_large_network()` (more than 10,000 sites), where it runs for
 * none. Do not rely on it to clean up there.
 *
 * @rationale
 * Looping every site in the activation request timed out part-way on a big
 * network and left no record of where it stopped, and the earlier guard against
 * that skipped large networks without a word. The network stores a generation
 * (`{slug}_network_activated`, a UUID, since `time()` repeats within a second)
 * on each network activation, and a site stores the generation it was set up for
 * (`{slug}_activated`, autoloaded, so the common request costs no query). A
 * differing generation, on a site where the plugin is network-active, claims the
 * site with `add_option()` so that of two concurrent first requests only one
 * runs `activate()`. A claim older than ten minutes is taken to belong to a
 * request that died, which is also how a failed `activate()` is retried: its
 * claim is kept, and the exception is reported as a warning rather than thrown,
 * since a broken activation on a visitor's request would fatal every page of
 * the site. Activating again writes a new generation, so every site
 * runs `activate()` again, as one site does on every reactivation. A plain
 * single-site activation writes no marker: nothing reads it there.
 *
 * @example Writing one
 * `activate()` and `deactivate()` are both abstract, so neither can be
 * forgotten. Declare it like any other module.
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
 *         flush_rewrite_rules();
 *     }
 *
 *     public function deactivate( bool $network_wide ): void {
 *         wp_clear_scheduled_hook( 'acme-plugin-daily' );
 *         flush_rewrite_rules();
 *     }
 * }
 * ```
 *
 * ```
 * // bootstrap.php
 * return array(
 *     Activation::class,
 * );
 * ```
 *
 * @example Getting the timing right
 * The entry file has to run the plugin as it loads. This is the shape
 * `wp zt init` documents, and the only one that works for activation:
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
 * // Deferring that call is what breaks it. By `plugins_loaded` the
 * // activate_{plugin} action has already fired, so activate() never runs and
 * // on_boot() reports it with _doing_it_wrong():
 * //
 * //     add_action( 'plugins_loaded', 'acme_plugin' );
 * ```
 *
 * @example Deactivation must not drop data
 * Deactivation runs whenever someone switches the plugin off, so anything it
 * removes is removed from a site that may carry on running without it. (An
 * update does not count: WordPress deactivates the plugin silently while it
 * replaces the files, and no deactivation hook fires.) Undo what costs nothing
 * to rebuild; leave anything a user would miss. Deleting a plugin for good is a separate WordPress
 * lifecycle, and not this class's.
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
	 * Run plugin activation tasks for one site.
	 *
	 * Always called with one site active, so it never has to think about
	 * networks: create your tables, seed your options, and this toolkit sees
	 * that it happens everywhere it should. On a network activation it runs for
	 * the site the activation happens on; every other site is set up on its first
	 * request after the activation, and a site created later when it is created.
	 * So it can run on a front-end request: no redirects, and nothing that
	 * assumes wp-admin is loaded. If it throws on a site's first request, the
	 * page still loads: the failure is reported as a PHP warning under
	 * `WP_DEBUG` and the site is tried again about ten minutes later.
	 *
	 * `$network_wide` is context, not instruction: it says the plugin was
	 * activated for the whole network. Use it to seed something once rather than
	 * per site. The per-site work is the same either way.
	 *
	 * @param bool $network_wide Whether the plugin was activated network-wide.
	 * @return void
	 */
	abstract public function activate( bool $network_wide ): void;

	/**
	 * Run plugin deactivation tasks for one site.
	 *
	 * Called with one site active, once per site on a network deactivation. A
	 * network too large for `wp_is_large_network()` is skipped: the request would
	 * time out part-way, and a site cannot do this later, since the plugin no
	 * longer loads there.
	 *
	 * @param bool $network_wide Whether the plugin was deactivated network-wide.
	 * @return void
	 */
	abstract public function deactivate( bool $network_wide ): void;

	/**
	 * Run activation for one site by ID.
	 *
	 * What a WP-CLI command would call to set a site up by hand. Switches into
	 * the site, runs {@see activate()}, records that the site is set up for the
	 * current network activation, and switches back.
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
	 * Register this module's activation and deactivation callbacks.
	 *
	 * WordPress associates both callbacks with the entry file held by the
	 * plugin, ensuring the hooks run only for this plugin. If this runs after
	 * the plugin's `activate_{plugin}` hook has already fired, the activation
	 * callback cannot bind in time, so a developer warning is emitted instead of
	 * failing silently. Deactivation is still registered because that hook fires on
	 * a later request.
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

		// A site created later has to be set up too, or it is the only site on
		// the network without the plugin's tables. Late, so core has finished
		// populating the new site before anything is written into it.
		\add_action( 'wp_initialize_site', $this->initialize_new_site( ... ), 100, 1 );

		// A site other than the one the network was activated on finishes its
		// own setup here, on its first request.
		if ( \is_multisite() ) {
			$this->on_wp_init( $this->finish_activation( ... ) );
		}
	}

	/**
	 * Run activation for the site it happened on, and start it for the rest.
	 *
	 * WordPress fires the activation hook **once**, on whichever site the network
	 * admin happened to be on. This sets that site up and stores a new network
	 * generation, which every other site compares with its own on its first
	 * request ({@see finish_activation()}). Nothing loops over the sites.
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
	 * Run deactivation for every site it applies to.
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
	 * Set this site up if the network was activated since it last was.
	 *
	 * Runs on `init`. The marker is read first, since it is autoloaded; only a
	 * site that differs from the network pays for anything more. Claiming the
	 * site first means two simultaneous first requests run `activate()` once.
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

		if ( ! $this->is_network_active() || ! $this->claim_site() ) {
			return;
		}

		// Another request may have finished between the read and the claim.
		\wp_load_alloptions( true );

		if ( \get_option( $this->get_marker_option() ) === $generation ) {
			\delete_option( $this->get_claim_option() );

			return;
		}

		try {
			$this->activate( true );
		} catch ( \Throwable $e ) {
			// Nothing propagates: this runs on a visitor's request, and one
			// broken activation would otherwise fatal every page of the site.
			// The claim stays, so the next try is when it expires, not every
			// request.
			\wp_trigger_error(
				static::class . '::activate',
				\esc_html(
					\sprintf(
						'activate() failed for site %d and will be retried: %s',
						\get_current_blog_id(),
						$e->getMessage()
					)
				),
				E_USER_WARNING
			);

			return;
		}

		$this->mark_site();
		\delete_option( $this->get_claim_option() );
	}

	/**
	 * Set up a site created after the plugin was network-activated.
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

		$this->activate_site( (int) $site->blog_id );
	}

	/**
	 * Record that the current site is set up for the network's generation.
	 *
	 * Writes nothing when the plugin was never network-activated.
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
	 * Whether this plugin is active across the whole network.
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
	 * Take the right to set the current site up, or find it already taken.
	 *
	 * `add_option()` fails when the option exists, so only one request wins. A
	 * claim older than ten minutes belongs to a request that died and is replaced.
	 *
	 * @return bool Whether this request holds the claim.
	 */
	private function claim_site(): bool {
		if ( \add_option( $this->get_claim_option(), \time(), '', false ) ) {
			return true;
		}

		\wp_load_alloptions( true );
		\wp_cache_delete( $this->get_claim_option(), 'options' );
		$taken = (int) \get_option( $this->get_claim_option() );

		if ( $taken > \time() - 10 * MINUTE_IN_SECONDS ) {
			return false;
		}

		\delete_option( $this->get_claim_option() );

		return \add_option( $this->get_claim_option(), \time(), '', false );
	}

	/**
	 * The network option holding the current network activation's generation.
	 *
	 * @return string
	 */
	private function get_generation_option(): string {
		return $this->get_plugin()->get_namespaced_name( 'network_activated' );
	}

	/**
	 * The site option holding the generation this site was set up for.
	 *
	 * @return string
	 */
	private function get_marker_option(): string {
		return $this->get_plugin()->get_namespaced_name( 'activated' );
	}

	/**
	 * The site option held while one request sets the site up.
	 *
	 * @return string
	 */
	private function get_claim_option(): string {
		return $this->get_plugin()->get_namespaced_name( 'activating' );
	}

	/**
	 * Every site ID on the current network.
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
	 * Say that activation was missed, since nothing else will.
	 *
	 * `register_activation_hook()` reports nothing when it binds too late, so
	 * without this an entry file that defers `run()` looks like it worked.
	 *
	 * @return void
	 */
	private function report_late_boot(): void {
		\_doing_it_wrong(
			// Named for what ran late, not for the method reporting it.
			__CLASS__ . '::on_boot',
			\esc_html(
				\sprintf(
					// Deliberately not translated: this runs at plugin load,
					// before `init`, where a __() call would itself trigger
					// _load_textdomain_just_in_time.
					'%s was booted after the plugin activation hook already fired. Declare ActivationHandler subclasses in bootstrap.php and call run() as the entry file loads, so activate() can run.',
					static::class
				)
			),
			'1.0.0'
		);
	}
}
