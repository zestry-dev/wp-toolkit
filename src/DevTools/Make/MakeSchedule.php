<?php

/**
 * DevTools command: `wp zt make schedule`
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Make;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;

/**
 * `wp zt make schedule <name>`: generates a cron schedule.
 */
final class MakeSchedule extends MakeCommand {

	/**
	 * Generate a new cron schedule.
	 *
	 * The Cron module discovers it. It walks your `resources/schedules/`
	 * directory and requires every file in it. Writing the file is the whole
	 * registration.
	 *
	 * The module binds the `Schedule` each file returns to its own hook. It also
	 * calls `wp_schedule_event()` for each schedule not yet on the calendar. It
	 * does that only in wp-admin, during a cron run and under WP-CLI.
	 *
	 * A new schedule therefore appears on the first such request.
	 *
	 * Needs the `cron` module. If the plugin has none, the command offers to add it.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The local name, e.g. 'cleanup'. Becomes the filename (`{name}.php`)
	 * under `resources/schedules/`.
	 *
	 *
	 * [--recurrence=<recurrence>]
	 * : The WP-Cron recurrence, e.g. 'daily'. Defaults to 'daily' without prompting.
	 *
	 * [--yes]
	 * : Overwrite an existing file without asking, for an unattended run.
	 *
	 * [--extends=<class>]
	 * : Base the file on a class from `wp zt make abstract`, such as
	 * `EntityField`. A bare name is looked for in your `Abstracts` namespace. The
	 * file stubs only the methods that class leaves abstract.
	 *
	 * [--layer=<name>]
	 * : Write the schedule into a layer's folder instead, such as
	 * `extras/resources/schedules/`. `wp zt make layer` sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate a daily cron schedule at resources/schedules/cleanup.php.
	 *     $ wp zt make schedule cleanup
	 *     Success: Created resources/schedules/cleanup.php
	 *
	 *     # Generate a schedule with an explicit recurrence.
	 *     $ wp zt make schedule cleanup --recurrence=hourly
	 *     Success: Created resources/schedules/cleanup.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	public function get_base_class(): ?string {
		return 'Modules\Cron\Schedule';
	}

	protected function get_extra_values( string $name, array $assoc_args ): array {
		return array(
			'recurrence' => $this->get_flag( $assoc_args, 'recurrence', 'daily' ),
		);
	}

	protected function get_stub(): string {
		return 'schedule.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/schedules';
	}

	public static function get_type(): string {
		return 'schedule';
	}
}
