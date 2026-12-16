<?php

/**
 * Options API: Options module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Helpers\Arr;

/**
 * Persists plugin configuration in the WordPress options table.
 *
 * The whole plugin shares one `wp_options` row, so a setting costs no extra
 * row and no extra query. The row is read when you first touch the group. A
 * request that never asks for a setting never queries for one.
 *
 * On multisite each site has its own row. A change made while switched to
 * another site stays unsaved until you switch back to that site and call
 * `save()`.
 *
 * **Nothing is written until you call `save()`.** `set()` and `delete()` change
 * the copy in memory. `save()` is the only method that reaches the database.
 *
 * Call it once, when the work is finished and correct. Good points are after a
 * form has validated and at the end of a migration step. A request that dies
 * halfway then leaves the stored settings as they were.
 *
 * A key is a dotted path, so a group holds structure rather than a flat list:
 * `set( 'mail.from.name', 'Acme' )` writes `['mail']['from']['name']`. A dot
 * always means one level down in `set()`, `get()`, `has()` and `delete()`.
 * A top-level key with a dot in its name cannot be reached through a group.
 *
 * @example Reading and writing settings
 * `save()` writes; without it nothing leaves memory.
 *
 * ```
 * $options = $plugin->get( Options::class );
 *
 * $options->set( 'api_key', $key );
 * $options->set( 'mail.from.name', 'Acme' );
 * $options->save();
 *
 * $key     = $options->get( 'api_key' );
 * $name    = $options->get( 'mail.from.name' );
 * $timeout = $options->get( 'timeout', 15 );  // with fallback
 *
 * if ( $options->has( 'api_key' ) ) { ... }
 * ```
 *
 * @example Isolating settings in a group
 * `group( 'api' )` returns a separate instance backed by its own option row,
 * for settings worth isolating from the plugin's main blob. Each group is saved
 * on its own.
 *
 * ```
 * $api = $options->group( 'api' );
 * $api->set( 'endpoint', 'https://example.test' );
 * $api->save();
 * ```
 *
 * @setup
 * **The plugin's own settings autoload; a group does not.**
 *
 * A plugin reads the default row on ordinary requests. It loads with
 * WordPress's other autoloaded options and costs no query. A group exists
 * because fewer requests read it, so it is not autoloaded and is read on
 * demand.
 *
 * Name a group that *is* read on most requests through `add_autoloaded_groups()`.
 * `save()` reads that list when it writes. A module and your own `bootstrap.php`
 * entry can each add groups without knowing about the other.
 *
 * ```
 * // bootstrap.php
 * return array(
 *     Options::class => static function ( Options $options ): void {
 *         $options->add_autoloaded_groups( array( 'my_frequently_read_group' ) );
 *     },
 * );
 * ```
 *
 * Both answers are written as WordPress's `auto-on` or `auto-off`, not `on` or
 * `off`:
 *
 * - The module chooses on your behalf, from where the settings live. You did
 *   not state a decision about this row.
 * - Core may reconsider the `auto-` values under its own autoloaded-size
 *   limits.
 */
class Options extends Module {

	/**
	 * Group name the default (ungrouped) instance uses.
	 *
	 * Surrounded by underscores so it can never collide with a user-defined
	 * group literally named `options`; stores under `{slug}__options_`.
	 */
	const DEFAULT_GROUP_NAME = '_options_';

	/**
	 * Group names that autoload, declared via `add_autoloaded_groups()`.
	 *
	 * The list is `static`, so every instance's `save()` reads the same list.
	 * `group()` is called only on the default (ungrouped) instance, so an
	 * instance property would be visible only through that object. `save()`
	 * reads the list at write time, so a name added later takes effect on that
	 * group's next save.
	 *
	 * @var string[]
	 */
	private static array $autoloaded_groups = array();

	/**
	 * Configuration values.
	 *
	 * @var array<string, mixed>
	 */
	private array $value = array();

	/**
	 * Group namespace. Defaults to `self::DEFAULT_GROUP_NAME`.
	 *
	 * @var string
	 */
	private string $group_name = self::DEFAULT_GROUP_NAME;

	/**
	 * Cached group instances indexed by group name.
	 *
	 * @var array<string, Options>
	 */
	private array $groups_instances = array();

