<?php

/**
 * Kernel: a lock one request holds at a time
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * A lock for work that must not run twice at once. One request holds it at a time.
 *
 * You get a lock through {@see Plugin::with_lock()}, which takes a name, your
 * callback and a lifetime in seconds. It takes the lock, runs your callback and
 * releases the lock. The callback receives the lock, so a long run
 * can {@see renew()} it between steps:
 *
 * ```
 * $plugin->with_lock(
 *     'reindex',
 *     function ( Lock $lock ): void {
 *         foreach ( $batches as $batch ) {
 *             $this->index( $batch );
 *
 *             // Another request took the lock. Stop.
 *             if ( ! $lock->renew() ) {
 *                 return;
 *             }
 *         }
 *     },
 *     10 * MINUTE_IN_SECONDS // the lock's lifetime
 * );
 * ```
 *
 * A lock older than its lifetime counts as stale. The next request that asks takes
 * it over. Choose a lifetime longer than the work takes, or renew the lock as you go.
 *
 * The lock is a row in the options table, written by an `INSERT` that fails when
 * the row exists. Two requests that arrive together cannot both get the lock.
 *
 * On multisite the lock is per site, so two sites can run the same work at once.
 *
 * @rationale
 * `add_option()` cannot serve here. It is `INSERT ... ON DUPLICATE KEY UPDATE`, so
 * a second request overwrites the row and does not fail. The class follows
 * `WP_Upgrader::create_lock()`, which uses `INSERT IGNORE`, and adds two things
 * that core does not:
 *
 * - A compare-and-swap `UPDATE` on the exact value read takes over a stale lock.
 *   Two requests that both saw the lock stale cannot both take it.
 * - Every value carries an owner token. A request whose lock was taken over cannot
 *   release or renew the new owner's lock.
 *
 * Reads go to the database and never to the option cache. A request fills that
 * cache before another request changes the row.
 */
final class Lock {

	/**
	 * The longest option name the options table holds, in characters.
	 *
	 * @var int
	 */
	public const MAX_OPTION_NAME_LENGTH = 191;

	/**
	 * The value this request wrote, while it holds the lock.
	 */
	private ?string $value = null;

	/**
	 * The owner token this request writes into the lock.
	 */
	private string $token;

	/**
	 * The number of values this request has written.
	 *
	 * A renewal within the same second must still change the row. MySQL counts an
	 * `UPDATE` that writes the value already there as matching nothing.
	 */
	private int $writes = 0;

	/**
	 * @param string $option_name The option row the lock is kept in.
	 * @param int    $ttl         Seconds the lock is trusted without being renewed.
	 * @throws \InvalidArgumentException When the option name is longer than the options table holds.
	 *
	 * @internal Use {@see Plugin::with_lock()}.
	 *
	 * @rationale
	 * `INSERT IGNORE` stores a longer name cut short, with only a warning. Every
	 * other statement matches the full name, so it finds no row, and that lock
	 * could never be taken again. Hashing the name would hide which work the row
	 * locks, so a long name throws.
	 */
	public function __construct(
		private readonly string $option_name,
		private readonly int $ttl
	) {
		if ( \mb_strlen( $option_name, 'UTF-8' ) > self::MAX_OPTION_NAME_LENGTH ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'The lock option name "%s" is %d characters long, and the options table holds at most %d. Give the lock a shorter name.',
					\esc_html( $option_name ),
					(int) \mb_strlen( $option_name, 'UTF-8' ),
					(int) self::MAX_OPTION_NAME_LENGTH
				)
			);
		}

		$this->token = \bin2hex( \random_bytes( 8 ) );
	}

	/**
	 * Takes the lock, unless another request holds it.
	 *
	 * @return bool Whether this request holds it now.
	 *
	 * @internal Use {@see Plugin::with_lock()}.
	 */
	public function acquire(): bool {
		global $wpdb;

		if ( null !== $this->value ) {
			return true;
		}

		$value = $this->get_new_value();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, 'off' )", $this->option_name, $value ) );

		if ( 1 === $inserted ) {
			return $this->hold( $value );
		}

		$current = $this->read();

		if ( null === $current ) {
			// Another request released the lock between the two statements, so try once more.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, 'off' )", $this->option_name, $value ) );

			return 1 === $inserted && $this->hold( $value );
		}

		if ( self::get_expiry( $current ) > \time() ) {
			return false;
		}

		// The lock is stale. Only the request whose UPDATE still finds the value it read takes it over.
		return $this->swap( $current, $value ) && $this->hold( $value );
	}

	/**
	 * Extends the lock by its full time, counted from now.
	 *
	 * @return bool False when another request took the lock over. Stop the work then.
	 */
	public function renew(): bool {
		if ( null === $this->value ) {
			return false;
		}

		$value = $this->get_new_value();

		if ( ! $this->swap( $this->value, $value ) ) {
			$this->value = null;

			return false;
		}

		$this->value = $value;

		return true;
	}

	/**
	 * Returns whether this request holds the lock.
	 *
	 * @return bool
	 */
	public function is_held(): bool {
		return null !== $this->value;
	}

	/**
	 * Releases the lock, if this request still holds it.
	 *
	 * @return void
	 *
	 * @internal Use {@see Plugin::with_lock()}.
	 */
	public function release(): void {
		global $wpdb;

		if ( null === $this->value ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE `option_name` = %s AND `option_value` = %s", $this->option_name, $this->value ) );

		$this->value = null;
		$this->forget_cached();
	}

	/**
	 * Returns the value a lock taken now carries: its expiry time and its owner.
	 *
	 * @return string
	 */
	private function get_new_value(): string {
		++$this->writes;

		return ( \time() + $this->ttl ) . '|' . $this->token . '|' . $this->writes;
	}

	/**
	 * Replaces the stored value, only if it still equals the one given.
	 *
	 * @param string $expected The value it must still hold.
	 * @param string $value    The value to write.
	 * @return bool Whether it was replaced.
	 */
	private function swap( string $expected, string $value ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET `option_value` = %s WHERE `option_name` = %s AND `option_value` = %s", $value, $this->option_name, $expected ) );

		$this->forget_cached();

		return 1 === $updated;
	}

	/**
	 * Records that this request holds the lock.
	 *
	 * @param string $value The value it wrote.
	 * @return bool Always true.
	 */
	private function hold( string $value ): bool {
		$this->value = $value;
		$this->forget_cached();

		return true;
	}

	/**
	 * Returns the stored value, read from the database and not the option cache.
	 *
	 * @return string|null Null when there is no lock.
	 */
	private function read(): ?string {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT `option_value` FROM `{$wpdb->options}` WHERE `option_name` = %s", $this->option_name ) );

		return \is_string( $value ) ? $value : null;
	}

	/**
	 * Drops the option cache's copy of the row.
	 *
	 * After this, `get_option()` reads what the database holds.
	 *
	 * @return void
	 */
	private function forget_cached(): void {
		\wp_cache_delete( $this->option_name, 'options' );

		$missing = \wp_cache_get( 'notoptions', 'options' );

		if ( \is_array( $missing ) && isset( $missing[ $this->option_name ] ) ) {
			unset( $missing[ $this->option_name ] );
			\wp_cache_set( 'notoptions', $missing, 'options' );
		}
	}

	/**
	 * Returns when a stored lock expires.
	 *
	 * @param string $value A stored value.
	 * @return int A Unix time; 0 for a value this class did not write, which is stale.
	 */
	private static function get_expiry( string $value ): int {
		$expiry = \strstr( $value, '|', true );

		return false !== $expiry && \ctype_digit( $expiry ) ? (int) $expiry : 0;
	}
}
