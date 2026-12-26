<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Calendar\CalendarFeed;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Notifications\Renderer;
use IShot\Booking\Settings;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;
use WP_REST_Response;

/** GET /manage/calendar.ics: the booking as a calendar file, for the holder of its manage token. */
final class ManageIcsTest extends TestCase {

	use BookingFixtures;

	private const TOKEN = 'abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789';

	private int $service;

	protected function setUp(): void {
		DeadlockingWpdb::settle();
		$this->resetBookings();
		$this->service          = wp_insert_post( array( 'post_type' => 'ishot_service', 'post_status' => 'publish', 'post_title' => 'Portrait; day &amp; night' ) );
		$_SERVER['REMOTE_ADDR'] = sprintf( '2001:db8:%x:%x::1', wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ) );
	}

	protected function tearDown(): void {
		wp_delete_post( $this->service, true );
		remove_all_filters( 'ishot_booking_manage_rate_limit' );
		DeadlockingWpdb::settle();
	}

	private function make( BookingStatus $status = BookingStatus::Requested, array $o = array() ): int {
		return $this->bookingAt( gmdate( 'Y-m-d', time() + 10 * DAY_IN_SECONDS ) . ' 10:00:00', $o + array( 'status' => $status, 'token' => self::TOKEN, 'service' => $this->service ) );
	}

	private static function get( ?string $token = self::TOKEN, array $query = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/ishot/v1/manage/calendar.ics' );
		$request->set_query_params( $query );
		if ( null !== $token ) {
			$request->set_header( 'X-Ishot-Manage-Token', $token );
		}
		return rest_get_server()->dispatch( $request );
	}

	/** Unfolded lines. */
	private static function lines( WP_REST_Response $response ): array {
		return explode( "\r\n", str_replace( "\r\n ", '', trim( $response->get_data() ) ) );
	}

	public function test_the_file_has_the_booking_and_updates_by_the_same_uid_as_the_emails(): void {
		$id       = $this->make();
		$response = self::get();
		$day      = gmdate( 'Ymd', time() + 10 * DAY_IN_SECONDS );

		$this->assertSame( 200, $response->get_status() );
		$headers = $response->get_headers();
		$this->assertSame( array( 'text/calendar; charset=utf-8', 'no-store', 'noindex' ), array( $headers['Content-Type'], $headers['Cache-Control'], $headers['X-Robots-Tag'] ) );
		$lines = self::lines( $response );
		foreach ( array( 'METHOD:PUBLISH', 'UID:' . Renderer::uid( $id ), "DTSTART:{$day}T100000Z", "DTEND:{$day}T110000Z", 'SUMMARY:Portrait\; day & night · ' . Settings::studioName() ) as $line ) {
			$this->assertContains( $line, $lines );
		}
	}

	public function test_a_request_is_tentative_until_the_studio_confirms_it(): void {
		foreach ( array( array( BookingStatus::Requested, 'TENTATIVE' ), array( BookingStatus::PendingDeposit, 'TENTATIVE' ), array( BookingStatus::Confirmed, 'CONFIRMED' ) ) as [ $status, $expected ] ) {
			$this->resetBookings();
			$this->make( $status );
			$this->assertContains( "STATUS:{$expected}", self::lines( self::get() ), $status->value );
		}
	}

	public function test_the_file_has_no_token_and_no_contact_details(): void {
		$this->make();
		$file = str_replace( "\r\n ", '', self::get()->get_data() );
		$this->assertStringNotContainsString( self::TOKEN, $file );
		$this->assertStringNotContainsString( 'ada@example.com', $file );
		$this->assertStringNotContainsString( 'Ada Test', $file );
		$this->assertStringNotContainsString( 'ATTENDEE', $file );
	}

	public function test_a_booking_that_holds_no_time_has_no_file(): void {
		$id = $this->make();
		$this->repo->transition( $id, BookingStatus::Cancelled, 1 );
		$response = self::get();
		$this->assertSame( array( 422, 'ishot_not_changeable' ), array( $response->get_status(), $response->get_data()['code'] ) );
	}

	public function test_a_lapsed_request_has_no_file_before_the_sweep(): void {
		$this->make( BookingStatus::Requested, array( 'hold' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ) );
		$this->assertSame( 422, self::get()->get_status() );
	}

	public function test_the_token_counts_in_the_header_only(): void {
		$this->make();
		foreach ( array( self::get( null ), self::get( str_repeat( 'a', 64 ) ), self::get( 'short' ), self::get( null, array( 'token' => self::TOKEN ) ) ) as $response ) {
			$this->assertSame( array( 404, 'ishot_not_found' ), array( $response->get_status(), $response->get_data()['code'] ) );
		}
	}

	public function test_it_counts_against_the_same_limit_as_the_manage_link(): void {
		add_filter( 'ishot_booking_manage_rate_limit', static fn() => 1 );
		$this->make();
		$this->assertSame( 200, self::get()->get_status() );
		$this->assertSame( 429, self::get()->get_status() );
	}

	public function test_it_is_served_as_the_file_itself_not_as_json(): void {
		$this->make();
		$request = new WP_REST_Request( 'GET', '/ishot/v1/manage/calendar.ics' );
		ob_start();
		$served = CalendarFeed::serveRaw( false, self::get(), $request );
		$this->assertStringStartsWith( "BEGIN:VCALENDAR\r\n", (string) ob_get_clean() );
		$this->assertTrue( $served );
		$this->assertFalse( CalendarFeed::serveRaw( false, self::get( null ), $request ), 'an error stays JSON' );
	}
}
