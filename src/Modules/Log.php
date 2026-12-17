<?php

/**
 * Log API: Log module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Abstracts\Module;

/**
 * Writes namespaced, levelled messages to wherever WordPress sends errors.
 *
 * Records go to `error_log()`, which WordPress already routes for the site.
 * Where it ends up depends on `WP_DEBUG_LOG`.
 *
 * Every line carries the plugin slug and the level. One plugin's records stay
 * greppable in a log that other plugins also write to.
 *
 * Level names follow the PSR-3 standard: `debug` up to `emergency`.
 *
 * @setup
 * Add a callback to change what gets through, or to send records somewhere
 * else too. By default `info` and higher are logged, and `debug` too when
 * `WP_DEBUG` is on.
 *
 * ```
 * // bootstrap.php
 * return array(
 *     'acme-plugin_loaded' => array(
 *         Log::class => static function ( Log $log ): void {
 *             $log->set_min_level( Log::LEVEL_WARNING );
 *         },
 *     ),
 * );
 * ```
 *
 * @example Recording something
 * The context array holds the values that make a message worth reading. It is
 * JSON-encoded onto the line, so it lands in the log with the message.
 *
 * ```
 * $log = $this->with( Log::class );
 *
 * $log->error( 'Payment capture failed', array( 'order' => 42 ) );
 * // acme-plugin.ERROR: Payment capture failed {"order":42}
 *
 * $log->debug( 'Raw gateway response', array( 'body' => $body ) );
 * ```
 *
 * @example Sending records somewhere else
 * Add a writer in the module's entry in `bootstrap.php`. Every record that
 * passes the level check reaches each writer, after it is written to
 * `error_log()`.
 *
 * ```
 * // bootstrap.php
 * Log::class => static function ( Log $log ): void {
 *     $log->add_writer(
 *         static function ( string $level, string $message, array $context ): void {
 *             if ( Log::LEVEL_ERROR === $level ) {
 *                 Sentry::captureMessage( $message, $context );
 *             }
 *         }
 *     );
 * },
 * ```
 *
 * @example Writing records to a file
 * A writer also receives the `Log` module, so it can reach other modules with
 * `with()`. This one adds each record to a file per day in the protected
 * directory, creating the folder when missing.
 *
 * When the file cannot be written, `append_file()` throws, and `Log` writes the
 * exception's message to `error_log()`.
 *
 * ```
 * // bootstrap.php
 * Log::class => static function ( Log $log ): void {
 *     $log->add_writer(
 *         static function ( string $level, string $message, array $context, Log $log ): void {
 *             $path = $log->with( Path::class );
 *
 *             $path->append_file(
 *                 Str::join_path(
 *                     $path->get_plugin_protected_dir( 'logs' ),
 *                     gmdate( 'd-m-Y' ) . '-' . substr( wp_hash( 'log' ), 0, 16 ) . '.log'
 *                 ),
 *                 '[' . gmdate( 'H:i:s' ) . '] ' . $log->format_line( $level, $message, $context ) . "\n"
 *             );
 *         }
 *     );
 * },
 * ```
 *
 * > [!CAUTION]
 * > **Keep the hash in the log file's name.** Without it, anyone who guesses the
 * > URL can read the log on nginx, which ignores `.htaccess`. The hash comes
 * > from the site's salts, and a salt change starts a new file.
 *
 * Other modules, such as `Cron`, report failures through the `{plugin-slug}_log`
 * action. They work for a plugin that never added this module. When nothing
 * listens, `Cron` falls back to `error_log()`.
 *
 * You can fire the action too: `do_action( $log->get_hook(), ... )`.
 */
class Log extends Module implements Bootable {

	/**
	 * The system is unusable.
	 */
	public const LEVEL_EMERGENCY = 'emergency';

	/**
	 * Action must be taken immediately.
	 */
	public const LEVEL_ALERT = 'alert';

	/**
	 * Critical conditions.
	 */
	public const LEVEL_CRITICAL = 'critical';

	/**
	 * A runtime error that does not need immediate action.
	 */
	public const LEVEL_ERROR = 'error';

