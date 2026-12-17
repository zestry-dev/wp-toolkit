<?php

/**
 * Queue API: Job base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Queue;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;
use Zestry\WPToolkit\Kernel\Traits\WithEnablement;

/**
 * Base class for a file-based background job.
 *
 * A job file returns a subclass instance. That instance is the handler for one
 * kind of work, discovered by filename.
 *
 * Each piece of work is queued separately. `Queue::dispatch( 'send-receipt',
 * array( 'order_id' => 42 ) )` writes a row. Whatever drains the queue later
 * calls {@see handle()} with that payload.
 *
 * A file at `resources/jobs/send-receipt.php` is not a receipt waiting to be
 * sent. It is the code that sends one receipt:
 *
 * - It runs for every row, and again for each retry of a row.
 * - Keep it stateless: a property set in `handle()` is visible to the next job in
 *   the same batch.
 *
 * `wp zt make job <name>` generates a starting point.
 *
 * @example A job, and dispatching it
 * ```
 * // resources/jobs/send-receipt.php
 * return new class() extends Job {
 *
 *     public function queue(): string {
 *         return 'mail';
 *     }
 *
 *     public function handle( array $payload ): bool|WP_Error {
 *         $order = get_post( $payload['order_id'] );
 *
 *         // Anything but true asks to be retried, and says why.
 *         if ( ! $order instanceof WP_Post ) {
 *             return new WP_Error( 'order_gone', 'Order ' . $payload['order_id'] . ' is gone.' );
 *         }
 *
 *         return wp_mail( get_post_meta( $order->ID, 'email', true ), 'Your receipt', '...' );
 *     }
 * };
 * ```
 *
 * ```
 * // Anywhere at all. The request returns without waiting for the mail.
 * $this->with( Queue::class )->dispatch( 'send-receipt', array( 'order_id' => $order->ID ) );
 * ```
 *
 * @stub job.php.stub
 */
abstract class Job implements PluginAware {

	use WithPlugin;
	use WithEnablement;

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * @return void
	 */
	final public function __construct() {}

	/**
	 * Do the work, and return whether it worked.
	 *
	 * The payload is what was passed to `dispatch()`, decoded from the JSON it
	 * was stored as. It holds scalars and arrays, and never the objects you put
	 * in an argument list. Load what you need from the ids in it.
	 *
	 * **`true` is the only return value that means done.** Return `false` or a
	 * `WP_Error` and the job is retried. Prefer a `WP_Error`:
	 *
	 * - `queue list` shows its message;
	 * - {@see failed()} can branch on its code;
	 * - a function such as `wp_remote_post()` returns one on failure, so you can
	 *   return it unchanged.
	 *
	 * Return `true` on success. `wp_insert_post()` succeeds with an id, and `handle()`
	 * returns `bool|WP_Error`, so an id is a `TypeError` and the job runs again.
	 * Check with `is_wp_error()` and return `true`, as the generated job does.
	 *
	 * **Throwing means the same thing.** The exception is caught and becomes a
	 * `WP_Error` coded {@see Queue::ERROR_EXCEPTION}, with the original
	 * exception in its error data. Use whichever the code in front of you
	 * produces.
	 *
	 * Either way:
	 *
	 * - the attempt is counted;
	 * - the job goes back on the queue after {@see get_retry_delay()};
	 * - when {@see get_max_attempts()} is spent, the row is marked `failed` and
	 *   {@see failed()} is called;
	 * - one bad job never stops the rest of the batch.
	 *
	 * A retry re-runs the whole method, so a job that half-succeeded runs its
	 * first half again. Make the job safe to repeat, or check before acting.
	 *
	 * @param array<string, mixed> $payload What `dispatch()` was given.
	 * @return bool|\WP_Error True when the work is done; false or a WP_Error to be retried.
	 */
	abstract public function handle( array $payload ): bool|\WP_Error;

	/**
	 * The queue this job's work goes on.
	 *
	 * A queue is a label that is drained independently. Each queue can have its own
	 * drain interval, for example receipts every five minutes and a nightly report
	 * rebuild.
	 *
	 * Work sharing a queue is drained in dispatch order. Slow work holds up the work
	 * behind it.
	 *
	 * @return string
	 */
	public function queue(): string {
		return Queue::DEFAULT_QUEUE;
	}

	/**
	 * How many times this job may run before it is given up on.
	 *
	 * Counting starts at the first run, so `3` means one attempt and two
	 * retries. `1` never retries.
	 *
	 * The attempt is counted when the job is claimed, so a job that kills its
	 * worker still reaches its limit.
	 *
	 * @return int
	 */
	public function get_max_attempts(): int {
		return 3;
	}

	/**
	 * How long to wait before the next attempt.
	 *
	 * The default doubles each time: one minute, two, four. A job that fails
	 * because another service is down then stops calling it so often. Return 0
	 * to retry at the next drain.
	 *
	 * @param int $attempt How many attempts have been made, including the one that just failed.
	 * @return int Seconds to wait.
	 */
	public function get_retry_delay( int $attempt ): int {
		return \MINUTE_IN_SECONDS * ( 2 ** \max( 0, $attempt - 1 ) );
	}

	/**
	 * React to this job being given up on.
	 *
	 * Called once, after the last attempt has failed and the row is marked
	 * `failed`. The record is already written. For example, notify an admin,
	 * mark the order, or put a notice where a person will see it.
	 *
	 * A throw here is caught and logged, and the row stays as it is.
	 *
	 * The error is always a `WP_Error`, whichever way the job reported failure:
	 *
	 * - A thrown exception gives code {@see Queue::ERROR_EXCEPTION}, with the
	 *   original under the `exception` key of the error data.
	 * - A bare `false` gives code {@see Queue::ERROR_FAILED}.
	 * - A returned `WP_Error` is passed on unchanged, code included.
	 *
	 * @param array<string, mixed> $payload What `dispatch()` was given.
	 * @param \WP_Error            $error   The last failure.
	 * @return void
	 */
	public function failed( array $payload, \WP_Error $error ): void {}

	/**
	 * This job's name, as `dispatch()` takes it.
	 *
	 * Your filename without `.php`: `resources/jobs/send-receipt.php` is
	 * `send-receipt`. Unlike most registered names, it has no plugin slug,
	 * because the queue table already belongs to your plugin.
	 *
	 * @return string
	 */
	final public function get_name(): string {
		return $this->with( Queue::class )->get_name_of( $this );
	}
}
