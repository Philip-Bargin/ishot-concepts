<?php
namespace IShot\Booking\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use IShot\Booking\Application\StaffActions;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Domain\TimeRange;
use IShot\Booking\Notifications\Outbox;
use IShot\Booking\Notifications\Renderer;
use IShot\Booking\Persistence\BookingRepository;
use IShot\Booking\Persistence\NewBooking;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Settings;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The client's manage-booking link: /manage, with the token in a header. The token is the only credential, so
 * an unknown token is a 404 (never a 403 that would confirm a booking exists).
 */
final class RestClientTest extends TestCase {

	private BookingRepository $repo;
	private int $service;
	private string $monday;

	protected function setUp(): void {
		DeadlockingWpdb::settle();
		global $wpdb;
		Schema::install();
		foreach ( Schema::tables() as $table ) {
			$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		update_option( 'timezone_string', 'Africa/Monrovia' );
		update_option(
			'ishot_booking_settings',
			array(
				'lead_time_hours'     => 48,
				'cancel_cutoff_hours' => 72,
				'weekly_hours'        => array_fill_keys( array( 1, 2, 3, 4, 5, 6 ), array( '09:00', '18:00' ) ),
			)
		);
		$this->repo    = new BookingRepository( $wpdb, 30 );
		$this->service = wp_insert_post(
			array(
				'post_type'   => 'ishot_service',
				'post_status' => 'publish',
				'post_title'  => 'Portrait session',
				'meta_input'  => array(
					'duration_min'     => 60,
					'buffer_after_min' => 30,
					'deposit_amount'   => 50,
					'bookable'         => 1,
				),
			)
		);
		$_SERVER['REMOTE_ADDR'] = sprintf( '2001:db8:%x:%x::1', wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ) );
		$this->monday           = ( new DateTimeImmutable( 'today', new DateTimeZone( 'Africa/Monrovia' ) ) )->modify( '+7 days' )->modify( 'next monday' )->format( 'Y-m-d' );
	}

	protected function tearDown(): void {
		wp_delete_post( $this->service, true );
		remove_all_filters( 'ishot_booking_rate_limit' );
		DeadlockingWpdb::settle();
	}

	private static function call( string $method, string $route, array $body = array(), ?string $token = null ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/ishot/v1' . $route );
		if ( null !== $token ) {
			$request->set_header( 'X-Ishot-Manage-Token', $token );
		}
		if ( array() !== $body ) {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}
		return rest_get_server()->dispatch( $request );
	}

	/** Books through the public API and returns the manage token. */
	private function book( string $time, string $email = 'ada@example.com' ): string {
		$response = self::call(
			'POST',
			'/bookings',
			array(
				'service' => $this->service,
				'start'   => "{$this->monday}T{$time}",
				'name'    => 'Ada Test',
				'email'   => $email,
				'consent' => true,
			)
		);
		$this->assertSame( 201, $response->get_status() );
		return $response->get_data()['token'];
	}

	/** Inserts a booking at an arbitrary UTC time, bypassing policy, and returns its token. */
	private function bookAt( DateTimeImmutable $start ): string {
		$token = bin2hex( random_bytes( 32 ) );
		$this->repo->create(
			new NewBooking(
				session: new TimeRange( $start, $start->modify( '+60 minutes' ) ),
				buffer_before_min: 0,
				buffer_after_min: 0,
				status: BookingStatus::Confirmed,
				client_name: 'Ada Test',
				client_email: 'ada@example.com',
				service_id: $this->service,
				public_token_hash: hash( 'sha256', $token )
			)
		);
		return $token;
	}

	private static function hourFromNow( int $hours ): DateTimeImmutable {
		return ( new DateTimeImmutable( '@' . ( ( intdiv( time(), 3600 ) + $hours ) * 3600 ) ) )->setTimezone( new DateTimeZone( 'UTC' ) );
	}

