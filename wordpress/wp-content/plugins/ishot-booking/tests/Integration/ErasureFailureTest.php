<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Admin\CsvExport;
use IShot\Booking\Admin\ErasureNotice;
use IShot\Booking\Contact\Enquiries;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Persistence\ManageLinks;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Privacy\PersonalData;
use IShot\Booking\Privacy\Retention;
use IShot\Booking\Settings;
use PHPUnit\Framework\TestCase;
use WP_Error;

/**
 * C1: erasure must never be reported as done while personal data is still there.
 *
 * WordPress marks an erasure request completed as soon as the last eraser answers `done: true`,
 * whatever items_retained says. Only a WP_Error keeps the request open, so that is the one honest
 * answer to a failed erasure. Plain TestCase: real transactions are under test.
 */
final class ErasureFailureTest extends TestCase {

	use BookingFixtures;

	private const EMAIL = 'ada@example.com';

	private ?DeadlockingWpdb $db = null;

	protected function setUp(): void {
		DeadlockingWpdb::settle();
		$this->resetBookings();
		$this->db                     = DeadlockingWpdb::connect();
		$this->db->allow_lock_inserts = true;
	}

	protected function tearDown(): void {
		wp_set_current_user( 0 );
		delete_option( ErasureNotice::OPTION );
		$this->db = null; // PHPUnit keeps test objects alive; see DeadlockRetryTest
		delete_option( 'ishot_booking_settings' );
		DeadlockingWpdb::settle();
	}

	/** A finished booking with personal data in every table that can hold it. */
	private function pastBooking( string $start_utc = '2025-03-10 10:00:00' ): int {
		global $wpdb;
		$id = $this->bookingAt( $start_utc );
		$wpdb->update( Schema::bookings(), array( 'notes' => 'Bring the red dress' ), array( 'id' => $id ) );
		$this->repo->transition( $id, BookingStatus::Cancelled, 1, 1, array(), array( 'reason' => 'Ada is ill' ) );
		( new ManageLinks() )->issue( $id );
		return $id;
	}

	private function enquiry( string $email = self::EMAIL ): void {
		( new Enquiries() )->store(
			array(
				'name'         => 'Ada Test',
				'email'        => $email,
				'phone'        => '',
				'enquiry_type' => '',
				'message'      => 'Hello from Ada',
			)
		);
	}

