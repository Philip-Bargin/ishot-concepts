<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Frontend\ManageUrl;
use IShot\Booking\Settings;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Phase 3e Task 6: the free times a booking can move to, GET /manage/availability and /manage/availability/month. They
 * follow the booking's own length and buffers, as the change itself does, whatever became of its service.
 */
final class ManageTimesTest extends WP_UnitTestCase {

	use BookingFixtures;

	private const TOKEN = 'abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789';

	private string $day;

	public function set_up(): void {
		parent::set_up();
		$this->resetBookings();
		Settings::update(
			array(
				'lead_time_hours'     => 48,
				'cancel_cutoff_hours' => 48,
				'weekly_hours'        => array_fill_keys( range( 1, 7 ), array( '09:00', '12:00' ) ),
			)
		);
		$_SERVER['REMOTE_ADDR'] = sprintf( '2001:db8:%x:%x::1', wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ) );
		$this->day              = gmdate( 'Y-m-d', strtotime( '+10 days' ) ); // Africa/Monrovia is UTC.
	}

	private function service( array $meta = array() ): int {
		return self::factory()->post->create(
			array(
				'post_type'  => 'ishot_service',
				'post_title' => 'Portrait',
				'meta_input' => $meta + array(
					'bookable'     => '1',
					'duration_min' => 60,
				),
			)
		);
	}

	private function read( string $path, array $query, ?string $token = self::TOKEN ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', "/ishot/v1{$path}" );
		$request->set_query_params( $query );
		if ( null !== $token ) {
			$request->set_header( ManageUrl::HEADER, $token );
		}
		return rest_do_request( $request );
	}

	/** @return string[] */
	private function times( ?string $day = null ): array {
		$response = $this->read( '/manage/availability', array( 'date' => $day ?? $this->day ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( 'no-store', $response->get_headers()['Cache-Control'] );
		$this->assertSame( $day ?? $this->day, $response->get_data()['date'] );
		return $response->get_data()['times'];
	}

	private function move( string $start ): WP_REST_Response {
		$request = new WP_REST_Request( 'PATCH', '/ishot/v1/manage' );
		$request->set_header( ManageUrl::HEADER, self::TOKEN );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( array( 'action' => 'reschedule', 'start' => $start ) ) );
		return rest_do_request( $request );
	}

	public function test_times_follow_the_bookings_own_length_when_the_service_was_edited(): void {
		$service = $this->service();
		$this->bookingAt( "{$this->day} 09:00:00", array( 'service' => $service, 'token' => self::TOKEN, 'minutes' => 120 ) );
		// The service now takes 60 minutes: its own list would offer 11:00, which this booking of two hours cannot have.
		$this->assertSame( array( '09:30', '10:00' ), $this->times() );
		$this->assertSame( 422, $this->move( "{$this->day}T11:00" )->get_status() );
		$this->assertSame( 200, $this->move( "{$this->day}T10:00" )->get_status() );
	}

	public function test_a_withdrawn_or_deleted_service_does_not_matter(): void {
		$service = $this->service( array( 'bookable' => '0' ) );
		$this->bookingAt( "{$this->day} 09:00:00", array( 'service' => $service, 'token' => self::TOKEN ) );
		$expected = array( '09:30', '10:00', '10:30', '11:00' );
		$this->assertSame( $expected, $this->times() );
		wp_delete_post( $service, true );
		$this->assertSame( $expected, $this->times() );
	}

	public function test_others_bookings_block_and_the_own_one_does_not(): void {
		$this->bookingAt( "{$this->day} 09:00:00", array( 'token' => self::TOKEN ) );
		$this->bookingAt( "{$this->day} 11:00:00", array( 'status' => BookingStatus::Confirmed ) );
		$this->assertSame( array( '09:30', '10:00' ), $this->times(), 'its own current start is no new time' );
	}

	public function test_every_time_offered_is_accepted(): void {
		$this->bookingAt( "{$this->day} 09:00:00", array( 'token' => self::TOKEN, 'minutes' => 90, 'after' => 30 ) );
		$this->bookingAt( "{$this->day} 11:30:00", array( 'minutes' => 30 ) );
		foreach ( $this->times() as $time ) {
			$this->assertSame( 200, $this->move( "{$this->day}T{$time}" )->get_status(), $time );
		}
	}

	public function test_the_month_lists_the_same_days(): void {
		$this->bookingAt( "{$this->day} 09:00:00", array( 'token' => self::TOKEN, 'minutes' => 180 ) );
		$month    = substr( $this->day, 0, 7 );
		$response = $this->read( '/manage/availability/month', array( 'month' => $month ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( 'no-store', $response->get_headers()['Cache-Control'] );
		$data = $response->get_data();
		$this->assertSame( array( 'month', 'today', 'first_month', 'last_month', 'open' ), array_keys( $data ) );
		$this->assertNotContains( $this->day, $data['open'], 'the only start of that day is the one it has' );
		$expected = array();
		for ( $n = 1; $n <= (int) gmdate( 't', strtotime( "{$month}-01" ) ); $n++ ) {
			$day = sprintf( '%s-%02d', $month, $n );
			if ( array() !== $this->times( $day ) ) {
				$expected[] = $day;
			}
		}
		$this->assertSame( $expected, $data['open'] );
	}

	/** @return array<string, array{string, array<string, string>}> */
	public static function routes(): array {
		return array(
			'day'   => array( '/manage/availability', array( 'date' => gmdate( 'Y-m-d', strtotime( '+10 days' ) ) ) ),
			'month' => array( '/manage/availability/month', array( 'month' => gmdate( 'Y-m', strtotime( '+10 days' ) ) ) ),
		);
	}

	/** @dataProvider routes */
	public function test_without_the_link_there_is_nothing_to_see( string $path, array $query ): void {
		$this->bookingAt( "{$this->day} 09:00:00", array( 'token' => self::TOKEN ) );
		foreach ( array( null, '', 'abc', str_repeat( '0', 64 ) ) as $token ) {
			$response = $this->read( $path, $query, $token );
			$this->assertSame( array( 404, 'ishot_not_found' ), array( $response->get_status(), $response->get_data()['code'] ) );
		}
		$this->assertSame( 404, $this->read( $path, $query + array( 'token' => self::TOKEN ), null )->get_status(), 'never from the address' );
	}

	/** @dataProvider routes */
	public function test_a_booking_that_cannot_be_changed_has_no_times( string $path, array $query ): void {
		$id = $this->bookingAt( "{$this->day} 09:00:00", array( 'token' => self::TOKEN ) );
		$this->repo->transition( $id, BookingStatus::Cancelled, (int) $this->repo->find( $id )['version'] );
		$response = $this->read( $path, $query );
		$this->assertSame( array( 422, 'ishot_not_changeable' ), array( $response->get_status(), $response->get_data()['code'] ) );
	}

	/** @dataProvider routes */
	public function test_it_shares_the_allowance_for_reading( string $path, array $query ): void {
		add_filter( 'ishot_booking_read_rate_limit', static fn(): int => 1 );
		$this->bookingAt( "{$this->day} 09:00:00", array( 'token' => self::TOKEN ) );
		$this->assertSame( 200, $this->read( $path, $query )->get_status() );
		$this->assertSame( 429, $this->read( $path, $query )->get_status() );
	}

	public function test_a_malformed_day_or_month_is_refused(): void {
		$this->bookingAt( "{$this->day} 09:00:00", array( 'token' => self::TOKEN ) );
		$this->assertSame( 400, $this->read( '/manage/availability', array( 'date' => '2026-02-31' ) )->get_status() );
		$this->assertSame( 400, $this->read( '/manage/availability', array() )->get_status() );
		$other = $this->read( '/manage/availability', array( 'date' => $this->day, 'month' => 'x' ) );
		$this->assertSame( array( 'date', 'times' ), array_keys( $other->get_data() ), 'another route\'s argument is not read' );
		$this->assertSame( 400, $this->read( '/manage/availability/month', array( 'month' => '2026-13' ) )->get_status() );
	}

	/** @return array<string, array{string}> */
	public static function clockChanges(): array {
		return array(
			'to summer time' => array( 'last sunday of march' ),
			'to winter time' => array( 'last sunday of october' ),
		);
	}

	/**
	 * Studio time is the site's: with an offset, and on both sides of a change of the clocks. One change per test: emptying
	 * the tables in between would commit these settings.
	 *
	 * @dataProvider clockChanges
	 */
	public function test_times_are_studio_time_in_a_zone_with_summer_time( string $change ): void {
		update_option( 'timezone_string', 'Europe/Paris' );
		Settings::update( array( 'horizon_days' => 400 ) );
		$paris = new \DateTimeZone( 'Europe/Paris' );
		$day   = new \DateTimeImmutable( $change . ' ' . gmdate( 'Y' ), $paris );
		if ( $day < new \DateTimeImmutable( '+10 days' ) ) {
			$day = new \DateTimeImmutable( $change . ' ' . ( (int) gmdate( 'Y' ) + 1 ), $paris );
		}
		$date  = $day->format( 'Y-m-d' );
		$start = ( new \DateTimeImmutable( "{$date} 09:30", $paris ) )->setTimezone( new \DateTimeZone( 'UTC' ) );
		$this->bookingAt( $start->format( 'Y-m-d H:i:s' ), array( 'token' => self::TOKEN ) );
		$this->assertSame( array( '09:00', '10:00', '10:30', '11:00' ), $this->times( $date ) );
		$this->assertSame( 200, $this->move( "{$date}T11:00" )->get_status() );
		$this->assertSame( array( '09:00', '09:30', '10:00', '10:30' ), $this->times( $date ) );
	}

	public function test_a_lapsed_hold_of_somebody_else_is_free_and_can_be_taken(): void {
		$this->bookingAt( "{$this->day} 09:00:00", array( 'token' => self::TOKEN ) );
		$this->bookingAt( "{$this->day} 11:00:00", array( 'hold' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ) );
		$this->assertContains( '11:00', $this->times() );
		$this->assertSame( 200, $this->move( "{$this->day}T11:00" )->get_status() );
	}

	public function test_a_booking_that_names_no_service_has_times(): void {
		$id = $this->bookingAt( "{$this->day} 09:00:00", array( 'token' => self::TOKEN ) );
		$this->assertNull( $this->repo->find( $id )['service_id'] );
		$this->assertSame( array( '09:30', '10:00', '10:30', '11:00' ), $this->times() );
	}

	/** Refusals too: a cache in front of the site must not show one visitor's answer to another. */
	public function test_no_answer_of_the_booking_routes_may_be_stored(): void {
		foreach ( array( '/manage', '/manage/availability', '/manage/calendar.ics', '/bookings/' . str_repeat( '0', 64 ) ) as $path ) {
			$request  = new WP_REST_Request( 'GET', "/ishot/v1{$path}" );
			$response = apply_filters( 'rest_post_dispatch', rest_do_request( $request ), rest_get_server(), $request );
			$this->assertGreaterThanOrEqual( 400, $response->get_status() );
			$this->assertSame( 'no-store, private', $response->get_headers()['Cache-Control'] ?? '', $path );
		}
		$request  = new WP_REST_Request( 'GET', '/ishot/v1/services' );
		$response = apply_filters( 'rest_post_dispatch', rest_do_request( $request ), rest_get_server(), $request );
		$this->assertStringNotContainsString( 'private', $response->get_headers()['Cache-Control'] ?? '' );
	}
}
