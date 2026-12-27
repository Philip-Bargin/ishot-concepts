<?php
namespace IShot\Booking\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use IShot\Booking\Admin\BookingScreen;
use IShot\Booking\Admin\BookingsTable;
use IShot\Booking\Admin\CalendarWeek;
use IShot\Booking\Admin\CsvExport;
use IShot\Booking\Admin\DashboardSummary;
use IShot\Booking\Application\HoldExpiry;
use IShot\Booking\Application\StaffActions;
use IShot\Booking\Calendar\CalendarFeed;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Notifications\Outbox;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Privacy\Anonymiser;
use IShot\Booking\Settings;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;

/** What staff see of, and can do with, a request whose hold has lapsed before the clean-up ran; and anonymised bookings. */
final class StaffLapsedHoldTest extends TestCase {

	use BookingFixtures;

	private string $day;

	protected function setUp(): void {
		DeadlockingWpdb::settle();
		$this->resetBookings();
		$this->makeStaff();
		$this->day = gmdate( 'Y-m-d', time() + 20 * DAY_IN_SECONDS );
	}

	protected function tearDown(): void {
		$this->removeStaff();
		delete_option( CalendarFeed::OPTION );
		DeadlockingWpdb::settle();
	}

	private function lapsed( string $time = '10:00', array $o = array() ): int {
		return $this->bookingAt( "{$this->day} {$time}", $o + array( 'name' => 'Lapsed Client', 'hold' => '-1 hour' ) );
	}

	private function live( string $time = '14:00', array $o = array() ): int {
		return $this->bookingAt( "{$this->day} {$time}", $o + array( 'name' => 'Live Client', 'hold' => '+20 hours' ) );
	}

	private static function secondsLeft( array $row ): int {
		return strtotime( $row['hold_expires_at'] . ' UTC' ) - time();
	}

	public function test_requesting_a_deposit_on_a_lapsed_hold_starts_it_again(): void {
		Settings::update( array( 'hold_hours' => 24 ) );
		$id = $this->lapsed();

		( new StaffActions( $this->repo ) )->perform( $id, 'request_deposit', 1, 1, array( 'deposit_amount' => 50.0 ) );

		$row = $this->repo->find( $id );
		$this->assertSame( 'pending_deposit', $row['status'] );
		$this->assertEqualsWithDelta( 24 * HOUR_IN_SECONDS, self::secondsLeft( $row ), 30 );
		$emails = ( new Outbox() )->forBooking( $id );
		$this->assertSame( $row['hold_expires_at'], json_decode( end( $emails )['snapshot'], true )['hold_expires_at'], 'the email promises the new time' );
		$this->assertSame( 0, ( new HoldExpiry( $this->repo ) )->run( new DateTimeImmutable( 'now' ) ), 'the clean-up leaves it alone' );
	}

	public function test_moving_a_lapsed_booking_starts_its_hold_again(): void {
		$id = $this->lapsed();

		( new StaffActions( $this->repo ) )->perform( $id, 'reschedule', 1, 1, array( 'start' => new DateTimeImmutable( "{$this->day} 16:00", new DateTimeZone( 'UTC' ) ) ) );

		$row = $this->repo->find( $id );
		$this->assertSame( array( 'requested', "{$this->day} 16:00:00" ), array( $row['status'], $row['start_utc'] ) );
		$this->assertEqualsWithDelta( 48 * HOUR_IN_SECONDS, self::secondsLeft( $row ), 30 );
		$this->assertSame( 0, ( new HoldExpiry( $this->repo ) )->run( new DateTimeImmutable( 'now' ) ) );
	}

	public function test_a_hold_that_still_runs_is_not_made_longer(): void {
		$deposit = $this->live( '10:00' );
		$move    = $this->live( '12:00' );
		$before  = $this->repo->find( $move )['hold_expires_at'];
		$staff   = new StaffActions( $this->repo );

		$staff->perform( $deposit, 'request_deposit', 1, 1 );
		$staff->perform( $move, 'reschedule', 1, 1, array( 'start' => new DateTimeImmutable( "{$this->day} 16:00", new DateTimeZone( 'UTC' ) ) ) );

		$this->assertEqualsWithDelta( 20 * HOUR_IN_SECONDS, self::secondsLeft( $this->repo->find( $deposit ) ), 30 );
		$this->assertSame( $before, $this->repo->find( $move )['hold_expires_at'] );
	}

	public function test_a_confirmed_booking_gets_no_hold_when_it_is_moved(): void {
		$id = $this->bookingAt( "{$this->day} 10:00", array( 'status' => BookingStatus::Confirmed ) );
		( new StaffActions( $this->repo ) )->perform( $id, 'reschedule', 1, 1, array( 'start' => new DateTimeImmutable( "{$this->day} 16:00", new DateTimeZone( 'UTC' ) ) ) );
		$this->assertNull( $this->repo->find( $id )['hold_expires_at'] );
	}

