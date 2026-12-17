<?php

/**
 * Queue API: Queue module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Queue;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Traits\WithFolderWalker;
use Zestry\WPToolkit\Modules\CLI\CLI;
use Zestry\WPToolkit\Modules\DB;
use Zestry\WPToolkit\Modules\Path;

/**
 * Runs work outside the request that asked for it: a durable job queue backed
 * by a table of its own.
 *
 * A jobs directory contains PHP files, one per kind of work. Each file returns
 * a {@see Job} instance, the handler, discovered by filename.
 *
 * The work is a row. `dispatch()` writes the job's name and a payload to the
 * queue table and returns at once. A later process picks up the row and calls
 * `handle()` with that payload.
 *
 * ```
 * // Inside a module, a form handler, a REST route or a webhook.
 * $this->with( Queue::class )->dispatch( 'send-receipt', array( 'order_id' => 42 ) );
 * ```
 *
 * > [!IMPORTANT]
 * > **Nothing in this module runs by itself.** Booting the module only
 * > registers the `wp acme-plugin queue` commands, where `acme-plugin` is your
 * > plugin slug. Call {@see process()} from a schedule or a real crontab.
 *
 * ## Draining the queue
 *
 * `process()` runs the pending jobs. It stops when none are left, or when a
 * budget runs out:
 *
 * - {@see set_batch_size()} limits the number of jobs.
 * - {@see set_time_limit()} limits the seconds.
 * - {@see set_memory_limit_fraction()} limits the memory.
 *
 * It returns what it did, so a caller can tell "nothing left" from "ran out of
 * time".
 *
 * The usual trigger is a [`Schedule`](../cron/schedule.md). This file drains
 * the queue every hour. For a shorter interval, register one with
 * `Cron::add_custom_interval()`:
 *
 * ```
 * // resources/schedules/drain-queue.php
 * use Acme\Plugin\Core\Modules\Cron\Schedule;
 * use Acme\Plugin\Core\Modules\Queue\Queue;
 *
 * return new class() extends Schedule {
 *
 *     public function recurrence(): string {
 *         return 'hourly';
 *     }
 *
 *     public function run(): void {
 *         $this->with( Queue::class )->process();
 *     }
 * };
 * ```
 *
 * The alternatives:
 *
 * - **A real crontab** running `wp acme-plugin queue work`. WP-Cron runs only
 *   when someone visits the site, so on a quiet site a schedule fires late.
 * - **Your own code**, right after dispatching, when the work is short.
 *
 * Two workers running at once need no lock. Overlapping runs divide the queue
 * instead of duplicating it.
 *
 * ## Named queues
 *
 * Every job belongs to a queue, named by {@see Job::queue()} and defaulting to
 * `default`. A queue is a name on the row, so you can drain each name on its
 * own schedule:
 *
 * - `process( 'mail' )` drains one queue.
 * - `process()` drains every queue together.
 *
 * ## Failure
 *
 * A row has one of three statuses: `pending` (waiting), `reserved` (a worker
 * has it) and `failed` (out of attempts).
 *
 * `handle()` returns `true` when the work is done. `false`, a `WP_Error` or a
 * thrown exception asks for a retry. {@see get_error_for()} turns all three
 * into one `WP_Error`.
 *
 * After a failed attempt:
 *
 * - The row goes back to `pending` at once. The next drain runs it once
 *   {@see Job::get_retry_delay()} has passed.
 * - When {@see Job::get_max_attempts()} is reached, the row is marked `failed`
 *   and the error message is recorded.
 * - Then {@see Job::failed()} is called.
 * - Nothing deletes a failed row automatically. `wp acme-plugin queue list
 *   --status=failed` shows it, `wp acme-plugin queue retry` puts it back, and
 *   `purge()` deletes it.
 *
 * **The attempt count goes up when a worker starts the job.** A job that
 * crashes PHP still runs out of attempts instead of looping forever.
 * {@see release_stale_reservations()} reclaims its `reserved` row.
 *
 * ## The table
 *
 * The queue uses one table, `{$wpdb->prefix}{plugin_prefix}_queue`. The
 * migration that `wp zt add queue` writes creates it.
 *
 * Run `wp acme-plugin migrations run` before dispatching anything. Until then,
 * every call that touches the table throws {@see MissingQueueTableException},
 * which names the command to run.
 *
 * Payloads are stored as JSON, so only scalars and arrays work. Put an order
 * id in the payload, not an order object, because the code may change before
 * the job runs. Load the object in `handle()`.
 *
 * @setup
 * Four settings tune a run. All are optional, and the defaults suit a
 * five-minute schedule on ordinary hosting:
 *
 * - {@see set_batch_size()}: 50 jobs.
 * - {@see set_time_limit()}: 20 seconds.
 * - {@see set_memory_limit_fraction()}: 0.9.
 * - {@see set_stale_reservation_timeout()}: five minutes.
 *
 * ```
 * // bootstrap.php
 * return array(
 *     'acme-plugin_loaded' => array(
 *         Queue::class => static function ( Queue $queue ): void {
 *             $queue->set_batch_size( 50 );
 *             $queue->set_time_limit( 20 );
 *         },
 *     ),
 * );
 * ```
 */
class Queue extends Module implements Bootable {

	use WithFolderWalker;

	/**
	 * The plugin-relative directory of job files.
	 */
	const JOBS_ROOT = 'resources/jobs';

	/**
	 * The local name of this module's table, as {@see DB::get_table()} takes
	 * it.
	 *
	 * The migration that creates the table uses this constant. The creating
	 * file and the queries that read the table therefore cannot disagree.
	 */
	const TABLE_NAME = 'queue';

