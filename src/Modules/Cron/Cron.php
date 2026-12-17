<?php

/**
 * Cron API: Cron module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Cron;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Traits\WithFolderWalker;
use Zestry\WPToolkit\Modules\Path;

/**
 * Discovers plugin WP-Cron schedules and keeps them registered.
 *
 * A schedules directory contains PHP files, one per recurring event. Each file
 * returns a {@see Schedule} instance. A file named `cleanup-logs.php` registers
 * under the hook `{plugin-slug}_cleanup-logs` ({@see get_schedule_slug()}).
 *
 * On every request, the module binds that hook to the schedule's `run()`.
 * WP-Cron dispatches through a fresh request with no memory of any other.
 *
 * The module also checks that each event is scheduled:
 *
 * - The check runs in wp-admin, during a cron run and under WP-CLI. It does not
 *   run on a front-end page view.
 * - The module calls `wp_schedule_event()` only when the event is not
 *   scheduled, so it never stacks duplicates.
 * - The `{slug}_cron_check_schedules` filter changes which requests check. Write
 *   the slug with its dashes as underscores.
 *
 * > [!IMPORTANT]
 * > **WP-Cron has no background process, so an event can fire late or never.**
 * > An event fires only when a page load notices it is due. For time-sensitive
 * > work, set `define( 'DISABLE_WP_CRON', true );` and run
 * > `wp cron event run --due-now` from a real crontab.
 *
 * `wp cron event list` shows what this module scheduled, under the hook names
 * {@see get_schedule_slug()} returns. This module adds no commands of its own.
 *
 * A changed `recurrence()` takes effect. The check compares the scheduled
 * recurrence with what the method returns now, and re-schedules the event when
 * they differ.
 *
 * @setup
 * Declare a custom interval schedules can then ask for by name. The entry's
 * value is the callback that configures the module. It runs on the boot hook,
 * before anything is registered.
 *
 * ```
 * // bootstrap.php
 * return array(
 *     'init' => array(
 *         Cron::class => static function ( Cron $cron ): void {
 *             $cron->add_custom_interval( 'every_15_minutes', 15 * MINUTE_IN_SECONDS, 'Every 15 Minutes' );
 *         },
 *     ),
 * );
 * ```
 *
 * @setup-hook init
 */
class Cron extends Module implements Bootable {

	use WithFolderWalker;

	/**
	 * The plugin-relative directory of schedule files.
	 */
	const SCHEDULES_ROOT = 'resources/schedules';

	/**
	 * The intervals WordPress itself registers.
	 */
	private const BUILTIN_INTERVALS = array( 'hourly', 'twicedaily', 'daily', 'weekly' );

	/**
	 * Custom interval definitions registered via add_custom_interval(), keyed
	 * by their namespaced slug.
	 *
	 * @var array<string, array{interval: int, display: string}>
	 */
	private array $custom_intervals = array();

	/**
	 * Discovered schedules by local name, once the directory has been walked.
	 *
	 * Kept so {@see get_slug_of()} compares against the same instances a caller
	 * holds.
	 *
	 * @var array<string, Schedule>|null
	 */
	private ?array $discovered = null;

	/**
	 * The hooks this module has scheduled, as a set per site ID, once read.
	 *
	 * Keyed by site, since one request can switch between the sites of a network.
	 *
	 * @var array<int, array<string, true>>
	 */
	private array $armed = array();

	/**
	 * Register a custom WP-Cron interval.
	 *
	 * WordPress has the intervals `'hourly'`, `'twicedaily'`, `'daily'` and
	 * `'weekly'`, and no `'monthly'`. A schedule's `recurrence()` is accepted
	 * only if it is one of those four or a name added with this method. An
	 * interval added to the `cron_schedules` filter by hand is refused.
	 *
	 * Call this from the module's configurator in `bootstrap.php`:
	 *
	 * - The module checks schedules as it boots. A schedule that names an
	 *   unregistered interval throws.
	 * - Nothing catches that throw, so it breaks every admin, cron and `wp` request
	 *   until the interval is registered.
	 * - Refer to the interval from `recurrence()` with
	 *   {@see get_custom_interval_slug()}, so the name cannot drift from what was
	 *   registered.
	 *
	 * @param string $name    Local interval name, e.g. 'every_15_minutes'.
	 * @param int    $seconds Seconds between occurrences.
	 * @param string $display Human-readable label shown in wp-admin.
	 * @return void
	 */
	public function add_custom_interval( string $name, int $seconds, string $display ): void {
		$this->custom_intervals[ $this->get_custom_interval_slug( $name ) ] = array(
			'interval' => $seconds,
			'display'  => $display,
		);
	}