	public function test_the_token_shows_the_booking_without_contact_details(): void {
		$token = $this->book( '10:00' );

		$response = self::call( 'GET', '/manage', array(), $token );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'requested', $data['status'] );
		$this->assertSame( "{$this->monday}T10:00:00+00:00", $data['start'] );
		$this->assertSame( 'Portrait session', $data['service']['title'] );
		$this->assertTrue( $data['can_cancel'] );
		$this->assertTrue( $data['can_reschedule'] );
		$this->assertSame( "{$this->monday}T10:00:00+00:00", ( new DateTimeImmutable( $data['change_deadline'] ) )->modify( '+72 hours' )->format( DATE_ATOM ) );
		$this->assertStringNotContainsString( 'ada@example.com', wp_json_encode( $data ) );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
	}

	public function test_unknown_and_malformed_tokens_are_404(): void {
		$this->book( '10:00' );

		$this->assertSame( 404, self::call( 'GET', '/manage', array(), str_repeat( 'a', 64 ) )->get_status() );
		$this->assertSame( 404, self::call( 'GET', '/manage', array(), 'not-a-token' )->get_status() );
	}

	public function test_client_cancels_before_the_cut_off_and_the_slot_is_freed(): void {
		$token = $this->book( '10:00' );

		$response = self::call( 'PATCH', '/manage', array( 'action' => 'cancel' ), $token );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'cancelled', $response->get_data()['status'] );
		$this->assertFalse( $response->get_data()['can_cancel'] );
		$this->assertSame( array(), $this->repo->lockedUnits( 1, "{$this->monday} 00:00:00", "{$this->monday} 23:59:59" ) );
		$events = $this->repo->events( 1 );
		$this->assertSame( array( 'by' => 'client' ), json_decode( end( $events )['payload'], true ) );
	}

	public function test_inside_the_cut_off_the_client_must_contact_the_studio(): void {
		$token = $this->bookAt( self::hourFromNow( 48 ) );

		$view   = self::call( 'GET', '/manage', array(), $token )->get_data();
		$cancel = self::call( 'PATCH', '/manage', array( 'action' => 'cancel' ), $token );

		$this->assertFalse( $view['can_cancel'] );
		$this->assertFalse( $view['can_reschedule'] );
		$this->assertSame( 422, $cancel->get_status() );
		$this->assertSame( 'ishot_past_cutoff', $cancel->get_data()['code'] );
		$this->assertSame( 'confirmed', $this->repo->find( 1 )['status'] );
	}

	public function test_client_reschedules_to_a_free_time(): void {
		$token = $this->book( '10:00' );

		$response = self::call( 'PATCH', '/manage', array( 'action' => 'reschedule', 'start' => "{$this->monday}T15:00" ), $token );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( "{$this->monday}T15:00:00+00:00", $response->get_data()['start'] );
		$this->assertSame( "{$this->monday}T16:00:00+00:00", $response->get_data()['end'] );
		$this->assertSame( '2', $this->repo->find( 1 )['version'] );
	}

	public function test_a_reschedule_that_keeps_losing_deadlocks_gets_a_clean_503_and_keeps_the_booking(): void {
		$token = $this->book( '10:00' );

		DeadlockingWpdb::swapIn();
		try {
			$response = self::call( 'PATCH', '/manage', array( 'action' => 'reschedule', 'start' => "{$this->monday}T15:00" ), $token );
		} finally {
			DeadlockingWpdb::restore();
		}

		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( 'ishot_busy', $response->get_data()['code'] );
		$this->assertSame( '2', $response->get_headers()['Retry-After'] ?? null );
		$this->assertSame( "{$this->monday} 10:00:00", $this->repo->find( 1 )['start_utc'] );
	}

	public function test_a_cancel_that_keeps_losing_its_row_lock_gets_a_clean_503_and_keeps_the_booking(): void {
		$token = $this->book( '10:00' );
		$locks = $this->repo->lockedUnits( 1, "{$this->monday} 00:00:00", "{$this->monday} 23:59:59" );

		DeadlockingWpdb::swapIn()->deadlock_row_locks = true;
		try {
			$response = self::call( 'PATCH', '/manage', array( 'action' => 'cancel' ), $token );
		} finally {
			DeadlockingWpdb::restore();
		}

		$this->assertSame( array( 503, 'ishot_busy' ), array( $response->get_status(), $response->get_data()['code'] ) );
		$this->assertSame( '2', $response->get_headers()['Retry-After'] ?? null );
		$this->assertNotSame( 'cancelled', $this->repo->find( 1 )['status'] );
		$this->assertSame( $locks, $this->repo->lockedUnits( 1, "{$this->monday} 00:00:00", "{$this->monday} 23:59:59" ), 'the slot is still held' );
	}

	public function test_rescheduling_onto_a_taken_time_offers_alternatives_and_keeps_the_booking(): void {
		$token = $this->book( '10:00' );
		$this->book( '14:00', 'bea@example.com' ); // holds 14:00–15:30

		$response = self::call( 'PATCH', '/manage', array( 'action' => 'reschedule', 'start' => "{$this->monday}T14:30" ), $token );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'ishot_slot_taken', $response->get_data()['code'] );
		$this->assertNotEmpty( $response->get_data()['data']['alternatives'] );
		$this->assertSame( "{$this->monday} 10:00:00", $this->repo->find( 1 )['start_utc'] );
	}

	public function test_rescheduling_must_follow_studio_policy(): void {
		$token  = $this->book( '10:00' );
		$sunday = ( new DateTimeImmutable( $this->monday ) )->modify( '-1 day' )->format( 'Y-m-d' );

		$response = self::call( 'PATCH', '/manage', array( 'action' => 'reschedule', 'start' => "{$sunday}T10:00" ), $token );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( 'ishot_outside_hours', $response->get_data()['code'] );
	}

	public function test_a_cancelled_booking_cannot_be_changed_again(): void {
		$token = $this->book( '10:00' );
		self::call( 'PATCH', '/manage', array( 'action' => 'cancel' ), $token );

		$again = self::call( 'PATCH', '/manage', array( 'action' => 'reschedule', 'start' => "{$this->monday}T15:00" ), $token );

		$this->assertSame( 422, $again->get_status() );
		$this->assertSame( 'ishot_not_changeable', $again->get_data()['code'] );

		// A retried cancel (e.g. after a proxy 503 hid the first answer) is told the same, not a 500.
		$retry = self::call( 'PATCH', '/manage', array( 'action' => 'cancel' ), $token );
		$this->assertSame( array( 422, 'ishot_not_changeable' ), array( $retry->get_status(), $retry->get_data()['code'] ) );
	}

	public function test_the_link_stops_working_thirty_days_after_the_session(): void {
		$recent = $this->bookAt( self::hourFromNow( -24 * 29 ) );
		$old    = $this->bookAt( self::hourFromNow( -24 * 31 ) );

		$this->assertSame( 200, self::call( 'GET', '/manage', array(), $recent )->get_status() );
		$this->assertSame( 404, self::call( 'GET', '/manage', array(), $old )->get_status() );
	}

	public function test_guessing_tokens_is_rate_limited(): void {
		add_filter( 'ishot_booking_manage_rate_limit', static fn() => 2 );

		self::call( 'GET', '/manage', array(), str_repeat( 'b', 64 ) );
		self::call( 'GET', '/manage', array(), str_repeat( 'c', 64 ) );

		$this->assertSame( 429, self::call( 'GET', '/manage', array(), str_repeat( 'd', 64 ) )->get_status() );
		remove_all_filters( 'ishot_booking_manage_rate_limit' );
	}

	public function test_reference_matches_the_email(): void {
		$response = self::call( 'POST', '/bookings', array( 'service' => $this->service, 'start' => "{$this->monday}T10:00", 'name' => 'Ada Test', 'email' => 'ada@example.com', 'consent' => true ) )->get_data();
		$rows     = ( new Outbox() )->forBooking( 1 );
		$email    = ( new Renderer() )->render( $rows[0], new DateTimeImmutable( 'now' ) )->text;

		$this->assertSame( '#1', $response['reference'] );
		$this->assertStringContainsString( "Reference: {$response['reference']}\n", $email );
		$this->assertSame( $response['reference'], self::call( 'GET', '/manage', array(), $response['token'] )->get_data()['reference'] );
	}

	public function test_instructions_only_while_the_deposit_is_due(): void {
		Settings::update( array( 'currency' => 'LRD', 'deposit_instructions' => 'Pay at the studio.' ) );
		$token   = $this->book( '10:00' );
		$deposit = static fn(): array => self::call( 'GET', '/manage', array(), $token )->get_data()['deposit'];
		$staff   = new StaffActions( $this->repo );

		$this->assertSame( array( 'amount' => null, 'currency' => 'LRD', 'status' => 'none', 'instructions' => null ), $deposit() );
		$staff->perform( 1, 'request_deposit', 1, 1, array( 'deposit_amount' => 50.5 ) );
		$this->assertSame( array( 'amount' => 50.5, 'currency' => 'LRD', 'status' => 'awaiting', 'instructions' => 'Pay at the studio.' ), $deposit() );
		$staff->perform( 1, 'deposit_received', 2, 1 );
		$this->assertSame( array( 'amount' => 50.5, 'currency' => 'LRD', 'status' => 'received', 'instructions' => null ), $deposit() );
	}

	public function test_instructions_stop_when_the_booking_is_cancelled_or_its_hold_lapses(): void {
		global $wpdb;
		$staff = new StaffActions( $this->repo );
		$first = $this->book( '10:00' );
		$staff->perform( 1, 'request_deposit', 1, 1 );
		$this->assertSame( 'cancelled', self::call( 'PATCH', '/manage', array( 'action' => 'cancel' ), $first )->get_data()['status'] );
		$this->assertNull( self::call( 'GET', '/manage', array(), $first )->get_data()['deposit']['instructions'] );

		$second = $this->book( '14:00' );
		$staff->perform( 2, 'request_deposit', 1, 1 );
		$wpdb->update( Schema::bookings(), array( 'hold_expires_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'id' => 2 ) );
		$view = self::call( 'GET', '/manage', array(), $second )->get_data();
		$this->assertSame( array( 'expired', null ), array( $view['status'], $view['deposit']['instructions'] ) );
	}

	public function test_a_deposit_the_studio_entered_no_amount_for_is_not_shown_as_zero(): void {
		$token = $this->book( '10:00' );
		( new StaffActions( $this->repo ) )->perform( 1, 'request_deposit', 1, 1, array( 'deposit_amount' => 0.0 ) );

		$deposit = self::call( 'GET', '/manage', array(), $token )->get_data()['deposit'];
		$this->assertNull( $deposit['amount'] );
		$this->assertSame( 'The studio will send you the payment details by email.', $deposit['instructions'], 'nothing entered: no "reply to this email" on a web page' );
		$this->assertSame( '0.00', $this->repo->find( 1 )['deposit_amount'], 'stored as staff left it' );
	}

	public function test_a_forwarded_link_shows_no_email_or_phone(): void {
		global $wpdb;
		$token = $this->book( '10:00' );
		$wpdb->update( Schema::bookings(), array( 'client_phone' => '0770000111', 'notes' => 'A private note' ), array( 'id' => 1 ) );
		( new StaffActions( $this->repo ) )->perform( 1, 'request_deposit', 1, 1 );

		$body = wp_json_encode( self::call( 'GET', '/manage', array(), $token )->get_data() );
		foreach ( array( 'ada@example.com', '0770000111', 'A private note', $token, hash( 'sha256', $token ) ) as $private ) {
			$this->assertStringNotContainsString( $private, $body );
		}
	}
}
