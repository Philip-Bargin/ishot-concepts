<?php
namespace IShot\Booking\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use IShot\Booking\Notifications\Outbox;
use IShot\Booking\Notifications\Renderer;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Rest\Format;
use IShot\Booking\Roles;
use PHPUnit\Framework\TestCase;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Public booking API (ishot/v1). Plain TestCase for the same reason as BookingRepositoryTest:
 * the API's own transactions must run against real InnoDB tables.
 */
final class RestBookingsTest extends TestCase {

	private int $service;
	/** @var int[] */
	private array $posts = array();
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
				'horizon_days'        => 180,
				'granularity_minutes' => 30,
				'hold_hours'          => 48,
				'weekly_hours'        => array_fill_keys( array( 1, 2, 3, 4, 5, 6 ), array( '09:00', '18:00' ) ),
			)
		);
		$this->service = $this->makeService( 'Portrait session', 60, 30, true );

		// A fresh address per test so rate-limit counters never carry over between tests.
		$_SERVER['REMOTE_ADDR'] = sprintf( '2001:db8:%x:%x::1', wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ) );

		// A Monday 8–14 days ahead: past the 48-hour lead time, inside the horizon, studio open.
		$tz           = new DateTimeZone( 'Africa/Monrovia' );
		$this->monday = ( new DateTimeImmutable( 'today', $tz ) )->modify( '+7 days' )->modify( 'next monday' )->format( 'Y-m-d' );
	}

	protected function tearDown(): void {
		foreach ( $this->posts as $id ) {
			wp_delete_post( $id, true );
		}
		remove_all_filters( 'ishot_booking_rate_limit' );
		remove_all_filters( 'ishot_booking_read_rate_limit' );
		DeadlockingWpdb::settle();
	}

	private function makeService( string $title, int $duration, int $buffer_after, bool $bookable ): int {
		$id = wp_insert_post(
			array(
				'post_type'   => 'ishot_service',
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => array(
					'duration_min'      => $duration,
					'buffer_before_min' => 0,
					'buffer_after_min'  => $buffer_after,
					'price_from'        => 150,
					'deposit_amount'    => 50,
					'bookable'          => $bookable ? 1 : 0,
				),
			)
		);
		$this->posts[] = $id;
		return $id;
	}

	private static function request( string $method, string $route, array $params = array(), array $headers = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/ishot/v1' . $route );
		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( $params ) );
		}
		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}
		return rest_get_server()->dispatch( $request );
	}

	private function book( string $time, array $overrides = array(), array $headers = array() ): WP_REST_Response {
		return self::request(
			'POST',
			'/bookings',
			array_merge(
				array(
					'service' => $this->service,
					'start'   => "{$this->monday}T{$time}",
					'name'    => 'Ada Test',
					'email'   => 'ada@example.com',
					'phone'   => '+231 88 000 0000',
					'consent' => true,
					'website' => '',
				),
				$overrides
			),
			$headers
		);
	}

	private static function bookingCount(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::bookings() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function test_request_creates_a_booking_and_returns_a_manage_token_stored_only_as_a_hash(): void {
		global $wpdb;
		$response = $this->book( '10:00' );

		$this->assertSame( 201, $response->get_status() );
		$body = $response->get_data();
		$this->assertSame( 'requested', $body['status'] );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $body['token'] );
		$this->assertSame( "{$this->monday}T10:00:00+00:00", $body['start'] );
		$this->assertSame( "{$this->monday}T11:00:00+00:00", $body['end'] );

		$row = $wpdb->get_row( 'SELECT * FROM ' . Schema::bookings(), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->assertSame( hash( 'sha256', $body['token'] ), $row['public_token_hash'] );
		$this->assertStringNotContainsString( $body['token'], wp_json_encode( $row ) );
		$this->assertNotNull( $row['hold_expires_at'] );
	}

	public function test_a_request_that_keeps_losing_deadlocks_gets_a_clean_503_to_retry(): void {
		DeadlockingWpdb::swapIn(); // every slot-lock insert is a deadlock victim; the time is free
		try {
			$response = $this->book( '10:00' );
		} finally {
			DeadlockingWpdb::restore();
		}

		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( 'ishot_busy', $response->get_data()['code'] );
		$this->assertSame( '2', $response->get_headers()['Retry-After'] ?? null, 'tells the client when to retry' );
		$this->assertSame( array( 'status' => 503, 'retry_after' => 2 ), $response->get_data()['data'] );
		$this->assertStringNotContainsStringIgnoringCase( 'deadlock', wp_json_encode( $response->get_data() ), 'no database detail leaks' );
		$this->assertSame( 0, self::bookingCount() );
	}

	public function test_overlapping_request_gets_409_with_the_nearest_free_times(): void {
		$this->assertSame( 201, $this->book( '10:00' )->get_status() );

		// 10:00–11:00 + 30 min buffer holds 10:00, 10:30, 11:00. A 10:30 start would need 10:30–12:00.
		$response = $this->book( '10:30', array( 'email' => 'bea@example.com' ) );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'ishot_slot_taken', $response->get_data()['code'] );
		$this->assertSame(
			array( "{$this->monday}T11:30:00+00:00", "{$this->monday}T12:00:00+00:00", "{$this->monday}T12:30:00+00:00" ),
			$response->get_data()['data']['alternatives']
		);
		$this->assertSame( 1, self::bookingCount() );
	}

	public function test_the_client_chooses_how_long_the_session_is(): void {
		$saved = $this->book( '10:00', array( 'duration_min' => 180 ) );
		$this->assertSame( 201, $saved->get_status() );
		$this->assertSame( array( "{$this->monday}T10:00:00+00:00", "{$this->monday}T13:00:00+00:00" ), array( $saved->get_data()['start'], $saved->get_data()['end'] ) );

		// The whole of it is held, and 30 minutes after it.
		$bea = array( 'email' => 'bea@example.com' );
		$this->assertSame( 409, $this->book( '12:30', $bea )->get_status() );
		$this->assertSame( 409, $this->book( '13:00', $bea )->get_status() );
		$this->assertSame( 409, $this->book( '09:00', $bea + array( 'duration_min' => 120 ) )->get_status() );
		$this->assertSame( 201, $this->book( '13:30', $bea )->get_status() );
	}

	public function test_the_alternatives_are_for_the_length_that_was_asked_for(): void {
		$this->assertSame( 201, $this->book( '12:00' )->get_status() ); // Held to 13:30.
		$response = $this->book( '11:30', array( 'email' => 'bea@example.com', 'duration_min' => 240 ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( "{$this->monday}T13:30:00+00:00", $response->get_data()['data']['alternatives'][0] );
		$this->assertSame( "{$this->monday}T14:00:00+00:00", $response->get_data()['data']['alternatives'][1] );
		$this->assertStringStartsNotWith( $this->monday, $response->get_data()['data']['alternatives'][2] );
	}

	public function test_a_length_that_is_not_offered_is_refused(): void {
		foreach ( array( 30, 75 ) as $minutes ) {
			$response = $this->book( '10:00', array( 'duration_min' => $minutes ) );
			$this->assertSame( array( 422, 'ishot_invalid_length' ), array( $response->get_status(), $response->get_data()['code'] ) );
		}
		$late = $this->book( '16:00', array( 'duration_min' => 180 ) );
		$this->assertSame( array( 422, 'ishot_outside_hours' ), array( $late->get_status(), $late->get_data()['code'] ) );
		foreach ( array( 0, -60, 1441, 'long' ) as $minutes ) {
			$this->assertSame( 400, $this->book( '10:00', array( 'duration_min' => $minutes ) )->get_status() );
		}
		$this->assertSame( 0, self::bookingCount() );
	}

	public function test_availability_says_how_long_a_session_can_be(): void {
		$this->assertSame( 201, $this->book( '14:00' )->get_status() );
		$data = self::request( 'GET', '/availability', array( 'service' => $this->service, 'date' => $this->monday ) )->get_data();
		$this->assertSame( array( 60, 30 ), array( $data['min'], $data['step'] ) );
		$longest = (array) $data['longest'];
		$this->assertSame( $data['times'], array_keys( $longest ) );
		$this->assertSame( array( 240, 210, 150, 60 ), array( $longest['09:00'], $longest['10:00'], $longest['15:30'], $longest['17:00'] ) ); // 4 hours at most; from 10:00, 13:30 and the buffer reach the booking.

		// What is offered can be booked, and nothing longer.
		$bea = array( 'email' => 'bea@example.com' );
		$this->assertSame( 409, $this->book( '10:00', $bea + array( 'duration_min' => 240 ) )->get_status() );
		$this->assertSame( 201, $this->book( '10:00', $bea + array( 'duration_min' => 210 ) )->get_status() );
	}

	public function test_a_session_lasts_four_hours_at_most(): void {
		$this->assertSame( 240, \IShot\Booking\Settings::int( 'max_session_minutes' ) );
		$long = $this->book( '09:00', array( 'duration_min' => 270 ) );
		$this->assertSame( array( 422, 'ishot_invalid_length' ), array( $long->get_status(), $long->get_data()['code'] ) );
		$this->assertSame( 0, self::bookingCount() );
		$this->assertSame( 201, $this->book( '09:00', array( 'duration_min' => 240 ) )->get_status() );
	}

	public function test_a_service_longer_than_the_limit_keeps_its_own_length(): void {
		$wedding = array( 'service' => $this->makeService( 'Wedding', 480, 0, true ) );
		$this->assertSame( 422, $this->book( '09:00', $wedding + array( 'duration_min' => 510 ) )->get_status() );
		$this->assertSame( 201, $this->book( '09:00', $wedding + array( 'duration_min' => 480 ) )->get_status() );
	}

	public function test_policy_violation_is_rejected_with_422_and_a_reason(): void {
		$tomorrow = ( new DateTimeImmutable( 'tomorrow', new DateTimeZone( 'Africa/Monrovia' ) ) )->format( 'Y-m-d' );
		$response = $this->book( '10:00', array( 'start' => "{$tomorrow}T10:00" ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( 'ishot_too_soon', $response->get_data()['code'] );
		$this->assertSame( 0, self::bookingCount() );
	}

	public function test_missing_or_invalid_fields_are_rejected_with_400(): void {
		$this->assertSame( 400, $this->book( '10:00', array( 'email' => 'not-an-email' ) )->get_status() );
		$this->assertSame( 400, $this->book( '10:00', array( 'consent' => false ) )->get_status() );
		$this->assertSame( 400, $this->book( '10:00', array( 'name' => str_repeat( 'x', 101 ) ) )->get_status() );
		$this->assertSame( 400, $this->book( '10:00', array( 'start' => 'next tuesday' ) )->get_status() );
		$this->assertSame( 0, self::bookingCount() );
	}

	public function test_unknown_or_unbookable_service_is_rejected(): void {
		$hidden = $this->makeService( 'Archive only', 60, 0, false );

		$this->assertSame( 'ishot_unknown_service', $this->book( '10:00', array( 'service' => 999999 ) )->get_data()['code'] );
		$this->assertSame( 'ishot_unknown_service', $this->book( '10:00', array( 'service' => $hidden ) )->get_data()['code'] );
		$this->assertSame( 0, self::bookingCount() );
	}

	public function test_filled_honeypot_is_accepted_silently_but_nothing_is_saved(): void {
		$response = $this->book( '10:00', array( 'website' => 'http://spam.example' ) );

		$this->assertSame( 202, $response->get_status() );
		$this->assertArrayNotHasKey( 'token', $response->get_data() );
		$this->assertSame( 0, self::bookingCount() );
	}

	public function test_retry_with_the_same_idempotency_key_returns_the_original_booking(): void {
		$headers = array( 'Idempotency-Key' => 'c0ffee00-0000-4000-8000-000000000001' );
		$first   = $this->book( '10:00', array(), $headers );
		$second  = $this->book( '10:00', array(), $headers );

		$this->assertSame( 201, $first->get_status() );
		$this->assertSame( 200, $second->get_status() );
		$this->assertTrue( $second->get_data()['replayed'] );
		$this->assertArrayNotHasKey( 'token', $second->get_data() );
		$this->assertSame( 1, self::bookingCount() );
	}

	public function test_too_many_requests_from_one_address_get_429(): void {
		add_filter( 'ishot_booking_rate_limit', static fn() => 2 );

		$this->assertSame( 201, $this->book( '10:00' )->get_status() );
		$this->assertSame( 201, $this->book( '14:00' )->get_status() );
		$this->assertSame( 429, $this->book( '16:00' )->get_status() );
		$this->assertSame( 2, self::bookingCount() );
	}

	public function test_one_address_holds_three_unanswered_requests_at_most(): void {
		global $wpdb;
		$first = array( 'Idempotency-Key' => 'first-0123456789abcdef' );
		$this->assertSame( 201, $this->book( '09:00', array(), $first )->get_status() );
		$this->assertSame( array( 201, 201 ), array( $this->book( '11:00' )->get_status(), $this->book( '13:00' )->get_status() ) );

		$fourth = $this->book( '15:00', array( 'email' => 'ADA@example.com' ) );
		$this->assertSame( array( 422, 'ishot_too_many_open' ), array( $fourth->get_status(), $fourth->get_data()['code'] ) );
		$this->assertSame( 3, self::bookingCount() );
		$this->assertSame( 200, $this->book( '09:00', array(), $first )->get_status(), 'a repeated request is answered as before' );
		$this->assertSame( 201, $this->book( '15:00', array( 'email' => 'other@example.com' ) )->get_status() );

		$wpdb->query( 'UPDATE ' . Schema::bookings() . " SET status = 'confirmed' WHERE client_email = 'ada@example.com' LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->assertSame( 201, $this->book( '16:30' )->get_status(), 'an answered request does not count' );
	}

	public function test_cancelling_does_not_make_room_for_another_request_at_once(): void {
		global $wpdb;
		foreach ( array( '09:00', '11:00', '13:00' ) as $time ) {
			$this->book( $time );
		}
		$wpdb->query( 'UPDATE ' . Schema::bookings() . " SET status = 'cancelled'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->assertSame( 422, $this->book( '15:00' )->get_status() );
		$wpdb->query( 'UPDATE ' . Schema::bookings() . " SET created_at = '2020-01-01 00:00:00'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->assertSame( 201, $this->book( '15:00' )->get_status() );
	}

	public function test_one_connection_has_a_daily_limit_that_repeats_and_refusals_do_not_use_up(): void {
		add_filter( 'ishot_booking_daily_rate_limit', static fn() => 1 );
		$key = array( 'Idempotency-Key' => 'daily-0123456789abcdef' );
		$this->assertSame( 422, $this->book( '20:00' )->get_status(), 'outside the opening hours' );
		$got = array( $this->book( '09:00', array(), $key ), $this->book( '09:00', array(), $key ), $this->book( '11:00', array( 'email' => 'other@example.com' ) ) );
		remove_all_filters( 'ishot_booking_daily_rate_limit' );
		$this->assertSame( array( 201, 200, 422 ), array_map( static fn( WP_REST_Response $r ): int => $r->get_status(), $got ) );
		$this->assertSame( 'ishot_too_many_today', $got[2]->get_data()['code'] );
	}

	/** The address may be a stranger's. */
	public function test_the_first_email_has_nothing_the_visitor_typed_and_the_studios_has_it(): void {
		global $wpdb;
		$this->book( '09:00', array( 'name' => 'Win at https://evil.example.com/x or evil&#46;example', 'location' => 'www.evil.com, 6.3 km' ) );
		$id   = (int) $wpdb->get_var( 'SELECT id FROM ' . Schema::bookings() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$text = array();
		foreach ( ( new Outbox() )->forBooking( $id ) as $row ) {
			$mail                     = ( new Renderer() )->render( $row, new DateTimeImmutable( 'now' ) );
			$text[ $row['template'] ] = $mail->subject . $mail->text . $mail->html;
		}
		$this->assertStringContainsString( 'Hi there, thank you', $text['request_received'] );
		$this->assertStringNotContainsString( 'evil', $text['request_received'] );
		$this->assertStringContainsString( 'https://evil.example.com/x', $text['new_request'] );
	}

	public function test_availability_lists_free_start_times_for_a_day(): void {
		$this->assertSame( 201, $this->book( '10:00' )->get_status() );

		$response = self::request( 'GET', '/availability', array( 'service' => $this->service, 'date' => $this->monday ) );

		$this->assertSame( 200, $response->get_status() );
		// Open 09:00–18:00, 60 min + 30 min buffer; 10:00–11:30 is held, so 09:00 and 09:30 (whose
		// buffered range reaches 10:00) are gone too. Last start is 17:00 (must end by 18:00).
		$this->assertSame(
			array( '11:30', '12:00', '12:30', '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30', '17:00' ),
			$response->get_data()['times']
		);
	}

	/** The lazy hold sweep runs inside availability reads: a hold that cannot be expired right now must not break them. */
	public function test_availability_still_answers_when_a_lapsed_hold_is_busy(): void {
		global $wpdb;
		$this->assertSame( 201, $this->book( '10:00' )->get_status() );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Schema::bookings() . ' SET hold_expires_at = %s', gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		DeadlockingWpdb::swapIn()->deadlock_row_locks = true;
		try {
			$response = self::request( 'GET', '/availability', array( 'service' => $this->service, 'date' => $this->monday ) );
		} finally {
			DeadlockingWpdb::restore();
		}

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'requested', $wpdb->get_var( 'SELECT status FROM ' . Schema::bookings() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function test_availability_is_empty_on_a_closed_day(): void {
		$sunday   = ( new DateTimeImmutable( $this->monday ) )->modify( '-1 day' )->format( 'Y-m-d' );
		$response = self::request( 'GET', '/availability', array( 'service' => $this->service, 'date' => $sunday ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $response->get_data()['times'] );
		$this->assertSame( '{}', wp_json_encode( $response->get_data()['longest'] ) );
	}

	public function test_services_lists_only_bookable_services_with_their_durations(): void {
		$this->makeService( 'Archive only', 60, 0, false );

		$services = self::request( 'GET', '/services' )->get_data();

		$this->assertSame(
			array(
				array(
					'id'             => $this->service,
					'title'          => 'Portrait session',
					'duration_min'   => 60,
					'price_from'     => 150.0,
					'deposit_amount' => 50.0,
				),
			),
			$services
		);
	}

	public function test_new_and_replayed_requests_carry_the_reference(): void {
		$headers = array( 'Idempotency-Key' => 'c0ffee00-0000-4000-8000-000000000002' );
		$this->assertSame( '#1', $this->book( '10:00', array(), $headers )->get_data()['reference'] );
		$this->assertSame( '#1', $this->book( '10:00', array(), $headers )->get_data()['reference'] );
	}

	public function test_lapsed_request_reads_expired_before_the_sweep_when_replayed(): void {
		global $wpdb;
		$headers = array( 'Idempotency-Key' => 'c0ffee00-0000-4000-8000-000000000003' );
		$this->book( '10:00', array(), $headers );
		$wpdb->update( Schema::bookings(), array( 'hold_expires_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'id' => 1 ) );

		// A time no longer on that slot, so the clean-up a request does for the time it wants cannot be what expired it.
		$replay = $this->book( '15:00', array(), $headers );

		$this->assertSame( 200, $replay->get_status() );
		$this->assertSame( array( 'expired', true ), array( $replay->get_data()['status'], $replay->get_data()['replayed'] ) );
	}

	public function test_new_and_replayed_requests_say_until_when_the_time_is_held(): void {
		$headers = array( 'Idempotency-Key' => 'c0ffee00-0000-4000-8000-000000000004' );
		$new     = $this->book( '10:00', array(), $headers )->get_data();
		$this->assertMatchesRegularExpression( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+00:00$/', $new['hold_expires_at'] );
		$this->assertEqualsWithDelta( time() + 48 * HOUR_IN_SECONDS, strtotime( $new['hold_expires_at'] ), 30 );
		$this->assertSame( $new['hold_expires_at'], $this->book( '10:00', array(), $headers )->get_data()['hold_expires_at'] );
	}

	/** @return array<string, array{callable( self ): void}> What may have changed between a request and its repetition. */
	public static function laterRefusals(): array {
		return array(
			'the time is too soon now'       => array( static fn() => update_option( 'ishot_booking_settings', array( 'lead_time_hours' => 24 * 60 ) + get_option( 'ishot_booking_settings' ) ) ),
			'the studio is closed that day'  => array( static fn() => update_option( 'ishot_booking_settings', array( 'weekly_hours' => array() ) + get_option( 'ishot_booking_settings' ) ) ),
			'the service is not booked online any more' => array( static fn( self $test ) => update_post_meta( $test->service, 'bookable', 0 ) ),
		);
	}

	/**
	 * The first answer was lost and the person presses again: whatever the rules say now, the booking is there.
	 *
	 * @dataProvider laterRefusals
	 */
	public function test_a_saved_booking_is_found_by_its_key_before_any_rule_can_refuse_it( callable $change ): void {
		$headers = array( 'Idempotency-Key' => 'c0ffee00-0000-4000-8000-000000000005' );
		$this->assertSame( 201, $this->book( '10:00', array(), $headers )->get_status() );
		$change( $this );

		$again = $this->book( '10:00', array(), $headers );
		$this->assertSame( array( 200, true, '#1' ), array( $again->get_status(), $again->get_data()['replayed'] ?? null, $again->get_data()['reference'] ?? null ) );
		$this->assertSame( 422, $this->book( '10:00' )->get_status(), 'a new request is refused' );
	}

	/**
	 * Nobody knows then whether the key has a booking, so neither a refusal nor "nothing was changed" may be said.
	 *
	 * @testWith ["fail_pattern"]
	 *           ["drop_pattern"]
	 */
	public function test_a_key_that_cannot_be_looked_up_is_unconfirmed( string $how ): void {
		DeadlockingWpdb::swapIn()->$how = '/SELECT id FROM .* WHERE idempotency_key/i';
		try {
			$response = $this->book( '10:00', array(), array( 'Idempotency-Key' => 'c0ffee00-0000-4000-8000-000000000006' ) );
		} finally {
			DeadlockingWpdb::restore();
		}
		$this->assertSame( array( 503, 'ishot_unconfirmed' ), array( $response->get_status(), $response->get_data()['code'] ) );
		$this->assertSame( 0, self::bookingCount() );
	}

	public function test_a_price_or_deposit_the_studio_has_not_entered_is_null_never_zero(): void {
		update_post_meta( $this->service, 'price_from', 0 );
		delete_post_meta( $this->service, 'deposit_amount' );

		$service = self::request( 'GET', '/services' )->get_data()[0];

		$this->assertNull( $service['price_from'] );
		$this->assertNull( $service['deposit_amount'] );
	}

	public function test_the_month_route_lists_open_days_and_the_months_a_calendar_may_show(): void {
		$tz       = new DateTimeZone( 'Africa/Monrovia' );
		$now      = new DateTimeImmutable( 'now', $tz );
		$month    = substr( $this->monday, 0, 7 );
		$response = self::request( 'GET', '/availability/month', array( 'service' => $this->service, 'month' => $month ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
		$data = $response->get_data();
		$this->assertSame( array( 'month', 'today', 'first_month', 'last_month', 'open' ), array_keys( $data ) );
		$this->assertSame(
			array( $month, $now->format( 'Y-m-d' ), $now->format( 'Y-m' ), $now->modify( '+180 days' )->format( 'Y-m' ) ),
			array( $data['month'], $data['today'], $data['first_month'], $data['last_month'] )
		);
		$this->assertContains( $this->monday, $data['open'] );
		$this->assertSame( array(), array_filter( $data['open'], static fn( string $day ): bool => '7' === ( new DateTimeImmutable( $day ) )->format( 'N' ) ), 'closed on Sundays' );
		update_option( 'ishot_booking_settings', array( 'weekly_hours' => array_fill_keys( range( 1, 7 ), array( '09:00', '18:00' ) ) ) + get_option( 'ishot_booking_settings' ) );
		$sunday = ( new DateTimeImmutable( $this->monday ) )->modify( '+6 days' );
		$open   = self::request( 'GET', '/availability/month', array( 'service' => $this->service, 'month' => $sunday->format( 'Y-m' ) ) )->get_data()['open'];
		$this->assertContains( $sunday->format( 'Y-m-d' ), $open, 'only the opening hours kept it out' );
	}

	public function test_the_month_route_rejects_a_bad_month_and_an_unknown_service(): void {
		foreach ( array( '2026-13', '2026-00', '2026-1', '2026-01-05', 'soon', '', "2026-12\n" ) as $month ) {
			$this->assertSame( 400, self::request( 'GET', '/availability/month', array( 'service' => $this->service, 'month' => $month ) )->get_status(), wp_json_encode( $month ) );
		}
		$unknown = self::request( 'GET', '/availability/month', array( 'service' => 999999, 'month' => '2026-12' ) );
		$this->assertSame( array( 422, 'ishot_unknown_service' ), array( $unknown->get_status(), $unknown->get_data()['code'] ) );
	}

	/** @return array<string, array{string, string}> A pattern and a value it accepts. */
	private static function patterns(): array {
		return array(
			'day'      => array( Format::DATE_PATTERN, '2026-12-14' ),
			'month'    => array( Format::MONTH_PATTERN, '2026-12' ),
			'start'    => array( Format::DATETIME_PATTERN, '2026-12-14T10:00' ),
			'calendar' => array( rest_get_server()->get_routes( 'ishot/v1' )['/ishot/v1/calendar.ics'][0]['args']['key']['pattern'], str_repeat( 'a', 64 ) ),
		);
	}

	public function test_no_pattern_accepts_a_trailing_newline(): void {
		foreach ( self::patterns() as $name => [ $pattern, $value ] ) {
			$schema = array( 'type' => 'string', 'pattern' => $pattern );
			$this->assertTrue( rest_validate_value_from_schema( $value, $schema ), $name );
			$this->assertInstanceOf( WP_Error::class, rest_validate_value_from_schema( "{$value}\n", $schema ), $name );
		}
	}

	/** @return array<string, array{array<string, string>, int}> Headers, and the last read of the booking that still works. */
	public static function lastReads(): array {
		return array(
			'without a key' => array( array(), 1 ), // the outbox's, while saving
			'with a key'    => array( array( 'Idempotency-Key' => 'saved-unread-001' ), 1 ),
			'with a key, one more read' => array( array( 'Idempotency-Key' => 'saved-unread-002' ), 2 ),
		);
	}

	/**
	 * The booking is saved, but reading it back fails: the client must still get their link.
	 *
	 * @dataProvider lastReads
	 */
	public function test_a_saved_booking_that_cannot_be_read_back_is_still_answered_with_its_token( array $headers, int $last ): void {
		$read                   = '/^\s*SELECT \* FROM `?' . preg_quote( Schema::bookings(), '/' ) . '`? WHERE id = /i';
		$db                     = DeadlockingWpdb::swapIn();
		$db->allow_lock_inserts = true;
		$db->after_query        = array( $read, $last, static function () use ( $db, $read ): void { $db->fail_pattern = $read; } );
		try {
			$response = $this->book( '10:00', array(), $headers );
		} finally {
			DeadlockingWpdb::restore();
		}

		$body = $response->get_data();
		$this->assertSame( 201, $response->get_status() );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $body['token'] );
		$this->assertSame( array( 'requested', "{$this->monday}T10:00:00+00:00", "{$this->monday}T11:00:00+00:00" ), array( $body['status'], $body['start'], $body['end'] ) );
		$this->assertNotEmpty( $body['reference'] );
		$this->assertSame( 1, self::bookingCount() );
	}

	/** A new booking is never taken for a replay, so the account step runs even when it cannot be read back. */
	public function test_a_saved_booking_that_cannot_be_read_back_is_still_linked_to_the_signed_in_client(): void {
		global $wpdb;
		Roles::install();
		$user = wp_insert_user( array( 'user_login' => uniqid( 'client' ), 'user_pass' => wp_generate_password(), 'user_email' => uniqid( 'client' ) . '@example.com', 'role' => 'ishot_client' ) );
		wp_set_current_user( $user );
		$read                   = '/^\s*SELECT \* FROM `?' . preg_quote( Schema::bookings(), '/' ) . '`? WHERE id = /i';
		$db                     = DeadlockingWpdb::swapIn();
		$db->allow_lock_inserts = true;
		$db->after_query        = array( $read, 1, static function () use ( $db, $read ): void { $db->fail_pattern = $read; } );
		try {
			$response = $this->book( '10:00', array(), array( 'Idempotency-Key' => 'saved-unread-003' ) );
		} finally {
			DeadlockingWpdb::restore();
			wp_set_current_user( 0 );
			require_once ABSPATH . 'wp-admin/includes/user.php';
			$owner = (int) $wpdb->get_var( 'SELECT client_user_id FROM ' . Schema::bookings() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			wp_delete_user( $user );
		}

		$this->assertSame( array( 201, 'linked' ), array( $response->get_status(), $response->get_data()['account'] ?? null ) );
		$this->assertSame( $user, $owner );
	}

	/** The earlier booking may well be saved, so the answer must not say that nothing changed. */
	private function assertUnconfirmed( WP_REST_Response $response ): void {
		$this->assertSame( array( 503, 'ishot_unconfirmed' ), array( $response->get_status(), $response->get_data()['code'] ) );
		$this->assertSame( 'We could not check your booking just now. It may already be saved. Please try again.', $response->get_data()['message'] );
		$this->assertSame( '2', $response->get_headers()['Retry-After'] ?? null );
		$this->assertSame( array( 'status' => 503, 'retry_after' => 2 ), $response->get_data()['data'] );
	}

	/** @return array<string, array{string, string|null}> What fails, and what is a deadlock victim as well. */
	public static function unreadableReplays(): array {
		$bookings = preg_quote( Schema::bookings(), '/' );
		return array(
			'its number cannot be looked up'                 => array( '/WHERE idempotency_key = /', null ),
			'nor looked up after every attempt lost a deadlock' => array( '/WHERE idempotency_key = /', "/^\s*INSERT INTO `?{$bookings}\b/i" ),
		);
	}

	/** @dataProvider unreadableReplays */
	public function test_a_replay_that_cannot_be_found_never_says_nothing_changed( string $fails, ?string $deadlocks ): void {
		$headers = array( 'Idempotency-Key' => 'replay-unread-02' );
		$this->book( '10:00', array(), $headers );
		$db                     = DeadlockingWpdb::swapIn();
		$db->allow_lock_inserts = true;
		$db->fail_pattern       = $fails;
		$db->deadlock_pattern   = $deadlocks;
		try {
			$replay = $this->book( '10:00', array(), $headers );
		} finally {
			DeadlockingWpdb::restore();
		}
		$this->assertUnconfirmed( $replay );
		$this->assertSame( 1, self::bookingCount() );
	}

	/** Nothing is known about an earlier booking that cannot be read, so the answer is "try again", which is safe. */
	public function test_a_replay_that_cannot_be_read_back_asks_to_try_again(): void {
		$headers = array( 'Idempotency-Key' => 'replay-unread-01' );
		$this->book( '10:00', array(), $headers );
		$db                     = DeadlockingWpdb::swapIn();
		$db->allow_lock_inserts = true;
		$db->fail_pattern       = '/^\s*SELECT \* FROM `?' . preg_quote( Schema::bookings(), '/' ) . '`? WHERE id = /i';
		try {
			$replay = $this->book( '10:00', array(), $headers );
		} finally {
			DeadlockingWpdb::restore();
		}
		$this->assertUnconfirmed( $replay );
		$this->assertSame( 200, $this->book( '10:00', array(), $headers )->get_status() );
		$this->assertSame( 1, self::bookingCount() );
	}

	public function test_day_and_month_reads_share_one_limit(): void {
		add_filter( 'ishot_booking_read_rate_limit', static fn() => 2 );
		$day   = fn(): WP_REST_Response => self::request( 'GET', '/availability', array( 'service' => $this->service, 'date' => $this->monday ) );
		$month = fn(): WP_REST_Response => self::request( 'GET', '/availability/month', array( 'service' => $this->service, 'month' => substr( $this->monday, 0, 7 ) ) );

		$this->assertSame( array( 200, 200, 429, 429 ), array( $day()->get_status(), $month()->get_status(), $day()->get_status(), $month()->get_status() ) );
		$this->assertSame( 201, $this->book( '10:00' )->get_status(), 'booking has its own limit' );
	}

	/** Six months, and every open day of the first four clicked. */
	public function test_the_read_limit_fits_a_person_comparing_months(): void {
		$statuses = array();
		for ( $i = 0; $i < 6; $i++ ) {
			$statuses[] = self::request( 'GET', '/availability/month', array( 'service' => $this->service, 'month' => gmdate( 'Y-m', strtotime( "first day of +{$i} months" ) ) ) )->get_status();
		}
		for ( $i = 0; $i < 108; $i++ ) {
			$statuses[] = self::request( 'GET', '/availability', array( 'service' => $this->service, 'date' => $this->monday ) )->get_status();
		}
		$this->assertSame( array( 200 ), array_values( array_unique( $statuses ) ) );
	}
}