	/**
	 * Build the globally namespaced custom interval slug.
	 *
	 * @param string $name The local interval name.
	 * @return string The namespaced interval slug.
	 */
	public function get_custom_interval_slug( string $name ): string {
		return $this->get_plugin()->get_namespaced_name( $name );
	}

	/**
	 * Build the globally namespaced WordPress cron hook.
	 *
	 * @param string $name The local schedule name.
	 * @return string The namespaced hook name.
	 */
	public function get_schedule_slug( string $name ): string {
		return $this->get_plugin()->get_namespaced_name( $name );
	}

	/**
	 * Schedule a discovered event with WP-Cron if it is not already scheduled.
	 *
	 * The method:
	 *
	 * - loads the schedule as discovery does;
	 * - applies the same already-scheduled and recurrence-drift check as
	 *   `register_schedules()`;
	 * - skips a schedule switched off by its `is_enabled()`, as discovery does,
	 *   because nothing would listen when its event fired.
	 *
	 * It re-arms a cleared schedule without waiting for the next discovery
	 * pass.
	 *
	 * @param string $name The local schedule name (its filename without `.php`).
	 * @return void
	 * @throws \InvalidArgumentException When no schedule file matches $name, or its recurrence is not registered.
	 * @throws DiscoveryException When the file returns something other than a Schedule instance.
	 */
	public function schedule( string $name ): void {
		$instance = $this->load_schedule( $name );

		if ( $instance->is_enabled() ) {
			$this->ensure_scheduled( $name, $instance );
		}
	}

	/**
	 * Run a schedule's work now, without WP-Cron.
	 *
	 * The method loads and wires the schedule as discovery does and calls its
	 * `run()` in the current request. The concurrency lock and error handling
	 * of a real cron dispatch still apply. A schedule switched off by its
	 * `is_enabled()` does not run.
	 *
	 * @param string $name The local schedule name (its filename without `.php`).
	 * @return void
	 * @throws \InvalidArgumentException When no schedule file matches $name.
	 * @throws DiscoveryException When the file returns something other than a Schedule instance.
	 */
	public function run_now( string $name ): void {
		$instance = $this->load_schedule( $name );

		if ( $instance->is_enabled() ) {
			$this->run_schedule( $name, $instance );
		}
	}

	/**
	 * Clear every discovered schedule's WP-Cron events.
	 *
	 * Cron does not implement `ActivationHandler`, so nothing clears events
	 * automatically. Call this from `deactivate()` in your own
	 * [`ActivationHandler`](../activation-handler.md) subclass.
	 *
	 * The method clears:
	 *
	 * - the event of every schedule file, switched off or not, because a switched-off
	 *   schedule keeps the event it had;
	 * - every event this module scheduled whose file is gone.
	 *
	 * @return void
	 */
	public function unschedule_all(): void {
		$root_dir = $this->with( Path::class )->get_plugin_path( self::SCHEDULES_ROOT );

		if ( \is_dir( $root_dir ) ) {
			foreach ( $this->walk_folder( $root_dir, array( 'php' ), 1 ) as $file ) {
				\wp_clear_scheduled_hook( $this->get_schedule_slug( \basename( $file, '.php' ) ) );
			}
		}

		// And every event it ever scheduled, including one whose file is gone.
		foreach ( \array_keys( $this->get_armed_hooks() ) as $hook ) {
			\wp_clear_scheduled_hook( $hook );
		}

		\delete_option( $this->get_armed_option_name() );
		$this->armed[ \get_current_blog_id() ] = array();
	}

