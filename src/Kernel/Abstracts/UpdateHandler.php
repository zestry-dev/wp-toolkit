<?php

/**
 * Core API: UpdateHandler base class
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
 * Base class for work that must happen once after the plugin's code changes.
 *
 * It is the counterpart to {@see ActivationHandler}, for the half of the
 * lifecycle that has no WordPress hook. Extend it to run migrations, flush
 * rewrite rules, clear a cache whose shape changed or re-add a capability.
 *
 * **WordPress has no update hook.**
 *
 * - `activate_{plugin}` does not fire on an update.
 * - `upgrader_process_complete` fires for wp.org, an uploaded zip and
 *   `wp plugin update`. The old code is still in memory then, so the work it
 *   runs belongs to the release that was replaced.
 * - Neither hook fires for an FTP upload.
 *
 * This class compares versions instead, as WordPress does with `db_version`. It
 * checks the `Version:` header of the loaded entry file against the version
 * recorded when {@see update()} last completed. The two differ exactly when new
 * code is running, whatever delivered it.
 *
 * @example Writing one
 * `update()` runs once per site, on the first admin or WP-CLI request after the
 * code changed. List the class in `bootstrap.php` under `'admin_init|cli_init'`,
 * which `wp zt make update-handler` writes for you. A `|` means whichever hook
 * fires first.
 *
 * ```
 * namespace Acme\Plugin\Modules;
 *
 * use Acme\Plugin\Core\Kernel\Abstracts\UpdateHandler;
 * use Acme\Plugin\Core\Modules\Migrations\Migrations;
 *
 * class Update extends UpdateHandler {
 *
 *     public function update( ?string $previous, string $current ): bool|\WP_Error|null {
 *         // False means another run holds the migration lock and nothing ran here.
 *         if ( ! $this->with( Migrations::class )->run_pending() ) {
 *             return null; // Another run is migrating; try again later.
 *         }
 *
 *         // Version-specific work, for sites coming from before a change.
 *         if ( null !== $previous && version_compare( $previous, '2.0.0', '<' ) ) {
 *             delete_option( 'acme_plugin_legacy_cache' );
 *         }
 *
 *         flush_rewrite_rules();
 *
 *         return true;
 *     }
 * }
 * ```
 *
 * ```
 * // bootstrap.php: `wp zt make update-handler` writes this line for you.
 * return array(
 *     'admin_init|cli_init' => array( Update::class ),
 * );
 * ```
 *
 * `update()` returns one of these:
 *
 * - `true`: done. The version is recorded.
 * - `null`: not now. Nothing is recorded and no notice shows. The check tries
 *   again once the lock's time has passed.
 * - `false`, a `WP_Error` or a thrown exception: failed. A notice shows and the
 *   check retries.
 *
 * `$previous` is null when the site has no recorded version: a fresh install, or
 * a site that predates this handler. You cannot tell the two apart.
 *
 * So do work that brings a site up to date from any state.
 * `Migrations::run_pending()` does that. It runs the baseline on a new site and
 * the pending migrations on an old one.
 *
 * ```
 * // bootstrap.php
 * return array(
 *     'admin_init|cli_init' => array( Update::class ),
 * );
 * ```
 *
 * > [!IMPORTANT]
 * > **No hook closes the gap between new code and its update work, whatever hook
 * > you choose.** Where you control deployment, run the work as a deploy step
 * > (`wp {slug} migrations run`) in maintenance mode. Elsewhere, ship the schema
 * > change one release before the code that needs it.
 *
 * ## When the check runs
 *
 * The class runs its check on the hook you list it under in `bootstrap.php`.
 * With `admin_init|cli_init`, that is the first admin or WP-CLI request after an
 * update:
 *
 * | Request | Checked? |
 * | --- | --- |
 * | wp-admin, by a user who can `manage_options` | Yes |
 * | WP-CLI, on `cli_init` (WP-CLI never fires `admin_init`) | Yes |
 * | `admin-ajax.php` or `admin-post.php`, by a visitor or subscriber | No |
 * | The request that activates the plugin | No, it waits for the next one |
 * | A front-end request | No |
 *
 * An update through the WordPress updater ends in wp-admin, so the check runs on
 * the next request. A hook key earlier than `admin_init`, such as
 * `'plugins_loaded'`, checks any request by an administrator, front end
 * included.
 *
 * Under an early hook key, the check waits until `wp_loaded`. By then WordPress
 * knows the user and every `init` callback has run. `update()` therefore never
 * runs before `activate()`.
 *
 * The check runs under a lock, so two requests never run the work together. A
 * request that arrives during the update leaves without running it.
 *
 * ## On multisite
 *
 * **The check is per site and lazy.** Each site records its own version and
 * updates itself the first time somebody opens its dashboard. {@see ActivationHandler}
 * sets up sites the same lazy way.
 *
 * A site that nobody administers waits until somebody opens it. {@see update_site()}
 * updates one site from a command or an action of your own:
 *
 * ```
 * // In your own command, where $plugin is your Plugin instance.
 * foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
 *     $plugin->get( Update::class )->update_site( (int) $site_id );
 * }
 * ```
 *
 * @rationale
 * A loop over every site in the check itself would risk the timeout that
 * `wp_is_large_network()` exists to avoid.
 *
 * @example Keeping the state with the rest of your settings
 * By default the class stores its state in two `wp_option` rows. It uses plain
 * WordPress options, so it works without the [`options`](../modules/options/)
 * module.
 *
 * To keep the state with the rest of your settings, override
 * `get_recorded_version()`, `get_last_error()`, `record_version()`,
 * `record_error()` and `forget_recorded_version()`. This example uses one row in
 * its own group:
 *
 * ```
 * public function get_recorded_version(): ?string {
 *     return $this->with( Options::class )->group( '_update_' )->get( 'version' );
 * }
 *
 * protected function forget_recorded_version(): void {
 *     $this->with( Options::class )->group( '_update_' )->reload();
 * }
 *
 * protected function record_version( string $version ): void {
 *     $options = $this->with( Options::class )->group( '_update_' );
 *     $options->set( 'version', $version );
 *     $options->save();
 * }
 * ```
 *
 * `get_last_error()` and `record_error()` are the same pair for the failure
 * message.
 *
 * - A group keeps this state from colliding with a setting of yours.
 * - The group does not autoload unless you name it in `add_autoloaded_groups()`.
 *   Name it there, because the check reads it on every admin request.
 */
