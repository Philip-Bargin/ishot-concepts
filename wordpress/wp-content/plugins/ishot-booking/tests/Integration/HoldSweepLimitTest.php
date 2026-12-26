<?php
namespace IShot\Booking\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use IShot\Booking\Application\HoldExpiry;
use IShot\Booking\Application\StaffActions;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Domain\TimeRange;
use IShot\Booking\Persistence\BookingRepository;
use IShot\Booking\Persistence\CalendarBusy;
use IShot\Booking\Persistence\ManageLinks;
use IShot\Booking\Persistence\Schema;
use mysqli;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;
use WP_REST_Response;

/**
 * C2: a public request does a small, bounded amount of clean-up, however many lapsed holds are
 * waiting, and its answer is right whether or not they have been released. The scheduled sweep
 * works through the rest. Plain TestCase: real transactions and a second connection are used.
 */
final class HoldSweepLimitTest extends TestCase {

	use BookingFixtures;

	private int $service;
	private string $monday;
	private ?mysqli $other = null;
	/** @var array<int, array{0: string, 1: callable}> */
	private array $filters = array();

	protected function setUp(): void {
		DeadlockingWpdb::settle();
		$this->resetBookings();
		$this->service          = wp_insert_post(
			array(
				'post_type'   => 'ishot_service',
				'post_status' => 'publish',
				'post_title'  => 'Portrait session',
				'meta_input'  => array(
					'duration_min' => 60,
					'bookable'     => 1,
				),
			)
		);
		$_SERVER['REMOTE_ADDR'] = sprintf( '2001:db8:%x:%x::1', wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ) );
		$this->monday           = ( new DateTimeImmutable( 'today', new DateTimeZone( 'Africa/Monrovia' ) ) )->modify( '+7 days' )->modify( 'next monday' )->format( 'Y-m-d' );
	}

	protected function tearDown(): void {
		if ( null !== $this->other ) {
			$this->other->query( 'ROLLBACK' );
			$this->other->close();
			$this->other = null;
		}
		foreach ( $this->filters as [ $hook, $callback ] ) {
			remove_filter( $hook, $callback );
		}
		wp_delete_post( $this->service, true );
		DeadlockingWpdb::settle();
	}

	private function set( string $hook, int|float $value ): void {
		$callback        = static fn() => $value;
		$this->filters[] = array( $hook, $callback );
		add_filter( $hook, $callback );
	}

	/** No clean-up at all inside requests: what they answer must not depend on it. */
	private function noRequestSweep(): void {
		$this->set( 'ishot_booking_request_sweep_limit', 0 );
	}

	private function lapsedAt( string $time ): int {
		return $this->bookingAt( "{$this->monday} {$time}", array( 'hold' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ) );
	}

	/** Lapsed holds an hour apart, far in the past, so they do not touch the day under test. The oldest lapsed first. */
	private function backlog( int $count ): void {
		global $wpdb;
		$start    = strtotime( '2020-01-01 00:00:00 UTC' );
		$now      = time();
		$bookings = array();
		$locks    = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$from       = gmdate( 'Y-m-d H:i:s', $start + $i * HOUR_IN_SECONDS );
			$to         = gmdate( 'Y-m-d H:i:s', $start + ( $i + 1 ) * HOUR_IN_SECONDS );
			$lapsed     = gmdate( 'Y-m-d H:i:s', $now - HOUR_IN_SECONDS + intdiv( $i, 3 ) ); // threes share a second, as real holds may
			$id         = 100000 + $i;
			$bookings[] = "({$id}, 'requested', '{$from}', '{$to}', '{$from}', '{$to}', 'Ada', 'ada@example.com', '{$lapsed}', '{$from}', '{$from}')";
			$locks[]    = "(1, '{$from}', {$id})";
		}
		$wpdb->query( 'INSERT INTO ' . Schema::bookings() . ' (id, status, start_utc, end_utc, block_start_utc, block_end_utc, client_name, client_email, hold_expires_at, created_at, updated_at) VALUES ' . implode( ',', $bookings ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( 'INSERT INTO ' . Schema::locks() . ' (resource_id, unit_start_utc, booking_id) VALUES ' . implode( ',', $locks ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	private static function withStatus( string $status ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Schema::bookings() . ' WHERE status = %s', $status ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** Every expired booking has released its time, and has exactly one "expired" entry and its two emails. */
	private static function assertExpiredCleanly(): void {
		global $wpdb;
		$expired = self::withStatus( 'expired' );
		self::assertSame( 0, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::locks() . ' l JOIN ' . Schema::bookings() . " b ON b.id = l.booking_id WHERE b.status = 'expired'" ), 'time released' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		self::assertSame( $expired, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::events() . " WHERE to_status = 'expired'" ), 'one entry each' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		self::assertSame( 2 * $expired, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::notifications() . " WHERE template LIKE 'hold_expired%'" ), 'two emails each' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	private function secondConnection(): mysqli {
		global $wpdb;
		[ $host, $port, $socket ] = $wpdb->parse_db_host( DB_HOST );
		$this->other              = mysqli_init();
		$this->assertTrue( $this->other->real_connect( $host, DB_USER, DB_PASSWORD, DB_NAME, (int) ( $port ?? 3306 ), $socket ) );
		return $this->other;
	}

	private function times(): array {
		$request = new WP_REST_Request( 'GET', '/ishot/v1/availability' );
		$request->set_query_params(
			array(
				'service' => $this->service,
				'date'    => $this->monday,
			)
		);
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		return $response->get_data()['times'];
	}

	private function send( string $route, array $body, array $headers = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/ishot/v1' . $route );
		$request->set_header( 'content-type', 'application/json' );
		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}
		$request->set_body( wp_json_encode( $body ) );
		return rest_get_server()->dispatch( $request );
	}

	private function book( string $time ): WP_REST_Response {
		return $this->send(
			'/bookings',
			array(
				'service' => $this->service,
				'start'   => "{$this->monday}T{$time}",
				'name'    => 'Bea',
				'email'   => 'bea@example.com',
				'consent' => true,
			)
		);
	}

	public function test_one_request_releases_only_a_few_holds_and_the_sweep_the_rest(): void {
		$this->backlog( 30 );
		$this->set( 'ishot_booking_request_sweep_seconds', 30 ); // the number is under test, on however slow a machine
		$this->set( 'ishot_booking_sweep_seconds', 300 );

		$this->assertContains( '10:00', $this->times() );

		$this->assertSame( 5, self::withStatus( 'expired' ) );
		self::assertExpiredCleanly();

		HoldExpiry::sweep();
		$this->assertSame( 30, self::withStatus( 'expired' ) );
		self::assertExpiredCleanly();

		HoldExpiry::sweep();
		$this->assertSame( 30, self::withStatus( 'expired' ), 'a repeated run finds nothing' );
		self::assertExpiredCleanly();
	}

	public function test_the_time_budget_of_a_request_stops_the_clean_up(): void {
		$this->backlog( 5 );
		$this->set( 'ishot_booking_request_sweep_seconds', 0 );

		$this->times();

		$this->assertSame( 0, self::withStatus( 'expired' ) );
	}

	/** An unreleased lapsed hold is free time; a live hold and a confirmed booking are not. */
	public function test_availability_is_right_before_lapsed_holds_are_released(): void {
		$this->noRequestSweep();
		$this->lapsedAt( '10:00' );
		$this->bookingAt( "{$this->monday} 12:00", array( 'hold' => gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS ) ) );
		$confirmed = $this->lapsedAt( '14:00' );
		$this->repo->transition( $confirmed, BookingStatus::Confirmed, 1 ); // its old hold time stays in the row

		$times = $this->times();

		$this->assertContains( '10:00', $times );
		$this->assertNotContains( '12:00', $times );
		$this->assertNotContains( '14:00', $times );
		$this->assertSame( 0, self::withStatus( 'expired' ), 'nothing was released' );
	}

	/** Rows held by another session: the request gives up quickly instead of waiting for each one. */
	public function test_a_request_stays_quick_when_every_lapsed_hold_is_locked(): void {
		$this->backlog( 8 );
		$other = $this->secondConnection();
		$other->query( 'START TRANSACTION' );
		$held = $other->query( 'SELECT id FROM ' . Schema::bookings() . ' WHERE id >= 100000 FOR UPDATE' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->assertSame( 8, $held->num_rows );

		$started = microtime( true );
		$times   = $this->times();
		$elapsed = microtime( true ) - $started;

		$this->assertContains( '10:00', $times );
		$this->assertLessThan( 3.0, $elapsed, 'one short lock wait, then the time budget is spent' );

		$other->query( 'ROLLBACK' );
		HoldExpiry::sweep();
		$this->assertSame( 8, self::withStatus( 'expired' ) );
	}

	/** While one request (or the sweep) cleans up, the others do not queue behind it. */
	public function test_only_one_request_cleans_up_at_a_time(): void {
		$this->backlog( 3 );
		$other = $this->secondConnection();
		$other->query( "SELECT GET_LOCK('" . BookingRepository::sweepLockName() . "', 0)" );

		$started = microtime( true );
		$this->assertContains( '10:00', $this->times() );

		$this->assertLessThan( 1.0, microtime( true ) - $started );
		$this->assertSame( 0, self::withStatus( 'expired' ) );
	}

	public function test_a_time_under_an_unreleased_lapsed_hold_can_be_booked(): void {
		$this->noRequestSweep();
		$stale     = $this->lapsedAt( '10:30' ); // overlaps 10:00-11:00 by one unit
		$elsewhere = $this->lapsedAt( '15:00' );

		$response = $this->book( '10:00' );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 'expired', $this->repo->find( $stale )['status'] );
		$this->assertSame( 'requested', $this->repo->find( $elsewhere )['status'], 'only the wanted time is cleared' );
		self::assertExpiredCleanly();
	}

	public function test_a_live_hold_still_blocks_a_booking(): void {
		$this->noRequestSweep();
		$live = $this->bookingAt( "{$this->monday} 10:00", array( 'hold' => gmdate( 'Y-m-d H:i:s', time() + 60 ) ) );

		$response = $this->book( '10:00' );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'requested', $this->repo->find( $live )['status'] );
	}

	/** Someone (staff, perhaps) is changing the lapsed hold right now: "busy, try again", not "taken". */
	public function test_booking_over_a_lapsed_hold_that_is_being_changed_is_busy(): void {
		$this->noRequestSweep();
		$this->set( 'ishot_booking_lock_wait_timeout', 1 );
		$stale = $this->lapsedAt( '10:00' );
		$other = $this->secondConnection();
		$other->query( 'START TRANSACTION' );
		$other->query( 'SELECT id FROM ' . Schema::bookings() . " WHERE id = {$stale} FOR UPDATE" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$this->assertSame( 503, $this->book( '10:00' )->get_status() );
		$other->query( 'ROLLBACK' );
		$this->assertSame( 201, $this->book( '10:00' )->get_status() );
	}

	public function test_a_booking_can_move_onto_an_unreleased_lapsed_hold(): void {
		$this->noRequestSweep();
		$mine  = $this->bookingAt( "{$this->monday} 10:00", array( 'service' => $this->service ) );
		$token = ( new ManageLinks() )->issue( $mine )['token'];
		$this->repo->transition( $mine, BookingStatus::Confirmed, 1 );
		$stale = $this->lapsedAt( '14:00' );

		$response = $this->send( '/manage', array( 'action' => 'reschedule', 'start' => "{$this->monday}T14:00" ), array( 'X-Ishot-Manage-Token' => $token ) );

		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'expired', $this->repo->find( $stale )['status'] );
		$this->assertSame( "{$this->monday} 14:00:00", $this->repo->find( $mine )['start_utc'] );
	}

	/** A client's own lapsed request reads as expired on their manage link even if a backlog is ahead of it, or it is locked. */
	public function test_a_manage_link_never_shows_or_changes_a_lapsed_hold_as_live(): void {
		$this->noRequestSweep();
		foreach ( array( false, true ) as $locked ) {
			$mine  = $this->lapsedAt( $locked ? '14:00' : '10:00' );
			$token = ( new ManageLinks() )->issue( $mine )['token'];
			if ( $locked ) {
				$other = $this->secondConnection();
				$other->query( 'START TRANSACTION' );
				$other->query( 'SELECT id FROM ' . Schema::bookings() . " WHERE id = {$mine} FOR UPDATE" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			}
			$request = new WP_REST_Request( 'GET', '/ishot/v1/manage' );
			$request->set_header( 'X-Ishot-Manage-Token', $token );

			$this->assertSame( 'expired', rest_get_server()->dispatch( $request )->get_data()['status'] );
			$this->assertSame( 422, $this->send( '/manage', array( 'action' => 'cancel' ), array( 'X-Ishot-Manage-Token' => $token ) )->get_status() );
			$this->assertSame( $locked ? 'requested' : 'expired', $this->repo->find( $mine )['status'] );
		}
	}

	/** A whole batch (200) at the front that cannot be expired: the holds behind it are not starved. */
	public function test_a_sweep_works_past_a_full_batch_of_stuck_holds(): void {
		$this->backlog( 207 );
		$this->set( 'ishot_booking_sweep_seconds', 300 );
		$db                     = DeadlockingWpdb::connect();
		$db->allow_lock_inserts = true;
		$db->fail_pattern       = '/^\s*UPDATE `?\w*ishot_bookings\b.*`id` = \'?100[01]\d\d\'?\s*$/is';

		$expired = ( new HoldExpiry( new BookingRepository( $db, 30 ) ) )->run( new DateTimeImmutable( 'now' ) );
		unset( $db );

		$this->assertSame( 7, $expired );
		$this->assertSame( 200, self::withStatus( 'requested' ) );
		self::assertExpiredCleanly();
	}

	public function test_a_second_sweep_leaves_the_work_to_the_first(): void {
		$this->backlog( 3 );
		$other = $this->secondConnection();
		$other->query( "SELECT GET_LOCK('" . BookingRepository::sweepLockName() . "', 0)" );
		HoldExpiry::sweep(); // waits 10 s for the other one, then gives up
		$this->assertSame( 0, self::withStatus( 'expired' ) );
	}

	/** Only the free time a session needs afterwards touches the lapsed hold. */
	public function test_lapsed_holds_in_the_buffer_are_released_too(): void {
		$this->noRequestSweep();
		update_post_meta( $this->service, 'buffer_after_min', 30 );
		$first  = $this->lapsedAt( '11:00' );
		$second = $this->lapsedAt( '15:00' );

		$booked = $this->book( '10:00' );
		$this->assertSame( 201, $booked->get_status() );
		$this->assertSame( 'expired', $this->repo->find( $first )['status'] );

		$moved = $this->send( '/manage', array( 'action' => 'reschedule', 'start' => "{$this->monday}T14:00" ), array( 'X-Ishot-Manage-Token' => $booked->get_data()['token'] ) );
		$this->assertSame( 200, $moved->get_status(), (string) wp_json_encode( $moved->get_data() ) );
		$this->assertSame( 'expired', $this->repo->find( $second )['status'] );
	}

	public function test_the_sweep_has_a_time_budget_too(): void {
		$this->backlog( 3 );
		$this->set( 'ishot_booking_sweep_seconds', 0 );
		HoldExpiry::sweep();
		$this->assertSame( 0, self::withStatus( 'expired' ) );
	}

	/** The connection dies in the middle of a sweep: what was committed stays whole, the next run finishes. */
	public function test_an_interrupted_sweep_is_finished_by_the_next_one(): void {
		$this->backlog( 6 );
		$db                     = DeadlockingWpdb::connect();
		$db->allow_lock_inserts = true;
		$db->drop_pattern       = '/^\s*DELETE FROM `?\w*ishot_slot_locks\b.*100003/i';

		( new HoldExpiry( new BookingRepository( $db, 30 ) ) )->run( new DateTimeImmutable( 'now' ) );
		unset( $db );

		$this->assertSame( 3, self::withStatus( 'expired' ), 'the fourth was rolled back whole' );
		self::assertExpiredCleanly();

		HoldExpiry::sweep();
		$this->assertSame( 6, self::withStatus( 'expired' ) );
		self::assertExpiredCleanly();
	}

	private function local( string $time ): DateTimeImmutable {
		return new DateTimeImmutable( "{$this->monday} {$time}", new DateTimeZone( 'Africa/Monrovia' ) );
	}

	/** What clients see as free, staff can use too. */
	public function test_staff_can_block_the_time_of_a_lapsed_hold(): void {
		$this->noRequestSweep();
		$hold = $this->lapsedAt( '10:00' );
		( new StaffActions( $this->repo ) )->block( $this->local( '10:00' ), $this->local( '12:00' ), 'Maintenance', 1 );
		$this->assertSame( 'expired', $this->repo->find( $hold )['status'] );
	}

	public function test_staff_can_move_a_booking_onto_the_time_of_a_lapsed_hold(): void {
		$this->noRequestSweep();
		$hold = $this->lapsedAt( '10:00' );
		$id   = $this->bookingAt( "{$this->monday} 14:00" );
		( new StaffActions( $this->repo ) )->perform( $id, 'reschedule', 1, 1, array( 'start' => $this->local( '10:00' ) ) );
		$this->assertSame( "{$this->monday} 10:00:00", $this->repo->find( $id )['start_utc'] );
		$this->assertSame( 'expired', $this->repo->find( $hold )['status'] );
	}

	public function test_staff_moving_a_lapsed_request_itself_still_works(): void {
		$this->noRequestSweep();
		$id = $this->lapsedAt( '10:00' );
		( new StaffActions( $this->repo ) )->perform( $id, 'reschedule', 1, 1, array( 'start' => $this->local( '10:30' ) ) );
		$this->assertSame( "{$this->monday} 10:30:00", $this->repo->find( $id )['start_utc'] );
	}

	/** Staff change the hold between the list and the release: it has still lapsed, so it is released all the same. */
	public function test_a_hold_that_changes_while_it_is_being_released_is_looked_at_again(): void {
		$hold = $this->lapsedAt( '10:00' );
		$once = function ( string $sql ) use ( $hold, &$once ): string {
			if ( str_contains( $sql, 'START TRANSACTION' ) ) {
				remove_filter( 'query', $once );
				global $wpdb;
				$wpdb->query( 'UPDATE ' . Schema::bookings() . " SET version = version + 1 WHERE id = {$hold}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			}
			return $sql;
		};
		add_filter( 'query', $once );
		( new HoldExpiry( $this->repo ) )->releaseOn( new TimeRange( $this->local( '10:00' ), $this->local( '11:00' ) ), new DateTimeImmutable( 'now' ) );
		remove_filter( 'query', $once );
		$this->assertSame( 'expired', $this->repo->find( $hold )['status'] );
	}

	/** A hold that cannot be released must not read as "taken, but here is the same time again". */
	public function test_a_hold_that_cannot_be_released_answers_busy(): void {
		$this->lapsedAt( '10:00' );
		$break = static fn( string $sql ): string => str_starts_with( $sql, 'UPDATE' ) && str_contains( $sql, "'expired'" ) ? 'UPDATE no_such_table SET a = 1' : $sql;
		add_filter( 'query', $break );
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		try {
			$this->expectException( CalendarBusy::class );
			( new HoldExpiry( $this->repo ) )->releaseOn( new TimeRange( $this->local( '10:00' ), $this->local( '11:00' ) ), new DateTimeImmutable( 'now' ) );
		} finally {
			remove_filter( 'query', $break );
			$wpdb->suppress_errors( $quiet );
		}
	}
}