	/**
	 * Return every event this plugin scheduled that no schedule file registers.
	 *
	 * A schedule's hook comes from its filename. Renaming
	 * `resources/schedules/sync.php` schedules a new event `{slug}_sync` and
	 * abandons the old one. Booting and {@see unschedule_all()} both skip the
	 * old event, and WordPress keeps firing it with nothing listening.
	 *
	 * This method reports. {@see unschedule_orphaned()} clears.
	 *
	 * What counts as an orphan:
	 *
	 * - Only events this module scheduled, because it records each one.
	 * - Never another plugin's event, even when its hook starts with this plugin's
	 *   slug. `acme` and `acme-pro` both build `acme-pro-sync`, from `pro-sync` and
	 *   `sync`.
	 * - An event scheduled before the module kept that record is recorded the next
	 *   time its file is checked.
	 * - An event whose file was already gone by then is not recorded. Delete it once
	 *   with `wp cron event delete`.
	 * - A hook due several times is reported once, at its first occurrence.
	 *
	 * @return array<string, int> Hook name => the timestamp it next fires, earliest first.
	 * @throws DiscoveryException When a file returns something other than a Schedule instance.
	 */
	public function get_orphaned_events(): array {
		$registered = array();

		foreach ( \array_keys( $this->get_discovered_schedules() ) as $name ) {
			$registered[ $this->get_schedule_slug( (string) $name ) ] = true;
		}

		$armed    = $this->get_armed_hooks();
		$orphaned = array();

		foreach ( $this->get_cron_events() as $timestamp => $hooks ) {
			foreach ( \array_keys( $hooks ) as $hook ) {
				$hook = (string) $hook;

				// Separate checks: `isset( $a, $b )` is true only when both are,
				// so combining them skipped nothing a registered hook could hit.
				if ( ! isset( $armed[ $hook ] ) || isset( $registered[ $hook ] ) || isset( $orphaned[ $hook ] ) ) {
					continue;
				}

				$orphaned[ $hook ] = (int) $timestamp;
			}
		}

		\asort( $orphaned );

		return $orphaned;
	}

	/**
	 * Clear every event {@see get_orphaned_events()} reports, and return the
	 * hooks.
	 *
	 * The module never calls this method, because an event whose file is gone
	 * may return in a later release. Call it once you have looked at the list,
	 * for example from a deploy step or a reviewed admin action.
	 *
	 * @return string[] The hooks cleared, in the order they would next have fired.
	 * @throws DiscoveryException When a file returns something other than a Schedule instance.
	 */
	public function unschedule_orphaned(): array {
		$orphaned = \array_keys( $this->get_orphaned_events() );

		foreach ( $orphaned as $hook ) {
			\wp_clear_scheduled_hook( $hook );
		}

		$this->forget_armed( $orphaned );

		return $orphaned;
	}

	/**
	 * Merge registered custom intervals into WordPress's cron schedules.
	 *
	 * @param array<string, array{interval: int, display: string}> $schedules WordPress's own registered intervals.
	 * @return array<string, array{interval: int, display: string}> The merged intervals.
	 *
	 * @internal
	 */
	public function filter_cron_schedules( array $schedules ): array {
		return \array_merge( $schedules, $this->custom_intervals );
	}

	/**
	 * Discover every schedule file, bind its hook, and ensure it is scheduled.
	 *
	 * The hook is bound on every request. The scheduling check runs in
	 * wp-admin, during a cron run and under WP-CLI, and not on a front-end page
	 * view. It covers whether the event is scheduled and whether it has the
	 * right recurrence.
	 *
	 * Core keeps its own events scheduled, so cron runs regularly and a missing
	 * event comes back within one cron cycle. The `{slug}_cron_check_schedules`
	 * filter (slug with dashes as underscores) can change which requests check.
	 *
	 * @return void
	 *
	 * @internal
	 *
	 * @rationale
	 * - Hosts that keep cron in a table (Cron Control, Cavalcade) answer
	 *   `pre_get_scheduled_event` with a query.
	 * - Checking on every page view would cost one query per schedule per view.
	 * - That answer changes only when a release does.
	 * - A stored hash of the schedules cannot replace the check. When anything else
	 *   clears an event, the hash is unchanged and the event never comes back.
	 */
	public function register_schedules(): void {
		$check = $this->is_scheduling_request();

		foreach ( $this->get_discovered_schedules() as $name => $instance ) {
			$this->bind_hook( $name, $instance );

			if ( $check ) {
				$this->ensure_scheduled( $name, $instance );
			}
		}
	}

