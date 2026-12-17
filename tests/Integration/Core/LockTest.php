<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Core;

use Zestry\WPToolkit\Kernel\Lock;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Lock and Plugin::with_lock(): one holder at a time, a stale lock taken over,
 * and a holder whose lock was taken over unable to touch the new one.
 *
 * Two Lock instances stand in for two requests: each has its own owner token,
 * which is all that tells two requests apart.
 *
 * @covers \Zestry\WPToolkit\Kernel\Lock
 * @covers \Zestry\WPToolkit\Kernel\Plugin::with_lock
 */
final class LockTest extends TestCase {

	private const NAME = 'zestry_test_lock_probe';

	public function tear_down(): void {
		delete_option( self::NAME );
		delete_option( 'zestry-test_lock_rebuild' );

		parent::tear_down();
	}

	public function test_a_held_lock_is_refused_to_another_request(): void {
		$first  = new Lock( self::NAME, MINUTE_IN_SECONDS );
		$second = new Lock( self::NAME, MINUTE_IN_SECONDS );

		$this->assertTrue( $first->acquire() );
		$this->assertFalse( $second->acquire() );
		$this->assertFalse( $second->is_held() );

		$first->release();

		$this->assertTrue( $second->acquire(), 'Let go, it is anyone\'s again.' );
	}

	public function test_a_lock_past_its_time_is_taken_over(): void {
		$this->store( '1|abandoned|1' );

		$this->assertTrue( ( new Lock( self::NAME, MINUTE_IN_SECONDS ) )->acquire() );
	}

	public function test_two_requests_that_both_saw_a_stale_lock_cannot_both_take_it(): void {
		$this->store( '1|abandoned|1' );

		$first  = new Lock( self::NAME, MINUTE_IN_SECONDS );
		$second = new Lock( self::NAME, MINUTE_IN_SECONDS );

		// The second request takes the stale lock over just before the first
		// one's takeover statement reaches the database.
		$interleave = static function ( string $query ) use ( $second, &$interleave ): string {
			if ( str_starts_with( $query, 'UPDATE' ) && str_contains( $query, 'abandoned' ) ) {
				remove_filter( 'query', $interleave );
				$second->acquire();
			}

			return $query;
		};
		add_filter( 'query', $interleave );

		$this->assertFalse( $first->acquire(), 'Its takeover finds the value changed.' );
		$this->assertTrue( $second->is_held() );
	}

	public function test_a_value_no_lock_wrote_counts_as_stale(): void {
		$this->store( 'garbage' );

		$this->assertTrue( ( new Lock( self::NAME, MINUTE_IN_SECONDS ) )->acquire() );
	}

	public function test_a_holder_whose_lock_was_taken_over_cannot_touch_the_new_one(): void {
		$first = new Lock( self::NAME, MINUTE_IN_SECONDS );
		$this->assertTrue( $first->acquire() );

		// The first request ran past its time.
		$this->store( '1|' . $this->stored_token() . '|1' );

		$second = new Lock( self::NAME, MINUTE_IN_SECONDS );
		$this->assertTrue( $second->acquire() );
		$taken = $this->stored();

		$first->release();

		$this->assertSame( $taken, $this->stored(), 'The second request still holds it.' );
	}

	public function test_a_holder_whose_lock_was_taken_over_is_told_to_stop(): void {
		$first = new Lock( self::NAME, MINUTE_IN_SECONDS );
		$this->assertTrue( $first->acquire() );

		$this->store( '1|' . $this->stored_token() . '|1' );
		$this->assertTrue( ( new Lock( self::NAME, MINUTE_IN_SECONDS ) )->acquire() );
		$taken = $this->stored();

		$this->assertFalse( $first->renew() );
		$this->assertFalse( $first->is_held() );
		$this->assertSame( $taken, $this->stored(), 'And renewing wrote nothing.' );
	}

	public function test_a_renewal_in_the_same_second_still_holds(): void {
		$lock = new Lock( self::NAME, MINUTE_IN_SECONDS );
		$this->assertTrue( $lock->acquire() );

		// The same expiry written again changes no row, which MySQL reports as
		// matching none.
		$this->assertTrue( $lock->renew() );
		$this->assertTrue( $lock->renew() );
		$this->assertTrue( $lock->is_held() );
	}

