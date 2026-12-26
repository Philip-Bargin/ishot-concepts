<?php
namespace IShot\Booking\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use IShot\Booking\Accounts\ClientAccounts;
use IShot\Booking\Application\ClientBookings;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Notifications\Outbox;
use IShot\Booking\Notifications\Renderer;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Privacy\Anonymiser;
use IShot\Booking\Settings;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;
use WP_REST_Response;

/**
 * GET and PATCH /me/bookings/{id}: a signed-in client opens, moves and cancels their own booking
 * under the same rules as the emailed link, and can reach nobody else's.
 */
final class MyBookingChangeTest extends TestCase {

	use BookingFixtures;

	private const TOKEN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

	private string $monday;
	private int $me;
	private int $other;

	protected function setUp(): void {
		DeadlockingWpdb::settle();
		$this->resetBookings();
		$this->makeStaff();
		$this->me    = $this->users['ishot_client'];
		$this->other = wp_insert_user( array( 'user_login' => uniqid( 'other' ), 'user_pass' => wp_generate_password(), 'user_email' => uniqid( 'other' ) . '@example.com', 'role' => 'ishot_client' ) );

		$this->users['other'] = $this->other;
		Settings::update( array( 'lead_time_hours' => 48, 'cancel_cutoff_hours' => 72 ) );
		$_SERVER['REMOTE_ADDR'] = sprintf( '2001:db8:%x:%x::1', wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ) );
		$this->monday           = ( new DateTimeImmutable( 'today', new DateTimeZone( 'UTC' ) ) )->modify( '+7 days' )->modify( 'next monday' )->format( 'Y-m-d' );
	}

	protected function tearDown(): void {
		DeadlockingWpdb::restore();
		remove_all_filters( 'ishot_booking_my_booking_rate_limit' );
		$this->removeStaff();
		delete_option( 'ishot_booking_settings' );
		DeadlockingWpdb::settle();
	}

	private function mine( string $time = '10:00', array $o = array() ): int {
		return $this->bookingAt( "{$this->monday} {$time}", $o + array( 'user' => $this->me, 'email' => get_userdata( $this->me )->user_email ) );
	}

	private static function call( string $method, string $route, array $body = array(), array $query = array(), ?string $token = null ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/ishot/v1' . $route );
		$request->set_query_params( $query );
		if ( null !== $token ) {
			$request->set_header( 'X-Ishot-Manage-Token', $token );
		}
		if ( array() !== $body ) {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}
		return rest_get_server()->dispatch( $request );
	}

	/** @return array{int, string|null} status and error code */
	private static function answer( WP_REST_Response $response ): array {
		return array( $response->get_status(), $response->get_data()['code'] ?? null );
	}

	/** The booking and everything that says which time it holds. */
	private function state( int $id ): array {
		global $wpdb;
		return array(
			$this->repo->find( $id ),
			$wpdb->get_col( $wpdb->prepare( 'SELECT unit_start_utc FROM ' . Schema::locks() . ' WHERE booking_id = %d ORDER BY 1', $id ) ), // phpcs:ignore
			count( $this->repo->events( $id ) ),
			count( ( new Outbox() )->forBooking( $id ) ),
		);
	}

	/** @return string[] */
	private static function templates( int $id ): array {
		return array_column( ( new Outbox() )->forBooking( $id ), 'template' );
	}

	public function test_the_client_opens_a_booking(): void {
		$id = $this->mine();
		$this->actAs( 'ishot_client' );

		$response = self::call( 'GET', "/me/bookings/{$id}" );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'no-store, private', $response->get_headers()['Cache-Control'] );
		$data = $response->get_data();
		$this->assertSame(
			array( 'id', 'reference', 'status', 'name', 'service', 'start', 'end', 'location', 'deposit', 'hold_expires_at', 'change_deadline', 'can_cancel', 'can_reschedule' ),
			array_keys( $data )
		);
		$this->assertSame( array( $id, "#{$id}", 'requested', "{$this->monday}T10:00:00+00:00", true ), array( $data['id'], $data['reference'], $data['status'], $data['start'], $data['can_reschedule'] ) );
	}

	public function test_client_reschedules_own_booking(): void {
		$id = $this->mine();
		$this->actAs( 'ishot_client' );

		$response = self::call( 'PATCH', "/me/bookings/{$id}", array( 'action' => 'reschedule', 'start' => "{$this->monday}T15:00" ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( "{$this->monday}T15:00:00+00:00", $response->get_data()['start'] );
		$this->assertSame( array( "{$this->monday} 15:00:00", "{$this->monday} 15:30:00" ), $this->state( $id )[1] );
		$this->assertSame( 'rescheduled', $this->repo->events( $id )[1]['action'] );
		$this->assertContains( 'client_rescheduled', self::templates( $id ), 'the studio is told' );
		$this->assertContains( 'rescheduled', self::templates( $id ) );
	}

	public function test_client_cancels_own_booking(): void {
		$id = $this->mine();
		$this->actAs( 'ishot_client' );

		$response = self::call( 'PATCH', "/me/bookings/{$id}", array( 'action' => 'cancel' ) );

		$this->assertSame( array( 200, 'cancelled', false ), array( $response->get_status(), $response->get_data()['status'], $response->get_data()['can_cancel'] ) );
		$this->assertSame( array(), $this->state( $id )[1], 'the time is free again' );
		$this->assertSame( array( 'by' => 'client' ), json_decode( $this->repo->events( $id )[1]['payload'], true ) );
		$this->assertContains( 'client_cancelled', self::templates( $id ), 'the studio is told' );
		$this->assertSame( array( 422, 'ishot_not_changeable' ), self::answer( self::call( 'PATCH', "/me/bookings/{$id}", array( 'action' => 'cancel' ) ) ) );
	}

	/** @return array<string, array{string}> */
	public static function routes(): array {
		return array(
			'signed in'   => array( 'me' ),
			'emailed link' => array( 'manage' ),
		);
	}

	private function change( string $route, int $id, array $body ): WP_REST_Response {
		if ( 'manage' === $route ) {
			return self::call( 'PATCH', '/manage', $body, array(), self::TOKEN );
		}
		$this->actAs( 'ishot_client' );
		return self::call( 'PATCH', "/me/bookings/{$id}", $body );
	}

	/** @dataProvider routes */
	public function test_a_change_that_is_refused_leaves_the_booking_and_its_time_intact( string $route ): void {
		$id     = $this->mine( '10:00', array( 'token' => self::TOKEN ) );
		$before = $this->state( $id );
		$sunday = ( new DateTimeImmutable( $this->monday ) )->modify( '-1 day' )->format( 'Y-m-d' );
		$far    = ( new DateTimeImmutable( $this->monday ) )->modify( '+210 days' )->format( 'Y-m-d' );

		$this->assertSame( array( 422, 'ishot_outside_hours' ), self::answer( $this->change( $route, $id, array( 'action' => 'reschedule', 'start' => "{$sunday}T10:00" ) ) ) );
		$this->assertSame( array( 422, 'ishot_too_far' ), self::answer( $this->change( $route, $id, array( 'action' => 'reschedule', 'start' => "{$far}T10:00" ) ) ) );
		$this->assertSame( array( 400, 'rest_invalid_param' ), self::answer( $this->change( $route, $id, array( 'action' => 'reschedule' ) ) ) );
		$this->assertSame( array( 400, 'rest_invalid_param' ), self::answer( $this->change( $route, $id, array( 'action' => 'reschedule', 'start' => '2027-02-30T10:00' ) ) ) );
		$this->assertSame( array( 400, 'rest_invalid_param' ), self::answer( $this->change( $route, $id, array( 'action' => 'confirm' ) ) ) );
		$this->assertSame( $before, $this->state( $id ) );
	}

	/** @dataProvider routes */
	public function test_past_the_cut_off_the_client_must_contact_the_studio( string $route ): void {
		$soon   = gmdate( 'Y-m-d H:00:00', time() + 60 * HOUR_IN_SECONDS );
		$id     = $this->bookingAt( $soon, array( 'user' => $this->me, 'token' => self::TOKEN, 'status' => BookingStatus::Confirmed ) );
		$before = $this->state( $id );

		$this->assertSame( array( 422, 'ishot_past_cutoff' ), self::answer( $this->change( $route, $id, array( 'action' => 'reschedule', 'start' => "{$this->monday}T10:00" ) ) ) );
		$this->assertSame( array( 422, 'ishot_past_cutoff' ), self::answer( $this->change( $route, $id, array( 'action' => 'cancel' ) ) ) );
		$this->assertSame( $before, $this->state( $id ) );
	}

	/** @dataProvider routes */
	public function test_a_clash_offers_alternatives_and_leaves_the_booking_and_its_time_intact( string $route ): void {
		$id = $this->mine( '10:00', array( 'token' => self::TOKEN ) );
		$this->bookingAt( "{$this->monday} 14:00", array( 'user' => $this->other ) );
		$before = $this->state( $id );

		$response = $this->change( $route, $id, array( 'action' => 'reschedule', 'start' => "{$this->monday}T14:30" ) );

		$this->assertSame( array( 409, 'ishot_slot_taken' ), self::answer( $response ) );
		$this->assertCount( 3, $response->get_data()['data']['alternatives'] );
		$this->assertSame( $before, $this->state( $id ) );
	}

	/** @dataProvider routes */
	public function test_the_nearest_times_after_a_clash_include_those_over_its_own_present_time( string $route ): void {
		$id = $this->mine( '10:00', array( 'token' => self::TOKEN ) );
		$this->bookingAt( "{$this->monday} 11:30", array( 'user' => $this->other ) );
		$data = $this->change( $route, $id, array( 'action' => 'reschedule', 'start' => "{$this->monday}T11:00" ) )->get_data();

		$this->assertSame( 'ishot_slot_taken', $data['code'] );
		$free = ( ClientBookings::fromSettings() )->startTimes( $this->repo->find( $id ), $this->monday, new DateTimeImmutable( 'now' ) );
		$near = array_map( static fn( string $iso ): string => substr( $iso, 11, 5 ), $data['data']['alternatives'] );
		$over = array_values( array_filter( $free, static fn( string $time ): bool => $time > '09:00' && $time < '11:00' ) );
		$this->assertNotSame( array(), $over, 'the picker offers a time that overlaps the present one' );
		$this->assertNotSame( array(), array_intersect( $over, $near ), 'and so do the nearest times' );
	}

	/** Each move emails an address that nobody has confirmed. @dataProvider routes */
	public function test_an_unanswered_request_moves_three_times_and_can_still_be_cancelled( string $route ): void {
		$id   = $this->mine( '10:00', array( 'token' => self::TOKEN ) );
		$move = fn( string $time ): WP_REST_Response => $this->change( $route, $id, array( 'action' => 'reschedule', 'start' => "{$this->monday}T{$time}" ) );
		foreach ( array( '11:00', '12:00', '13:00' ) as $time ) {
			$moved = $move( $time );
			$this->assertSame( 200, $moved->get_status() );
		}
		$this->assertSame( array( true, false ), array( $moved->get_data()['can_cancel'], $moved->get_data()['can_reschedule'] ) );
		$before = $this->state( $id );
		$this->assertSame( array( 422, 'ishot_too_many_changes' ), self::answer( $move( '14:00' ) ) );
		$this->assertSame( $before, $this->state( $id ) );
		$sent = array_filter( ( new Outbox() )->forBooking( $id ), static fn( array $row ): bool => 'rescheduled' === $row['template'] );
		$this->assertCount( 3, $sent );
		$mail = ( new Renderer() )->render( reset( $sent ), new DateTimeImmutable( 'now' ) );
		$this->assertStringContainsString( 'Hi there,', $mail->text );

		$this->assertSame( 200, $this->change( $route, $id, array( 'action' => 'cancel' ) )->get_status() );
	}

	/** @dataProvider routes */
	public function test_a_confirmed_booking_can_be_moved_more_often( string $route ): void {
		$id = $this->mine( '10:00', array( 'token' => self::TOKEN, 'status' => BookingStatus::Confirmed ) );
		foreach ( array( '11:00', '12:00', '13:00', '14:00' ) as $time ) {
			$this->assertSame( 200, $this->change( $route, $id, array( 'action' => 'reschedule', 'start' => "{$this->monday}T{$time}" ) )->get_status() );
		}
	}

	/** @dataProvider routes */
	public function test_a_busy_calendar_leaves_the_booking_and_its_time_intact( string $route ): void {
		$id     = $this->mine( '10:00', array( 'token' => self::TOKEN ) );
		$before = $this->state( $id );

		DeadlockingWpdb::swapIn();
		try {
			$response = $this->change( $route, $id, array( 'action' => 'reschedule', 'start' => "{$this->monday}T14:00" ) );
		} finally {
			DeadlockingWpdb::restore();
		}

		$this->assertSame( array( 503, 'ishot_busy' ), self::answer( $response ) );
		$this->assertSame( '2', $response->get_headers()['Retry-After'] );
		$this->assertSame( $before, $this->state( $id ) );
	}

	/** @return array<string, array{string, array<string, string>}> */
	public static function savedChanges(): array {
		$cases = array();
		foreach ( array( 'me', 'manage', 'token in the path' ) as $route ) {
			$cases[ "{$route}: cancel" ]     = array( $route, array( 'action' => 'cancel' ) );
			$cases[ "{$route}: reschedule" ] = array( $route, array( 'action' => 'reschedule' ) );
		}
		return $cases;
	}

	/**
	 * The change is saved, but reading the booking back fails: "not found" would be untrue.
	 *
	 * @dataProvider savedChanges
	 */
	public function test_a_saved_change_that_cannot_be_read_back_is_unconfirmed_not_missing( string $route, array $body ): void {
		$id = $this->mine( '10:00', array( 'token' => self::TOKEN ) );
		if ( 'reschedule' === $body['action'] ) {
			$body['start'] = "{$this->monday}T14:00";
		}
		$db                     = DeadlockingWpdb::swapIn();
		$db->allow_lock_inserts = true;
		$db->after_query        = array(
			'/^\s*COMMIT\s*$/i',
			1,
			static function () use ( $db ): void {
				$db->fail_pattern = '/^\s*SELECT \* FROM `?' . preg_quote( Schema::bookings(), '/' ) . '\b/i';
			},
		);
		try {
			$response = 'token in the path' === $route ? self::call( 'PATCH', '/bookings/' . self::TOKEN, $body ) : $this->change( $route, $id, $body );
		} finally {
			DeadlockingWpdb::restore();
		}

		$this->assertSame( array( 503, 'ishot_unconfirmed' ), self::answer( $response ) );
		$this->assertSame( '2', $response->get_headers()['Retry-After'] ?? null );
		$row = $this->state( $id )[0];
		$this->assertSame(
			'cancel' === $body['action'] ? array( 'cancelled', "{$this->monday} 10:00:00" ) : array( 'requested', "{$this->monday} 14:00:00" ),
			array( $row['status'], $row['start_utc'] ),
			'the change was saved'
		);
	}

	/** @dataProvider routes */
	public function test_a_booking_changed_in_the_same_moment_is_not_overwritten( string $route ): void {
		$id   = $this->mine( '10:00', array( 'token' => self::TOKEN ) );
		$repo = $this->repo;

		// Another tab moves it between this request reading the booking and changing it.
		$db                     = DeadlockingWpdb::swapIn();
		$db->allow_lock_inserts = true;
		$db->after_query        = array(
			'/^\s*SELECT \* FROM `?' . preg_quote( Schema::bookings(), '/' ) . '\b(?!.*FOR UPDATE)/is',
			1,
			function () use ( $repo, $id, $db ): void {
				$read = $db->last_result; // the row this request has just read
				$repo->reschedule( $id, new DateTimeImmutable( "{$this->monday} 12:00", new DateTimeZone( 'UTC' ) ), 1 );
				$db->last_result = $read;
			},
		);
		try {
			$response = $this->change( $route, $id, array( 'action' => 'reschedule', 'start' => "{$this->monday}T14:00" ) );
		} finally {
			DeadlockingWpdb::restore();
		}

		$this->assertSame( array( 409, 'ishot_stale' ), self::answer( $response ) );
		[ $row, $units ] = $this->state( $id );
		$this->assertSame( array( "{$this->monday} 12:00:00", '2' ), array( $row['start_utc'], $row['version'] ) );
		$this->assertSame( array( "{$this->monday} 12:00:00", "{$this->monday} 12:30:00" ), $units );
	}

	public function test_another_clients_booking_is_404(): void {
		$mine       = $this->mine( '09:00' );
		$theirs     = $this->bookingAt( "{$this->monday} 10:00", array( 'user' => $this->other ) );
		$guest      = $this->bookingAt( "{$this->monday} 11:00", array( 'email' => 'guest@example.com' ) );
		$block      = $this->bookingAt( "{$this->monday} 12:00", array( 'kind' => 'block', 'status' => BookingStatus::Confirmed, 'user' => $this->me ) );
		$anonymised = $this->mine( '15:00' );
		$this->repo->transition( $anonymised, BookingStatus::Cancelled, 1 );
		( new Anonymiser() )->anonymise( $anonymised, 'test' );
		$this->actAs( 'ishot_client' );

		$unknown = self::call( 'GET', '/me/bookings/999999' );
		$this->assertSame( array( 404, 'ishot_not_found' ), self::answer( $unknown ) );
		foreach ( array( $theirs, $guest, $block, $anonymised ) as $id ) {
			$before = $this->state( $id );
			$this->assertSame( $unknown->get_data(), self::call( 'GET', "/me/bookings/{$id}" )->get_data(), 'the same answer as for a booking that does not exist' );
			$this->assertSame( $unknown->get_data(), self::call( 'PATCH', "/me/bookings/{$id}", array( 'action' => 'cancel' ) )->get_data() );
			$this->assertSame( $unknown->get_data(), self::call( 'PATCH', "/me/bookings/{$id}", array( 'action' => 'reschedule', 'start' => "{$this->monday}T16:00" ) )->get_data() );

			// Neither the body nor the query string can name another booking or another owner.
			$claims = array( 'id' => $id, 'user_id' => $this->other, 'owner' => $this->other, 'client_user_id' => $this->other, 'owner_email' => 'guest@example.com', 'token' => self::TOKEN );
			$this->assertSame( $mine, self::call( 'GET', "/me/bookings/{$mine}", array(), $claims )->get_data()['id'] );
			$this->assertSame( 404, self::call( 'GET', "/me/bookings/{$id}", array(), array( 'id' => $mine ) + $claims )->get_status() );
			$this->assertSame( 404, self::call( 'PATCH', "/me/bookings/{$id}", array( 'action' => 'cancel', 'id' => $mine ) + $claims )->get_status() );
			$this->assertSame( array(), array_diff( array_column( self::call( 'GET', '/me/bookings', array(), $claims )->get_data(), 'id' ), array( $mine ) ) );
			$this->assertSame( $before, $this->state( $id ) );
		}
		$this->assertSame( 'requested', $this->repo->find( $mine )['status'], 'an id in the body does not redirect the change to it either' );
	}

	public function test_unverified_email_owns_nothing(): void {
		$guest = $this->bookingAt( "{$this->monday} 10:00", array( 'email' => get_userdata( $this->me )->user_email ) );
		$other = $this->bookingAt( "{$this->monday} 12:00", array( 'email' => get_userdata( $this->me )->user_email, 'user' => $this->other ) );
		$this->actAs( 'ishot_client' );

		$this->assertSame( 404, self::call( 'GET', "/me/bookings/{$guest}" )->get_status() );
		$this->assertSame( 404, self::call( 'PATCH', "/me/bookings/{$guest}", array( 'action' => 'cancel' ) )->get_status() );
		$this->assertSame( 'requested', $this->repo->find( $guest )['status'] );

		ClientAccounts::markEmailVerified( $this->me );
		$this->assertSame( 404, self::call( 'GET', "/me/bookings/{$other}" )->get_status(), 'claimed by another account' );
		$this->assertSame( 200, self::call( 'GET', "/me/bookings/{$guest}" )->get_status() );
		$this->assertSame( 200, self::call( 'PATCH', "/me/bookings/{$guest}", array( 'action' => 'cancel' ) )->get_status() );
	}

	public function test_staff_account_is_403(): void {
		$id = $this->mine();
		foreach ( array( 'ishot_photographer', 'ishot_manager' ) as $role ) {
			$this->actAs( $role );
			$this->assertSame( 403, self::call( 'GET', "/me/bookings/{$id}" )->get_status() );
			$this->assertSame( 403, self::call( 'PATCH', "/me/bookings/{$id}", array( 'action' => 'cancel' ) )->get_status() );
		}
		$this->actAs( null );
		$this->assertSame( 401, self::call( 'GET', "/me/bookings/{$id}" )->get_status() );
		$this->assertSame( 401, self::call( 'PATCH', "/me/bookings/{$id}", array( 'action' => 'cancel' ) )->get_status() );
		$this->assertSame( 'requested', $this->repo->find( $id )['status'] );
	}

	/** Another site can make the browser send the login cookie, but not the nonce. */
	public function test_cookie_without_nonce_is_401(): void {
		global $wp_rest_auth_cookie;
		$id = $this->mine();
		$this->actAs( 'ishot_client' );
		$previous            = $wp_rest_auth_cookie;
		$wp_rest_auth_cookie = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- what WordPress sets for a request signed in by cookie.
		unset( $_REQUEST['_wpnonce'], $_SERVER['HTTP_X_WP_NONCE'] );
		try {
			rest_cookie_check_errors( null );
			$response = self::call( 'PATCH', "/me/bookings/{$id}", array( 'action' => 'cancel' ) );
		} finally {
			$wp_rest_auth_cookie = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
		$this->assertSame( array( 401, 'rest_not_logged_in' ), self::answer( $response ) );
		$this->assertSame( 'requested', $this->repo->find( $id )['status'] );
	}

	public function test_a_lapsed_request_is_expired_and_cannot_be_changed(): void {
		$id = $this->mine( '10:00', array( 'hold' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ) );
		$this->actAs( 'ishot_client' );

		$this->assertSame( array( 422, 'ishot_not_changeable' ), self::answer( self::call( 'PATCH', "/me/bookings/{$id}", array( 'action' => 'cancel' ) ) ) );
		$this->assertSame( 'expired', self::call( 'GET', "/me/bookings/{$id}" )->get_data()['status'] );
		$this->assertSame( 'expired', $this->repo->find( $id )['status'] );
	}

	public function test_opening_and_changing_have_their_own_rate_limit(): void {
		add_filter( 'ishot_booking_my_booking_rate_limit', static fn() => 2 );
		$id = $this->mine( '10:00', array( 'token' => self::TOKEN ) );
		$this->actAs( 'ishot_client' );

		self::call( 'GET', "/me/bookings/{$id}" );
		self::call( 'GET', '/me/bookings/999999' );
		$this->assertSame( array( 429, 'ishot_rate_limited' ), self::answer( self::call( 'PATCH', "/me/bookings/{$id}", array( 'action' => 'cancel' ) ) ) );
		$this->assertSame( 'requested', $this->repo->find( $id )['status'] );
		$this->assertSame( 200, self::call( 'GET', '/manage', array(), array(), self::TOKEN )->get_status(), 'not shared with the emailed link' );
	}

	/** Clients behind one mobile-carrier address must not use up each other's allowance. */
	public function test_the_limit_belongs_to_the_client_not_the_address(): void {
		add_filter( 'ishot_booking_my_booking_rate_limit', static fn() => 1 );
		$id = $this->mine();
		$this->actAs( 'ishot_client' );
		$this->assertSame( 200, self::call( 'GET', "/me/bookings/{$id}" )->get_status() );

		$this->actAs( 'other' );
		$this->assertSame( 404, self::call( 'GET', "/me/bookings/{$id}" )->get_status(), 'another client at the same address' );

		$this->actAs( 'ishot_client' );
		$_SERVER['REMOTE_ADDR'] = '2001:db8:1::1';
		$this->assertSame( 429, self::call( 'GET', "/me/bookings/{$id}" )->get_status(), 'the same client at another address' );
	}
}