	public function test_lists_and_their_status_filter_show_a_lapsed_request_as_expired(): void {
		$lapsed = $this->lapsed();
		$live   = $this->live();
		$now    = array( 'now' => gmdate( 'Y-m-d H:i:s' ), 'when' => 'upcoming' );
		$ids    = fn( string $status ): array => array_map( 'intval', array_column( $this->repo->search( array( 'status' => $status ) + $now, 10, 1 )['rows'], 'id' ) );
		$this->assertSame( array( $live ), $ids( 'requested' ) );
		$this->assertSame( array( $lapsed ), $ids( 'expired' ) );
		$this->assertSame( array( $lapsed, $live ), $ids( '' ) );

		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		set_current_screen( 'toplevel_page_ishot-bookings' );
		$table = new BookingsTable( array( 'when' => 'upcoming' ) );
		$table->prepare_items();
		$this->assertSame( array( 'expired', 'requested' ), array_column( $table->items, 'status' ) );

		$csv = CsvExport::rows( array( 'when' => 'upcoming' ) );
		$this->assertSame( array( 'Expired', 'Requested' ), array_column( array_slice( $csv, 1 ), 1 ) );
	}

	public function test_the_calendar_dashboard_and_feed_leave_a_lapsed_request_out(): void {
		$this->lapsed();
		$live = $this->live();
		$week = CalendarWeek::build( $this->repo, new DateTimeImmutable( $this->day, wp_timezone() ), Settings::policy()->hours );
		$this->assertSame( array( $live ), array_column( array_merge( ...array_column( $week['days'], 'items' ) ), 'id' ) );

		$deposit = $this->lapsed( '08:00' );
		$this->repo->transition( $deposit, BookingStatus::PendingDeposit, 1 );
		$summary = DashboardSummary::build( $this->repo, new DateTimeImmutable( "{$this->day} 00:30", new DateTimeZone( 'UTC' ) ) );
		$this->assertSame( array( array(), 0, 0 ), array( $summary['today'], $summary['requests'], $summary['awaiting_deposit'] ), 'by then all three have lapsed' );
		$summary = DashboardSummary::build( $this->repo, new DateTimeImmutable( 'now' ) );
		$this->assertSame( array( 1, 0, 1 ), array( $summary['requests'], $summary['awaiting_deposit'], $summary['expiring_soon'] ) );

		$request = new WP_REST_Request( 'GET', '/ishot/v1' . CalendarFeed::ROUTE );
		$request->set_query_params( array( 'key' => CalendarFeed::regenerateKey() ) );
		$feed = rest_get_server()->dispatch( $request )->get_data();
		$this->assertStringContainsString( 'Live Client', $feed );
		$this->assertStringNotContainsString( 'Lapsed Client', $feed );
	}

	public function test_the_booking_screen_says_that_the_hold_lapsed_and_still_offers_the_actions(): void {
		$this->actAs( 'ishot_manager' );
		ob_start();
		BookingScreen::render( $this->lapsed(), new DateTimeImmutable( 'now' ) );
		$html = (string) ob_get_clean();
		$this->assertMatchesRegularExpression( '#<h1.*Expired.*</h1>#', $html );
		$this->assertStringContainsString( 'value="request_deposit"', $html );
		$this->assertStringContainsString( 'starts the hold again', $html );
	}

	public function test_staff_cannot_change_or_write_on_an_anonymised_booking(): void {
		$id = $this->bookingAt( '2025-03-10 10:00', array( 'status' => BookingStatus::Confirmed ) );
		( new Anonymiser() )->anonymise( $id, 'test' );
		$row    = $this->repo->find( $id );
		$events = count( $this->repo->events( $id ) );
		$this->actAs( 'ishot_manager' );

		$this->assertSame( array(), BookingScreen::availableActions( $row, new DateTimeImmutable( 'now' ) ) );
		foreach ( array( 'complete', 'no_show', 'cancel', 'reschedule' ) as $action ) {
			try {
				( new StaffActions( $this->repo ) )->perform( $id, $action, (int) $row['version'], 1, array( 'note' => 'Ada called', 'reason' => 'Ada is ill', 'start' => new DateTimeImmutable( 'tomorrow' ) ) );
				$this->fail( "{$action} should be refused" );
			} catch ( InvalidArgumentException $e ) {
				$this->assertStringContainsString( 'anonymised', $e->getMessage() );
			}
		}
		$this->assertSame( $row, $this->repo->find( $id ) );
		$this->assertCount( $events, $this->repo->events( $id ) );
	}

	public function test_the_clean_up_still_expires_an_anonymised_request(): void {
		global $wpdb;
		$id = $this->bookingAt( '2025-03-10 10:00', array( 'hold' => '-1 hour' ) );
		( new Anonymiser() )->anonymise( $id, 'test' );
		$this->assertSame( 1, ( new HoldExpiry( $this->repo ) )->run( new DateTimeImmutable( 'now' ) ) );
		$this->assertSame( 'expired', $this->repo->find( $id )['status'] );
		$this->assertSame( '0', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::locks() ) ); // phpcs:ignore
	}
}