abstract class UpdateHandler extends Module implements Bootable {

	/**
	 * Does the work this release needs once.
	 *
	 * The first request that notices a changed version calls it. It is not called
	 * again until the version changes once more.
	 *
	 * **Only `true` means done.** If it returns `false` or a `WP_Error`, or throws,
	 * the plugin does not record the version. The work is retried, and every admin
	 * screen tells an administrator what went wrong.
	 *
	 * **Return `null` for "not now".** Nothing failed, so no notice shows.
	 *
	 * - The plugin does not record the version, and tries again once the lock's
	 *   time has passed.
	 * - A failure recorded earlier stays on screen until an attempt returns `true`.
	 * - For example, return it when a migration run already holds its lock.
	 *
	 * The check catches anything this method throws, because an update that threw
	 * on every request would take the admin down. A failure is retried once the
	 * lock's time has passed, not on every admin request. A second request that
	 * arrives during the update leaves without running it.
	 *
	 * @param string|null $previous The version recorded last time, or null when this site has none.
	 * @param string      $current  The version in the entry file that is running now.
	 * @return bool|\WP_Error|null True when the work is done; null to try again later; false or a WP_Error to be retried with a notice.
	 *
	 * @rationale
	 * A `null` is not a failure, so it records no error.
	 *
	 * - It still holds the retry back for the lock's time. Without that, a run that
	 *   keeps answering "not now" would call `update()` on every admin request.
	 * - An earlier failure stays, because `null` does not say whether the problem
	 *   is fixed. Only `true` clears it.
	 */
	abstract public function update( ?string $previous, string $current ): bool|\WP_Error|null;

