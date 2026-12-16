<?php

/**
 * Cron API: Schedule base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Cron;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;
use Zestry\WPToolkit\Kernel\Traits\WithEnablement;

/**
 * Base class for file-based WP-Cron scheduled events.
 *
 * A schedule file returns a subclass instance. The Cron module wires it, so
 * `with()` reaches every module. The module schedules the recurrence with
 * WordPress and binds `run()` to the hook that WP-Cron's pseudo-cron
 * dispatches.
 *
 * A file at `resources/schedules/cleanup-logs.php` registers under the hook
 * `{plugin-slug}_cleanup-logs` (see {@see Cron::get_schedule_slug()}).
 * `wp zt make schedule <name>` generates a starting point.
 *
 * `recurrence()` returns one of:
 *
 * - a WordPress built-in: `'hourly'`, `'twicedaily'`, `'daily'` or `'weekly'`;
 * - a key from {@see Cron::get_custom_interval_slug()}, for an interval you
 *   registered with {@see Cron::add_custom_interval()}.
 *
 * The Cron module checks that the key resolves before it schedules anything. A
 * typo or a missing `add_custom_interval()` call throws. The check runs in
 * wp-admin, during a cron run and under WP-CLI, and not on an ordinary
 * front-end request.
 *
 * @stub schedule.php.stub
 */
abstract class Schedule implements PluginAware {

	use WithPlugin;
	use WithEnablement;

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * @return void
	 */
	final public function __construct() {}

	/**
	 * The recurrence this event repeats on.
	 *
	 * Return one of:
	 *
	 * - a WordPress built-in: `'hourly'`, `'twicedaily'`, `'daily'` or `'weekly'`;
	 * - a key from {@see Cron::get_custom_interval_slug()}, for an interval
	 *   registered with {@see Cron::add_custom_interval()}.
	 *
	 * @return string
	 */
	abstract public function recurrence(): string;

	/**
	 * Run the scheduled work.
	 *
	 * Called when WP-Cron's pseudo-cron dispatches this event's hook. The Cron
	 * module catches and logs an exception thrown here. A failed occurrence
	 * does not stop other due hooks in the same request, and does not affect
	 * the next occurrence.
	 *
	 * @return void
	 */
	abstract public function run(): void;

	/**
	 * The timestamp of this event's first occurrence.
	 *
	 * The default is as soon as possible (`time()`). Override it to anchor a
	 * recurring event to a time of day, such as the next 6am. Every later
	 * occurrence falls at `initial_run_at() + N * recurrence_seconds`, so
	 * anchoring the first one anchors all of them.
	 *
	 * > [!NOTE]
	 * > **The Cron module reads this method only when it creates an
	 * > occurrence.** That happens at first registration, and again when a
	 * > changed `recurrence()` replaces the occurrence. A later release that
	 * > changes only this method does not move an event a site already has.
	 *
	 * @return int Unix timestamp of the first occurrence.
	 */
	public function initial_run_at(): int {
		return \time();
	}

	/**
	 * Whether more than one occurrence of this event may run concurrently.
	 *
	 * The default is false. The Cron module wraps `run()` in a lock:
	 *
	 * - An occurrence still running when the next one is due is skipped.
	 * - The lock is released when `run()` returns.
	 * - A lock left by a request that died expires after the recurrence's interval,
	 *   an hour at most. The next occurrence then starts beside the dead one.
	 *
	 * WP-Cron has no concurrency protection of its own. A slow task or a burst
	 * of simultaneous pseudo-cron requests can dispatch the same hook twice.
	 * Return true only for work that is safe to run concurrently with itself.
	 *
	 * @return bool
	 */
	public function allow_concurrent_runs(): bool {
		return false;
	}

	/**
	 * The hook this event is scheduled under.
	 *
	 * Your filename with the plugin slug prefixed, because every plugin on the
	 * site shares WP-Cron's event list. `resources/schedules/cleanup.php` runs
	 * as `{plugin-slug}_cleanup`. `wp cron event list` shows this name, and
	 * `wp_next_scheduled()` and `wp_clear_scheduled_hook()` take it.
	 *
	 * @return string
	 */
	final public function get_hook(): string {
		return $this->with( Cron::class )->get_slug_of( $this );
	}
}
