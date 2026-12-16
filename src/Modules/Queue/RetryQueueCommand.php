<?php

/**
 * Queue API: `wp {slug} queue retry` command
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
 * WP-CLI command: put failed jobs back on their queue.
 *
 * {@see Queue::on_boot()} registers this command through
 * {@see \Zestry\WPToolkit\Modules\CLI\CLI::register_command_for()}. It is not
 * discovered from a file in your `resources/commands/` directory. The command
 * exists as soon as you add the Queue module, with nothing to generate or
 * maintain.
 */
class RetryQueueCommand extends Command {

	/**
	 * Put failed jobs back on their queue.
	 *
	 * A retried job starts over with its full attempt count and runs at the
	 * next drain of its queue. Nothing about the failure is undone: a job that
	 * got halfway before throwing does that half again.
	 *
	 * Retrying every failure asks for confirmation first:
	 *
	 * - A queue of failures usually has one cause. Putting all the jobs back before
	 *   fixing it fails them all again.
	 * - With no one to answer, as from a crontab, the command stops with an error
	 *   unless `--yes` is given.
	 *
	 * ## OPTIONS
	 *
	 * [<id>]
	 * : Retry one job, by the id `queue list` shows. Without it, every failed
	 * job is retried.
	 *
	 * [--queue=<queue>]
	 * : Retry only failures on this queue. Ignored when an id is given.
	 *
	 * [--yes]
	 * : Retry every failure without asking, for an unattended run.
	 *
	 * ## EXAMPLES
	 *
	 *     # Retry one job.
	 *     $ wp acme-plugin queue retry 481
	 *     Success: Put 1 job back on its queue.
	 *
	 *     # Retry every failure on one queue.
	 *     $ wp acme-plugin queue retry --queue=mail --yes
	 *     Success: Put 12 jobs back on their queue.
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		$id    = isset( $args[0] ) ? (int) $args[0] : null;
		$queue = \WP_CLI\Utils\get_flag_value( $assoc_args, 'queue', null );
		$queue = null === $queue ? null : (string) $queue;

		$answer = null === $id && empty( $assoc_args['yes'] ) ? $this->ask_to_retry_all( $queue ) : true;

		if ( null === $answer ) {
			// Read as a no, the prompt would retry nothing and still exit 0.
			// A crontab line missing --yes would then look like it worked.
			$this->error( 'Retrying every failed job asks first, and nothing answered. Pass --yes to retry them without asking.' );

			return;
		}

		if ( ! $answer ) {
			$this->log( 'Cancelled.' );

			return;
		}

		try {
			$retried = $this->queue()->retry( $id, $queue );
		} catch ( \Throwable $exception ) {
			$this->error( $exception->getMessage() );

			return;
		}

		if ( 0 === $retried ) {
			$this->success( 'Nothing to retry.' );

			return;
		}

		$this->success(
			\sprintf(
				'Put %d job%s back on %s queue.',
				$retried,
				1 === $retried ? '' : 's',
				1 === $retried ? 'its' : 'their'
			)
		);
	}

	/**
	 * Ask before retrying every failure.
	 *
	 * This is not `confirm()`, which reads the end of input as a no. Here the
	 * end of input means nobody was there to answer, and the caller treats that
	 * as an error. A `y` piped in is still an answer.
	 *
	 * @param string|null $queue The queue being retried, or null for all of them.
	 * @return bool|null Whether the answer was yes, or null at the end of input.
	 */
	private function ask_to_retry_all( ?string $queue ): ?bool {
		$question = null === $queue
			? 'Retry every failed job?'
			: \sprintf( 'Retry every failed job on the "%s" queue?', $queue );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		\fwrite( STDOUT, $question . ' [y/N] ' );

		$input = $this->read_line();

		return false === $input ? null : 'y' === \strtolower( \trim( $input ) );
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
