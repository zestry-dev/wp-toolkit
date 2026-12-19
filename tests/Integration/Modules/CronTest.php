<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Modules;

use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Modules\Cron\Cron;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Discovery, scheduling, recurrence-drift correction, concurrency locking,
 * error handling, manual scheduling/running, and unscheduling of the Cron
 * module.
 *
 * @covers \Zestry\WPToolkit\Modules\Cron\Cron
 * @covers \Zestry\WPToolkit\Modules\Cron\Schedule
 */
final class CronTest extends TestCase {

	/**
	 * Every test but the two about request types runs as an admin request,
	 * since that is where a schedule is checked and put in place.
	 */
	public function set_up(): void {
		parent::set_up();
		set_current_screen( 'dashboard' );
	}

	public function tear_down(): void {
		set_current_screen( 'front' );
		remove_filter( 'wp_doing_cron', '__return_true' );
		remove_all_filters( 'zestry-test_cron_check_schedules' );

		foreach ( array( 'cleanup', 'custom', 'flaky', 'concurrent', 'bad-recurrence' ) as $name ) {
			wp_clear_scheduled_hook( 'zestry-test_' . $name );
		}
		wp_clear_scheduled_hook( 'zestry-test_sync' );
		delete_option( 'zestry-test_cron_events' );
		parent::tear_down();
	}

	/**
	 * Register Cron with an initializer that points it at $root (and runs
	 * $configure, if given), then resolve it. Resolution wires the module,
	 * runs the initializer, and boots it, so on_boot()'s deferred-to-init
	 * registration is queued by this call.
	 *
	 * @param string        $root      Plugin-relative schedules directory.
	 * @param callable|null $configure Optional extra configuration, e.g. add_custom_interval().
	 * @return Cron The resolved module.
	 */
	private function boot_cron_with_root( string $root, ?callable $configure = null ): Cron {
		$this->plugin->configure(
			Cron::class,
			static function ( Cron $cron ) use ( $root, $configure ): void {
				if ( null !== $configure ) {
					$configure( $cron );
				}
			}
		);

		$cron = $this->plugin->get( Cron::class );
		do_action( 'init' );

		return $cron;
	}

	private function write_schedule( string $name, string $body ): void {
		$this->write_plugin_file(
			'resources/schedules/' . $name . '.php',
			"<?php\nuse Zestry\\WPToolkit\\Modules\\Cron\\Schedule;\nreturn new class extends Schedule {\n{$body}\n};\n"
		);
	}

	public function test_a_schedule_hook_is_underscored(): void {
		// Files are named with hyphens and a WordPress hook is not, so the
		// separator suits the destination rather than the filename.
		$this->assertSame(
			'zestry-test_sync-orders',
			$this->plugin->get( Cron::class )->get_schedule_slug( 'sync-orders' )
		);
	}

	public function test_discovered_schedule_is_scheduled_with_wordpress(): void {
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		$cron = $this->boot_cron_with_root( 'schedules' );
		$slug = $cron->get_schedule_slug( 'cleanup' );

		$this->assertNotFalse( wp_next_scheduled( $slug ) );
		$this->assertSame( 'daily', wp_get_schedule( $slug ) );
	}