	/**
	 * This schedule's hook name, from the file it was discovered in.
	 *
	 * @param Schedule $schedule The instance to look up.
	 * @return string The `{plugin-slug}_{name}` hook it is scheduled under.
	 * @throws \InvalidArgumentException When the instance was not discovered by this module.
	 */
	public function get_slug_of( Schedule $schedule ): string {
		$name = \array_search( $schedule, $this->get_discovered_schedules(), true );

		if ( false === $name ) {
			throw new \InvalidArgumentException(
				\sprintf( 'The given %s instance was not discovered by this Cron module.', Schedule::class )
			);
		}

		return $this->get_schedule_slug( $name );
	}

	/**
	 * Bind every schedule's hook on every request.
	 *
	 * WP-Cron's pseudo-cron dispatch is an ordinary request. The hook must be
	 * bound, and the `cron_schedules` filter attached, on every request.
	 * Otherwise a due event has no listener when it fires.
	 *
	 * {@see register_schedules()} decides where the scheduling check runs.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		\add_filter( 'cron_schedules', array( $this, 'filter_cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected

		$this->register_schedules();
	}

	/**
	 * Return WordPress's cron store, keyed by timestamp.
	 *
	 * `_get_cron_array()` is core's only way to list what is scheduled, because
	 * every public alternative needs a hook name. It strips the store's
	 * `version` key and is otherwise a plain read.
	 *
	 * @return array<int, array<string, mixed>> Timestamp => hooks due then.
	 */
	private function get_cron_events(): array {
		$events = \_get_cron_array();

		return \is_array( $events ) ? $events : array();
	}

	/**
	 * Discover every schedule file and wire an instance for each.
	 *
	 * @return array<string, Schedule> Wired instances keyed by local schedule name.
	 * @throws DiscoveryException When a file returns the wrong value.
	 */
	private function get_discovered_schedules(): array {
		if ( null !== $this->discovered ) {
			return $this->discovered;
		}

		$root_dir = $this->with( Path::class )->get_plugin_path( self::SCHEDULES_ROOT );

		if ( ! \is_dir( $root_dir ) ) {
			// Absent: this plugin has none of these yet, which is not an error.
			$this->discovered = array();

			return $this->discovered;
		}

		$instances = array();

		foreach ( $this->walk_folder( $root_dir, array( 'php' ), 1 ) as $file ) {
			$name     = \basename( $file, '.php' );
			$instance = $this->wire_schedule_file( $root_dir . '/' . $file );

			// Wired first, so is_enabled() can reach a module with `with()`. A schedule
			// switched off is never registered, so nothing schedules its event.
			if ( ! $instance->is_enabled() ) {
				continue;
			}

			$instances[ $name ] = $instance;
		}

		$this->discovered = $instances;

		return $this->discovered;
	}

	/**
	 * Load a single schedule file by name, without discovering the rest.
	 *
	 * @param string $name The local schedule name (its filename without `.php`).
	 * @return Schedule The wired instance.
	 * @throws \InvalidArgumentException When no schedule file matches $name.
	 */
	private function load_schedule( string $name ): Schedule {
		$root_dir = $this->with( Path::class )->get_plugin_path( self::SCHEDULES_ROOT );
		$file     = $root_dir . '/' . $name . '.php';

		if ( ! \is_file( $file ) ) {
			throw new \InvalidArgumentException(
				\sprintf( 'No schedule file found for "%s": %s does not exist.', \esc_html( $name ), \esc_html( $file ) )
			);
		}

		return $this->wire_schedule_file( $file );
	}

	/**
	 * Require a schedule file and wire the instance it returns.
	 *
	 * @param string $file Absolute path to the schedule file.
	 * @return Schedule
	 * @throws DiscoveryException When the file does not return a Schedule instance.
	 */
	private function wire_schedule_file( string $file ): Schedule {
		/** @var Schedule $instance */
		$instance = require $file;

		if ( ! $instance instanceof Schedule ) {
			throw new DiscoveryException(
				\sprintf(
					'The file "%s" must return an instance of %s. Got: %s',
					\esc_html( $file ),
					Schedule::class,
					\esc_html( \is_object( $instance ) ? $instance::class : \gettype( $instance ) )
				)
			);
		}

		$this->get_plugin()->wire( $instance );

		return $instance;
	}