	/**
	 * The unsaved changes, in the order they were made.
	 *
	 * Each is `set` with its path and value, or `delete` with its path. The list
	 * is empty when nothing changed.
	 *
	 * @var array<int, array{0: string, 1: string, 2?: mixed}>
	 */
	private array $pending = array();

	/**
	 * The site whose row `$value` holds, or null before the first read.
	 *
	 * @var int|null
	 */
	private ?int $loaded_site = null;

	/**
	 * The row and unsaved changes of each site this instance switched away from.
	 *
	 * @var array<int, array{0: array<string, mixed>, 1: array<int, array{0: string, 1: string, 2?: mixed}>}>
	 */
	private array $other_sites = array();

	/**
	 * Set a configuration value.
	 *
	 * Changes the copy in memory and marks the group dirty. Nothing reaches the
	 * database until {@see save()}.
	 *
	 * `$key` is a dotted path: `set( 'mail.from.name', 'Acme' )` writes
	 * `['mail']['from']['name']`.
	 *
	 * @param string $key   The configuration key, or a dotted path.
	 * @param mixed  $value The value to store.
	 * @return void
	 */
	public function set( string $key, $value ): void {
		$this->load();

		Arr::set( $this->value, $key, $value );

		$this->pending[] = array( 'set', $key, $value );
	}

	/**
	 * Get a configuration value.
	 *
	 * Reads the group's row on the first call and keeps it for the rest of the
	 * request.
	 *
	 * @param string $key      The configuration key, or a dotted path.
	 * @param mixed  $fallback Returned when the path does not resolve.
	 * @return mixed The stored value, or `$fallback`.
	 */
	public function get( string $key, $fallback = null ): mixed {
		$this->load();

		return Arr::get( $this->value, $key, $fallback );
	}

	/**
	 * Check whether a key is present.
	 *
	 * Unlike `null !== get( ... )`, it returns true for a key stored as `null`.
	 * A setting deliberately set to nothing is then not taken for one that was
	 * never set.
	 *
	 * @param string $key The configuration key, or a dotted path.
	 * @return bool True when the path resolves, whatever the value is.
	 */
	public function has( string $key ): bool {
		$this->load();

		return Arr::has( $this->value, $key );
	}

	/**
	 * Remove a key.
	 *
	 * Deleting a key that is not there is not an error, and queues no write. Like
	 * {@see set()}, it reaches the database only through {@see save()}.
	 *
	 * A key literally named `a.b`, written outside Options, cannot be deleted
	 * here, because a dotted path is always split.
	 *
	 * @param string $key The configuration key, or a dotted path.
	 * @return void
	 */
	public function delete( string $key ): void {
		$this->load();

		if ( ! Arr::has( $this->value, $key ) ) {
			return;
		}

		Arr::forget( $this->value, $key );

		$this->pending[] = array( 'delete', $key );
	}

	/**
	 * Read this group's row again from the database.
	 *
	 * Everything else reads the row once per request, so a change another
	 * request saved meanwhile is not seen. Call this where that matters: after
	 * taking a lock with `$plugin->with_lock()`, before reading what the
	 * previous holder wrote. Changes not yet saved are dropped.
	 *
	 * @return void
	 */
	public function reload(): void {
		$this->forget_cached_row();

		$site = \get_current_blog_id();

		// Another site's row stays as it is: load() sets it aside as usual.
		if ( $site === $this->loaded_site ) {
			$this->loaded_site = null;
		}

		unset( $this->other_sites[ $site ] );

		$this->load();
	}

	/**
	 * Set the group namespace before the group is first read.
	 *
	 * {@see group()} calls it before anything reads a value. A call after the
	 * first read does not re-read. The values in memory still belong to the
	 * previous name, and {@see save()} would write them under the new name.
	 *
	 * @param string $group_name The namespace identifier.
	 * @return void
	 */
	public function set_group_name( string $group_name ): void {
		$this->group_name = $group_name;
	}

