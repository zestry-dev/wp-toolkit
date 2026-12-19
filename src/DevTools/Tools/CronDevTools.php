<?php

/**
 * DevTools API: CronDevTools class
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
use Zestry\WPToolkit\DevTools\Make\MakeSchedule;

/**
 * The development tooling of the `cron` module.
 */
class CronDevTools extends ModuleDevTools {

	/**
	 * Every schedule, as its hook, with its recurrence and next run.
	 *
	 * @param object $module The plugin's live `Cron`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$rows = array();

		foreach ( $module->get_discovered_schedules() as $schedule ) {
			$next = \wp_next_scheduled( $schedule->get_hook() );

			$rows[] = $this->row(
				'schedule',
				$schedule->get_hook(),
				$schedule->recurrence() . ', ' . ( false === $next ? 'not scheduled' : 'next ' . \gmdate( 'Y-m-d H:i', $next ) . ' UTC' ),
				$this->get_file_of( $schedule )
			);
		}

		return $rows;
	}

	/**
	 * Every scheduled event whose schedule file is gone.
	 *
	 * @param object $module The plugin's live `Cron`.
	 * @return array<int, array{title: string, detail: string, where: string}>
	 */
	public function get_problems( object $module ): array {
		$problems = array();

		$prefix = $module->get_plugin()->get_namespaced_name( '' );
		$root   = \constant( $module::class . '::SCHEDULES_ROOT' );

		foreach ( \array_keys( $module->get_orphaned_events() ) as $hook ) {
			$file = $root . '/' . \substr( (string) $hook, \strlen( $prefix ) ) . '.php';

			// The file is there, so `is_enabled()` turned it off.
			if ( \str_starts_with( (string) $hook, $prefix ) && null !== $this->locate_file( $module, $file ) ) {
				$problems[] = $this->problem(
					\sprintf( 'The event %s is scheduled, but its schedule file is switched off.', $hook ),
					'Its `is_enabled()` returns false, so nothing answers when WordPress fires it. Switch the file on, or call `unschedule_orphaned()` on the `Cron` module.',
					$file
				);
				continue;
			}

			$problems[] = $this->problem(
				\sprintf( 'The event %s is scheduled, but no schedule file runs it.', $hook ),
				'WordPress fires it on time and nothing answers. Restore the file, or call `unschedule_orphaned()` on the `Cron` module.'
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
		return array( MakeSchedule::class );
	}
}