	/**
	 * An exceptional occurrence that is not an error.
	 */
	public const LEVEL_WARNING = 'warning';

	/**
	 * A normal but significant event.
	 */
	public const LEVEL_NOTICE = 'notice';

	/**
	 * An interesting event.
	 */
	public const LEVEL_INFO = 'info';

	/**
	 * Detailed debugging information.
	 */
	public const LEVEL_DEBUG = 'debug';

	/**
	 * The action name sibling modules announce their failures on, without the
	 * plugin slug. A record made through this module's own methods does not use
	 * it: `log()` writes directly.
	 *
	 * @rationale
	 * Named as a bare noun rather than `log_record` or `write_log`, matching
	 * the slug-prefixed shape every other module's identifiers take.
	 */
	public const HOOK = 'log';

	/**
	 * Every level, ordered by severity, most severe first.
	 *
	 * {@see set_min_level()} compares levels by their position here. A level
	 * earlier in the list is more severe.
	 *
	 * @var array<int, string>
	 */
	private const LEVELS = array(
		self::LEVEL_EMERGENCY,
		self::LEVEL_ALERT,
		self::LEVEL_CRITICAL,
		self::LEVEL_ERROR,
		self::LEVEL_WARNING,
		self::LEVEL_NOTICE,
		self::LEVEL_INFO,
		self::LEVEL_DEBUG,
	);

	/**
	 * The least severe level that gets written, or null to decide on WP_DEBUG.
	 *
	 * With null, the default, `debug` is written only when `WP_DEBUG` is on, and
	 * every other level is always written. A level you set replaces that rule.
	 *
	 * @var string|null
	 */
	private ?string $min_level = null;

	/**
	 * The callbacks every accepted record is sent to, after `error_log()`.
	 *
	 * @var array<int, callable(string, string, array<string, mixed>, Log): void>
	 */
	private array $writers = array();

	/**
	 * Whether the writers are running, so a record made inside one skips them.
	 *
	 * @var bool
	 */
	private bool $writing = false;

