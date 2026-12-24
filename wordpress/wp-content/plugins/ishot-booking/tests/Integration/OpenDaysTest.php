<?php
namespace IShot\Booking\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use IShot\Booking\Application\BookingRequests;
use IShot\Booking\Catalog\Service;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Settings;
use PHPUnit\Framework\TestCase;

/** The month calendar: which days still have a free start. It must agree with the day view, always. */
final class OpenDaysTest extends TestCase {

	use BookingFixtures;

	private DateTimeImmutable $now;
	private Service $service;

	protected function setUp(): void {
		DeadlockingWpdb::settle();
		$this->resetBookings();
		Settings::update(
			array(
				'lead_time_hours' => 48,
				'horizon_days'    => 35,
				'weekly_hours'    => array_fill_keys( array( 1, 2, 3, 4, 5, 6 ), array( '09:00', '12:00' ) ), // closed on Sundays
				'exceptions'      => array(
					'2026-12-25' => null,                      // closed
					'2026-12-13' => array( '10:00', '14:00' ), // a Sunday that is open
				),
			)
		);
		$this->now     = new DateTimeImmutable( '2026-12-01 10:15', new DateTimeZone( 'Africa/Monrovia' ) );
		$this->service = new Service( 1, 'Portrait session', 60, 30, 30, 0.0, 0.0, true );
	}

	protected function tearDown(): void {
		delete_option( 'ishot_booking_settings' );
		update_option( 'timezone_string', 'Africa/Monrovia' );
		remove_all_filters( 'ishot_booking_request_sweep_limit' );
		DeadlockingWpdb::settle();
	}

	private function requests(): BookingRequests {
		return new BookingRequests( $this->repo, Settings::policy(), 48 );
	}

	/** @return string[] */
	private function openByDay( string $month ): array {
		$open = array();
		for ( $day = new DateTimeImmutable( "{$month}-01" ); $day->format( 'Y-m' ) === $month; $day = $day->modify( '+1 day' ) ) {
			if ( array() !== $this->requests()->startTimes( $this->service, $day->format( 'Y-m-d' ), $this->now ) ) {
				$open[] = $day->format( 'Y-m-d' );
			}
		}
		return $open;
	}

	/** @return array<string, array{string}> */
	public static function zones(): array {
		return array(
			'UTC+0'  => array( 'Africa/Monrovia' ),
			'UTC+13' => array( 'Pacific/Auckland' ), // a studio day starts on the previous UTC day
			'UTC-8'  => array( 'America/Los_Angeles' ),
		);
	}

	/** @dataProvider zones */
	public function test_open_days_match_startTimes_for_every_day_of_the_month( string $zone ): void {
		update_option( 'timezone_string', $zone );
		$local = static fn( string $at ): string => ( new DateTimeImmutable( $at, new DateTimeZone( $zone ) ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$this->bookingAt( $local( '2026-12-09 09:00' ), array( 'minutes' => 180, 'status' => BookingStatus::Confirmed ) ); // fully booked
		$this->bookingAt( $local( '2026-12-10 09:00' ), array( 'minutes' => 60, 'status' => BookingStatus::Confirmed ) ); // partly
		$this->bookingAt( $local( '2026-12-31 09:00' ), array( 'minutes' => 180, 'kind' => 'block', 'status' => BookingStatus::Confirmed ) ); // the month's last day
		$lapsed = $this->bookingAt( $local( '2026-12-11 09:00' ), array( 'minutes' => 180, 'hold' => '2026-12-01 01:00:00' ) ); // lapsed: free

		// No clean-up before the read: the lapsed hold still has its locks, and the month must see past them.
		add_filter( 'ishot_booking_request_sweep_limit', '__return_zero' );
		$this->now = $this->now->setTimezone( new DateTimeZone( $zone ) );
		$december  = $this->requests()->openDays( $this->service, '2026-12', $this->now );

		$this->assertSame( 6, $this->lockedOn( $lapsed ), 'the lapsed hold is still locked' );
		$this->assertSame( $this->openByDay( '2026-12' ), $december );
		$this->assertSame( $this->openByDay( '2027-01' ), $this->requests()->openDays( $this->service, '2027-01', $this->now ), 'the booking window ends in January' );
		$this->assertContains( '2026-12-10', $december );
		$this->assertContains( '2026-12-11', $december );
		$this->assertContains( '2026-12-13', $december, 'an open Sunday' );
		$this->assertSame( array(), array_intersect( array( '2026-12-02', '2026-12-06', '2026-12-09', '2026-12-25', '2026-12-31' ), $december ), 'too soon, Sunday, full, closed, blocked' );
	}

	private function lockedOn( int $booking ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Schema::locks() . ' WHERE booking_id = %d', $booking ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** @return array<string, array{string, string}> Zones where a day of that month has no midnight. */
	public static function missingMidnights(): array {
		return array(
			'Beirut, March'       => array( 'Asia/Beirut', '2027-03' ),
			'Santiago, September' => array( 'America/Santiago', '2027-09' ),
			'Havana, March'       => array( 'America/Havana', '2027-03' ),
		);
	}

	/** @dataProvider missingMidnights */
	public function test_a_month_in_which_the_clock_skips_midnight_keeps_its_last_day( string $zone, string $month ): void {
		update_option( 'timezone_string', $zone );
		Settings::update( array( 'horizon_days' => 60, 'weekly_hours' => array_fill_keys( range( 1, 7 ), array( '09:00', '12:00' ) ), 'exceptions' => array() ) );
		$first     = new DateTimeImmutable( "{$month}-01 12:00", new DateTimeZone( $zone ) );
		$this->now = $first->modify( '-10 days' );

		$open = $this->requests()->openDays( $this->service, $month, $this->now );

		$days = array_map( static fn( int $d ): string => sprintf( '%s-%02d', $month, $d ), range( 1, (int) $first->format( 't' ) ) );
		$this->assertSame( array_slice( $days, 0, 25 ), array_slice( $open, 0, 25 ) );
		$this->assertSame( $this->openByDay( $month ), $open );
		$this->assertContains( end( $days ), $open, 'the last day' );
	}

	public function test_months_outside_the_booking_window_have_no_open_days(): void {
		$this->assertSame( array(), $this->requests()->openDays( $this->service, '2026-11', $this->now ) );
		$this->assertSame( array(), $this->requests()->openDays( $this->service, '2027-02', $this->now ) );
	}

	public function test_a_month_reads_the_locks_once(): void {
		$this->bookingAt( '2026-12-09 09:00:00' );
		$reads = 0;
		$count = static function ( string $query ) use ( &$reads ): string {
			$reads += (int) str_contains( $query, Schema::locks() );
			return $query;
		};
		add_filter( 'query', $count );
		$open = $this->requests()->openDays( $this->service, '2026-12', $this->now );
		remove_filter( 'query', $count );

		$this->assertNotSame( array(), $open );
		$this->assertSame( 1, $reads );
	}
}