	/**
	 * Bind a schedule's hook so a due WP-Cron dispatch has something to call.
	 *
	 * The callback wraps `run()` in the concurrency lock, unless the schedule
	 * opts out with `allow_concurrent_runs()`. It also catches and logs an
	 * exception, so a failed occurrence does not stop other due hooks.
	 *
	 * @param string   $name     The local schedule name.
	 * @param Schedule $instance The wired schedule instance.
	 * @return void
	 */
	private function bind_hook( string $name, Schedule $instance ): void {
		\add_action(
			$this->get_schedule_slug( $name ),
			function () use ( $name, $instance ) {
				$this->run_schedule_safely( $name, $instance );
			}
		);
	}

	/**
	 * Run a schedule's work, applying its concurrency lock and catching any
	 * exception.
	 *
	 * @param string   $name     The local schedule name.
	 * @param Schedule $instance The wired schedule instance.
	 * @return void
	 */
	private function run_schedule_safely( string $name, Schedule $instance ): void {
		$slug = $this->get_schedule_slug( $name );
		$work = function () use ( $slug, $instance ): void {
			try {
				$instance->run();
			} catch ( \Throwable $exception ) {
				$this->report_failed_run( $slug, $exception );
			}
		};

		if ( $instance->allow_concurrent_runs() ) {
			$work();

			return;
		}

		// Released when run() returns, so the time only matters when the
		// request dies holding it. Sized to the recurrence, so a fast interval
		// is never stuck long.
		$this->get_plugin()->with_lock( 'cron-' . $name, $work, $this->get_lock_duration( $instance ) );
	}

