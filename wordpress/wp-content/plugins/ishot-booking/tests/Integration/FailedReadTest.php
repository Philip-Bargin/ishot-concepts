<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Admin\ActionHandler;
use IShot\Booking\Admin\BookingScreen;
use IShot\Booking\Admin\BulkActions;
use IShot\Booking\Admin\CalendarScreen;
use IShot\Booking\Admin\DashboardWidget;
use IShot\Booking\Admin\EnquiriesScreen;
use IShot\Booking\Admin\ListScreen;
use IShot\Booking\Application\StaffActions;
use IShot\Booking\Calendar\CalendarFeed;
use IShot\Booking\Contact\Enquiries;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Notifications\Dispatcher;
use IShot\Booking\Notifications\Outbox;
use IShot\Booking\Persistence\BookingRepository;
use IShot\Booking\Persistence\ManageLinks;
use IShot\Booking\Persistence\ReadFailed;
use IShot\Booking\Privacy\PersonalData;
use PHPUnit\Framework\TestCase;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * wpdb answers a failed SELECT exactly like an empty one. A booking that cannot be read right now must
 * never be reported as "not found", nor missing data as "no data": the person is told to try again.
 */
final class FailedReadTest extends TestCase {

	use BookingFixtures;

	private const BOOKING  = '/^\s*SELECT \* FROM `?\w*ishot_bookings\b/i';
	private const LINK     = '/^\s*SELECT booking_id FROM `?\w*ishot_booking_links\b/i';
	private const EVENTS   = '/^\s*SELECT \* FROM `?\w*ishot_booking_events\b/i';
	private const ACCOUNT  = '/^\s*SELECT ID FROM `?\w*users\b/i';
	private const OUTBOX   = '/^\s*SELECT template, sent_at FROM/i';
	private const LOCKS    = '/^\s*SELECT l\.unit_start_utc FROM/i';
	private const COUNTS   = '/^\s*SELECT COUNT\(\*\)(?: AS \w+)? FROM `?\w*ishot_bookings\b/i';
	private const EMAILS   = '/^\s*SELECT \* FROM `?\w*ishot_notifications\b/i';
	private const ENQUIRY  = '/^\s*SELECT \* FROM `?\w*ishot_enquiries\b/i';

	private string $token;
	private int $id;