	/**
	 * Runs {@see update()} for the current site when the running code is newer.
	 *
	 * `on_boot()` calls it. A command or a deploy step of your own can call it too.
	 * It does not check the user, because the caller decides who may run it.
	 *
	 * It does nothing in these cases:
	 *
	 * - The entry file has no `Version:` header. There is nothing to compare.
	 * - An earlier attempt failed or returned null within {@see get_lock_duration()}.
	 * - Another request holds the update lock.
	 *
	 * @return void
	 */
	public function maybe_update(): void {
		$current = $this->get_plugin()->get_version();

		if ( null === $current ) {
			return;
		}

		$previous = $this->get_recorded_version();

		// Retry a failed update once the retry interval has passed, not on every admin request.
		if ( ! $this->should_update( $previous, $current ) || \get_transient( $this->get_retry_name() ) ) {
			return;
		}

		$this->get_plugin()->with_lock(
			'update',
			function () use ( $current ): void {
				// Read the version again under the lock. A request that finished the update
				// while this one waited recorded it after this request's option cache was filled.
				$this->forget_recorded_version();

				$previous = $this->get_recorded_version();

				if ( ! $this->should_update( $previous, $current ) ) {
					return;
				}

				try {
					$result = $this->update( $previous, $current );
				} catch ( \Throwable $exception ) {
					$this->record_failure( self::get_error_for( $exception ) );

					return;
				}

				// Not now: record no failure, no notice and no version.
				// Hold the retry back like a failure, so the update does not run on every admin request.
				if ( null === $result ) {
					\set_transient( $this->get_retry_name(), true, $this->get_lock_duration() );

					return;
				}

				// Only true means done. A returned false or WP_Error means the same as a thrown exception,
				// and takes the same path.
				if ( true !== $result ) {
					$this->record_failure( self::get_error_for( $result ) );

					return;
				}

				// Record the version only now, because a site whose update failed still needs it.
				$this->record_version( $current );
				$this->record_error( null );
				\delete_transient( $this->get_retry_name() );
			},
			$this->get_lock_duration()
		);
	}

	/**
	 * Returns what went wrong the last time an update was attempted.
	 *
	 * The first attempt that succeeds clears it. While it is set, the site still
	 * runs code whose update work has not completed.
	 *
	 * @return string|null The failure message.
	 */
	public function get_last_error(): ?string {
		$stored = \get_option( $this->get_error_option_name(), null );

		return \is_string( $stored ) && '' !== $stored ? $stored : null;
	}

	/**
	 * Returns the name of the option that holds the failure message.
	 *
	 * The message is an option and not a transient. A failed update is not a cache,
	 * and the message should still show tomorrow if nobody has fixed the problem.
	 *
	 * @return string
	 */
	public function get_error_option_name(): string {
		return $this->get_plugin()->get_namespaced_name( 'update_error', '_' );
	}

	/**
	 * Runs the check for one site, by ID.
	 *
	 * It is the counterpart of {@see ActivationHandler::activate_site()}. It
	 * switches into the site, runs {@see maybe_update()} and switches back. A
	 * WP-CLI command or a network-admin action can call it, so a site updates
	 * without somebody opening its dashboard.
	 *
	 * @param int $site_id The site to bring up to date.
	 * @return void
	 */
	public function update_site( int $site_id ): void {
		\switch_to_blog( $site_id );

		try {
			$this->maybe_update();
		} finally {
			\restore_current_blog();
		}
	}

	/**
	 * Returns the version recorded the last time {@see update()} completed.
	 *
	 * It is null on a site that never recorded one. That is a fresh install, or a
	 * plugin that added this handler later.
	 *
	 * @return string|null
	 */
	public function get_recorded_version(): ?string {
		$stored = \get_option( $this->get_version_option_name(), null );

		return \is_string( $stored ) && '' !== $stored ? $stored : null;
	}