	public function test_release_removes_the_row(): void {
		$lock = new Lock( self::NAME, MINUTE_IN_SECONDS );
		$lock->acquire();
		$lock->release();

		$this->assertNull( $this->stored() );
		$this->assertFalse( get_option( self::NAME ), 'Nor does the option cache keep a copy.' );
	}

	public function test_a_name_as_long_as_the_column_is_taken_and_released(): void {
		$name = str_repeat( 'n', Lock::MAX_OPTION_NAME_LENGTH );

		try {
			$first = new Lock( $name, MINUTE_IN_SECONDS );

			$this->assertTrue( $first->acquire() );
			$first->release();

			$this->assertTrue( ( new Lock( $name, MINUTE_IN_SECONDS ) )->acquire(), 'Released, so it can be taken again.' );
		} finally {
			delete_option( $name );
		}
	}

	public function test_a_name_longer_than_the_column_throws_rather_than_locking_forever(): void {
		// INSERT IGNORE would store the name cut short, and release() would then delete nothing.
		$name = str_repeat( 'n', Lock::MAX_OPTION_NAME_LENGTH + 1 );

		try {
			$this->expectException( \InvalidArgumentException::class );
			$this->expectExceptionMessage( 'at most 191' );

			( new Lock( $name, MINUTE_IN_SECONDS ) )->acquire();
		} finally {
			delete_option( substr( $name, 0, Lock::MAX_OPTION_NAME_LENGTH ) );
		}
	}

	public function test_with_lock_refuses_a_name_that_makes_the_option_too_long(): void {
		$this->expectException( \InvalidArgumentException::class );

		$this->plugin->with_lock( str_repeat( 'n', 200 ), static function (): void {} );
	}

	public function test_with_lock_skips_the_work_while_another_request_holds_it(): void {
		$other = new Lock( 'zestry-test_lock_rebuild', MINUTE_IN_SECONDS );
		$other->acquire();

		$calls = 0;
		$ran   = $this->plugin->with_lock(
			'rebuild',
			static function () use ( &$calls ): void {
				++$calls;
			}
		);

		$this->assertFalse( $ran );
		$this->assertSame( 0, $calls );
	}

	public function test_with_lock_lets_go_when_the_work_throws(): void {
		try {
			$this->plugin->with_lock(
				'rebuild',
				static function (): void {
					throw new \RuntimeException( 'the work failed' );
				}
			);
			$this->fail( 'The exception reaches the caller.' );
		} catch ( \RuntimeException $exception ) {
			$this->assertSame( 'the work failed', $exception->getMessage() );
		}

		$this->assertTrue( $this->plugin->with_lock( 'rebuild', static function (): void {} ) );
	}

	public function test_with_lock_hands_the_callback_its_lock(): void {
		$held = null;

		$this->plugin->with_lock(
			'rebuild',
			static function ( Lock $lock ) use ( &$held ): void {
				$held = $lock->is_held() && $lock->renew();
			}
		);

		$this->assertTrue( $held );
		$this->assertNull( $this->read( 'zestry-test_lock_rebuild' ) );
	}

	/**
	 * Write the lock row as another request would have left it.
	 *
	 * @param string $value The stored value.
	 * @return void
	 */
	private function store( string $value ): void {
		global $wpdb;

		$wpdb->replace(
			$wpdb->options,
			array(
				'option_name'  => self::NAME,
				'option_value' => $value,
				'autoload'     => 'off',
			)
		);
	}

	/**
	 * The stored lock value, from the database.
	 *
	 * @return string|null
	 */
	private function stored(): ?string {
		return $this->read( self::NAME );
	}

	/**
	 * The owner token in the stored value.
	 *
	 * @return string
	 */
	private function stored_token(): string {
		return explode( '|', (string) $this->stored() )[1];
	}

	/**
	 * An option row's value, from the database.
	 *
	 * @param string $name The option name.
	 * @return string|null
	 */
	private function read( string $name ): ?string {
		global $wpdb;

		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );

		return null === $value ? null : (string) $value;
	}
}