	/**
	 * Report a schedule that threw, without depending on a logger.
	 *
	 * The method fires the plugin's `{slug}_log` action, where a Log module or
	 * your own handler picks it up. With nothing listening, the message goes to
	 * `error_log()`, because a schedule that fails silently is the worst
	 * outcome.
	 *
	 * It uses the action and not the Log module, so it works in a plugin
	 * without one. A hook has no class or method signature to depend on.
	 *
	 * @param string     $slug      The schedule's namespaced hook name.
	 * @param \Throwable $exception What run() threw.
	 * @return void
	 */
	private function report_failed_run( string $slug, \Throwable $exception ): void {
		// Composed through the plugin, not through Log, so this works whether or
		// not the plugin added that module. Log listens on the same name.
		$hook    = $this->get_plugin()->get_namespaced_name( 'log' );
		$message = \sprintf( 'Cron schedule "%s" failed: %s', $slug, $exception->getMessage() );

		if ( ! \has_action( $hook ) ) {
			// A line break in the message would start a line of its own.
			\error_log( \addcslashes( $message, "\0..\37\177" ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log

			return;
		}

		\do_action( $hook, 'error', $message, array( 'schedule' => $slug ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- prefixed with the plugin slug at runtime.
	}

	/**
	 * Return how long the concurrency lock lasts if it is never cleared.
	 *
	 * The cap is an hour. A long recurrence is therefore blocked for at most an
	 * hour after an interruption, and not for its whole interval.
	 *
	 * @param Schedule $instance The wired schedule instance.
	 * @return int Lock duration in seconds.
	 */
	private function get_lock_duration( Schedule $instance ): int {
		$schedules = \wp_get_schedules();
		$interval  = $schedules[ $instance->recurrence() ]['interval'] ?? HOUR_IN_SECONDS;

		return \min( $interval, HOUR_IN_SECONDS );
	}

	/**
	 * Run a schedule now, without WP-Cron.
	 *
	 * The concurrency lock and error handling of a real dispatch still apply.
	 *
	 * @param string   $name     The local schedule name.
	 * @param Schedule $instance The wired schedule instance.
	 * @return void
	 */
	private function run_schedule( string $name, Schedule $instance ): void {
		$this->run_schedule_safely( $name, $instance );
	}

	/**
	 * Schedule a discovered event if needed, and correct a drifted recurrence.
	 *
	 * @param string   $name     The local schedule name.
	 * @param Schedule $instance The wired schedule instance.
	 * @return void
	 * @throws \InvalidArgumentException When recurrence() does not resolve to a built-in or registered custom interval.
	 */
	private function ensure_scheduled( string $name, Schedule $instance ): void {
		$slug       = $this->get_schedule_slug( $name );
		$recurrence = $instance->recurrence();

		if ( ! \in_array( $recurrence, self::BUILTIN_INTERVALS, true ) && ! isset( $this->custom_intervals[ $recurrence ] ) ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'Schedule "%s" has an unregistered recurrence "%s". Register it with Cron::add_custom_interval() first, or use a WordPress built-in (%s).',
					\esc_html( $name ),
					\esc_html( $recurrence ),
					\esc_html( \implode( ', ', self::BUILTIN_INTERVALS ) )
				)
			);
		}

		$scheduled = \wp_get_schedule( $slug );

		if ( false !== $scheduled && $scheduled !== $recurrence ) {
			// The recurrence changed. wp_schedule_event() does not update an existing
			// occurrence, so clear it and schedule a new one.
			\wp_clear_scheduled_hook( $slug );
			$scheduled = false;
		}

		if ( false === $scheduled ) {
			\wp_schedule_event( $instance->initial_run_at(), $recurrence, $slug );
		}

		// Recorded when already scheduled too, so an event armed before the
		// record existed joins it.
		$this->remember_armed( $slug );
	}

	/**
	 * The option recording the hooks this module has scheduled.
	 *
	 * @return string
	 */
	private function get_armed_option_name(): string {
		// `_`, which a slug cannot contain, so no other plugin builds this name.
		return $this->get_plugin()->get_namespaced_name( 'cron_events', '_' );
	}

	/**
	 * Every hook this module has scheduled on this site.
	 *
	 * @return array<string, true>
	 */
	private function get_armed_hooks(): array {
		$site = \get_current_blog_id();

		if ( ! isset( $this->armed[ $site ] ) ) {
			$stored               = \get_option( $this->get_armed_option_name(), array() );
			$this->armed[ $site ] = array();

			foreach ( \is_array( $stored ) ? $stored : array() as $hook ) {
				if ( \is_string( $hook ) ) {
					$this->armed[ $site ][ $hook ] = true;
				}
			}
		}

		return $this->armed[ $site ];
	}

	/**
	 * Record a hook as scheduled by this module, if it is not already.
	 *
	 * @param string $hook The hook name.
	 * @return void
	 */
	private function remember_armed( string $hook ): void {
		$armed = $this->get_armed_hooks();

		if ( isset( $armed[ $hook ] ) ) {
			return;
		}

		$armed[ $hook ]                        = true;
		$this->armed[ \get_current_blog_id() ] = $armed;
		\update_option( $this->get_armed_option_name(), \array_keys( $armed ), false );
	}

	/**
	 * Drop hooks from the record.
	 *
	 * @param string[] $hooks The hook names.
	 * @return void
	 */
	private function forget_armed( array $hooks ): void {
		if ( array() === $hooks ) {
			return;
		}

		$armed                                 = \array_diff_key( $this->get_armed_hooks(), \array_flip( $hooks ) );
		$this->armed[ \get_current_blog_id() ] = $armed;
		\update_option( $this->get_armed_option_name(), \array_keys( $armed ), false );
	}

	/**
	 * Whether this request checks that every event is scheduled.
	 *
	 * @return bool True in wp-admin, during a cron run and under WP-CLI, unless the filter says otherwise.
	 */
	private function is_scheduling_request(): bool {
		$default = \is_admin() || \wp_doing_cron() || ( \defined( 'WP_CLI' ) && \WP_CLI );

		// The same conversion as Plugin::get_loaded_hook(): a slug's only
		// separator is a single dash.
		return (bool) \apply_filters( \str_replace( '-', '_', $this->get_plugin()->get_slug() ) . '_cron_check_schedules', $default ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- prefixed with the plugin slug at runtime.
	}
}