	/**
	 * Returns the name of the option that holds the recorded version.
	 *
	 * The option autoloads, because the check reads it on every request the hook
	 * fires on. On multisite it is per site.
	 *
	 * @return string
	 */
	public function get_version_option_name(): string {
		// Use `_`, because the name is an option and not a hook.
		return $this->get_plugin()->get_namespaced_name( 'version', '_' );
	}

	/**
	 * Runs the check when the plugin builds this class.
	 *
	 * The class has no hook of its own. The hook key it is listed under in
	 * `bootstrap.php` is when it is built, and building it is the check.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		// Bind the notice before the check and apart from it.
		// A failure on a request that is not an admin request must still reach somebody, on the next admin screen.
		if ( \is_admin() ) {
			\add_action( 'admin_notices', $this->render_failure_notice( ... ) );
		}

		// WordPress is including the plugin to activate it, and activate() runs after this.
		// The next request runs the check, so update() never runs before activate().
		if ( \defined( 'WP_SANDBOX_SCRAPING' ) ) {
			return;
		}

		// Before plugins_loaded, current_user_can() is not defined yet: pluggable.php loads just before it.
		// WP-CLI fires cli_init during init, before the init callbacks update() may rely on. Wait for wp_loaded.
		if ( ! \did_action( 'wp_loaded' ) ) {
			\add_action( 'wp_loaded', $this->run_check( ... ) );

			return;
		}

		$this->run_check();
	}

	/**
	 * Returns how long an update may run before another request treats it as
	 * abandoned.
	 *
	 * It is also how long a failed update waits to be retried. Set it above your
	 * longest `update()`. A second request takes over an update that runs past it,
	 * and then runs `update()` beside the first.
	 *
	 * @return int Seconds; five minutes unless a subclass overrides it.
	 */
	protected function get_lock_duration(): int {
		return 5 * MINUTE_IN_SECONDS;
	}

	/**
	 * Returns whether there is anything to do.
	 *
	 * It is true in two cases:
	 *
	 * - `version_compare()` finds the running version newer than the recorded one.
	 * - The site recorded nothing yet.
	 *
	 * A rollback does not run the update. The recorded version stays ahead until a
	 * release passes it again.
	 *
	 * @param string|null $previous The version recorded last time, or null when this site has none.
	 * @param string      $current  The version running now.
	 * @return bool
	 */
	protected function should_update( ?string $previous, string $current ): bool {
		return null === $previous || \version_compare( $previous, $current, '<' );
	}

	/**
	 * Writes the version this site is now up to date with.
	 *
	 * It is one half of the storage seam, with {@see get_recorded_version()}.
	 * Override both to keep the version with the rest of your plugin's state. The
	 * class docblock shows how, with the `options` module.
	 *
	 * @param string $version The version to record.
	 * @return void
	 */
	protected function record_version( string $version ): void {
		\update_option( $this->get_version_option_name(), $version, true );
	}

	/**
	 * Writes or clears the last failure message.
	 *
	 * It is the other half of the seam, with {@see get_last_error()}. Null clears
	 * the message, which a successful update does.
	 *
	 * @param string|null $message The failure, or null to clear it.
	 * @return void
	 */
	protected function record_error( ?string $message ): void {
		if ( null === $message ) {
			\delete_option( $this->get_error_option_name() );

			return;
		}

		\update_option( $this->get_error_option_name(), $message, true );
	}

	/**
	 * Shows the last failure on screen, to users who can act on it.
	 *
	 * Override it if your plugin has its own notice system. The strings are not
	 * translated, because this class has no text domain of its own. Wrap them in
	 * your text domain when you override.
	 *
	 * @return void
	 *
	 * @internal
	 */
	protected function render_failure_notice(): void {
		$message = $this->get_last_error();

		// The raw failure often names server paths or SQL, so show it only to someone who runs the site.
		if ( null === $message || ! \current_user_can( 'manage_options' ) ) {
			return;
		}

		\printf(
			'<div class="notice notice-error"><p><strong>%s</strong></p><p>%s</p></div>',
			\esc_html(
				\sprintf(
					'%s could not finish updating.',
					$this->get_plugin()->get_header( 'Plugin Name' ) ?? $this->get_plugin()->get_slug()
				)
			),
			\esc_html( $message )
		);
	}