	protected function setUp(): void {
		DeadlockingWpdb::settle();
		$this->resetBookings();
		$this->makeStaff();
		$_SERVER['REMOTE_ADDR'] = sprintf( '2001:db8:%x:%x::1', wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ) );
		$this->token            = bin2hex( random_bytes( 32 ) );
		$this->id               = $this->bookingAt(
			gmdate( 'Y-m-d 10:00:00', time() + 20 * DAY_IN_SECONDS ),
			array(
				'status' => BookingStatus::Confirmed,
				'token'  => $this->token,
				'user'   => $this->users['ishot_client'],
			)
		);
	}

	protected function tearDown(): void {
		DeadlockingWpdb::restore();
		$this->removeStaff();
		DeadlockingWpdb::settle();
	}

	/** @return iterable<string, array{string}> */
	public static function failures(): iterable {
		yield 'an error' => array( 'fail_pattern' );
		yield 'a lost connection' => array( 'drop_pattern' ); // wpdb leaves no error text then
	}

	/** Runs $work while every statement matching the pattern fails. */
	private static function whileFailing( string $pattern, callable $work, string $how = 'fail_pattern' ): mixed {
		$db                     = DeadlockingWpdb::swapIn();
		$db->allow_lock_inserts = true;
		$db->$how               = $pattern;
		$db->suppress_errors( true );
		try {
			return $work();
		} finally {
			DeadlockingWpdb::restore();
		}
	}

	private static function call( string $method, string $route, array $body = array(), string $token = '' ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/ishot/v1' . $route );
		$request->set_header( 'X-Ishot-Manage-Token', $token );
		if ( array() !== $body ) {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}
		return rest_get_server()->dispatch( $request );
	}

	private function assertTryAgain( WP_REST_Response $response, string $what ): void {
		$this->assertSame( array( 503, 'ishot_busy' ), array( $response->get_status(), $response->get_data()['code'] ?? null ), $what );
		$this->assertSame( '2', $response->get_headers()['Retry-After'] ?? null, $what );
		$this->assertStringNotContainsString( 'Simulated', (string) wp_json_encode( $response->get_data() ) );
	}

	/** @dataProvider failures */
	public function test_the_emailed_link_says_try_again( string $how ): void {
		foreach ( array( 'GET /manage', 'GET /manage/calendar.ics', 'PATCH /manage', 'GET /manage/availability/month' ) as $route ) {
			[ $method, $path ] = explode( ' ', $route );
			$send              = function () use ( $method, $path ): WP_REST_Response {
				$request = new WP_REST_Request( $method, '/ishot/v1' . $path );
				$request->set_header( 'X-Ishot-Manage-Token', $this->token );
				$request->set_query_params( str_contains( $path, 'month' ) ? array( 'month' => gmdate( 'Y-m' ) ) : array() );
				if ( 'PATCH' === $method ) {
					$request->set_header( 'content-type', 'application/json' );
					$request->set_body( '{"action":"cancel"}' );
				}
				return rest_get_server()->dispatch( $request );
			};
			$this->assertTryAgain( self::whileFailing( self::BOOKING, $send, $how ), $route );
		}
		$this->assertSame( 'confirmed', $this->repo->find( $this->id )['status'] );
	}

	public function test_a_link_from_an_email_whose_lookup_fails_says_try_again(): void {
		$token = ( new ManageLinks() )->issue( $this->id )['token'];
		$this->assertTryAgain( self::whileFailing( self::LINK, static fn() => self::call( 'GET', '/manage', array(), $token ) ), 'link' );
		$this->assertSame( 200, self::call( 'GET', '/manage', array(), $token )->get_status() );
	}

	/** @dataProvider failures */
	public function test_my_bookings_says_try_again_for_one_booking_and_for_the_list( string $how ): void {
		$this->actAs( 'ishot_client' );
		foreach ( array( "/me/bookings/{$this->id}", '/me/bookings' ) as $route ) {
			$this->assertTryAgain( self::whileFailing( self::BOOKING, static fn() => self::call( 'GET', $route ), $how ), $route );
		}
		$count = '/^\s*SELECT COUNT\(\*\)(?: AS \w+)? FROM `?\w*ishot_bookings\b/i';
		$this->assertTryAgain( self::whileFailing( $count, static fn() => self::call( 'GET', '/me/bookings' ) ), 'the total' );
		$this->assertTryAgain( self::whileFailing( self::BOOKING, fn() => self::call( 'PATCH', "/me/bookings/{$this->id}", array( 'action' => 'cancel' ) ) ), 'cancel' );
		$this->assertSame( 'confirmed', $this->repo->find( $this->id )['status'] );
	}

	/** @return iterable<string, array{string, string}> What cannot be read afterwards, and the route. */
	public static function readBacks(): iterable {
		foreach ( array( '/manage', '/me/bookings/%d' ) as $route ) {
			yield "the booking, {$route}" => array( self::BOOKING, $route );
			yield "its history, {$route}" => array( self::EVENTS, $route );
		}
	}

	/** @dataProvider readBacks */
	public function test_a_change_that_was_saved_but_cannot_be_read_back_never_says_nothing_changed( string $pattern, string $route ): void {
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'ishot_bookings', array( 'status' => 'requested' ), array( 'id' => $this->id ) );
		$this->actAs( 'ishot_client' );
		$start                  = ( new \DateTimeImmutable( '+20 days' ) )->modify( 'next monday' )->format( 'Y-m-d' ) . 'T11:00';
		$db                     = DeadlockingWpdb::swapIn();
		$db->allow_lock_inserts = true;
		$db->suppress_errors( true );
		$db->after_query        = array( '/^\s*COMMIT/i', 1, static fn() => $db->fail_pattern = $pattern );
		try {
			$response = self::call( 'PATCH', sprintf( $route, $this->id ), array( 'action' => 'reschedule', 'start' => $start ), $this->token );
		} finally {
			DeadlockingWpdb::restore();
		}
		$this->assertSame( array( 503, 'ishot_unconfirmed' ), array( $response->get_status(), $response->get_data()['code'] ) );
		$this->assertSame( str_replace( 'T', ' ', $start ) . ':00', $this->repo->find( $this->id )['start_utc'] );
	}

	public function test_staff_are_told_to_try_again(): void {
		$this->actAs( 'ishot_manager' );
		$this->assertTryAgain( self::whileFailing( self::BOOKING, fn() => self::call( 'GET', "/staff/bookings/{$this->id}" ) ), 'detail' );
		$this->assertTryAgain( self::whileFailing( self::EVENTS, fn() => self::call( 'GET', "/staff/bookings/{$this->id}" ) ), 'history' );
		$this->assertTryAgain( self::whileFailing( self::BOOKING, fn() => self::call( 'POST', "/staff/bookings/{$this->id}/actions", array( 'action' => 'cancel', 'version' => 1 ) ) ), 'action' );

		$post = array(
			'booking'        => (string) $this->id,
			'version'        => '1',
			'booking_action' => 'cancel',
			'_wpnonce'       => wp_create_nonce( ActionHandler::nonceAction( $this->id ) ),
		);
		$this->assertSame( 'busy', self::whileFailing( self::BOOKING, static fn() => ActionHandler::process( $post ) )['code'] );

		$bulk = self::whileFailing( self::BOOKING, fn() => BulkActions::apply( array( $this->id ), 'cancel', new \DateTimeImmutable( 'now' ) ) );
		$this->assertSame( array( $this->id => 'busy' ), $bulk['skipped'] );
		$this->assertSame( 'confirmed', $this->repo->find( $this->id )['status'] );
	}

	public function test_staff_screens_say_so_too(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		set_current_screen( 'toplevel_page_ishot-bookings' );
		$this->actAs( 'ishot_manager' );
		$html = static function ( callable $render ): string {
			ob_start();
			self::whileFailing( self::BOOKING, $render );
			return (string) ob_get_clean();
		};

		$detail = $html( fn() => BookingScreen::render( $this->id, new \DateTimeImmutable( 'now' ) ) );
		$this->assertStringNotContainsString( 'Booking not found', $detail );
		$this->assertStringContainsString( 'try again', $detail );

		$list = $html( static fn() => ListScreen::render( array( 'when' => 'all' ) ) );
		$this->assertStringNotContainsString( 'No bookings match', $list );
		$this->assertStringContainsString( 'try again', $list );
	}

	/** E-6: an unreadable diary must never look like an empty one. @dataProvider failures */
	public function test_the_calendar_and_the_dashboard_do_not_show_an_empty_diary( string $how ): void {
		$this->actAs( 'ishot_manager' );
		$html = static function ( string $pattern, callable $render ) use ( $how ): string {
			ob_start();
			try {
				self::whileFailing( $pattern, $render, $how );
			} finally {
				$out = (string) ob_get_clean();
			}
			return $out;
		};

		$calendar = $html( self::BOOKING, static fn() => CalendarScreen::render( '' ) );
		$this->assertStringNotContainsString( 'Nothing booked', $calendar );
		$this->assertStringContainsString( 'try again', $calendar );
		$this->assertStringContainsString( '<h1', $calendar );
		$this->assertSame( substr_count( $calendar, '<div' ), substr_count( $calendar, '</div>' ) );

		foreach ( array( self::BOOKING, self::COUNTS ) as $pattern ) {
			$widget = $html( $pattern, static fn() => DashboardWidget::render() );
			$this->assertStringNotContainsString( 'No sessions today', $widget );
			$this->assertStringNotContainsString( 'New requests', $widget );
			$this->assertStringContainsString( 'try again', $widget );
		}
	}

	/** @dataProvider failures */
	public function test_the_feed_and_the_staff_list_route_answer_503( string $how ): void {
		$key  = CalendarFeed::regenerateKey();
		$feed = static function () use ( $key ): WP_REST_Response {
			$request = new WP_REST_Request( 'GET', '/ishot/v1/calendar.ics' );
			$request->set_query_params( array( 'key' => $key ) );
			return rest_get_server()->dispatch( $request );
		};
		$this->actAs( 'ishot_manager' );
		$list = static function (): WP_REST_Response {
			$request = new WP_REST_Request( 'GET', '/ishot/v1/staff/bookings' );
			$request->set_query_params( array( 'from' => gmdate( 'Y-m-d' ), 'to' => gmdate( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) ) );
			return rest_get_server()->dispatch( $request );
		};
		try {
			$this->assertTryAgain( self::whileFailing( self::BOOKING, $feed, $how ), 'feed' );
			$this->assertTryAgain( self::whileFailing( self::BOOKING, $list, $how ), 'list' );
			$this->assertSame( array( 200, 200 ), array( $feed()->get_status(), $list()->get_status() ) );
		} finally {
			delete_option( CalendarFeed::OPTION );
		}
	}

	/** @dataProvider failures */
	public function test_free_times_are_not_offered_when_the_taken_ones_cannot_be_read( string $how ): void {
		$service = wp_insert_post( array( 'post_type' => 'ishot_service', 'post_status' => 'publish', 'post_title' => 'Portrait', 'meta_input' => array( 'bookable' => 1, 'duration_min' => 60 ) ) );
		$day     = gmdate( 'Y-m-d', time() + 20 * DAY_IN_SECONDS );
		try {
			foreach ( array( '/availability' => array( 'date' => $day ), '/availability/month' => array( 'month' => substr( $day, 0, 7 ) ) ) as $route => $params ) {
				$ask = static function () use ( $route, $params, $service ): WP_REST_Response {
					$request = new WP_REST_Request( 'GET', '/ishot/v1' . $route );
					$request->set_query_params( $params + array( 'service' => $service ) );
					return rest_get_server()->dispatch( $request );
				};
				$this->assertTryAgain( self::whileFailing( self::LOCKS, $ask, $how ), $route );
				$this->assertSame( 200, $ask()->get_status() );
			}
		} finally {
			wp_delete_post( $service, true );
		}
	}

	/** The time is taken for certain; only the suggestions are missing. */
	public function test_a_taken_time_is_still_reported_when_no_other_times_can_be_read(): void {
		$start = ( new \DateTimeImmutable( '+20 days' ) )->modify( 'next monday' )->format( 'Y-m-d' );
		$this->bookingAt( "{$start} 10:00:00" );
		$send = fn() => self::call( 'PATCH', '/manage', array( 'action' => 'reschedule', 'start' => "{$start}T10:00" ), $this->token );
		$response = self::whileFailing( self::LOCKS, $send );
		$this->assertSame( array( 409, 'ishot_slot_taken' ), array( $response->get_status(), $response->get_data()['code'] ) );
		$this->assertSame( array(), $response->get_data()['data']['alternatives'] );
	}

	/** A request is refused, not let past the limit on open requests, when those cannot be counted; nothing is saved. */
	public function test_a_new_request_says_try_again_when_a_read_fails(): void {
		global $wpdb;
		$service = wp_insert_post( array( 'post_type' => 'ishot_service', 'post_status' => 'publish', 'post_title' => 'Portrait', 'meta_input' => array( 'bookable' => 1, 'duration_min' => 60 ) ) );
		$start   = ( new \DateTimeImmutable( '+20 days' ) )->modify( 'next monday' )->format( 'Y-m-d' ) . 'T11:00';
		$body    = array( 'service' => $service, 'start' => $start, 'name' => 'Bea Test', 'email' => 'bea@example.com', 'consent' => true );
		$count   = static fn(): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ishot_bookings" );
		try {
			foreach ( array( 'open requests' => self::COUNTS, 'lapsed holds' => '/^\s*SELECT DISTINCT b\.id/i', 'the booking for its email' => self::BOOKING ) as $what => $pattern ) {
				$this->assertTryAgain( self::whileFailing( $pattern, static fn() => self::call( 'POST', '/bookings', $body ) ), $what );
				$this->assertSame( 1, $count(), $what );
			}
			$this->assertSame( 201, self::call( 'POST', '/bookings', $body )->get_status() );
		} finally {
			wp_delete_post( $service, true );
		}
	}

	/** @dataProvider failures */
	public function test_a_row_lock_that_cannot_be_read_is_not_a_missing_booking( string $how ): void {
		$db       = DeadlockingWpdb::connect();
		$db->$how = '/FOR UPDATE\s*$/i';
		$this->expectException( ReadFailed::class );
		( new BookingRepository( $db, 30 ) )->transition( $this->id, BookingStatus::Cancelled, 1 );
	}

	/** Without its email a withdrawal would leave the client with no link at all. */
	public function test_nothing_is_saved_when_the_booking_cannot_be_read_for_its_email(): void {
		$db                     = DeadlockingWpdb::connect();
		$db->allow_lock_inserts = true;
		$db->after_query        = array( '/FOR UPDATE\s*$/i', 1, static fn() => $db->fail_pattern = self::BOOKING );
		try {
			( new StaffActions( new BookingRepository( $db, 30 ) ) )->perform( $this->id, 'renew_link', 1, 1 );
			$this->fail( 'The email could not be queued.' );
		} catch ( ReadFailed $e ) {
			$this->assertSame( array( 'confirmed', '1' ), array( $this->repo->find( $this->id )['status'], $this->repo->find( $this->id )['version'] ) );
			$this->assertSame( 200, self::call( 'GET', '/manage', array(), $this->token )->get_status(), 'the old link still works' );
		}
	}

	public function test_a_link_that_was_not_stored_is_never_sent(): void {
		$db               = DeadlockingWpdb::connect();
		$db->fail_pattern = '/^\s*INSERT INTO `?\w*ishot_booking_links\b/i';
		$db->suppress_errors( true );
		$this->expectException( \RuntimeException::class );
		( new ManageLinks( $db ) )->issue( $this->id );
	}

	/** @dataProvider failures */
	public function test_the_emails_of_a_booking_are_not_called_none( string $how ): void {
		$this->actAs( 'ishot_manager' );
		$this->assertNotSame( array(), ( new Outbox() )->forBooking( $this->id ) );
		ob_start();
		self::whileFailing( self::EMAILS, fn() => BookingScreen::render( $this->id, new \DateTimeImmutable( 'now' ) ), $how );
		$html = (string) ob_get_clean();
		$this->assertStringNotContainsString( 'No emails yet', $html );
		$this->assertStringContainsString( 'The emails could not be read', $html );
		$this->assertStringNotContainsString( 'Nothing was changed', $html, 'this page also follows a change that was saved' );
	}

	/** Any other database failure: an answer, not a fatal error, and no claim about what was saved. */
	public function test_staff_get_an_answer_when_a_change_fails_for_another_reason(): void {
		$this->actAs( 'ishot_manager' );
		$blocked = $this->bookingAt( gmdate( 'Y-m-d 10:00:00', time() + 22 * DAY_IN_SECONDS ), array( 'kind' => 'block', 'status' => BookingStatus::Confirmed ) );
		foreach ( array( '/^\s*INSERT INTO `?\w*ishot_booking_events\b/i', '/^\s*COMMIT/i' ) as $pattern ) {
			$post   = array( 'booking' => (string) $this->id, 'version' => '1', 'booking_action' => 'cancel', '_wpnonce' => wp_create_nonce( ActionHandler::nonceAction( $this->id ) ) );
			$result = self::whileFailing( $pattern, static fn() => ActionHandler::process( $post ) );
			$this->assertSame( array( 'type' => 'error', 'code' => 'unconfirmed' ), $result );

			$rest = self::whileFailing( $pattern, fn() => self::call( 'POST', "/staff/bookings/{$this->id}/actions", array( 'action' => 'cancel', 'version' => 1 ) ) );
			$this->assertSame( array( 503, 'ishot_unconfirmed' ), array( $rest->get_status(), $rest->get_data()['code'] ?? null ) );

			$bulk = self::whileFailing( $pattern, fn() => BulkActions::apply( array( $this->id ), 'cancel', new \DateTimeImmutable( 'now' ) ) );
			$this->assertSame( 'unconfirmed', $bulk['error'] );

			$times = array( 'start' => gmdate( 'Y-m-d', time() + 25 * DAY_IN_SECONDS ) . 'T10:00', 'end' => gmdate( 'Y-m-d', time() + 25 * DAY_IN_SECONDS ) . 'T11:00' );
			$block = self::whileFailing( $pattern, static fn() => ActionHandler::processBlock( $times + array( '_wpnonce' => wp_create_nonce( ActionHandler::BLOCK_NONCE ) ) ) );
			$this->assertSame( 'unconfirmed', $block['code'] );
			$rest = self::whileFailing( $pattern, static fn() => self::call( 'POST', '/staff/blocks', $times ) );
			$this->assertSame( 'ishot_unconfirmed', $rest->get_data()['code'] );
			$this->assertStringContainsString( 'before you try again', $rest->get_data()['message'], 'a second try would clash with their own block' );

			$unblock = array( 'booking' => (string) $blocked, '_wpnonce' => wp_create_nonce( ActionHandler::nonceAction( $blocked ) ) );
			$this->assertSame( 'unconfirmed', self::whileFailing( $pattern, static fn() => ActionHandler::processUnblock( $unblock ) )['code'] );
			$this->assertSame( 'ishot_unconfirmed', self::whileFailing( $pattern, static fn() => self::call( 'DELETE', "/staff/blocks/{$blocked}" ) )->get_data()['code'] );
		}
		$this->assertSame( 'confirmed', $this->repo->find( $this->id )['status'] );
		$this->assertNotSame( '', ActionHandler::message( 'unconfirmed' ) );
		$this->assertStringNotContainsString( 'Nothing was changed', ActionHandler::message( 'unconfirmed' ) );
	}

	/**
	 * The same for clients: a cancellation or a request whose COMMIT got no answer may be saved. For a change the code is not
	 * ishot_unconfirmed: the pages take that one, on a change, as proof that it was saved.
	 */
	public function test_clients_get_an_answer_when_a_change_fails_for_another_reason(): void {
		$service = wp_insert_post( array( 'post_type' => 'ishot_service', 'post_status' => 'publish', 'post_title' => 'Portrait', 'meta_input' => array( 'bookable' => 1, 'duration_min' => 60 ) ) );
		$start   = ( new \DateTimeImmutable( '+20 days' ) )->modify( 'next monday' )->format( 'Y-m-d' ) . 'T11:00';
		$body    = array( 'service' => $service, 'start' => $start, 'name' => 'Bea Test', 'email' => 'bea@example.com', 'consent' => true );
		try {
			foreach ( array( 'ishot_unknown' => fn() => self::call( 'PATCH', '/manage', array( 'action' => 'cancel' ), $this->token ), 'ishot_unconfirmed' => static fn() => self::call( 'POST', '/bookings', $body ) ) as $code => $send ) {
				$response = self::whileFailing( '/^\s*COMMIT/i', $send );
				$this->assertSame( array( 503, $code ), array( $response->get_status(), $response->get_data()['code'] ?? null ) );
			}
		} finally {
			wp_delete_post( $service, true );
		}
	}

	/** The visitor gets a calm answer, so the log is the only place where the studio's host can see that saving is broken. */
	public function test_a_database_failure_is_logged_without_its_text(): void {
		$this->actAs( 'ishot_manager' );
		$file     = (string) tempnam( sys_get_temp_dir(), 'ishot' );
		$previous = ini_set( 'error_log', $file ); // phpcs:ignore
		$post     = array( 'booking' => (string) $this->id, 'version' => '1', 'booking_action' => 'cancel', '_wpnonce' => wp_create_nonce( ActionHandler::nonceAction( $this->id ) ) );
		try {
			foreach ( array(
				'client'  => fn() => self::call( 'PATCH', '/manage', array( 'action' => 'cancel' ), $this->token ),
				'admin'   => static fn() => ActionHandler::process( $post ),
				'bulk'    => fn() => BulkActions::apply( array( $this->id ), 'cancel', new \DateTimeImmutable( 'now' ) ),
				'staff'   => fn() => self::call( 'POST', "/staff/bookings/{$this->id}/actions", array( 'action' => 'cancel', 'version' => 1 ) ),
			) as $who => $work ) {
				file_put_contents( $file, '' ); // phpcs:ignore
				self::whileFailing( '/^\s*UPDATE `?\w*ishot_bookings\b/i', $work );
				$log = (string) file_get_contents( $file ); // phpcs:ignore
				$this->assertSame( 1, substr_count( $log, 'iShot Booking: a booking change failed' ), $who );
				$this->assertStringNotContainsString( 'Simulated', $log, 'the message can quote a client\'s data' );
			}
			foreach ( array(
				self::BOOKING          => fn() => self::call( 'GET', "/staff/bookings/{$this->id}" ),
				'/FOR UPDATE\s*$/i'    => fn() => self::call( 'PATCH', '/manage', array( 'action' => 'cancel' ), $this->token ),
			) as $read => $work ) {
				file_put_contents( $file, '' ); // phpcs:ignore
				self::whileFailing( $read, $work );
				$this->assertStringContainsString( 'iShot Booking: a read failed', (string) file_get_contents( $file ), $read ); // phpcs:ignore
			}
		} finally {
			ini_set( 'error_log', (string) $previous ); // phpcs:ignore
			unlink( $file ); // phpcs:ignore
		}
	}

	/** An email that cannot be read is not one that is switched off: it is sent later. @dataProvider failures */
	public function test_an_email_that_cannot_be_read_is_sent_later( string $how ): void {
		global $wpdb;
		( new StaffActions( $this->repo ) )->perform( $this->id, 'renew_link', 1, 1 );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}ishot_notifications WHERE template <> 'link_renewed'" );
		$now              = new \DateTimeImmutable( '+1 minute' );
		$db               = DeadlockingWpdb::connect();
		$db->fail_pattern = '/^\s*SELECT \* FROM `?\w*ishot_notifications\b/i';
		$db->suppress_errors( true );
		if ( 'drop_pattern' === $how ) {
			$db->fail_error = ''; // as a lost connection: no text
		}
		$this->assertSame( 0, ( new Dispatcher( $db ) )->sendDue( $now ) );
		$email = ( new Outbox() )->forBooking( $this->id )[0];
		$this->assertSame( array( 'pending', '0' ), array( $email['status'], $email['attempts'] ), 'nothing was tried, so no attempt is used up' );

		$sent = static fn() => true;
		add_filter( 'pre_wp_mail', $sent );
		try {
			$this->assertSame( 1, ( new Dispatcher() )->sendDue( $now->modify( '+6 minutes' ) ) );
		} finally {
			remove_filter( 'pre_wp_mail', $sent );
		}
		$this->assertSame( 'sent', ( new Outbox() )->forBooking( $this->id )[0]['status'] );
	}

	/** @dataProvider failures */
	public function test_unreadable_enquiries_are_not_called_none( string $how ): void {
		$this->actAs( 'ishot_manager' );
		foreach ( array( self::ENQUIRY, '/^\s*SELECT COUNT\(\*\)(?: AS \w+)? FROM `?\w*ishot_enquiries\b/i' ) as $pattern ) {
			ob_start();
			self::whileFailing( $pattern, static fn() => EnquiriesScreen::page(), $how );
			$html = (string) ob_get_clean();
			$this->assertStringNotContainsString( 'No enquiries yet', $html );
			$this->assertStringContainsString( 'could not be read', $html );
		}
	}

	/** @return iterable<string, array{string}> */
	public static function exportReads(): iterable {
		yield 'the account' => array( self::ACCOUNT );
		yield 'the bookings' => array( self::BOOKING );
		yield 'the emails sent' => array( self::OUTBOX );
		yield 'the enquiries' => array( self::ENQUIRY );
	}

	/** @dataProvider exportReads */
	public function test_a_personal_data_export_that_cannot_read_everything_is_an_error( string $pattern ): void {
		( new Enquiries() )->store(
			array(
				'name'         => 'Ada Test',
				'email'        => 'ada@example.com',
				'phone'        => '',
				'enquiry_type' => '',
				'message'      => 'Hello',
			)
		);
		foreach ( array( 'fail_pattern', 'drop_pattern' ) as $how ) {
			$db       = DeadlockingWpdb::connect();
			$db->$how = $pattern;
			$db->suppress_errors( true );
			$result = ( new PersonalData( $db ) )->export( 'ada@example.com' );

			$this->assertInstanceOf( WP_Error::class, $result, $how );
			$this->assertStringNotContainsString( 'Simulated', $result->get_error_message() );
		}
		$this->assertCount( 2, ( new PersonalData() )->export( 'ada@example.com' )['data'], 'and works when asked again' );
	}
}
