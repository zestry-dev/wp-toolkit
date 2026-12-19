<?php

/**
 * DevTools API: QueueDevTools class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Tools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\DevTools\Abstracts\ModuleDevTools;
use Zestry\WPToolkit\DevTools\Make\MakeJob;

/**
 * The development tooling of the `queue` module.
 */
class QueueDevTools extends ModuleDevTools {

	/**
	 * Every job, as its name, with its queue.
	 *
	 * @param object $module The plugin's live `Queue`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$rows = array();

		foreach ( $module->get_discovered_jobs() as $name => $job ) {
			$rows[] = $this->row(
				'job',
				(string) $name,
				\sprintf( 'queue %s, %d attempts', $job->queue(), $job->get_max_attempts() ),
				$this->get_file_of( $job )
			);
		}

		return $rows;
	}

	/**
	 * A missing queue table, and every waiting job with no file to run it.
	 *
	 * @param object $module The plugin's live `Queue`.
	 * @return array<int, array{title: string, detail: string, where: string}>
	 */
	public function get_problems( object $module ): array {
		try {
			$orphaned = $module->get_orphaned_jobs();
		} catch ( \RuntimeException $exception ) {
			// The table is missing, or a job file is broken: the message says which.
			return array( $this->problem( 'The queue cannot be read.', $exception->getMessage() ) );
		}

		$problems = array();
		$root     = \constant( $module::class . '::JOBS_ROOT' );

		foreach ( $orphaned as $job => $count ) {
			$file = $root . '/' . $job . '.php';

			// The file is there, so `is_enabled()` turned it off.
			if ( null !== $this->locate_file( $module, $file ) ) {
				$problems[] = $this->problem(
					\sprintf( '%d %s job%s wait%s, but its job file is switched off.', $count, $job, 1 === $count ? '' : 's', 1 === $count ? 's' : '' ),
					'Its `is_enabled()` returns false, so no worker claims them. Switch the file on, or delete the rows with `purge()` on the `Queue` module.',
					$file
				);
				continue;
			}

			$problems[] = $this->problem(
				\sprintf( '%d %s job%s wait%s, but no job file runs them.', $count, $job, 1 === $count ? '' : 's', 1 === $count ? 's' : '' ),
				'No worker claims them. Restore the file, or delete the rows with `purge()` on the `Queue` module.'
			);
		}

		return $problems;
	}

	/**
	 * The `wp zt make` types that write this module's files.
	 *
	 * @return array<int, class-string<\Zestry\WPToolkit\DevTools\Abstracts\MakeCommand>>
	 */
	public function get_make_commands(): array {
		return array( MakeJob::class );
	}
}