	/**
	 * Every interval WordPress itself registers is one a schedule can name.
	 * `weekly`, core's since 5.4, used to be refused as unregistered.
	 *
	 * @dataProvider provide_builtin_intervals
	 *
	 * @param string $interval A core interval.
	 */
	public function test_every_core_interval_can_be_named( string $interval ): void {
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return '{$interval}'; }\n"
				. 'public function run(): void {}'
		);

		$cron = $this->boot_cron_with_root( 'schedules' );

		$this->assertSame( $interval, wp_get_schedule( $cron->get_schedule_slug( 'cleanup' ) ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provide_builtin_intervals(): array {
		return array_combine(
			array_keys( wp_get_schedules() ),
			array_map(
				static function ( string $interval ): array {
					return array( $interval );
				},
				array_keys( wp_get_schedules() )
			)
		);
	}

	/**
	 * A request that does not check binds the hook all the same, so a due event
	 * has something to call, but never asks whether the event is scheduled: on
	 * a host keeping cron in a table, that question is a query.
	 */
	public function test_a_request_that_does_not_check_binds_the_hook_but_does_not_schedule(): void {
		add_filter( 'zestry-test_cron_check_schedules', '__return_false' );
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		$cron = $this->boot_cron_with_root( 'schedules' );
		$slug = $cron->get_schedule_slug( 'cleanup' );

		$this->assertFalse( wp_next_scheduled( $slug ) );
		$this->assertNotFalse( has_action( $slug ), 'The hook is bound all the same.' );
	}

	/**
	 * A front-end page view does not check. Only WP-CLI can make it true here:
	 * several suites define the constant, and a constant cannot be taken back.
	 */
	public function test_a_front_end_request_does_not_check_by_default(): void {
		set_current_screen( 'front' );
		$decided = null;
		add_filter(
			'zestry-test_cron_check_schedules',
			static function ( bool $check ) use ( &$decided ): bool {
				$decided = $check;

				return $check;
			}
		);
		$this->write_schedule( 'cleanup', "public function recurrence(): string { return 'daily'; }\npublic function run(): void {}" );

		$this->boot_cron_with_root( 'schedules' );

		$this->assertSame( \defined( 'WP_CLI' ) && \WP_CLI, $decided );
	}

	/**
	 * A cron run is where a missing event comes back on a site nobody is
	 * administering.
	 */
	public function test_a_cron_run_schedules_a_missing_event(): void {
		set_current_screen( 'front' );
		add_filter( 'wp_doing_cron', '__return_true' );
		$decided = null;
		add_filter(
			'zestry-test_cron_check_schedules',
			static function ( bool $check ) use ( &$decided ): bool {
				$decided = $check;

				return $check;
			}
		);
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		$cron = $this->boot_cron_with_root( 'schedules' );

		$this->assertTrue( $decided );
		$this->assertSame( 'daily', wp_get_schedule( $cron->get_schedule_slug( 'cleanup' ) ) );
	}

	public function test_hook_is_bound_so_a_due_dispatch_calls_run(): void {
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return 'daily'; }\n"
				. "public function run(): void { \$GLOBALS['zestry_cron_ran'] = true; }"
		);

		$cron = $this->boot_cron_with_root( 'schedules' );
		$slug = $cron->get_schedule_slug( 'cleanup' );

		$GLOBALS['zestry_cron_ran'] = false;
		do_action( $slug );

		$this->assertTrue( $GLOBALS['zestry_cron_ran'], 'The bound hook must call run().' );
		unset( $GLOBALS['zestry_cron_ran'] );
	}

	public function test_registration_is_deferred_to_init_when_init_has_not_fired(): void {
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		global $wp_actions;
		$saved = $wp_actions['init'] ?? null;
		unset( $wp_actions['init'] );

		try {
			// The module names its hook in the bootstrap entry -- what `wp zt add`
			// writes from its `@setup-hook init` -- so `run()` holds it back
			// rather than the module deferring part of its own boot.
			$this->plugin->declare_multiple(
				array( 'init' => array( Cron::class ) )
			)->run();

			$slug = $this->plugin->get_namespaced_name( 'cleanup' );

			$this->assertFalse( wp_next_scheduled( $slug ), 'Registration is deferred, not immediate.' );

			do_action( 'init' );
			$this->assertNotFalse( wp_next_scheduled( $slug ), 'The init hook registers the schedule.' );
		} finally {
			if ( null !== $saved ) {
				$wp_actions['init'] = $saved;
			}
		}
	}

	public function test_re_registering_does_not_stack_duplicate_events(): void {
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		// Resolving the module already discovers and schedules 'cleanup' once
		// (see test_schedule_re_arms_a_previously_cleared_event for why this
		// is the immediate-registration branch, not the deferred one).
		$cron  = $this->boot_cron_with_root( 'schedules' );
		$slug  = $cron->get_schedule_slug( 'cleanup' );
		$first = wp_next_scheduled( $slug );

		// Re-running the same already-scheduled/recurrence-drift check
		// register_schedules() applies (schedule() applies the identical
		// logic for one file) must not reschedule an already-correctly
		// scheduled event.
		$cron->schedule( 'cleanup' );

		$this->assertSame( $first, wp_next_scheduled( $slug ) );
	}

	public function test_recurrence_drift_reschedules_the_event(): void {
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);
		$cron = $this->boot_cron_with_root( 'schedules' );
		$slug = $cron->get_schedule_slug( 'cleanup' );
		$this->assertSame( 'daily', wp_get_schedule( $slug ) );

		// Simulate a later plugin version changing the recurrence. Re-firing
		// `init` would not re-trigger discovery here: the WP test suite has
		// already fired `init` globally before this test ever runs, so
		// on_boot() already took its immediate-registration branch once and
		// never bound a listener to fire again on a later `init`. schedule()
		// applies the same drift check register_schedules() would have,
		// without needing a fresh discovery pass.
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return 'hourly'; }\n"
				. 'public function run(): void {}'
		);

		$cron->schedule( 'cleanup' );

		$this->assertSame( 'hourly', wp_get_schedule( $slug ), 'A recurrence mismatch must be corrected.' );
	}

	public function test_an_unregistered_recurrence_throws(): void {
		$this->write_schedule(
			'bad-recurrence',
			"public function recurrence(): string { return 'zestry-test_never-registered'; }\n"
				. 'public function run(): void {}'
		);

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'unregistered recurrence' );

		$this->boot_cron_with_root( 'schedules' );
	}

	public function test_add_custom_interval_registers_it_on_the_cron_schedules_filter(): void {
		$this->plugin->configure(
			Cron::class,
			static function ( Cron $cron ): void {
				$cron->add_custom_interval( 'every_15_minutes', 15 * MINUTE_IN_SECONDS, 'Every 15 Minutes' );
			}
		);
		mkdir( $this->plugin_dir . '/resources/schedules', 0777, true );
		$cron = $this->plugin->get( Cron::class );

		$slug      = $cron->get_custom_interval_slug( 'every_15_minutes' );
		$schedules = wp_get_schedules();

		$this->assertArrayHasKey( $slug, $schedules );
		$this->assertSame( 15 * MINUTE_IN_SECONDS, $schedules[ $slug ]['interval'] );
		$this->assertSame( 'Every 15 Minutes', $schedules[ $slug ]['display'] );
	}

	public function test_a_schedule_can_reference_a_registered_custom_interval(): void {
		$this->write_schedule(
			'custom',
			"public function recurrence(): string { return \$this->get_plugin()->get( \\Zestry\\WPToolkit\\Modules\\Cron\\Cron::class )->get_custom_interval_slug( 'every_15_minutes' ); }\n"
				. 'public function run(): void {}'
		);

		$cron = $this->boot_cron_with_root(
			'schedules',
			static function ( Cron $cron ): void {
				$cron->add_custom_interval( 'every_15_minutes', 15 * MINUTE_IN_SECONDS, 'Every 15 Minutes' );
			}
		);

		$slug = $cron->get_schedule_slug( 'custom' );
		$this->assertSame( $cron->get_custom_interval_slug( 'every_15_minutes' ), wp_get_schedule( $slug ) );
	}

	public function test_run_now_executes_immediately_without_scheduling(): void {
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return 'daily'; }\n"
				. "public function run(): void { \$GLOBALS['zestry_cron_ran'] = true; }"
		);

		$this->plugin->configure(
			Cron::class,
			static function ( Cron $cron ): void {
			}
		);
		$cron = $this->plugin->get( Cron::class );

		$GLOBALS['zestry_cron_ran'] = false;
		$cron->run_now( 'cleanup' );

		$this->assertTrue( $GLOBALS['zestry_cron_ran'] );
		unset( $GLOBALS['zestry_cron_ran'] );
	}

	public function test_run_now_throws_for_an_unknown_schedule_name(): void {
		$this->plugin->configure(
			Cron::class,
			static function ( Cron $cron ): void {
			}
		);
		mkdir( $this->plugin_dir . '/resources/schedules', 0777, true );

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'No schedule file found' );

		$this->plugin->get( Cron::class )->run_now( 'does-not-exist' );
	}

	public function test_schedule_re_arms_a_previously_cleared_event(): void {
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		// Resolving the module already discovers and arms every schedule (the
		// WP test suite has already fired `init` globally by the time any
		// individual test runs, so on_boot() takes its immediate-registration
		// branch, not the deferred one -- see
		// test_registration_is_deferred_to_init_when_init_has_not_fired for
		// the case that explicitly simulates init not having fired yet).
		$cron = $this->boot_cron_with_root( 'schedules' );
		$slug = $cron->get_schedule_slug( 'cleanup' );
		$this->assertNotFalse( wp_next_scheduled( $slug ) );

		// Something external clears it -- schedule() re-arms just that one
		// event without needing a fresh discovery pass to notice it is gone.
		wp_clear_scheduled_hook( $slug );
		$this->assertFalse( wp_next_scheduled( $slug ) );

		$cron->schedule( 'cleanup' );
		$this->assertNotFalse( wp_next_scheduled( $slug ) );
	}

	public function test_unschedule_all_clears_every_discovered_event(): void {
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		$cron = $this->boot_cron_with_root( 'schedules' );
		$slug = $cron->get_schedule_slug( 'cleanup' );
		$this->assertNotFalse( wp_next_scheduled( $slug ) );

		$cron->unschedule_all();

		$this->assertFalse( wp_next_scheduled( $slug ) );
	}

	/**
	 * Discovery skips a schedule switched off, so asking for it by name must too:
	 * armed, its event would fire with nothing listening.
	 */
	public function test_a_switched_off_schedule_is_neither_armed_nor_run(): void {
		unset( $GLOBALS['zestry_cron_ran'] );

		$this->write_schedule(
			'off',
			"public function recurrence(): string { return 'daily'; }\n"
				. "public function is_enabled(): bool { return false; }\n"
				. 'public function run(): void { $GLOBALS["zestry_cron_ran"] = true; }'
		);

		$cron = $this->boot_cron_with_root( 'schedules' );

		$cron->schedule( 'off' );
		$cron->run_now( 'off' );

		$this->assertFalse( wp_next_scheduled( $cron->get_schedule_slug( 'off' ) ) );
		$this->assertArrayNotHasKey( 'zestry_cron_ran', $GLOBALS );
	}

	/**
	 * A schedule switched off after it was armed still has its event, and
	 * deactivation is when it has to go.
	 */
	public function test_unschedule_all_clears_a_schedule_switched_off_after_it_was_armed(): void {
		$this->write_schedule(
			'retired',
			"public function recurrence(): string { return 'daily'; }\n"
				. "public function is_enabled(): bool { return false; }\n"
				. 'public function run(): void {}'
		);

		$cron = $this->boot_cron_with_root( 'schedules' );
		$slug = $cron->get_schedule_slug( 'retired' );

		// Armed while it was still on.
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', $slug );

		$cron->unschedule_all();

		$this->assertFalse( wp_next_scheduled( $slug ) );
	}

	public function test_a_failing_run_is_caught_and_logged_not_propagated(): void {
		$this->write_schedule(
			'flaky',
			"public function recurrence(): string { return 'daily'; }\n"
				. "public function run(): void { throw new \\RuntimeException( 'boom' ); }"
		);

		$cron = $this->boot_cron_with_root( 'schedules' );
		$slug = $cron->get_schedule_slug( 'flaky' );

		// The failure is announced on the plugin's log action, which is how a Log
		// module -- or a consumer's own handler -- picks it up without this
		// module depending on either. A listener also means error_log() is
		// skipped, keeping the message out of the suite's output.
		$seen = array();

		add_action(
			'zestry-test_log',
			static function ( string $level, string $message, array $context = array() ) use ( &$seen ): void {
				$seen = compact( 'level', 'message', 'context' );
			},
			10,
			3
		);

		// Firing the hook must not let the schedule's exception escape.
		do_action( $slug );

		$this->assertSame( 'error', $seen['level'] );
		$this->assertStringContainsString( 'boom', $seen['message'] );
		$this->assertSame( array( 'schedule' => $slug ), $seen['context'] );
	}

	public function test_concurrent_runs_are_prevented_by_default(): void {
		$this->write_schedule(
			'concurrent',
			"public function recurrence(): string { return 'daily'; }\n"
				. "public function run(): void { \$GLOBALS['zestry_cron_run_count'] = ( \$GLOBALS['zestry_cron_run_count'] ?? 0 ) + 1; }"
		);

		$cron = $this->boot_cron_with_root( 'schedules' );
		$slug = $cron->get_schedule_slug( 'concurrent' );

		$GLOBALS['zestry_cron_run_count'] = 0;
		$other = new \Zestry\WPToolkit\Kernel\Lock( 'zestry-test_lock_cron-concurrent', HOUR_IN_SECONDS );
		$other->acquire();

		do_action( $slug );

		$this->assertSame( 0, $GLOBALS['zestry_cron_run_count'], 'run() must be skipped while the lock is held.' );

		$other->release();
		do_action( $slug );

		$this->assertSame( 1, $GLOBALS['zestry_cron_run_count'], 'And runs once it is let go.' );
		unset( $GLOBALS['zestry_cron_run_count'] );
	}

	public function test_the_lock_is_released_after_a_successful_run(): void {
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		$cron = $this->boot_cron_with_root( 'schedules' );
		$slug = $cron->get_schedule_slug( 'cleanup' );

		do_action( $slug );

		$this->assertFalse( get_option( 'zestry-test_lock_cron-cleanup' ), 'The lock must be released once run() returns.' );
	}

	public function test_allow_concurrent_runs_skips_the_lock_entirely(): void {
		$this->write_schedule(
			'concurrent',
			"public function recurrence(): string { return 'daily'; }\n"
				. "public function allow_concurrent_runs(): bool { return true; }\n"
				. "public function run(): void { \$GLOBALS['zestry_cron_run_count'] = ( \$GLOBALS['zestry_cron_run_count'] ?? 0 ) + 1; }"
		);

		$cron = $this->boot_cron_with_root( 'schedules' );
		$slug = $cron->get_schedule_slug( 'concurrent' );

		// Even with the lock held, a concurrency-exempt schedule must still run.
		$other = new \Zestry\WPToolkit\Kernel\Lock( 'zestry-test_lock_cron-concurrent', HOUR_IN_SECONDS );
		$other->acquire();

		$GLOBALS['zestry_cron_run_count'] = 0;
		do_action( $slug );
		$other->release();

		$this->assertSame( 1, $GLOBALS['zestry_cron_run_count'] );
		unset( $GLOBALS['zestry_cron_run_count'] );
	}

	public function test_a_schedule_file_returning_the_wrong_type_throws(): void {
		$this->write_plugin_file( 'resources/schedules/bad.php', "<?php\nreturn 42;\n" );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'must return an instance of' );

		$this->boot_cron_with_root( 'schedules' );
	}

	public function test_initial_run_at_defaults_to_now(): void {
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		$before = time();
		$cron   = $this->boot_cron_with_root( 'schedules' );
		$after  = time();
		$slug   = $cron->get_schedule_slug( 'cleanup' );

		$next = wp_next_scheduled( $slug );
		$this->assertGreaterThanOrEqual( $before, $next );
		$this->assertLessThanOrEqual( $after, $next );
	}

	public function test_initial_run_at_can_be_overridden(): void {
		$anchor = time() + DAY_IN_SECONDS;
		$this->write_schedule(
			'cleanup',
			"public function recurrence(): string { return 'daily'; }\n"
				. "public function initial_run_at(): int { return {$anchor}; }\n"
				. 'public function run(): void {}'
		);

		$cron = $this->boot_cron_with_root( 'schedules' );
		$slug = $cron->get_schedule_slug( 'cleanup' );

		$this->assertSame( $anchor, wp_next_scheduled( $slug ) );
	}
	/**
	 * A schedule can name its own hook, which is what clearing or inspecting it
	 * needs -- wp_clear_scheduled_hook() takes the prefixed name, and the
	 * schedule never sees its own filename otherwise.
	 */
	public function test_a_schedule_can_ask_for_its_own_hook(): void {
		$this->write_plugin_file(
			'resources/schedules/cleanup.php',
			"<?php\nreturn new class extends \\Zestry\\WPToolkit\\Modules\\Cron\\Schedule {\n"
				. "public function recurrence(): string { return 'daily'; }\n"
				. "public function run(): void { \$GLOBALS['zestry_hook'] = \$this->get_hook(); }\n"
				. "};\n"
		);

		$cron = $this->plugin->get( Cron::class );
		$cron->register_schedules();

		do_action( 'zestry-test_cleanup' );

		$this->assertSame( 'zestry-test_cleanup', $GLOBALS['zestry_hook'] );

		unset( $GLOBALS['zestry_hook'] );
		wp_clear_scheduled_hook( 'zestry-test_cleanup' );
	}

	/**
	 * The failure this exists for. A schedule's hook is its filename, so
	 * renaming the file schedules a new event and abandons the old one --
	 * booting only schedules what discovery finds, and unschedule_all() clears
	 * the same set, so the abandoned event is in neither list. WordPress fires
	 * it on time, forever, with nothing listening, and nothing says so.
	 */
	public function test_reports_an_event_whose_schedule_file_is_gone(): void {
		$this->write_schedule(
			'sync',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		$cron = $this->boot_cron_with_root( 'schedules' );
		$this->assertSame( array(), $cron->get_orphaned_events(), 'Nothing is orphaned while the file is there.' );

		rename(
			$this->plugin_dir . '/resources/schedules/sync.php',
			$this->plugin_dir . '/resources/schedules/synchronise.php'
		);

		$orphaned = $this->fresh_cron()->get_orphaned_events();

		$this->assertSame( array( $cron->get_schedule_slug( 'sync' ) ), array_keys( $orphaned ) );
	}

	public function test_reports_when_a_schedule_file_is_deleted(): void {
		$this->write_schedule(
			'sync',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		$cron = $this->boot_cron_with_root( 'schedules' );
		unlink( $this->plugin_dir . '/resources/schedules/sync.php' );

		$this->assertSame(
			array( $cron->get_schedule_slug( 'sync' ) ),
			array_keys( $this->fresh_cron()->get_orphaned_events() )
		);
	}

	/**
	 * Another plugin's events are not this plugin's to report on, and every
	 * name this module registers carries the slug.
	 */
	public function test_ignores_an_event_belonging_to_something_else(): void {
		$this->write_schedule(
			'sync',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'some_other_plugin_sync' );

		$this->boot_cron_with_root( 'schedules' );

		$this->assertSame( array(), $this->fresh_cron()->get_orphaned_events() );

		wp_clear_scheduled_hook( 'some_other_plugin_sync' );
	}

	/**
	 * An event under this plugin's prefix that the module never scheduled --
	 * armed by hand, or by other code -- is not this module's to report, let
	 * alone clear: only what it recorded is.
	 */
	public function test_ignores_an_event_under_its_prefix_it_never_scheduled(): void {
		$this->write_schedule(
			'sync',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'zestry-test_tools-sync' );

		try {
			$this->boot_cron_with_root( 'schedules' );

			$this->assertSame( array(), $this->fresh_cron()->get_orphaned_events() );
			$this->assertSame( array(), $this->fresh_cron()->unschedule_orphaned() );
			$this->assertNotFalse( wp_next_scheduled( 'zestry-test_tools-sync' ) );

			$this->fresh_cron()->unschedule_all();
			$this->assertNotFalse( wp_next_scheduled( 'zestry-test_tools-sync' ), 'Nor cleared on deactivation.' );
		} finally {
			wp_clear_scheduled_hook( 'zestry-test_tools-sync' );
		}
	}

	/**
	 * Deactivating clears what this module scheduled, including an event whose
	 * file is gone.
	 */
	public function test_unschedule_all_clears_an_event_whose_file_is_gone(): void {
		$this->write_schedule(
			'sync',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		$cron = $this->boot_cron_with_root( 'schedules' );
		$hook = $cron->get_schedule_slug( 'sync' );
		unlink( $this->plugin_dir . '/resources/schedules/sync.php' );

		$this->fresh_cron()->unschedule_all();

		$this->assertFalse( wp_next_scheduled( $hook ) );
		$this->assertFalse( get_option( 'zestry-test_cron_events' ), 'And the record goes with them.' );
	}

	/**
	 * A network deactivation runs unschedule_all() for every site in one request,
	 * with one module. Each site's record of its events must be its own.
	 */
	public function test_unschedule_all_reads_each_sites_own_record_after_a_switch(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a network to switch sites.' );
		}

		$site = self::factory()->blog->create();
		$hook = 'zestry-test_renamed';

		switch_to_blog( $site );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', $hook );
		update_option( 'zestry-test_cron_events', array( $hook ), false );
		restore_current_blog();

		$cron = $this->fresh_cron();
		$cron->unschedule_all();

		switch_to_blog( $site );

		try {
			$cron->unschedule_all();

			$this->assertFalse( wp_next_scheduled( $hook ), 'The second site clears its own orphaned event.' );
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Reporting, never pruning, and never automatic: an event whose file is
	 * gone may be one a later release brings back.
	 */
	public function test_clears_orphaned_events_only_when_asked(): void {
		$this->write_schedule(
			'sync',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		$cron = $this->boot_cron_with_root( 'schedules' );
		$hook = $cron->get_schedule_slug( 'sync' );
		unlink( $this->plugin_dir . '/resources/schedules/sync.php' );

		$fresh = $this->fresh_cron();
		$this->assertNotFalse( wp_next_scheduled( $hook ), 'Still scheduled until something clears it.' );

		$this->assertSame( array( $hook ), $fresh->unschedule_orphaned() );
		$this->assertFalse( wp_next_scheduled( $hook ) );
	}

	public function test_a_live_schedule_is_never_reported_or_cleared(): void {
		$this->write_schedule(
			'sync',
			"public function recurrence(): string { return 'daily'; }\n"
				. 'public function run(): void {}'
		);

		$cron = $this->boot_cron_with_root( 'schedules' );

		$this->assertSame( array(), $cron->unschedule_orphaned() );
		$this->assertNotFalse( wp_next_scheduled( $cron->get_schedule_slug( 'sync' ) ) );
	}

	/**
	 * A second module over the same directory, so discovery re-reads what is on
	 * disk now rather than what it cached at boot.
	 *
	 * @return Cron
	 */
	private function fresh_cron(): Cron {
		$cron = $this->plugin->make(
			Cron::class,
			function ( Cron $module ): void {
			}
		);

		return $cron;
	}
}