	/**
	 * Declare group names that autoload, for the whole plugin.
	 *
	 * It declares groups only. The default (ungrouped) row always autoloads,
	 * because a plugin reads it on ordinary requests. A `group()` is the
	 * exception, so it does not autoload unless it is named here.
	 *
	 * Each call adds to the registry and does not replace it, so several callers
	 * can declare groups independently. Register a name before the save it should
	 * apply to. The order relative to `group()` does not matter.
	 *
	 * ## Whether a group is worth autoloading
	 *
	 * Autoloading costs memory on *every* request and saves a query on the
	 * requests that read the group. The question is what share of requests read
	 * it:
	 *
	 * - **Read on most requests** (a setting the front end reads on every page):
	 *   autoload it.
	 * - **Read on a few** (a setting only a form submission or an admin screen
	 *   reads): do not autoload it. A query on the rare request is cheaper.
	 * - **Large either way**: do not autoload it. WordPress unserializes the
	 *   autoloaded bundle whole, so a big group slows every request.
	 *
	 * When unsure, leave a group out: not autoloading costs one query, when the
	 * group is first read.
	 *
	 * @param string[] $group_names Group names that should autoload.
	 * @return void
	 */
	public function add_autoloaded_groups( array $group_names ): void {
		self::$autoloaded_groups = \array_unique( \array_merge( self::$autoloaded_groups, $group_names ) );
	}

	/**
	 * Return a separate Options instance for one options group.
	 *
	 * Each group keeps its own configuration, in its own option row.
	 *
	 * @param string $group_name The namespace identifier.
	 * @return Options A separate Options instance backed by the group's own option row.
	 */
	public function group( string $group_name ): self {
		if ( isset( $this->groups_instances[ $group_name ] ) ) {
			// Reuse the group instance so it keeps its in-memory dirty state.
			return $this->groups_instances[ $group_name ];
		}

		// Configure the group name as the instance is built, so the first read
		// loads the group's option rather than the ungrouped one.
		$instance = $this->get_plugin()->make(
			self::class,
			function ( self $group ) use ( $group_name ) {
				$group->set_group_name( $group_name );
			}
		);

		$this->groups_instances[ $group_name ] = $instance;
		return $instance;
	}

	/**
	 * Write this group's pending changes to the database.
	 *
	 * This is the only method that writes to the database.
	 *
	 * Each group saves on its own. Saving the default instance does not save a
	 * `group()` reached from it.
	 *
	 * On multisite it writes the row of the site that is current. A change made
	 * while switched to another site stays in memory until you switch back to
	 * that site and save.
	 *
	 * Only this request's own changes are written:
	 *
	 * - The row is read again from the database.
	 * - Each `set()` and `delete()` of this request is applied to it, in order.
	 * - A key another request saved meanwhile is kept.
	 * - If two requests change the same key, the last save wins.
	 *
	 * Two saves in the same instant can still race. Put a value that must never
	 * be lost under `$plugin->with_lock()`.
	 *
	 * It does nothing when nothing changed, so you can call it on every path out
	 * of a handler.
	 *
	 * @throws \RuntimeException When the write fails for a value that is actually changing.
	 */
	public function save(): void {
		// Nothing read, so nothing changed.
		if ( null === $this->loaded_site ) {
			return;
		}

		$this->load();

		if ( array() === $this->pending ) {
			return;
		}

		$name = $this->get_option_name();

		/*
		 * The row as it is now, not as this request first read it: another
		 * request may have saved since, and writing the whole copy from then
		 * would undo what it changed. Only this request's own changes are laid
		 * over it, in the order they were made.
		 */
		$this->forget_cached_row();

		$stored = \get_option( $name, array() );
		$stored = \is_array( $stored ) ? $stored : array();
		$merged = $stored;

		foreach ( $this->pending as $change ) {
			if ( 'set' === $change[0] ) {
				Arr::set( $merged, $change[1], $change[2] ?? null );
			} else {
				Arr::forget( $merged, $change[1] );
			}
		}

		$this->value = $merged;

		// update_option() returns false both for a failure and for a value equal
		// to the stored one. Recognize the no-op before calling it, or a harmless
		// re-save throws.
		if ( $stored === $merged ) {
			$this->pending = array();
			return;
		}

		if ( ! $this->write( $name ) ) {
			// Keep the changes so a later save() can retry persisting them, and
			// tell the caller now rather than let them vanish unnoticed.
			throw new \RuntimeException( \sprintf( 'Options::save() failed to persist option "%s".', \esc_html( $name ) ) );
		}

		$this->pending = array();
	}