	/**
	 * The queue a job belongs to when {@see Job::queue()} says nothing.
	 */
	const DEFAULT_QUEUE = 'default';

	/**
	 * Waiting to be claimed, once `available_at` has passed.
	 */
	const STATUS_PENDING = 'pending';

	/**
	 * Claimed by a worker that has not yet finished with it.
	 */
	const STATUS_RESERVED = 'reserved';

	/**
	 * Out of attempts. Nothing will run it again until you retry it.
	 */
	const STATUS_FAILED = 'failed';

	/**
	 * The `WP_Error` code for a job that threw rather than returning.
	 *
	 * The original exception is under the `exception` key of the error's data,
	 * and {@see Job::failed()} receives it there.
	 */
	const ERROR_EXCEPTION = 'job_exception';

	/**
	 * The `WP_Error` code for a job that returned a bare `false`.
	 *
	 * The error carries no detail. Return a `WP_Error` of your own to say what
	 * went wrong.
	 */
	const ERROR_FAILED = 'job_failed';

	/**
	 * The `WP_Error` code for a job whose worker died mid-run.
	 *
	 * The worker died without anything catching it, such as a fatal error, a
	 * timeout or a killed process. {@see release_stale_reservations()} writes
	 * this code when it takes the reservation back.
	 */
	const ERROR_INTERRUPTED = 'job_interrupted';

	/**
	 * The job finished, and its row is gone.
	 */
	private const OUTCOME_DONE = 'done';

	/**
	 * The job threw and has been put back for another attempt.
	 */
	private const OUTCOME_RETRY = 'retry';

	/**
	 * The job threw and has no attempts left.
	 */
	private const OUTCOME_FAILED = 'failed';

	/**
	 * Another worker took the row back before this worker finished with it.
	 * That worker decides what happens to the row next.
	 */
	private const OUTCOME_TAKEN = 'taken';

	/**
	 * How many times a claim is re-attempted when another worker wins the row.
	 *
	 * This limits how long a claim retries after losing a race, and does not
	 * limit the queue. Losing every attempt means other workers took that many
	 * rows, so the queue is being drained, not stuck.
	 */
	private const CLAIM_ATTEMPTS = 10;

	/**
	 * Jobs run in one `process()` call before it stops, or 0 for no limit.
	 *
	 * @var int
	 */
	private int $batch_size = 50;

	/**
	 * Seconds `process()` may spend before it stops between jobs.
	 *
	 * @var int
	 */
	private int $time_limit = 20;

	/**
	 * Fraction of PHP's memory limit `process()` may reach before it stops.
	 *
	 * @var float
	 */
	private float $memory_limit_fraction = 0.9;

	/**
	 * Seconds a claimed job is trusted to still be running.
	 *
	 * @var int
	 */
	private int $stale_reservation_timeout = 300;

	/**
	 * Discovered jobs by local name, once the directory has been walked.
	 *
	 * @var array<string, Job>|null
	 */
	private ?array $discovered = null;

	/**
	 * Set how many jobs one `process()` call runs before stopping.
	 *
	 * The batch makes a run end at a predictable point, so one run cannot go on
	 * forever. Pass 0 to drain until the queue is empty or another budget stops
	 * it. The default is 50.
	 *
	 * @param int $jobs Jobs per run; 0 for no limit.
	 * @return void
	 */
	public function set_batch_size( int $jobs ): void {
		$this->batch_size = \max( 0, $jobs );
	}

	/**
	 * Set how long one `process()` call may spend before stopping.
	 *
	 * - The check runs between jobs, never during one, because there is no safe
	 *   point to interrupt a job.
	 * - The default is 20 seconds, well under a typical PHP time limit.
	 * - On the web, the limit is never more than 80% of PHP's
	 *   `max_execution_time`. In WP-CLI your value applies as set.
	 *
	 * @param int $seconds Seconds per run; 0 for no limit.
	 * @return void
	 */
	public function set_time_limit( int $seconds ): void {
		$this->time_limit = \max( 0, $seconds );
	}

	/**
	 * Set the share of PHP's memory limit a run may reach before stopping.
	 *
	 * The check runs between jobs. A worker that exhausts memory is killed
	 * mid-job:
	 *
	 * - the kill costs an attempt;
	 * - it leaves a reserved row for {@see release_stale_reservations()} to clean up.
	 *
	 * Stopping short is cheaper.
	 *
	 * @param float $fraction Between 0 and 1; 0.9 unless you change it.
	 * @return void
	 * @throws \InvalidArgumentException When the fraction is not between 0 and 1.
	 */
	public function set_memory_limit_fraction( float $fraction ): void {
		if ( $fraction <= 0 || $fraction > 1 ) {
			throw new \InvalidArgumentException(
				\sprintf( 'The memory limit fraction must be greater than 0 and at most 1. Got: %s', \esc_html( $fraction ) )
			);
		}

		$this->memory_limit_fraction = $fraction;
	}

	/**
	 * Set how long a claimed job is trusted to still be running.
	 *
	 * A worker that dies uncaught leaves its row `reserved` forever. After this
	 * long, {@see release_stale_reservations()} takes the row back.
	 *
	 * Make it longer than your slowest job. Reclaiming a job that is still
	 * running lets a second worker run it at the same time.
	 *
	 * @param int $seconds Seconds; five minutes unless you change it.
	 * @return void
	 */
	public function set_stale_reservation_timeout( int $seconds ): void {
		$this->stale_reservation_timeout = \max( 1, $seconds );
	}

