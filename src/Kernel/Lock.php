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
 * A lock one request holds at a time, for work that must not run twice at once.
 *
 * You get one through {@see Plugin::with_lock()}, which takes it, runs your
 * callback and lets it go. The callback is handed the lock, so a long run can
 * {@see renew()} it between steps:
 *
 * ```
 * $plugin->with_lock(
 *     'reindex',
 *     function ( Lock $lock ): void {
 *         foreach ( $batches as $batch ) {
 *             $this->index( $batch );
 *
 *             // Taken over: another request is running it now.
 *             if ( ! $lock->renew() ) {
 *                 return;
 *             }
 *         }
 *     },
 *     10 * MINUTE_IN_SECONDS
 * );
 * ```
 *
 * A lock that outlives its time -- the request holding it was killed, or ran
 * past it without renewing -- is taken over by the next request that asks.
 * Choose a time longer than the work takes, or renew it as you go.
 *
 * The lock is a row in the options table, written in one statement that the
 * database refuses when the row exists, so two requests arriving together
 * cannot both get it. It is per site on a multisite network.
 *
 * @rationale
 * `add_option()` is not usable here: it is `INSERT ... ON DUPLICATE KEY UPDATE`,
 * so a second request overwrites the row instead of failing. This follows
 * `WP_Upgrader::create_lock()`, which uses `INSERT IGNORE`, and goes further in
 * two places core does not: a stale lock is taken over by a compare-and-swap
 * `UPDATE` on the exact value read, so two requests that both saw it stale
 * cannot both take it; and every value carries an owner token, so a request
 * whose lock was taken over cannot release or renew the new owner's. Reads go
 * to the database, never to the option cache, which a request fills before
 * another one changes the row.
 */
final class Lock {

	/**
	 * The value this request wrote, while it holds the lock.
	 */
	private ?string $value = null;

	/**
	 * The owner token this request writes into the lock.
	 */
	private string $token;

	/**
	 * How many values this request has written, so a renewal within the same
	 * second still changes the row: MySQL counts an `UPDATE` that writes the
	 * value already there as matching nothing.
	 */
	private int $writes = 0;

	/**
	 * @param string $option_name The option row the lock is kept in.
	 * @param int    $ttl         Seconds the lock is trusted without being renewed.
	 *
	 * @internal Use {@see Plugin::with_lock()}.
	 */
	public function __construct(
		private readonly string $option_name,
		private readonly int $ttl
	) {
		$this->token = \bin2hex( \random_bytes( 8 ) );
	}

	/**
	 * Take the lock, unless another request holds it.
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
			// Released between the two statements: try once more.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, 'off' )", $this->option_name, $value ) );

			return 1 === $inserted && $this->hold( $value );
		}

		if ( self::get_expiry( $current ) > \time() ) {
			return false;
		}

		// Stale. Only the request whose UPDATE still finds the value it read
		// takes it over.
		return $this->swap( $current, $value ) && $this->hold( $value );
	}

	/**
	 * Extend the lock by its full time again, from now.
	 *
	 * @return bool False when this request no longer holds it: it went stale and
	 *              another request took it over. Stop the work if so.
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
	 * Whether this request holds the lock.
	 *
	 * @return bool
	 */
	public function is_held(): bool {
		return null !== $this->value;
	}

	/**
	 * Let the lock go, if this request still holds it.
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
	 * The value a lock taken now carries: when it expires, and whose it is.
	 *
	 * @return string
	 */
	private function get_new_value(): string {
		++$this->writes;

		return ( \time() + $this->ttl ) . '|' . $this->token . '|' . $this->writes;
	}

	/**
	 * Replace the stored value, only if it is still the one given.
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
	 * Record that this request holds the lock.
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
	 * The stored value, read from the database rather than the option cache.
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
	 * Drop any copy of the row the option cache holds, so `get_option()` on it
	 * reads what the database now has.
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
	 * When a stored lock expires.
	 *
	 * @param string $value A stored value.
	 * @return int A Unix time; 0 for a value this class did not write, which is stale.
	 */
	private static function get_expiry( string $value ): int {
		$expiry = \strstr( $value, '|', true );

		return false !== $expiry && \ctype_digit( $expiry ) ? (int) $expiry : 0;
	}
}