	/** @return array<string, mixed> Everything stored, table by table. */
	private static function stored(): array {
		global $wpdb;
		$all = array();
		foreach ( Schema::tables() as $table ) {
			$all[ $table ] = $wpdb->get_results( "SELECT * FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $all;
	}

	private static function assertErased(): void {
		$left = (string) wp_json_encode( self::stored() );
		foreach ( array( self::EMAIL, 'Ada Test', 'red dress', 'Ada is ill', 'Hello from Ada' ) as $pii ) {
			self::assertStringNotContainsString( $pii, $left, "{$pii} survived erasure" );
		}
	}

	/** Every statement that erasing one booking runs, by the kind of failure. */
	public static function brokenStatements(): iterable {
		$steps = array(
			'start'             => '/^\s*START TRANSACTION/i',
			'row lock'          => '/FOR UPDATE\s*$/i',
			'booking row'       => '/^\s*UPDATE `?\w*ishot_bookings\b/i',
			'email snapshots'   => '/^\s*DELETE FROM `?\w*ishot_notifications\b/i',
			'manage links'      => '/^\s*DELETE FROM `?\w*ishot_booking_links\b/i',
			'reading the log'   => '/^\s*SELECT id, payload FROM/i',
			'scrubbing the log' => '/^\s*UPDATE `?\w*ishot_booking_events\b/i',
			'audit entry'       => '/^\s*INSERT INTO `?\w*ishot_booking_events\b/i',
			'commit'            => '/^\s*COMMIT\s*$/i',
		);
		foreach ( $steps as $step => $pattern ) {
			foreach ( array( 'deadlock', 'lock wait', 'permanent', 'dropped' ) as $failure ) {
				yield "{$step}: {$failure}" => array( $pattern, $failure );
			}
		}
	}

	private function break( string $pattern, string $failure ): void {
		match ( $failure ) {
			'deadlock'  => $this->db->deadlock_pattern = $pattern,
			'lock wait' => $this->db->fail_pattern     = $pattern,
			'permanent' => $this->db->fail_pattern     = $pattern,
			'dropped'   => $this->db->drop_pattern     = $pattern,
		};
		if ( 'lock wait' === $failure ) {
			$this->db->fail_error = 'Lock wait timeout exceeded; try restarting transaction';
		}
	}

	/** @dataProvider brokenStatements */
	public function test_a_failed_step_is_an_error_changes_nothing_and_can_be_retried( string $pattern, string $failure ): void {
		$id     = $this->pastBooking();
		$before = self::stored();
		$this->break( $pattern, $failure );

		$result = ( new PersonalData( $this->db ) )->erase( self::EMAIL );

		$this->assertInstanceOf( WP_Error::class, $result, 'only an error keeps the WordPress request open' );
		$this->assertSame( $before, self::stored(), 'no partial erasure' );
		$this->assertStringNotContainsString( 'Simulated', $result->get_error_message(), 'the database error text is not shown' );

		$retry = ( new PersonalData() )->erase( self::EMAIL );

		$this->assertSame( array( true, false, true ), array( $retry['items_removed'], $retry['items_retained'], $retry['done'] ) );
		self::assertErased();
		$this->assertCount( 1, array_filter( $this->repo->events( $id ), static fn( $e ) => 'anonymised' === $e['action'] ), 'one audit entry, not one per attempt' );
	}

	/** @return array<string, array{string}> */
	public static function killedStatements(): array {
		return array(
			'first delete' => array( 'DELETE FROM `wp_ishot_notifications`' ),
			'audit entry'  => array( 'INSERT INTO `wp_ishot_booking_events`' ),
			'commit'       => array( 'COMMIT' ),
		);
	}

	/**
	 * A real KILL, in its own process. WordPress ends an admin, REST or cron request that lost its
	 * database, so there may be no answer at all; what matters is that it is never "done" and that
	 * the server rolled everything back.
	 *
	 * @dataProvider killedStatements
	 */
	public function test_a_connection_the_server_kills_never_ends_in_done( string $marker ): void {
		$this->pastBooking();
		$before = self::stored();
		$cmd    = implode( ' ', array_map( 'escapeshellarg', array( PHP_BINARY, dirname( __DIR__ ) . '/Concurrency/erase-killed.php', self::EMAIL, $marker ) ) );

		$output = (string) shell_exec( $cmd . ' 2>&1' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- test child process.

		$this->assertMatchesRegularExpression( '/answered:error|database connection/i', $output, 'the connection was really lost' );
		$this->assertStringNotContainsString( 'answered:done', $output );
		$this->assertSame( $before, self::stored() );
		$this->assertTrue( ( new PersonalData() )->erase( self::EMAIL )['done'] );
		self::assertErased();
	}

	public function test_a_call_that_runs_out_of_time_asks_wordpress_to_call_again(): void {
		$this->pastBooking( '2025-03-10 10:00:00' );
		$none = static fn() => 0;
		add_filter( 'ishot_booking_erasure_seconds', $none );
		$first = ( new PersonalData() )->erase( self::EMAIL );
		remove_filter( 'ishot_booking_erasure_seconds', $none );

		$this->assertSame( array( false, false ), array( $first['items_removed'], $first['done'] ) );
		$this->assertTrue( ( new PersonalData() )->erase( self::EMAIL, 2 )['done'] );
		self::assertErased();
	}

	/** Earlier versions kept what staff had searched for, often a name or email. */
	public function test_erasure_also_drops_old_search_texts_from_the_export_log(): void {
		$old = array(
			array(
				'user'    => 1,
				'rows'    => 1,
				'filters' => array( 'q' => self::EMAIL ),
			),
		);
		update_option( CsvExport::LOG_OPTION, $old );
		$this->assertTrue( ( new PersonalData() )->erase( self::EMAIL )['done'] );
		$this->assertStringNotContainsString( self::EMAIL, (string) wp_json_encode( get_option( CsvExport::LOG_OPTION ) ) );

		update_option( CsvExport::LOG_OPTION, $old );
		$refuse = static fn( $new_value, $old_value ) => $old_value;
		add_filter( 'pre_update_option_' . CsvExport::LOG_OPTION, $refuse, 10, 2 );
		$result = ( new PersonalData() )->erase( self::EMAIL );
		remove_filter( 'pre_update_option_' . CsvExport::LOG_OPTION, $refuse );
		delete_option( CsvExport::LOG_OPTION );
		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/** History text that cannot be decoded cannot be checked for personal data, so it goes. */
	public function test_unreadable_history_is_dropped(): void {
		global $wpdb;
		$id = $this->pastBooking();
		$wpdb->query( 'UPDATE ' . Schema::events() . " SET payload = '{\"note\":\"Ada is ill' WHERE to_status = 'cancelled'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		( new PersonalData() )->erase( self::EMAIL );
		self::assertErased();
		$this->assertNotNull( $this->repo->find( $id )['anonymised_at'] );
	}

	public function test_a_deadlock_that_clears_is_retried_and_erases_everything(): void {
		$this->pastBooking();
		$this->db->deadlock_pattern = '/^\s*DELETE FROM `?\w*ishot_booking_links\b/i';
		$this->db->after_rollback   = array( 1, fn() => $this->db->deadlock_pattern = null );

		$result = ( new PersonalData( $this->db ) )->erase( self::EMAIL );

		$this->assertIsArray( $result );
		$this->assertTrue( $result['done'] );
		$this->assertSame( 1, $this->db->refused );
		self::assertErased();
	}

	/** One failed booking: the others are erased, the answer names the failure and counts the rest. */
	public function test_a_partial_failure_reports_what_was_removed_kept_and_failed(): void {
		$bad      = $this->pastBooking( '2025-03-10 10:00:00' );
		$good     = $this->pastBooking( '2025-03-11 10:00:00' );
		$upcoming = $this->bookingAt( gmdate( 'Y-m-d H:00:00', time() + 10 * DAY_IN_SECONDS ) );
		$this->enquiry();
		$failed   = array();
		$listen   = static function ( int $id ) use ( &$failed ): void {
			$failed[] = $id;
		};
		add_action( 'ishot_booking_erasure_failed', $listen );
		$this->db->fail_pattern = '/^\s*DELETE FROM `?\w*ishot_notifications\b.*= \'?' . $bad . '\'?\s*$/i';

		$result = ( new PersonalData( $this->db ) )->erase( self::EMAIL );
		remove_action( 'ishot_booking_erasure_failed', $listen );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertStringContainsString( "#{$bad}", $result->get_error_message() );
		$this->assertSame(
			array(
				'removed'    => 1,
				'enquiries'  => 1,
				'retained'   => array( $upcoming ),
				'failed'     => array( $bad ),
				'unfinished' => false,
			),
			$result->get_error_data()
		);
		$this->assertSame( array( $bad ), $failed );
		$this->assertNull( $this->repo->find( $bad )['anonymised_at'] );
		$this->assertNotNull( $this->repo->find( $good )['anonymised_at'] );
		$this->assertNull( $this->repo->find( $upcoming )['anonymised_at'] );
	}

	/** Reads that fail return nothing, which must not be read as "this client has no data". */
	public static function brokenReads(): iterable {
		yield 'account lookup' => array( '/FROM `?\w*users\b/i' );
		yield 'bookings to erase' => array( '/^\s*SELECT id FROM `?\w*ishot_bookings\b/i' );
		yield 'any booking query' => array( '/^\s*SELECT .*ishot_bookings\b/is' );
		yield 'enquiries' => array( '/ishot_enquiries\b/i' );
	}

	/** @dataProvider brokenReads */
	public function test_a_failed_read_is_never_no_data_found( string $pattern ): void {
		foreach ( array( 'fail_pattern', 'drop_pattern' ) as $how ) {
			$this->resetBookings();
			$this->pastBooking();
			$this->enquiry();
			$this->db                     = DeadlockingWpdb::connect();
			$this->db->allow_lock_inserts = true;
			$this->db->$how               = $pattern;

			$this->assertInstanceOf( WP_Error::class, ( new PersonalData( $this->db ) )->erase( self::EMAIL ), $how );
		}
		( new PersonalData() )->erase( self::EMAIL );
		self::assertErased();
	}

	/** More than one page of kept bookings must not hide the erasable ones behind them. */
	public function test_a_full_page_of_upcoming_sessions_does_not_hide_older_data(): void {
		global $wpdb;
		$upcoming = $this->bookingAt( gmdate( 'Y-m-d H:00:00', time() + 10 * DAY_IN_SECONDS ) );
		$columns  = 'status, start_utc, end_utc, block_start_utc, block_end_utc, client_name, client_email, created_at, updated_at';
		for ( $i = 0; $i < 7; $i++ ) { // 1 -> 128 upcoming bookings
			$wpdb->query( 'INSERT INTO ' . Schema::bookings() . " ({$columns}) SELECT {$columns} FROM " . Schema::bookings() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		$past = $this->pastBooking();

		$result = ( new PersonalData() )->erase( self::EMAIL );

		$this->assertNotNull( $this->repo->find( $past )['anonymised_at'] );
		$this->assertNull( $this->repo->find( $upcoming )['anonymised_at'] );
		$this->assertTrue( $result['items_retained'] );
		$this->assertTrue( $result['done'] );
		$this->assertCount( 128, $result['messages'] );
	}

	/** A session cancelled (or expired) while the erasure runs is erased too, not lost between "erase" and "keep". */
	public function test_a_booking_released_during_the_erasure_is_not_missed(): void {
		$upcoming              = $this->bookingAt( gmdate( 'Y-m-d H:00:00', time() + 10 * DAY_IN_SECONDS ) );
		$this->db->after_query = array(
			'/^\s*SELECT id FROM `?\w*ishot_bookings\b/i',
			1,
			fn() => $this->repo->transition( $upcoming, BookingStatus::Cancelled, 1, 1 ),
		);
		$eraser = new PersonalData( $this->db );

		$first = $eraser->erase( self::EMAIL );
		$this->assertFalse( $first['done'], 'WordPress must call again' );
		$second = $eraser->erase( self::EMAIL, 2 );

		$this->assertSame( array( true, false, true ), array( $second['items_removed'], $second['items_retained'], $second['done'] ) );
		self::assertErased();
	}

	/** WordPress shows only "An error occurred" for a failed erasure, so the plugin tells the admin which bookings. */
	public function test_a_failed_erasure_stays_visible_to_admins_until_it_worked(): void {
		$bad  = $this->pastBooking();
		$user = self::admin();
		ErasureNotice::record( $bad );

		wp_set_current_user( 0 );
		$this->assertSame( '', self::notice(), 'only for people who may erase data' );
		wp_set_current_user( $user );
		$this->assertStringContainsString( "#{$bad}", self::notice() );
		$this->assertStringNotContainsString( self::EMAIL, (string) wp_json_encode( get_option( ErasureNotice::OPTION ) ) );

		( new PersonalData() )->erase( self::EMAIL );
		$this->assertSame( '', self::notice() );
		$this->assertFalse( get_option( ErasureNotice::OPTION ) );
	}

	public function test_a_failure_is_recorded_for_the_notice(): void {
		$bad                    = $this->pastBooking();
		$this->db->fail_pattern = '/^\s*DELETE FROM `?\w*ishot_notifications\b/i';
		( new PersonalData( $this->db ) )->erase( self::EMAIL );
		$this->assertSame( array( $bad ), array_keys( get_option( ErasureNotice::OPTION ) ) );
	}

	private static function admin(): int {
		$id = username_exists( 'erasure-admin' );
		return $id ? $id : wp_insert_user(
			array(
				'user_login' => 'erasure-admin',
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			)
		);
	}

	private static function notice(): string {
		ob_start();
		ErasureNotice::show();
		return (string) ob_get_clean();
	}

	public function test_a_failed_retention_query_is_reported(): void {
		Settings::update( array( 'retention_months' => 1 ) );
		$this->pastBooking();
		$this->db->fail_pattern = '/^\s*SELECT id FROM `?\w*ishot_bookings\b/i';
		$this->assertSame( 0, ( new Retention( $this->db ) )->purge( new \DateTimeImmutable( 'now' ) ) );
		$this->assertSame( array( 0 ), array_keys( get_option( ErasureNotice::OPTION ) ) );
	}

	/** Several pages: "done" only on the last, and kept bookings are explained once. */
	public function test_erasing_more_than_a_page_finishes_over_several_calls(): void {
		global $wpdb;
		$this->bookingAt( gmdate( 'Y-m-d H:00:00', time() + 10 * DAY_IN_SECONDS ) );
		$first   = $this->pastBooking();
		$columns = 'status, start_utc, end_utc, block_start_utc, block_end_utc, client_name, client_email, created_at, updated_at';
		$values  = implode( ' UNION ALL ', array_fill( 0, 119, "SELECT {$columns} FROM " . Schema::bookings() . " WHERE id = {$first}" ) );
		$wpdb->query( 'INSERT INTO ' . Schema::bookings() . " ({$columns}) {$values}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$pages    = 0;
		$messages = array();
		do {
			$result   = ( new PersonalData() )->erase( self::EMAIL, ++$pages );
			$messages = array_merge( $messages, $result['messages'] );
		} while ( ! $result['done'] && $pages < 10 );

		$this->assertGreaterThan( 1, $pages );
		$this->assertTrue( $result['done'] );
		$this->assertCount( 1, $messages );
		$this->assertSame( '1', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::bookings() . ' WHERE anonymised_at IS NULL' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function test_a_request_without_a_usable_email_erases_nothing(): void {
		$this->enquiry( '' );

		$result = ( new PersonalData() )->erase( 'not an email' );

		$this->assertFalse( $result['items_removed'] );
		$this->assertTrue( $result['done'] );
		$this->assertCount( 1, self::stored()[ Schema::enquiries() ] );
	}

	/** WordPress itself: the request stays open after a failure and completes on the retry. */
	public function test_wordpress_keeps_the_request_open_until_the_erasure_really_worked(): void {
		require_once ABSPATH . 'wp-admin/includes/privacy-tools.php';
		$this->pastBooking();
		$request = wp_create_user_request( self::EMAIL, 'remove_personal_data', array(), 'confirmed' );
		$this->assertIsInt( $request );
		$only  = static fn( array $erasers ): array => array_intersect_key( $erasers, array( PersonalData::ID => 1 ) );
		$index = 1;
		add_filter( 'wp_privacy_personal_data_erasers', $only, 99 );
		try {
			$this->db->deadlock_pattern = '/^\s*COMMIT\s*$/i';
			$failed                     = ( new PersonalData( $this->db ) )->erase( self::EMAIL );
			wp_privacy_process_personal_data_erasure_page( $failed, $index, self::EMAIL, 1, $request );
			$after_failure = get_post_status( $request );

			$worked = ( new PersonalData() )->erase( self::EMAIL );
			wp_privacy_process_personal_data_erasure_page( $worked, $index, self::EMAIL, 1, $request );
			$after_retry = get_post_status( $request );
		} finally {
			remove_filter( 'wp_privacy_personal_data_erasers', $only, 99 );
			wp_delete_post( $request, true );
		}

		$this->assertSame( 'request-confirmed', $after_failure );
		$this->assertSame( 'request-completed', $after_retry );
	}

	/** The daily retention job carries on past a booking it cannot anonymise, and says so. */
	public function test_retention_skips_a_failing_booking_and_reports_it(): void {
		Settings::update( array( 'retention_months' => 1 ) );
		$bad    = $this->pastBooking( '2025-03-10 10:00:00' );
		$good   = $this->pastBooking( '2025-03-11 10:00:00' );
		$failed = array();
		$listen = static function ( int $id ) use ( &$failed ): void {
			$failed[] = $id;
		};
		add_action( 'ishot_booking_erasure_failed', $listen );
		$this->db->fail_pattern = '/^\s*DELETE FROM `?\w*ishot_notifications\b.*= \'?' . $bad . '\'?\s*$/i';

		$done = ( new Retention( $this->db ) )->purge( new \DateTimeImmutable( 'now' ) );
		remove_action( 'ishot_booking_erasure_failed', $listen );

		$this->assertSame( 1, $done );
		$this->assertSame( array( $bad ), $failed );
		$this->assertNotNull( $this->repo->find( $good )['anonymised_at'] );
		$this->assertNull( $this->repo->find( $bad )['anonymised_at'] );
	}
}
