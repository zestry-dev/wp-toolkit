<?php

/**
 * Queue API: `wp {slug} queue work` command
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Queue;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Modules\CLI\Command;

/**
 * WP-CLI command: drain queued jobs.
 *
 * {@see Queue::on_boot()} registers this command through
 * {@see \Zestry\WPToolkit\Modules\CLI\CLI::register_command_for()}. It is not
 * discovered from a file in your `resources/commands/` directory. The command
 * exists as soon as you add the Queue module, with nothing to generate or
 * maintain.
 */
class WorkQueueCommand extends Command {

	/**
	 * Claim and run queued jobs until the queue is empty or a budget runs out.
	 *
	 * One invocation is one batch. The command reports why it stopped, and
	 * `empty` is the only reason that means nothing more is waiting. A crontab
	 * can run it, so draining does not depend on WP-Cron.
	 *
	 * Running two of these at once is safe. Each job is claimed with a
	 * conditional update on its own row. A second worker takes the next job,
	 * never the same one.
	 *
	 * ## OPTIONS
	 *
	 * [--queue=<queue>]
	 * : Drain only this queue. Defaults to draining every queue together, which
	 * is right until one kind of work starts holding up another.
	 *
	 * [--batch=<jobs>]
	 * : Run at most this many jobs. This overrides the module's configured batch
	 * size. 0 drains until the queue is empty or another budget stops it.
	 *
	 * [--max-seconds=<seconds>]
	 * : Spend at most this long, overriding the module's configured time limit.
	 * Checked between jobs, so a single long job is never interrupted. Still
	 * held to 80% of PHP's own max_execution_time when there is one.
	 *
	 * ## EXAMPLES
	 *
	 *     # Drain every queue once, under the configured budgets.
	 *     $ wp acme-plugin queue work
	 *     Success: Ran 12 jobs. Queue empty.
	 *
	 *     # Drain one queue, from a crontab that runs every minute.
	 *     $ wp acme-plugin queue work --queue=mail --max-seconds=50
	 *     Success: Ran 40 jobs, 1 failed for good. Stopped on the time limit, with more waiting.
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		$queue = \WP_CLI\Utils\get_flag_value( $assoc_args, 'queue', null );
		$batch = \WP_CLI\Utils\get_flag_value( $assoc_args, 'batch', null );
		$limit = \WP_CLI\Utils\get_flag_value( $assoc_args, 'max-seconds', null );

		if ( null !== $batch ) {
			$this->queue()->set_batch_size( (int) $batch );
		}

		if ( null !== $limit ) {
			$this->queue()->set_time_limit( (int) $limit );
		}

		try {
			$result = $this->queue()->process( null === $queue ? null : (string) $queue );
		} catch ( \Throwable $exception ) {
			$this->error( $exception->getMessage() );

			return;
		}

		if ( 0 < $result['released'] ) {
			$this->warning(
				\sprintf(
					'Took back %d job%s left claimed by a worker that never finished.',
					$result['released'],
					1 === $result['released'] ? '' : 's'
				)
			);
		}

		$this->success( $this->describe( $result ) );
	}

	/**
	 * Describe what the run did and whether more is waiting.
	 *
	 * @param array{processed: int, retried: int, failed: int, released: int, stopped: string} $result What process() returned.
	 * @return string
	 */
	private function describe( array $result ): string {
		if ( 0 === $result['processed'] && 0 === $result['retried'] && 0 === $result['failed'] ) {
			return 'Nothing to run.';
		}

		$ran = \sprintf(
			'Ran %d job%s',
			$result['processed'],
			1 === $result['processed'] ? '' : 's'
		);

		// Report retried and failed separately. A job put back for another try
		// has not failed, and counting it as failed makes a healthy queue look
		// broken.
		if ( 0 < $result['retried'] ) {
			$ran .= \sprintf( ', %d put back to retry', $result['retried'] );
		}

		if ( 0 < $result['failed'] ) {
			$ran .= \sprintf( ', %d failed for good', $result['failed'] );
		}

		$reasons = array(
			'empty'  => 'Queue empty.',
			'batch'  => 'Stopped on the batch size, with more waiting.',
			'time'   => 'Stopped on the time limit, with more waiting.',
			'memory' => 'Stopped on the memory limit, with more waiting.',
		);

		return $ran . '. ' . ( $reasons[ $result['stopped'] ] ?? 'Stopped.' );
	}

	/**
	 * The module that registered this command.
	 *
	 * It is a method and not a property, because building a module boots it. A
	 * property declaration would hide that behind a type name.
	 *
	 * @return Queue
	 */
	private function queue(): Queue {
		return $this->with( Queue::class );
	}
}
