<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Core;

use Zestry\WPToolkit\Kernel\Abstracts\ActivationHandler;
use Zestry\WPToolkit\Kernel\Lock;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * ActivationHandler lifecycle hook registration and the too-late guard (review #4).
 *
 * @covers \Zestry\WPToolkit\Kernel\Abstracts\ActivationHandler
 */
final class ActivationHandlerTest extends TestCase {

	public function set_up(): void {
		parent::set_up();

		// Nothing is built without being declared, and this fixture is a
		// module like any other.
		$this->plugin->declare_multiple( array( SpyActivation::class ) );
	}

	public function test_registers_activation_and_deactivation_hooks_at_load_time(): void {
		$this->plugin->get( SpyActivation::class );

		$basename = plugin_basename( $this->entry_file );

		// The callbacks are registered as first-class callables ($this->activate(...)),
		// which are distinct Closures, so assert a callback exists rather than matching it.
		$this->assertNotFalse(
			has_action( 'activate_' . $basename ),
			'A callback is bound to the activation hook.'
		);
		$this->assertNotFalse(
			has_action( 'deactivate_' . $basename ),
			'A callback is bound to the deactivation hook.'
		);
	}

	public function test_activation_callback_actually_runs_when_the_hook_fires(): void {
		$module = $this->plugin->get( SpyActivation::class );

		$this->assertFalse( $module->activated );
		do_action( 'activate_' . plugin_basename( $this->entry_file ) );
		$this->assertTrue( $module->activated, 'Firing the hook invokes activate().' );
	}

	public function test_booting_after_the_activation_hook_warns_and_does_not_bind(): void {
		$basename = plugin_basename( $this->entry_file );

		// Simulate the activation hook having already fired this request.
		do_action( 'activate_' . $basename );

		// The module warns via _doing_it_wrong() instead of registering a dead hook.
		$this->setExpectedIncorrectUsage( 'Zestry\WPToolkit\Kernel\Abstracts\ActivationHandler::on_boot' );

		$this->plugin->get( SpyActivation::class );

		$this->assertFalse(
			has_action( 'activate_' . $basename ),
			'No activation hook is bound after the window has passed.'
		);
		$this->assertNotFalse(
			has_action( 'deactivate_' . $basename ),
			'Deactivation is still registered because that hook fires on a later request.'
		);
	}

	/**
	 * WordPress fires the activation hook once, on whichever site the network
	 * admin happened to be on. That site is set up then; every other one waits
	 * for its first request, so nothing loops and nothing can time out.
	 *
	 * @group ms-required
	 * @return void
	 */
	public function test_a_network_activation_sets_up_only_the_current_site(): void {
		$spy   = $this->get_network_spy();
		$other = (int) self::factory()->blog->create();

		$spy->activated_sites = array();
		$spy->run_activation( true );

		$this->assertSame( array( get_current_blog_id() ), $spy->activated_sites );
		$this->assertNotContains( $other, $spy->activated_sites );
		$this->assertSame( $spy->get_generation(), get_option( $this->plugin->get_namespaced_name( 'activated' ) ), 'The current site is marked.' );
	}

	/**
	 * @group ms-required
	 * @return void
	 */
	public function test_another_site_sets_itself_up_on_its_first_request_and_only_once(): void {
		$spy   = $this->get_network_spy();
		$other = (int) self::factory()->blog->create();
		$spy->run_activation( true );
		$spy->activated_sites = array();

		$claims = 0;
		$lock   = $this->plugin->get_namespaced_name( 'lock_activate' );
		$count  = static function ( string $query ) use ( &$claims, $lock ): string {
			if ( str_starts_with( $query, 'INSERT IGNORE' ) && str_contains( $query, "'{$lock}'" ) ) {
				++$claims;
			}

			return $query;
		};
		add_filter( 'query', $count );

		switch_to_blog( $other );
		$spy->finish_activation();
		$spy->finish_activation();
		restore_current_blog();
		remove_filter( 'query', $count );

		$this->assertSame( 1, $claims, 'A site already set up does not even take the lock.' );
		$this->assertFalse( get_blog_option( $other, $lock ), 'The lock is released once the site is set up.' );

		$this->assertSame( array( $other ), $spy->activated_sites );
		$this->assertSame( $spy->get_generation(), get_blog_option( $other, $this->plugin->get_namespaced_name( 'activated' ) ) );
	}

	/**
	 * @group ms-required
	 * @return void
	 */
	public function test_a_network_reactivation_runs_again_on_a_site_that_already_ran(): void {
		$spy   = $this->get_network_spy();
		$other = (int) self::factory()->blog->create();
		$spy->run_activation( true );

		switch_to_blog( $other );
		$spy->finish_activation();
		restore_current_blog();

		$spy->run_activation( true );
		$spy->activated_sites = array();

		switch_to_blog( $other );
		$spy->finish_activation();
		restore_current_blog();

		$this->assertSame( array( $other ), $spy->activated_sites );
	}

	/**
	 * @group ms-required
	 * @return void
	 */
	public function test_a_site_created_later_is_set_up_and_marked(): void {
		$spy = $this->get_network_spy();
		$spy->run_activation( true );
		$spy->activated_sites = array();

		$new = (int) self::factory()->blog->create();

		$this->assertContains( $new, $spy->activated_sites );
		$this->assertSame( $spy->get_generation(), get_blog_option( $new, $this->plugin->get_namespaced_name( 'activated' ) ) );

		switch_to_blog( $new );
		$spy->activated_sites = array();
		$spy->finish_activation();
		restore_current_blog();

		$this->assertSame( array(), $spy->activated_sites, 'A marked site does not run again.' );
	}

	/**
	 * Looping tens of thousands of sites timed out part-way; now nothing loops,
	 * so a large network is no different from a small one.
	 *
	 * @group ms-required
	 * @return void
	 */
	public function test_a_large_network_is_no_longer_skipped(): void {
		add_filter( 'wp_is_large_network', '__return_true' );

		$spy   = $this->get_network_spy();
		$other = (int) self::factory()->blog->create();
		$spy->activated_sites = array();

		$spy->run_activation( true );

		switch_to_blog( $other );
		$spy->finish_activation();
		restore_current_blog();

		remove_filter( 'wp_is_large_network', '__return_true' );

		$this->assertSame( array( get_current_blog_id(), $other ), $spy->activated_sites );
	}

	/**
	 * @group ms-required
	 * @return void
	 */
	public function test_a_throwing_activate_is_reported_not_thrown_and_retried_after_the_lock_expires(): void {
		$spy     = $this->get_network_spy();
		$other   = (int) self::factory()->blog->create();
		$marker  = $this->plugin->get_namespaced_name( 'activated' );
		$claim   = $this->plugin->get_namespaced_name( 'lock_activate' );
		$warning = array();
		$spy->run_activation( true );

		switch_to_blog( $other );
		$spy->throw_in_activate = true;
		$spy->activated_sites   = array();

		set_error_handler(
			static function ( int $level, string $message ) use ( &$warning ): bool {
				$warning[] = array( $level, $message );

				return true;
			},
			E_USER_WARNING
		);

		try {
			$spy->finish_activation();
			// A second request while the lock is held does not try again.
			$spy->throw_in_activate = false;
			$spy->finish_activation();
		} finally {
			restore_error_handler();
		}

		$this->assertCount( 1, $warning, 'The failure is reported once, as a warning.' );
		$this->assertSame( E_USER_WARNING, $warning[0][0] );
		$this->assertStringContainsString( 'boom', $warning[0][1] );
		$this->assertStringContainsString( (string) $other, $warning[0][1] );
		$this->assertFalse( get_option( $marker ), 'A failed site is not marked.' );
		$this->assertNotFalse( get_option( $claim ), 'The lock is kept.' );
		$this->assertSame( array(), $spy->activated_sites, 'The held lock stops an immediate retry.' );

		// Age the lock past its ten minutes: the stored value starts with its expiry time.
		update_option( $claim, ( time() - MINUTE_IN_SECONDS ) . '|died|1' );
		$spy->finish_activation();
		restore_current_blog();

		$this->assertSame( array( $other ), $spy->activated_sites );
		$this->assertSame( $spy->get_generation(), get_blog_option( $other, $marker ) );
		$this->assertFalse( get_blog_option( $other, $claim ) );
	}

	/**
	 * @group ms-required
	 * @return void
	 */
	public function test_a_site_whose_setup_is_in_progress_elsewhere_is_left_alone(): void {
		$spy   = $this->get_network_spy();
		$other = (int) self::factory()->blog->create();
		$spy->run_activation( true );
		$spy->activated_sites = array();

		switch_to_blog( $other );
		$elsewhere = new Lock( $this->plugin->get_namespaced_name( 'lock_activate' ), MINUTE_IN_SECONDS );
		$this->assertTrue( $elsewhere->acquire() );
		$spy->finish_activation();
		$elsewhere->release();
		restore_current_blog();

		$this->assertSame( array(), $spy->activated_sites );
	}

	/**
	 * Two first requests: the second loaded its options before the first marked
	 * the site, then finds the lock free once the first released it. It must read
	 * the marker from the database, not from its own option cache.
	 *
	 * @group ms-required
	 * @return void
	 */
	public function test_a_site_another_request_finished_meanwhile_is_not_set_up_again(): void {
		global $wpdb;

		$spy   = $this->get_network_spy();
		$other = (int) self::factory()->blog->create();
		$spy->run_activation( true );
		$spy->activated_sites = array();

		switch_to_blog( $other );
		$marker = $this->plugin->get_namespaced_name( 'activated' );

		// This request has read its options: the marker is missing.
		$this->assertFalse( get_option( $marker ) );

		// The other request finishes and marks the site, behind this request's cache.
		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => $marker,
				'option_value' => $spy->get_generation(),
				'autoload'     => 'on',
			)
		);

		$spy->finish_activation();
		restore_current_blog();

		$this->assertSame( array(), $spy->activated_sites, 'activate() ran once, in the other request.' );
	}

	/**
	 * A failing activate() on a new site must not take wp_insert_site() down:
	 * the site exists by then, and its first request tries again.
	 *
	 * @group ms-required
	 * @return void
	 */
	public function test_a_throwing_activate_on_a_new_site_is_reported_and_the_site_is_still_created(): void {
		$spy = $this->get_network_spy();
		$spy->run_activation( true );
		$spy->throw_in_activate = true;
		$spy->activated_sites   = array();
		$warning                = array();

		set_error_handler(
			static function ( int $level, string $message ) use ( &$warning ): bool {
				$warning[] = array( $level, $message );

				return true;
			},
			E_USER_WARNING
		);

		try {
			$new = (int) self::factory()->blog->create();
		} finally {
			restore_error_handler();
		}

		$this->assertGreaterThan( 0, $new, 'The site is created.' );
		$this->assertCount( 1, $warning );
		$this->assertStringContainsString( 'boom', $warning[0][1] );
		$this->assertStringContainsString( (string) $new, $warning[0][1] );
		$this->assertFalse( get_blog_option( $new, $this->plugin->get_namespaced_name( 'activated' ) ), 'The new site is not marked.' );

		// Its first request tries again.
		$spy->throw_in_activate = false;
		switch_to_blog( $new );
		$spy->finish_activation();
		restore_current_blog();

		$this->assertSame( array( $new ), $spy->activated_sites );
	}

	/**
	 * activate_site() is what a command calls, so it still throws for the caller.
	 *
	 * @group ms-required
	 * @return void
	 */
	public function test_activate_site_still_throws_for_its_caller(): void {
		$spy   = $this->get_network_spy();
		$other = (int) self::factory()->blog->create();
		$spy->throw_in_activate = true;

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'boom' );

		$spy->activate_site( $other );
	}

	/**
	 * Without the plugin being active network-wide a stale generation means
	 * nothing: it may be left from an earlier network activation.
	 *
	 * @group ms-required
	 * @return void
	 */
	public function test_a_site_does_not_set_itself_up_when_the_plugin_is_not_network_active(): void {
		$spy   = $this->get_network_spy();
		$other = (int) self::factory()->blog->create();
		$spy->run_activation( true );
		$spy->activated_sites = array();
		remove_all_filters( 'pre_site_option_active_sitewide_plugins' );

		switch_to_blog( $other );
		$spy->finish_activation();
		restore_current_blog();

		$this->assertSame( array(), $spy->activated_sites );
	}

	/**
	 * A single-site activation must not switch blogs or loop anything.
	 */
	public function test_a_single_site_activation_runs_once(): void {
		$spy = $this->plugin->get( SpyActivation::class );

		$spy->activated_sites = array();
		$spy->run_activation( false );

		$this->assertSame( array( get_current_blog_id() ), $spy->activated_sites );
		$this->assertFalse( $spy->saw_network_wide );
	}

	/**
	 * The flag is context a consumer may want -- "seed this once, not per site"
	 * -- so it has to reach activate() rather than being swallowed.
	 */
	public function test_activate_is_told_whether_the_activation_was_network_wide(): void {
		$spy = $this->plugin->get( SpyActivation::class );

		$spy->run_activation( false );
		$this->assertFalse( $spy->saw_network_wide );

		if ( is_multisite() ) {
			$spy->run_activation( true );
			$this->assertTrue( $spy->saw_network_wide );
		}
	}

	/**
	 * Pretend the plugin is network-active and return the spy.
	 *
	 * @return SpyActivation
	 */
	private function get_network_spy(): SpyActivation {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Requires a multisite install.' );
		}

		$basename = plugin_basename( $this->entry_file );

		add_filter(
			'pre_site_option_active_sitewide_plugins',
			static fn() => array( $basename => time() )
		);

		return $this->plugin->get( SpyActivation::class );
	}
}