	/**
	 * Put a job on its queue, to run the next time that queue is drained.
	 *
	 * The name is the job file's name without `.php`:
	 * `resources/jobs/send-receipt.php` is `send-receipt`. The method resolves
	 * it at once, so a typo fails at the call that made it. It returns the new
	 * row's id, which {@see cancel()} takes.
	 *
	 * @param string               $job     The job file's name without `.php`.
	 * @param array<string, mixed> $payload What `handle()` is given. Must be JSON-encodable.
	 * @param int                  $delay   Seconds to wait before it may run.
	 * @return int The queued row's id.
	 * @throws \InvalidArgumentException When no job file matches, or the payload will not encode.
	 * @throws MissingQueueTableException When the queue table does not exist.
	 * @throws DiscoveryException When the job file returns something other than a Job.
	 * @throws \RuntimeException When the row could not be inserted.
	 */
	public function dispatch( string $job, array $payload = array(), int $delay = 0 ): int {
		return $this->dispatch_at( $job, $payload, \time() + \max( 0, $delay ) );
	}

	/**
	 * Put a job on its queue, to run no earlier than a given moment.
	 *
	 * It works like {@see dispatch()} with a delay, for when you have the time
	 * and not the interval. A timestamp already past means "as soon as the
	 * queue is next drained", because nothing here runs a job itself.
	 *
	 * @param string               $job       The job file's name without `.php`.
	 * @param array<string, mixed> $payload   What `handle()` is given. Must be JSON-encodable.
	 * @param int                  $timestamp Unix timestamp before which it will not run.
	 * @return int The queued row's id.
	 * @throws \InvalidArgumentException When no job file matches, or the payload will not encode.
	 * @throws MissingQueueTableException When the queue table does not exist.
	 * @throws DiscoveryException When the job file returns something other than a Job.
	 * @throws \RuntimeException When the row could not be inserted.
	 */
	public function dispatch_at( string $job, array $payload, int $timestamp ): int {
		$instance = $this->get_job( $job );
		$encoded  = \wp_json_encode( $payload );

		if ( false === $encoded ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'The payload for job "%s" could not be encoded as JSON: %s. Put an id in it'
						. ' and load the object in handle().',
					\esc_html( $job ),
					\esc_html( \json_last_error_msg() )
				)
			);
		}

		$wpdb = $this->get_wpdb();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->insert(
			$this->get_table(),
			array(
				'queue'        => $instance->queue(),
				'job'          => $job,
				'payload'      => $encoded,
				'status'       => self::STATUS_PENDING,
				'attempts'     => 0,
				'available_at' => \gmdate( 'Y-m-d H:i:s', $timestamp ),
				'created_at'   => \gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		if ( false === $inserted ) {
			throw new \RuntimeException(
				\sprintf(
					'Could not queue job "%s". %s',
					\esc_html( $job ),
					'' !== $wpdb->last_error ? 'MySQL said: ' . \esc_html( $wpdb->last_error ) : 'MySQL reported no error.'
				)
			);
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Claim and run queued jobs until the queue is empty or a budget runs out.
	 *
	 * Pass a queue name to drain only that queue, or nothing to drain every
	 * queue. The method reclaims abandoned reservations first, so a worker that
	 * died needs one call to `process()` to recover.
	 *
	 * A `handle()` that throws is caught, retried or failed, and the run
	 * continues. It throws only for a queue problem, such as a missing table or
	 * a job file returning the wrong type.
	 *
	 * The result counts attempts, not rows:
	 *
	 * - `processed` counts jobs that finished;
	 * - `retried` counts jobs put back, and counts them again when they next run;
	 * - `failed` counts terminal failures only.
	 *
	 * The `stopped` key says why the run ended: `empty` (nothing left to
	 * claim), `batch`, `time` or `memory`. Any value but `empty` means more
	 * work is waiting.
	 *
	 * @param string|null $queue The queue to drain, or null for every queue.
	 * @return array{processed: int, retried: int, failed: int, released: int, stopped: string} Counts of `processed`, `retried`, `failed` and `released` rows, and `stopped`, the reason the run ended.
	 * @throws MissingQueueTableException When the queue table does not exist.
	 * @throws DiscoveryException When a job file returns something other than a Job.
	 */
	public function process( ?string $queue = null ): array {
		$released  = $this->release_stale_reservations( $queue );
		$started   = \microtime( true );
		$processed = 0;
		$retried   = 0;
		$failed    = 0;
		$stopped   = 'empty';

		while ( true ) {
			// Attempts, not rows: a job retried with no delay is claimable again
			// immediately, and counting only completions would let one such job
			// hold a worker for as long as it keeps throwing.
			if ( 0 !== $this->batch_size && $processed + $retried + $failed >= $this->batch_size ) {
				$stopped = 'batch';
				break;
			}

			if ( $this->is_out_of_time( $started ) ) {
				$stopped = 'time';
				break;
			}

			if ( $this->is_out_of_memory() ) {
				$stopped = 'memory';
				break;
			}

			$claimed = $this->claim_next( $queue );

			if ( null === $claimed ) {
				break;
			}

			$outcome = $this->run_claimed( $claimed );

			if ( self::OUTCOME_DONE === $outcome ) {
				++$processed;

				continue;
			}

			if ( self::OUTCOME_RETRY === $outcome ) {
				++$retried;

				continue;
			}

			if ( self::OUTCOME_TAKEN === $outcome ) {
				continue;
			}

			++$failed;
		}

		return array(
			'processed' => $processed,
			'retried'   => $retried,
			'failed'    => $failed,
			'released'  => $released,
			'stopped'   => $stopped,
		);
	}

	/**
	 * Take back every job claimed by a worker that never finished with it.
	 *
	 * {@see process()} calls this before it claims anything. It is public so
	 * you can put back a row stuck `reserved` without waiting for the next
	 * drain.
	 *
	 * A reclaimed job goes back to `pending`. Its attempt was already counted,
	 * so a job that kills the process every time reaches `failed` after
	 * {@see Job::get_max_attempts()}.
	 *
	 * @param string|null $queue The queue to reclaim within, or null for every queue.
	 * @return int How many reservations were taken back.
	 * @throws MissingQueueTableException When the queue table does not exist.
	 * @throws DiscoveryException When a job file returns something other than a Job.
	 */
	public function release_stale_reservations( ?string $queue = null ): int {
		$cutoff = \gmdate( 'Y-m-d H:i:s', \time() - $this->stale_reservation_timeout );
		$wpdb   = $this->get_wpdb();

		$sql    = 'SELECT id, job, payload, attempts FROM %i WHERE status = %s AND reserved_at < %s';
		$params = array( $this->get_table(), self::STATUS_RESERVED, $cutoff );

		if ( null !== $queue ) {
			$sql     .= ' AND queue = %s';
			$params[] = $queue;
		}

		// $sql is built above from literals and placeholders only; every value is in $params.
		// Plugin Check cannot follow a query built over several lines, so its sniff is named too.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

		if ( ! \is_array( $rows ) || array() === $rows ) {
			return 0;
		}

		$released = 0;

		foreach ( $rows as $row ) {
			$outcome = $this->give_up_or_retry(
				$row,
				new \WP_Error(
					self::ERROR_INTERRUPTED,
					\sprintf(
						'The worker that claimed this job did not finish within %d seconds. It was most likely'
							. ' interrupted by a fatal error or a timeout.',
						$this->stale_reservation_timeout
					)
				)
			);

			// Another drain releasing the same rows got there first.
			if ( self::OUTCOME_TAKEN !== $outcome ) {
				++$released;
			}
		}

		return $released;
	}

	/**
	 * Remove a queued job that has not been claimed yet.
	 *
	 * Only a `pending` row can be cancelled. A claimed row is already running,
	 * and deleting it from under its worker would not stop it.
	 *
	 * @param int $id The row id {@see dispatch()} returned.
	 * @return bool True when a pending row was found and deleted.
	 * @throws MissingQueueTableException When the queue table does not exist.
	 */
	public function cancel( int $id ): bool {
		$wpdb = $this->get_wpdb();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete(
			$this->get_table(),
			array(
				'id'     => $id,
				'status' => self::STATUS_PENDING,
			),
			array( '%d', '%s' )
		);

		return 1 === (int) $deleted;
	}

	/**
	 * Put failed jobs back on their queue.
	 *
	 * Their attempt count is reset, so a retried job gets the same number of
	 * attempts it started with. Pass an id to retry one, a queue to retry that
	 * queue's failures, or neither to retry all of them.
	 *
	 * @param int|null    $id    One row to retry, or null for every failure.
	 * @param string|null $queue Restrict to one queue. Ignored when $id is given.
	 * @return int How many rows went back to pending.
	 * @throws MissingQueueTableException When the queue table does not exist.
	 */
	public function retry( ?int $id = null, ?string $queue = null ): int {
		$wpdb = $this->get_wpdb();
		$now  = \gmdate( 'Y-m-d H:i:s' );

		$sql    = 'UPDATE %i SET status = %s, attempts = 0, available_at = %s, reserved_at = NULL, last_error = NULL'
			. ' WHERE status = %s';
		$params = array( $this->get_table(), self::STATUS_PENDING, $now, self::STATUS_FAILED );

		if ( null !== $id ) {
			$sql     .= ' AND id = %d';
			$params[] = $id;
		} elseif ( null !== $queue ) {
			$sql     .= ' AND queue = %s';
			$params[] = $queue;
		}

		// $sql is built above from literals and placeholders only; every value is in $params.
		// Plugin Check cannot follow a query built over several lines, so its sniff is named too.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (int) $wpdb->query( $wpdb->prepare( $sql, $params ) );
	}

	/**
	 * Delete every row with a given status.
	 *
	 * You must pass a status, so you cannot wipe the table by accident. Use it to
	 * clear failures you have dealt with, or pending work that a release made
	 * meaningless. `reserved` is accepted too, but those rows may be running, so
	 * avoid it.
	 *
	 * @param string      $status One of the `STATUS_*` constants.
	 * @param string|null $queue  Restrict to one queue, or null for every queue.
	 * @return int How many rows were deleted.
	 * @throws \InvalidArgumentException When the status is not one this module uses.
	 * @throws MissingQueueTableException When the queue table does not exist.
	 */
	public function purge( string $status, ?string $queue = null ): int {
		$this->assert_known_status( $status );

		$wpdb = $this->get_wpdb();

		$sql    = 'DELETE FROM %i WHERE status = %s';
		$params = array( $this->get_table(), $status );

		if ( null !== $queue ) {
			$sql     .= ' AND queue = %s';
			$params[] = $queue;
		}

		// $sql is built above from literals and placeholders only; every value is in $params.
		// Plugin Check cannot follow a query built over several lines, so its sniff is named too.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (int) $wpdb->query( $wpdb->prepare( $sql, $params ) );
	}

	/**
	 * How many rows a queue holds, by status.
	 *
	 * The return holds every status this module uses, zeroes included. A caller
	 * never has to check a key before reading it.
	 *
	 * @param string|null $queue Restrict to one queue, or null for every queue.
	 * @return array<string, int> Status => row count.
	 * @throws MissingQueueTableException When the queue table does not exist.
	 */
	public function get_counts( ?string $queue = null ): array {
		$wpdb = $this->get_wpdb();

		$sql    = 'SELECT status, COUNT(*) AS total FROM %i';
		$params = array( $this->get_table() );

		if ( null !== $queue ) {
			$sql     .= ' WHERE queue = %s';
			$params[] = $queue;
		}

		$sql .= ' GROUP BY status';

		// $sql is built above from literals and placeholders only; every value is in $params.
		// Plugin Check cannot follow a query built over several lines, so its sniff is named too.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

		$counts = \array_fill_keys( self::get_statuses(), 0 );

		foreach ( \is_array( $rows ) ? $rows : array() as $row ) {
			$counts[ (string) $row['status'] ] = (int) $row['total'];
		}

		return $counts;
	}

	/**
	 * Read queued rows, newest first.
	 *
	 * The payload comes back decoded. The method only reads and runs no job.
	 * For example, an admin screen or a Site Health check can call it.
	 *
	 * @param string|null $status Restrict to one status, or null for every status.
	 * @param string|null $queue  Restrict to one queue, or null for every queue.
	 * @param int         $limit  How many rows at most.
	 * @return array<int, array{id: int, queue: string, job: string, payload: array<string, mixed>, status: string, attempts: int, available_at: string, reserved_at: string|null, created_at: string, last_error: string|null}>
	 * @throws \InvalidArgumentException When the status is not one this module uses.
	 * @throws MissingQueueTableException When the queue table does not exist.
	 */
	public function get_rows( ?string $status = null, ?string $queue = null, int $limit = 100 ): array {
		if ( null !== $status ) {
			$this->assert_known_status( $status );
		}

		$wpdb = $this->get_wpdb();

		$sql    = 'SELECT * FROM %i WHERE 1 = 1';
		$params = array( $this->get_table() );

		if ( null !== $status ) {
			$sql     .= ' AND status = %s';
			$params[] = $status;
		}

		if ( null !== $queue ) {
			$sql     .= ' AND queue = %s';
			$params[] = $queue;
		}

		$sql     .= ' ORDER BY id DESC LIMIT %d';
		$params[] = \max( 1, $limit );

		// $sql is built above from literals and placeholders only; every value is in $params.
		// Plugin Check cannot follow a query built over several lines, so its sniff is named too.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

		return \array_map( array( $this, 'hydrate_row' ), \is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Every queue name the discovered jobs put work on.
	 *
	 * Read from the job files and not from the table, so a queue that is
	 * currently empty is still listed. A schedule can pass these names to
	 * `process()`.
	 *
	 * @return string[] Queue names, in alphabetical order.
	 * @throws DiscoveryException When a job file returns something other than a Job.
	 */
	public function get_queues(): array {
		$queues = array();

		foreach ( $this->get_discovered_jobs() as $instance ) {
			$queues[ $instance->queue() ] = true;
		}

		$names = \array_keys( $queues );
		\sort( $names );

		return $names;
	}

	/**
	 * Return every job name with work waiting that nothing on disk can run.
	 *
	 * A job's identity is its filename. Deleting or renaming a job file
	 * abandons every row dispatched under the old name. A worker claims only
	 * work it has a handler for, so those rows wait, and this method reports
	 * them.
	 *
	 * A job switched off with `is_enabled()` is reported too. The method only
	 * reports: restore the file, or {@see purge()} the rows.
	 *
	 * @return array<string, int> Job name => rows waiting, most first.
	 * @throws MissingQueueTableException When the queue table does not exist.
	 * @throws DiscoveryException When a job file returns something other than a Job.
	 */
	public function get_orphaned_jobs(): array {
		$wpdb     = $this->get_wpdb();
		$runnable = \array_keys( $this->get_discovered_jobs() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT job, COUNT(*) AS total FROM %i WHERE status = %s GROUP BY job',
				$this->get_table(),
				self::STATUS_PENDING
			),
			ARRAY_A
		);

		$orphaned = array();

		foreach ( \is_array( $rows ) ? $rows : array() as $row ) {
			$job = (string) $row['job'];

			if ( \in_array( $job, $runnable, true ) ) {
				continue;
			}

			$orphaned[ $job ] = (int) $row['total'];
		}

		\arsort( $orphaned );

		return $orphaned;
	}

	/**
	 * Every job file, wired and ready to run, keyed by its local name.
	 *
	 * A job whose `is_enabled()` returns false is not here, which is what keeps
	 * its rows unclaimed.
	 *
	 * @return array<string, Job> Wired instances keyed by local job name.
	 * @throws DiscoveryException When a job file returns something other than a Job.
	 */
	public function get_discovered_jobs(): array {
		if ( null !== $this->discovered ) {
			return $this->discovered;
		}

		$root_dir = $this->with( Path::class )->get_plugin_path( self::JOBS_ROOT );

		if ( ! \is_dir( $root_dir ) ) {
			// Absent: this plugin has none of these yet, which is not an error.
			$this->discovered = array();

			return $this->discovered;
		}

		$instances = array();

		foreach ( $this->walk_folder( $root_dir, array( 'php' ), 1 ) as $file ) {
			$name     = \basename( $file, '.php' );
			$instance = $this->wire_job_file( $root_dir . '/' . $file );

			// Wire first, so is_enabled() can reach a module with `with()`. A job
			// switched off is never claimed, and rows dispatched under its name wait.
			// get_orphaned_jobs() reports them.
			if ( ! $instance->is_enabled() ) {
				continue;
			}

			$instances[ $name ] = $instance;
		}

		$this->discovered = $instances;

		return $this->discovered;
	}

	/**
	 * This job's name, from the file it was discovered in.
	 *
	 * @param Job $job The instance to look up.
	 * @return string The local job name {@see dispatch()} takes.
	 * @throws \InvalidArgumentException When the instance was not discovered by this module.
	 * @throws DiscoveryException When a job file returns something other than a Job.
	 */
	public function get_name_of( Job $job ): string {
		$name = \array_search( $job, $this->get_discovered_jobs(), true );

		if ( false === $name ) {
			throw new \InvalidArgumentException(
				\sprintf( 'The given %s instance was not discovered by this Queue module.', Job::class )
			);
		}

		return (string) $name;
	}

	/**
	 * Return the full table name, and throw when the table does not exist.
	 *
	 * @return string The full `{$wpdb->prefix}{plugin_prefix}_queue` table name.
	 * @throws MissingQueueTableException When the table does not exist.
	 */
	public function get_table(): string {
		$db = $this->with( DB::class );

		if ( ! $db->table_exists( self::TABLE_NAME ) ) {
			throw MissingQueueTableException::for_table( \esc_html( $db->get_table( self::TABLE_NAME ) ), \esc_html( $this->get_plugin()->get_slug() ) );
		}

		return $db->get_table( self::TABLE_NAME );
	}

	/**
	 * Register the queue commands, and nothing else.
	 *
	 * The module never decides when the queue is drained. Registration goes
	 * through CLI's `static` entry point, which needs no CLI instance. A plugin
	 * that uses the queue without file-based commands never builds the CLI
	 * module.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		if ( $this->get_plugin()->is_wp_cli() ) {
			CLI::register_command_for( $this->get_plugin(), 'queue work', new WorkQueueCommand() );
			CLI::register_command_for( $this->get_plugin(), 'queue list', new ListQueueCommand() );
			CLI::register_command_for( $this->get_plugin(), 'queue retry', new RetryQueueCommand() );
		}
	}

	/**
	 * Whether this run has spent its time budget.
	 *
	 * The limit is 80% of PHP's own `max_execution_time` when there is one. A
	 * run configured generously for WP-CLI, which has no limit, still stops
	 * before the web server kills it mid-job.
	 *
	 * @param float $started The `microtime( true )` the run began at.
	 * @return bool
	 */
	private function is_out_of_time( float $started ): bool {
		if ( 0 === $this->time_limit ) {
			return false;
		}

		$limit     = $this->time_limit;
		$execution = (int) \ini_get( 'max_execution_time' );

		if ( $execution > 0 ) {
			$limit = \min( $limit, (int) \floor( $execution * 0.8 ) );
		}

		return ( \microtime( true ) - $started ) >= \max( 1, $limit );
	}

	/**
	 * Whether this run is close enough to PHP's memory limit to stop.
	 *
	 * @return bool
	 */
	private function is_out_of_memory(): bool {
		$limit = \wp_convert_hr_to_bytes( (string) \ini_get( 'memory_limit' ) );

		if ( $limit <= 0 ) {
			return false;
		}

		return \memory_get_usage( true ) >= $limit * $this->memory_limit_fraction;
	}

	/**
	 * Claim the next runnable job, or null when there is nothing to claim.
	 *
	 * Claiming takes two statements:
	 *
	 * - The first reads a row.
	 * - The second updates it, with the row's previous status in the `WHERE`.
	 *
	 * Only one worker's update can match. The losing worker goes round for the
	 * next row, so no job runs twice.
	 *
	 * Only jobs with a handler on disk are considered. A deploy that briefly
	 * removes a job file does not use up that job's attempts.
	 *
	 * @param string|null $queue The queue to claim within, or null for every queue.
	 * @return array<string, mixed>|null The claimed row, with its attempt already counted.
	 * @throws MissingQueueTableException When the queue table does not exist.
	 * @throws DiscoveryException When a job file returns something other than a Job.
	 */
	private function claim_next( ?string $queue ): ?array {
		$runnable = \array_keys( $this->get_discovered_jobs() );

		if ( array() === $runnable ) {
			return null;
		}

		$wpdb  = $this->get_wpdb();
		$table = $this->get_table();

		// phpcs:ignore Generic.CodeAnalysis.ForLoopWithTestFunctionCall
		for ( $attempt = 0; $attempt < self::CLAIM_ATTEMPTS; $attempt++ ) {
			$now          = \gmdate( 'Y-m-d H:i:s' );
			$placeholders = \implode( ', ', \array_fill( 0, \count( $runnable ), '%s' ) );

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$sql    = 'SELECT id, job, payload, attempts, available_at FROM %i WHERE status = %s AND available_at <= %s'
				. ' AND job IN (' . $placeholders . ')';
			$params = \array_merge( array( $table, self::STATUS_PENDING, $now ), $runnable );

			if ( null !== $queue ) {
				$sql     .= ' AND queue = %s';
				$params[] = $queue;
			}

			$sql .= ' ORDER BY available_at ASC, id ASC LIMIT 1';

			// $sql is built above from literals and placeholders only, one %s per runnable job;
			// every value is in $params. Plugin Check cannot follow a query built over several
			// lines, so its sniff is named too.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$row = $wpdb->get_row( $wpdb->prepare( $sql, $params ), ARRAY_A );

			if ( ! \is_array( $row ) ) {
				return null;
			}

			// The WHERE is the whole claim: it matches only the row as it was read.
			// Another worker may claim it, fail it and put it back in between.
			// The attempts and the time then differ, and this UPDATE matches nothing.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$claimed = $wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET status = %s, reserved_at = %s, attempts = attempts + 1'
						. ' WHERE id = %d AND status = %s AND attempts = %d AND available_at = %s',
					$table,
					self::STATUS_RESERVED,
					$now,
					(int) $row['id'],
					self::STATUS_PENDING,
					(int) $row['attempts'],
					(string) $row['available_at']
				)
			);

			if ( 1 === (int) $claimed ) {
				// Counted here, not after handle() returns, so work that kills
				// the process still spends an attempt.
				$row['attempts'] = (int) $row['attempts'] + 1;

				return $row;
			}
		}

		return null;
	}

	/**
	 * Run one claimed row, and dispose of it according to how it went.
	 *
	 * @param array<string, mixed> $row The claimed row.
	 * @return string One of the `OUTCOME_*` constants.
	 * @throws MissingQueueTableException When the queue table does not exist.
	 * @throws DiscoveryException When a job file returns something other than a Job.
	 */
	private function run_claimed( array $row ): string {
		$wpdb = $this->get_wpdb();

		try {
			$result = $this->get_job( (string) $row['job'] )->handle( $this->decode_payload( $row ) );
		} catch ( \Throwable $exception ) {
			return $this->give_up_or_retry( $row, self::get_error_for( $exception ) );
		}

		// Only true means done. `false` and a returned WP_Error mean the same as a
		// thrown exception: try again. They take the same path.
		if ( true !== $result ) {
			return $this->give_up_or_retry( $row, self::get_error_for( $result ) );
		}

		// Delete the row of a completed job, so the table holds only unfinished jobs.
		// The status and attempts conditions delete it only while this worker still
		// holds the claim. A row taken back as stale belongs to another run, or is
		// already recorded as failed, and this worker leaves it.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete(
			$this->get_table(),
			array(
				'id'       => (int) $row['id'],
				'status'   => self::STATUS_RESERVED,
				'attempts' => (int) $row['attempts'],
			),
			array( '%d', '%s', '%d' )
		);

		return 1 === (int) $deleted ? self::OUTCOME_DONE : self::OUTCOME_TAKEN;
	}

	/**
	 * Fail a job for good, or put it back for another attempt.
	 *
	 * The row is written only while it is still this worker's claim. That means
	 * status `reserved` at the attempt count the claim gave. Without that
	 * condition:
	 *
	 * - two drains could release one stale row;
	 * - a worker could finish after its row was taken back.
	 *
	 * In both cases `failed()` would run twice.
	 *
	 * @param array<string, mixed> $row   The claimed row, with its attempt counted.
	 * @param \WP_Error            $error What went wrong.
	 * @return string OUTCOME_RETRY when it goes back on the queue, OUTCOME_FAILED when it does not, OUTCOME_TAKEN when the row is no longer this worker's.
	 * @throws MissingQueueTableException When the queue table does not exist.
	 * @throws DiscoveryException When a job file returns something other than a Job.
	 */
	private function give_up_or_retry( array $row, \WP_Error $error ): string {
		$wpdb     = $this->get_wpdb();
		$id       = (int) $row['id'];
		$name     = (string) $row['job'];
		$attempts = (int) $row['attempts'];
		$instance = $this->get_discovered_jobs()[ $name ] ?? null;

		// A job with no handler has no retry setting, and its row was claimed before
		// the file went away. It gets one attempt.
		$max_attempts = null === $instance ? 1 : $instance->get_max_attempts();
		$held         = array(
			'id'       => $id,
			'status'   => self::STATUS_RESERVED,
			'attempts' => $attempts,
		);

		if ( $attempts < $max_attempts ) {
			$delay = null === $instance ? \MINUTE_IN_SECONDS : $instance->get_retry_delay( $attempts );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$updated = $wpdb->update(
				$this->get_table(),
				array(
					'status'       => self::STATUS_PENDING,
					'reserved_at'  => null,
					'available_at' => \gmdate( 'Y-m-d H:i:s', \time() + \max( 0, $delay ) ),
					'last_error'   => $error->get_error_message(),
				),
				$held,
				array( '%s', '%s', '%s', '%s' ),
				array( '%d', '%s', '%d' )
			);

			return 1 === (int) $updated ? self::OUTCOME_RETRY : self::OUTCOME_TAKEN;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$this->get_table(),
			array(
				'status'      => self::STATUS_FAILED,
				'reserved_at' => null,
				'last_error'  => $error->get_error_message(),
			),
			$held,
			array( '%s', '%s', '%s' ),
			array( '%d', '%s', '%d' )
		);

		if ( 1 !== (int) $updated ) {
			return self::OUTCOME_TAKEN;
		}

		$this->report_failure( $name, $id, $error );

		if ( null === $instance ) {
			return self::OUTCOME_FAILED;
		}

		try {
			$instance->failed( $this->decode_payload( $row ), $error );
		} catch ( \Throwable $from_handler ) {
			// The job has already been recorded as failed. A failed() that
			// throws as well must not take the rest of the batch with it.
			$this->report_failure( $name, $id, self::get_error_for( $from_handler ) );
		}

		return self::OUTCOME_FAILED;
	}

	/**
	 * Report a job that has run out of attempts, without depending on a logger.
	 *
	 * The method fires the plugin's `{slug}_log` action. With nothing
	 * listening, the message goes to `error_log()`, because a queue that fails
	 * silently is the worst outcome. It uses the action and not the Log module,
	 * so it works in a plugin that never added one.
	 *
	 * @param string    $job   The job's local name.
	 * @param int       $id    The queued row's id.
	 * @param \WP_Error $error What went wrong.
	 * @return void
	 */
	private function report_failure( string $job, int $id, \WP_Error $error ): void {
		$hook    = $this->get_plugin()->get_namespaced_name( 'log' );
		$message = \sprintf( 'Queued job "%s" (#%d) failed: %s', $job, $id, $error->get_error_message() );

		if ( ! \has_action( $hook ) ) {
			// A line break in the message would start a line of its own.
			\error_log( \addcslashes( $message, "\0..\37\177" ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log

			return;
		}

		\do_action(
			$hook, // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- prefixed with the plugin slug at runtime.
			'error',
			$message,
			array(
				'job'  => $job,
				'id'   => $id,
				'code' => $error->get_error_code(),
			)
		);
	}

	/**
	 * A stored payload, back as the array it was dispatched as.
	 *
	 * A payload that will not decode is a failure, not an empty array. Passing
	 * `handle()` an empty array would run the job with a payload that was never
	 * dispatched. That is worse than not running it.
	 *
	 * @param array<string, mixed> $row The queued row.
	 * @return array<string, mixed>
	 * @throws \RuntimeException When the stored payload is not decodable JSON.
	 */
	private function decode_payload( array $row ): array {
		$decoded = \json_decode( (string) $row['payload'], true );

		if ( ! \is_array( $decoded ) ) {
			throw new \RuntimeException(
				\sprintf(
					'The stored payload for job "%s" (#%d) is not valid JSON: %s',
					\esc_html( (string) $row['job'] ),
					(int) $row['id'],
					\esc_html( \json_last_error_msg() )
				)
			);
		}

		return $decoded;
	}

	/**
	 * One database row, with its columns typed and its payload decoded.
	 *
	 * @param array<string, mixed> $row A raw row.
	 * @return array{id: int, queue: string, job: string, payload: array<string, mixed>, status: string, attempts: int, available_at: string, reserved_at: string|null, created_at: string, last_error: string|null}
	 */
	private function hydrate_row( array $row ): array {
		$payload = \json_decode( (string) $row['payload'], true );

		return array(
			'id'           => (int) $row['id'],
			'queue'        => (string) $row['queue'],
			'job'          => (string) $row['job'],
			// Reporting, not running: a payload too broken to decode still has
			// a row worth showing, and decode_payload() is what refuses to run it.
			'payload'      => \is_array( $payload ) ? $payload : array(),
			'status'       => (string) $row['status'],
			'attempts'     => (int) $row['attempts'],
			'available_at' => (string) $row['available_at'],
			'reserved_at'  => null === $row['reserved_at'] ? null : (string) $row['reserved_at'],
			'created_at'   => (string) $row['created_at'],
			'last_error'   => null === $row['last_error'] ? null : (string) $row['last_error'],
		);
	}

	/**
	 * One discovered job by name.
	 *
	 * @param string $name The job's local name.
	 * @return Job The wired instance.
	 * @throws \InvalidArgumentException When no enabled job file matches the name.
	 * @throws DiscoveryException When a job file returns something other than a Job.
	 */
	private function get_job( string $name ): Job {
		$jobs = $this->get_discovered_jobs();

		if ( ! isset( $jobs[ $name ] ) ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'No job found for "%s". Expected %s to return a %s, and its is_enabled() to be true.',
					\esc_html( $name ),
					\esc_html( $this->with( Path::class )->get_plugin_path( self::JOBS_ROOT ) . '/' . $name . '.php' ),
					Job::class
				)
			);
		}

		return $jobs[ $name ];
	}

	/**
	 * Require a job file and wire the instance it returns.
	 *
	 * @param string $file Absolute path to the job file.
	 * @return Job
	 * @throws DiscoveryException When the file does not return a Job instance.
	 */
	private function wire_job_file( string $file ): Job {
		/** @var Job $instance */
		$instance = require $file;

		if ( ! $instance instanceof Job ) {
			throw new DiscoveryException(
				\sprintf(
					'The file "%s" must return an instance of %s. Got: %s',
					\esc_html( $file ),
					Job::class,
					\is_object( $instance ) ? \esc_html( $instance::class ) : \esc_html( \gettype( $instance ) )
				)
			);
		}

		$this->get_plugin()->wire( $instance );

		return $instance;
	}

	/**
	 * Refuse a status this module does not use.
	 *
	 * @param string $status The status to check.
	 * @return void
	 * @throws \InvalidArgumentException When the status is not one of the STATUS_* constants.
	 */
	private function assert_known_status( string $status ): void {
		if ( \in_array( $status, self::get_statuses(), true ) ) {
			return;
		}

		throw new \InvalidArgumentException(
			\sprintf(
				'Unknown queue status "%s". Use one of: %s.',
				\esc_html( $status ),
				\esc_html( \implode( ', ', self::get_statuses() ) )
			)
		);
	}

	/**
	 * Return WordPress's `$wpdb` through the DB module.
	 *
	 * @return \wpdb
	 */
	private function get_wpdb(): \wpdb {
		return $this->with( DB::class )->get_wpdb();
	}

	/**
	 * Return one `WP_Error` for however a job reported failure.
	 *
	 * A thrown exception, a returned `WP_Error` and a bare `false` all mean:
	 * try again. This method turns them into one type before anything acts on
	 * them.
	 *
	 * The result is the same for all three:
	 *
	 * - {@see Job::failed()} branches on a code;
	 * - `last_error` is filled the same way.
	 *
	 * A thrown exception keeps everything. It goes under the `exception` key of
	 * the error's data, so the stack trace is still there.
	 *
	 * @param \Throwable|\WP_Error|bool $failure What the job threw or returned. Only `false` ever reaches here.
	 * @return \WP_Error
	 */
	public static function get_error_for( \Throwable|\WP_Error|bool $failure ): \WP_Error {
		if ( $failure instanceof \WP_Error ) {
			return $failure;
		}

		if ( $failure instanceof \Throwable ) {
			return new \WP_Error(
				self::ERROR_EXCEPTION,
				$failure->getMessage(),
				array( 'exception' => $failure )
			);
		}

		return new \WP_Error( self::ERROR_FAILED, 'The job returned false.' );
	}

	/**
	 * Every status a queued row can hold.
	 *
	 * @return string[]
	 */
	public static function get_statuses(): array {
		return array( self::STATUS_PENDING, self::STATUS_RESERVED, self::STATUS_FAILED );
	}
}