	/**
	 * Makes the next {@see get_recorded_version()} read the database and not the
	 * option cache.
	 *
	 * The check reads the version again under the lock, because another request
	 * may have finished the update meanwhile. It is the third part of the storage
	 * seam: override it with the readers.
	 *
	 * @return void
	 */
	protected function forget_recorded_version(): void {
		$name = $this->get_version_option_name();

		\wp_cache_delete( 'alloptions', 'options' );
		\wp_cache_delete( $name, 'options' );

		$missing = \wp_cache_get( 'notoptions', 'options' );

		if ( \is_array( $missing ) && isset( $missing[ $name ] ) ) {
			unset( $missing[ $name ] );
			\wp_cache_set( 'notoptions', $missing, 'options' );
		}
	}

	/**
	 * Runs {@see maybe_update()} for a user who can `manage_options`, or under WP-CLI.
	 *
	 * @return void
	 */
	private function run_check(): void {
		// `admin_init` also fires for any user's request to admin-ajax.php and admin-post.php.
		// Without this return, a visitor or a subscriber could start the work right after a release.
		if ( ! \current_user_can( 'manage_options' ) && ! $this->get_plugin()->is_wp_cli() ) {
			return;
		}

		$this->maybe_update();
	}

	/**
	 * Returns the name of the transient that holds a failed update's retry back.
	 *
	 * @return string
	 */
	private function get_retry_name(): string {
		return $this->get_version_option_name() . '_retry';
	}

	/**
	 * Records a failed update and reports it where somebody reads it.
	 *
	 * It holds retries back for {@see get_lock_duration()}. It also announces the
	 * failure on the plugin's `{slug}_log` action, and writes to `error_log()` when
	 * nothing listens. It uses the action and not the Log module, because most
	 * plugins that copy the Kernel have no Log module.
	 *
	 * @param \WP_Error $error What went wrong.
	 * @return void
	 */
	private function record_failure( \WP_Error $error ): void {
		$this->record_error( $error->get_error_message() );
		\set_transient( $this->get_retry_name(), true, $this->get_lock_duration() );

		$hook    = $this->get_plugin()->get_namespaced_name( 'log' );
		$message = \sprintf( 'Plugin update work failed: %s', $error->get_error_message() );

		if ( ! \has_action( $hook ) ) {
			// Escape control characters, because a line break in the message would start a new log line.
			\error_log( \addcslashes( $message, "\0..\37\177" ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log

			return;
		}

		\do_action( $hook, 'error', $message, array( 'code' => $error->get_error_code() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- prefixed with the plugin slug at runtime.
	}

	/**
	 * Returns a failed update as one `WP_Error`, however the update reported it.
	 *
	 * An exception, a `WP_Error` and `false` all mean "this did not work". The
	 * method makes them one type before anything acts on them. The notice then has
	 * one message and the log one code.
	 *
	 * A thrown exception keeps its stack trace under the `exception` key of the
	 * error's data.
	 *
	 * @param \Throwable|\WP_Error|bool $failure What the handler threw or returned. Only `false` ever reaches here.
	 * @return \WP_Error
	 */
	private static function get_error_for( \Throwable|\WP_Error|bool $failure ): \WP_Error {
		if ( $failure instanceof \WP_Error ) {
			return $failure;
		}

		if ( $failure instanceof \Throwable ) {
			return new \WP_Error(
				'update_exception',
				$failure->getMessage(),
				array( 'exception' => $failure )
			);
		}

		return new \WP_Error( 'update_failed', 'The update handler returned false.' );
	}
}
