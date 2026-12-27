<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Admin\ActionHandler;
use IShot\Booking\Admin\BookingScreen;
use IShot\Booking\Admin\BulkActions;
use IShot\Booking\Admin\ListScreen;
use IShot\Booking\Contact\Enquiries;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Persistence\ManageLinks;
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