/**
 * A concrete ActivationHandler that records whether its callbacks ran.
 */
final class SpyActivation extends ActivationHandler {

	public bool $activated   = false;
	public bool $deactivated = false;

	/**
	 * Whether activate() should fail.
	 *
	 * @var bool
	 */
	public bool $throw_in_activate = false;

	/**
	 * The site IDs activate() ran under, in order.
	 *
	 * @var int[]
	 */
	public array $activated_sites = array();

	/**
	 * Whether activate() was told this was a network activation.
	 *
	 * @var bool|null
	 */
	public ?bool $saw_network_wide = null;

	public function activate( bool $network_wide ): void {
		if ( $this->throw_in_activate ) {
			throw new \RuntimeException( 'boom' );
		}

		$this->activated         = true;
		$this->saw_network_wide  = $network_wide;
		$this->activated_sites[] = get_current_blog_id();
	}

	public function deactivate( bool $network_wide ): void { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$this->deactivated = true;
	}

	/**
	 * Widened so a test can drive the network branch directly.
	 *
	 * WordPress calls this through the activation hook, which a test cannot fire
	 * with a chosen $network_wide.
	 *
	 * @param bool $network_wide Whether the plugin was activated network-wide.
	 * @return void
	 */
	public function run_activation( bool $network_wide = false ): void {
		parent::run_activation( $network_wide );
	}

	/**
	 * Widened so a test can run the lazy check a site makes on `init`.
	 *
	 * @return void
	 */
	public function finish_activation(): void {
		parent::finish_activation();
	}

	/**
	 * The network's current generation.
	 *
	 * @return mixed
	 */
	public function get_generation() {
		return get_site_option( $this->get_plugin()->get_namespaced_name( 'network_activated' ) );
	}
}