	/**
	 * Build the WordPress option name for the active group.
	 *
	 * Every instance is namespaced by group. The ungrouped default stores under
	 * `{slug}__options_` and a group named `api` under `{slug}_api`. Each
	 * configuration array stays separate, and every option name carries the
	 * plugin prefix.
	 *
	 * @return string The option name.
	 */
	private function get_option_name(): string {
		// Joined with `_` rather than the hyphen a registered name takes: this is
		// a storage key, so its spelling is what already-written rows are found
		// by, and DEFAULT_GROUP_NAME (`_options_`) is a sentinel chosen so it
		// cannot be a group someone names themselves.
		return $this->get_plugin()->get_namespaced_name( $this->group_name, '_' );
	}

	/**
	 * Whether this group's row is written to autoload.
	 *
	 * The default (ungrouped) row always does. A `group()` autoloads only when
	 * {@see add_autoloaded_groups()} named it.
	 *
	 * @return bool
	 */
	private function autoloads(): bool {
		if ( self::DEFAULT_GROUP_NAME === $this->group_name ) {
			return true;
		}

		// Read live rather than snapshotted, so a name registered after this
		// instance was built still applies to its next save.
		return \in_array( $this->group_name, self::$autoloaded_groups, true );
	}

	/**
	 * Read the current site's row, once per site.
	 *
	 * Every accessor calls it, and boot does not. A request that never asks this
	 * group for anything never queries for it. A missing or non-array option is
	 * treated as an empty configuration.
	 *
	 * The row is kept per site, because an instance outlives `switch_to_blog()`.
	 * A network-wide activation runs each site's handler in one request. Without
	 * a row per site, the first site's row would be read and saved as every
	 * other site's row.
	 *
	 * A site switched away from keeps its row and any unsaved change until the
	 * request switches back.
	 *
	 * The site is recorded before the read, so a `get_option()` filter that calls
	 * back into this group cannot recurse.
	 *
	 * @return void
	 */
	private function load(): void {
		$site = \get_current_blog_id();

		if ( $site === $this->loaded_site ) {
			return;
		}

		if ( null !== $this->loaded_site ) {
			$this->other_sites[ $this->loaded_site ] = array( $this->value, $this->pending );
		}

		$this->loaded_site = $site;

		if ( isset( $this->other_sites[ $site ] ) ) {
			[ $this->value, $this->pending ] = $this->other_sites[ $site ];
			unset( $this->other_sites[ $site ] );

			return;
		}

		$this->value   = array();
		$this->pending = array();

		$stored      = \get_option( $this->get_option_name(), array() );
		$this->value = \is_array( $stored ) ? $stored : array();
	}

	/**
	 * Drop WordPress's cached copy of this group's row.
	 *
	 * The next `get_option()` then reads the database.
	 *
	 * @return void
	 */
	private function forget_cached_row(): void {
		$name = $this->get_option_name();

		\wp_cache_delete( $name, 'options' );

		if ( $this->autoloads() ) {
			\wp_cache_delete( 'alloptions', 'options' );
		}

		$missing = \wp_cache_get( 'notoptions', 'options' );

		if ( \is_array( $missing ) && isset( $missing[ $name ] ) ) {
			unset( $missing[ $name ] );
			\wp_cache_set( 'notoptions', $missing, 'options' );
		}
	}

	/**
	 * Write the row with the autoload value this module chooses.
	 *
	 * `update_option()` does not accept `auto-on` or `auto-off`.
	 *
	 * {@see https://developer.wordpress.org/reference/functions/wp_determine_option_autoload_value/}
	 * maps only booleans and `on`, `off`, `yes`, `no`. It turns any other value,
	 * `auto-on` and `auto-off` included, into plain `auto`.
	 *
	 * This method passes no preference. It answers core's filter for this one
	 * option name, during the write.
	 *
	 * @param string $name The option name to write.
	 * @return bool Whether WordPress reported the write.
	 */
	private function write( string $name ): bool {
		$autoloads = $this->autoloads();

		$decide = static function ( $decided, string $option ) use ( $name, $autoloads ) {
			// Answer only for this option: the filter fires for every option core
			// writes, and answering for another would move that row. Keep a false
			// that arrived first: core returns false for a row over its size limit
			// at this priority, and a yes would load that row on every request.
			if ( $option !== $name || false === $decided ) {
				return $decided;
			}

			return $autoloads;
		};

		\add_filter( 'wp_default_autoload_value', $decide, 10, 2 );

		try {
			return \update_option( $name, $this->value, null );
		} finally {
			\remove_filter( 'wp_default_autoload_value', $decide, 10 );
		}
	}
}