	/**
	 * Set the least severe level that gets written.
	 *
	 * Call this from the module's entry in `bootstrap.php`, as its callback.
	 * A record below the given level is dropped before it is written, so it
	 * costs nothing.
	 *
	 * @param string $level One of this class's `LEVEL_*` constants.
	 * @return void
	 * @throws \InvalidArgumentException When the level is not one this module knows.
	 */
	public function set_min_level( string $level ): void {
		if ( ! \in_array( $level, self::LEVELS, true ) ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'Unknown log level "%s". Expected one of: %s.',
					\esc_html( $level ),
					\esc_html( \implode( ', ', self::LEVELS ) )
				)
			);
		}

		$this->min_level = $level;
	}

	/**
	 * Send every accepted record to a callback as well.
	 *
	 * Call this from the module's entry in `bootstrap.php`, as its callback. The
	 * writer receives the level, the message, the context and this module:
	 * `function ( string $level, string $message, array $context, Log $log )`.
	 * It may declare only the first parameters it needs.
	 *
	 * - Each record is written to `error_log()` first, then sent to each writer
	 *   in the order they were added.
	 * - A record below the minimum level reaches no writer.
	 * - A record made inside a writer goes to `error_log()` only. A writer that
	 *   logs cannot call itself again.
	 * - A writer that throws does not stop the request or the other writers. The
	 *   exception's message is written to `error_log()`.
	 *
	 * @param callable(string, string, array<string, mixed>, Log): void $writer The callback.
	 * @return void
	 */
	public function add_writer( callable $writer ): void {
		$this->writers[] = $writer;
	}

	/**
	 * The system is unusable.
	 *
	 * @param string              $message  What happened.
	 * @param array<string, mixed> $context Values that make the message worth reading.
	 * @return void
	 */
	public function emergency( string $message, array $context = array() ): void {
		$this->log( self::LEVEL_EMERGENCY, $message, $context );
	}

	/**
	 * Action must be taken immediately.
	 *
	 * @param string              $message  What happened.
	 * @param array<string, mixed> $context Values that make the message worth reading.
	 * @return void
	 */
	public function alert( string $message, array $context = array() ): void {
		$this->log( self::LEVEL_ALERT, $message, $context );
	}

	/**
	 * A critical condition.
	 *
	 * @param string              $message  What happened.
	 * @param array<string, mixed> $context Values that make the message worth reading.
	 * @return void
	 */
	public function critical( string $message, array $context = array() ): void {
		$this->log( self::LEVEL_CRITICAL, $message, $context );
	}

	/**
	 * A runtime error that does not need immediate action.
	 *
	 * @param string              $message  What happened.
	 * @param array<string, mixed> $context Values that make the message worth reading.
	 * @return void
	 */
	public function error( string $message, array $context = array() ): void {
		$this->log( self::LEVEL_ERROR, $message, $context );
	}

	/**
	 * An exceptional occurrence that is not an error.
	 *
	 * @param string              $message  What happened.
	 * @param array<string, mixed> $context Values that make the message worth reading.
	 * @return void
	 */
	public function warning( string $message, array $context = array() ): void {
		$this->log( self::LEVEL_WARNING, $message, $context );
	}

	/**
	 * A normal but significant event.
	 *
	 * @param string              $message  What happened.
	 * @param array<string, mixed> $context Values that make the message worth reading.
	 * @return void
	 */
	public function notice( string $message, array $context = array() ): void {
		$this->log( self::LEVEL_NOTICE, $message, $context );
	}

	/**
	 * An interesting event.
	 *
	 * @param string              $message  What happened.
	 * @param array<string, mixed> $context Values that make the message worth reading.
	 * @return void
	 */
	public function info( string $message, array $context = array() ): void {
		$this->log( self::LEVEL_INFO, $message, $context );
	}

	/**
	 * Detailed debugging information.
	 *
	 * Written only when `WP_DEBUG` is on, unless {@see set_min_level()} sets a
	 * level.
	 *
	 * @param string              $message  What happened.
	 * @param array<string, mixed> $context Values that make the message worth reading.
	 * @return void
	 */
	public function debug( string $message, array $context = array() ): void {
		$this->log( self::LEVEL_DEBUG, $message, $context );
	}

	/**
	 * Record something at a level decided at runtime.
	 *
	 * The level-named methods all call this. Call it directly when the level is
	 * computed at runtime, for example from an exception's severity.
	 *
	 * @param string              $level    One of this class's `LEVEL_*` constants.
	 * @param string              $message  What happened.
	 * @param array<string, mixed> $context Values that make the message worth reading.
	 * @return void
	 * @throws \InvalidArgumentException When the level is not one this module knows.
	 */
	public function log( string $level, string $message, array $context = array() ): void {
		if ( ! \in_array( $level, self::LEVELS, true ) ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'Unknown log level "%s". Expected one of: %s.',
					\esc_html( $level ),
					\esc_html( \implode( ', ', self::LEVELS ) )
				)
			);
		}

		if ( ! $this->is_loggable( $level ) ) {
			return;
		}

		$this->write( $level, $message, $context );
	}

	/**
	 * The action name sibling modules announce their failures on, namespaced to
	 * the plugin.
	 *
	 * The name is your slug, an underscore and `log`: the plugin `acme-plugin`
	 * gets `acme-plugin_log`. Call this method to get the hook this module
	 * listens to, and do not compose the name yourself:
	 * `do_action( $log->get_hook(), ... )`.
	 *
	 * @rationale
	 * {@see Plugin::get_namespaced_name()} is the only place this name is
	 * composed. A second copy of the rule could drift, and a change to either
	 * would silently unbind the other. `Cron` reaches the hook without this
	 * class, so it can report to a `Log` that may not be there.
	 *
	 * @return string The action name, e.g. `acme-plugin_log`.
	 */
	public function get_hook(): string {
		return $this->get_plugin()->get_namespaced_name( self::HOOK );
	}

	/**
	 * Build the line this module writes for a record, without a timestamp.
	 *
	 * The line is the plugin slug, the level, the message and the context as
	 * JSON: `acme-plugin.ERROR: Payment failed {"order":42}`. Control characters
	 * in the message are escaped, so a line break a visitor sent cannot start a
	 * second record.
	 *
	 * Call it from a writer that stores lines of its own. Its file then reads like
	 * the rest of the log.
	 *
	 * @param string              $level    The record's level.
	 * @param string              $message  What happened.
	 * @param array<string, mixed> $context Values that make the message worth reading.
	 * @return string The line, without a line break at the end.
	 */
	public function format_line( string $level, string $message, array $context = array() ): string {
		$line = \sprintf(
			'%s.%s: %s',
			$this->get_plugin()->get_slug(),
			\strtoupper( $level ),
			\addcslashes( $message, "\0..\37\177" )
		);

		if ( array() !== $context ) {
			// Failed encoding must not lose the message, so the line is
			// returned without the context.
			$encoded = \json_encode( $context );

			if ( false !== $encoded ) {
				$line .= ' ' . $encoded;
			}
		}

		return $line;
	}

	/**
	 * Listen for what sibling modules report.
	 *
	 * This is the only hook this module binds. `Cron` announces a failed event on
	 * it, and those announcements become written records once the container
	 * makes this module.
	 *
	 * A record made through this module's own methods does not use the hook.
	 * `log()` calls {@see write()} directly.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		// A first-class callable rather than array( $this, 'write' ), so write()
		// can stay private: the plugin edits it, nothing calls it from outside.
		\add_action( $this->get_hook(), $this->write( ... ), 10, 3 );
	}

	/**
	 * Whether a level is severe enough to record.
	 *
	 * @param string $level One of this class's `LEVEL_*` constants.
	 * @return bool True when the record should go on.
	 */
	private function is_loggable( string $level ): bool {
		if ( null === $this->min_level ) {
			// The default: everything but `debug`, which waits for WP_DEBUG.
			return self::LEVEL_DEBUG !== $level || $this->get_plugin()->is_wp_debug();
		}

		// Lower index is more severe, so a record passes when its index is at
		// or above the threshold's.
		return \array_search( $level, self::LEVELS, true ) <= \array_search( $this->min_level, self::LEVELS, true );
	}

	/**
	 * Write a record to `error_log()`, then send it to each writer.
	 *
	 * It runs for every record this module accepts, and for every record a
	 * sibling module announces on the log action.
	 *
	 * @param string              $level    The record's level.
	 * @param string              $message  What happened.
	 * @param array<string, mixed> $context Values that make the message worth reading.
	 * @return void
	 */
	private function write( string $level, string $message, array $context = array() ): void {
		$this->write_to_error_log( $this->format_line( $level, $message, $context ) );

		if ( $this->writing ) {
			return;
		}

		$this->writing = true;

		try {
			foreach ( $this->writers as $writer ) {
				try {
					$writer( $level, $message, $context, $this );
				} catch ( \Throwable $error ) {
					$this->write_to_error_log(
						$this->format_line(
							self::LEVEL_ERROR,
							\sprintf( 'A log writer threw %1$s: %2$s', \get_class( $error ), $error->getMessage() ),
							array( 'at' => $error->getFile() . ':' . $error->getLine() )
						)
					);
				}
			}
		} finally {
			$this->writing = false;
		}
	}

	/**
	 * Send a line to `error_log()`, with a timestamp when `error_log()` adds none.
	 *
	 * @param string $line The line from {@see format_line()}.
	 * @return void
	 */
	private function write_to_error_log( string $line ): void {
		/*
		 * error_log() timestamps a line it writes to a file, but not one it sends
		 * to stderr, which is where it goes under WP-CLI. Add a timestamp only in
		 * that case, so a line never has none or two. gmdate() uses error_log()'s
		 * own format, so a log holding both kinds of line sorts and greps by time.
		 */
		if ( '' === (string) \ini_get( 'error_log' ) ) {
			$line = '[' . \gmdate( 'd-M-Y H:i:s' ) . ' UTC] ' . $line;
		}

		\error_log( $line ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}
