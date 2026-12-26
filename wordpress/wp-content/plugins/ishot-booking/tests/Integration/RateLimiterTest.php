<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Rest\RateLimiter;
use WP_UnitTestCase;

/** The shared request counter: a window that starts at the first request and is never pushed back. */
final class RateLimiterTest extends WP_UnitTestCase {

	private const WINDOW = 600;

	private bool $external;

	public function set_up(): void {
		parent::set_up();
		$this->external         = (bool) wp_using_ext_object_cache();
		$_SERVER['REMOTE_ADDR'] = sprintf( '2001:db8:%x:%x::1', wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ) );
	}

	public function tear_down(): void {
		wp_using_ext_object_cache( $this->external );
		parent::tear_down();
	}

	/** @return array<string, array{bool}> */
	public static function stores(): array {
		return array(
			'database'              => array( false ),
			'external object cache' => array( true ),
		);
	}

	private static function key( string $caller ): string {
		return 'ishot_rl_test_' . md5( $caller );
	}

	/** @dataProvider stores */
	public function test_later_requests_do_not_extend_the_window( bool $external ): void {
		wp_using_ext_object_cache( $external );
		$limiter = new RateLimiter( 'test', 3, self::WINDOW );
		$t       = time();

		$this->assertTrue( $limiter->hit( null, $t ) );
		$this->assertTrue( $limiter->hit( null, $t + 300 ) );
		$this->assertTrue( $limiter->hit( null, $t + 598 ) );
		$this->assertFalse( $limiter->hit( null, $t + 599 ), 'the fourth in one window' );

		$this->assertTrue( $limiter->hit( null, $t + 600 ), 'ten minutes after the first request, not after the last' );
		$this->assertTrue( $limiter->hit( null, $t + 700 ) );
		$this->assertTrue( $limiter->hit( null, $t + 1199 ) );
		$this->assertFalse( $limiter->hit( null, $t + 1199 ), 'the new window has the same limit' );
		$this->assertTrue( $limiter->hit( null, $t + 1200 ) );
	}

	public function test_an_ipv6_network_is_one_caller_and_an_ipv4_address_is_itself(): void {
		$this->assertSame( RateLimiter::network( '2001:db8:1:2::1' ), RateLimiter::network( '2001:db8:1:2:ffff::9' ) );
		$this->assertNotSame( RateLimiter::network( '2001:db8:1:2::1' ), RateLimiter::network( '2001:db8:1:3::1' ) );
		$this->assertNotSame( RateLimiter::network( '::ffff:192.0.2.1' ), RateLimiter::network( '::ffff:192.0.2.2' ) );
		$this->assertSame( array( '192.0.2.1', '' ), array( RateLimiter::network( '192.0.2.1' ), RateLimiter::network( '' ) ) );
	}

	public function test_asking_counts_nothing_and_a_limit_of_nought_refuses(): void {
		$one = new RateLimiter( 'test', 1, self::WINDOW );
		$this->assertSame( array( true, true, true, false ), array( $one->allows(), $one->allows(), $one->hit(), $one->allows() ) );
		$this->assertFalse( ( new RateLimiter( 'test', 0, self::WINDOW ) )->allows( 'user:1' ) );
	}

	/** The store must forget the counter when the window ends, not a full window after the last request. */
	public function test_the_counter_is_stored_only_until_its_window_ends(): void {
		$kept = array();
		add_filter(
			'expiration_of_transient_' . self::key( RateLimiter::network( $_SERVER['REMOTE_ADDR'] ) ),
			static function ( $seconds ) use ( &$kept ) {
				$kept[] = $seconds;
				return $seconds;
			}
		);
		$limiter = new RateLimiter( 'test', 5, self::WINDOW );
		$t       = time();
		foreach ( array( 0, 200, 599, 600 ) as $after ) {
			$limiter->hit( null, $t + $after );
		}
		$this->assertSame( array( 600, 400, 1, 600 ), $kept );
	}

	public function test_a_counter_written_by_the_previous_version_starts_a_new_window(): void {
		set_transient( self::key( RateLimiter::network( $_SERVER['REMOTE_ADDR'] ) ), 3, self::WINDOW ); // a bare count, with no start
		$limiter = new RateLimiter( 'test', 1, self::WINDOW );
		$this->assertSame( array( true, false ), array( $limiter->hit(), $limiter->hit() ) );
	}

	public function test_a_named_caller_is_counted_apart_from_the_address(): void {
		$limiter = new RateLimiter( 'test', 1, self::WINDOW );
		$this->assertSame( array( true, true, true ), array( $limiter->hit(), $limiter->hit( 'user:1' ), $limiter->hit( 'user:2' ) ) );

		$_SERVER['REMOTE_ADDR'] = '2001:db8:1::1';
		$this->assertSame( array( true, false ), array( $limiter->hit(), $limiter->hit( 'user:1' ) ), 'a caller keeps their count at another address' );
	}
}
