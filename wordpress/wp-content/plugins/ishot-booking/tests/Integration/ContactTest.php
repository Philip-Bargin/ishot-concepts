<?php
namespace IShot\Booking\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use IShot\Booking\Contact\Enquiries;
use IShot\Booking\Persistence\DbError;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Privacy\PersonalData;
use IShot\Booking\Privacy\Retention;
use IShot\Booking\Rest\RateLimiter;
use IShot\Booking\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/** POST /ishot/v1/contact: validated, consented, spam-resistant enquiries that are never lost. */
final class ContactTest extends WP_UnitTestCase {

	use BookingFixtures;

	/** @var array<int, array<string, mixed>> */
	private array $sent = array();

	public function set_up(): void {
		parent::set_up();
		$this->resetBookings();
		$this->sent = array();
		// A fresh address per test: storing an enquiry commits, so the rate-limit counters outlive the test's rollback.
		$_SERVER['REMOTE_ADDR'] = sprintf( '2001:db8:%x:%x::1', wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ) );
		Settings::update( array( 'email_studio_address' => 'studio@example.com', 'email_from_address' => 'bookings@example.com' ) );
		add_action( 'phpmailer_init', array( $this, 'capture' ), PHP_INT_MAX );
		do_action( 'rest_api_init' );
	}

	/** Storing an enquiry commits, so the parent's rollback alone would leave these rows behind. */
	public function tear_down(): void {
		global $wpdb;
		remove_action( 'phpmailer_init', array( $this, 'capture' ), PHP_INT_MAX );
		remove_all_filters( 'pre_wp_mail' );
		delete_option( 'ishot_booking_settings' );
		update_option( 'timezone_string', 'Africa/Monrovia' ); // farZones() changes it
		delete_transient( 'ishot_rl_contact_' . md5( RateLimiter::network( $_SERVER['REMOTE_ADDR'] ) ) );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( Enquiries::SEND_HOOK );
		}
		$wpdb->query( 'TRUNCATE TABLE ' . Schema::enquiries() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- also commits the deletions above.
		parent::tear_down();
	}

	/** @param \PHPMailer\PHPMailer\PHPMailer $mailer */
	public function capture( $mailer ): void {
		$this->sent[] = array(
			'to'       => array_column( $mailer->getToAddresses(), 0 ),
			'reply_to' => array_keys( $mailer->getReplyToAddresses() ),
			'bcc'      => $mailer->getBccAddresses(),
			'subject'  => $mailer->Subject,
			'body'     => $mailer->Body,
		);
	}

	private static function valid( array $override = array() ): array {
		return $override + array(
			'name'    => 'Ama Mensah',
			'email'   => 'ama@example.com',
			'phone'   => '0770 000 000',
			'enquiry' => 'Weddings, renewals & engagements',
			'message' => 'We are getting married in March and would love to talk about coverage.',
			'consent' => true,
		);
	}

	private function post( array $body, ?string $key = null ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/ishot/v1/contact' );
		if ( null !== $key ) {
			$request->set_header( 'Idempotency-Key', $key );
		}
		$request->set_body_params( $body );
		return rest_do_request( $request );
	}

	/** @return array<int, array<string, mixed>> */
	private static function rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . Schema::enquiries() . ' ORDER BY id', ARRAY_A ); // phpcs:ignore
	}

	private static function now( string $utc = 'now' ): DateTimeImmutable {
		return new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) );
	}

	public function test_a_valid_enquiry_is_stored_then_delivered_to_the_studio(): void {
		$response = $this->post( self::valid() );

		$this->assertSame( 202, $response->get_status() );
		$this->assertCount( 1, self::rows() );
		$this->assertSame( 'pending', self::rows()[0]['status'] );
		$this->assertNotNull( self::rows()[0]['consent_at'] );

		$this->assertSame( 1, ( new Enquiries() )->sendDue( self::now( '+1 minute' ) ) );
		$this->assertSame( 'sent', self::rows()[0]['status'] );
		$this->assertCount( 1, $this->sent );
		$this->assertSame( array( 'studio@example.com' ), $this->sent[0]['to'] );
		$this->assertSame( array( 'ama@example.com' ), $this->sent[0]['reply_to'] );
		$this->assertStringContainsString( 'getting married in March', $this->sent[0]['body'] );
		$this->assertSame( 0, ( new Enquiries() )->sendDue( self::now( '+2 minutes' ) ), 'never sent twice' );
	}

	/** @return array<string, array{array<string, mixed>}> */
	public static function invalid(): array {
		return array(
			'no consent'     => array( array( 'consent' => false ) ),
			'bad email'      => array( array( 'email' => 'not-an-email' ) ),
			'short message'  => array( array( 'message' => 'hi' ) ),
			'long message'   => array( array( 'message' => str_repeat( 'a', 2001 ) ) ),
			'no name'        => array( array( 'name' => '' ) ),
			'blank message'  => array( array( 'message' => str_repeat( ' ', 12 ) ) ),
			'padded message' => array( array( 'message' => 'hi' . str_repeat( "\n", 12 ) ) ),
			'blank name'     => array( array( 'name' => '   ' ) ),
			'date format'    => array( array( 'date' => '14/03/2027' ) ),
			'date not real'  => array( array( 'date' => '2027-02-30' ) ),
			'date is null'   => array( array( 'date' => null ) ),
			'date + newline' => array( array( 'date' => gmdate( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) . "\n" ) ),
		);
	}

	/** @dataProvider invalid */
	public function test_invalid_input_is_rejected_and_nothing_is_stored( array $override ): void {
		$this->assertSame( 400, $this->post( self::valid( $override ) )->get_status() );
		$this->assertSame( array(), self::rows() );
	}

	public function test_a_filled_honeypot_looks_accepted_but_stores_and_sends_nothing(): void {
		$this->assertSame( 202, $this->post( self::valid( array( 'website' => 'http://spam.example' ) ) )->get_status() );
		$this->assertSame( array(), self::rows() );
	}

	public function test_each_address_is_rate_limited(): void {
		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertSame( 202, $this->post( self::valid() )->get_status() );
		}
		$this->assertSame( 429, $this->post( self::valid() )->get_status() );
		$this->assertCount( 5, self::rows() );
	}

	public function test_header_injection_through_the_form_is_neutralised(): void {
		$this->post( self::valid( array( 'enquiry' => "Weddings\r\nBcc: victim@example.com", 'name' => "Ama\nBcc: victim@example.com" ) ) );
		( new Enquiries() )->sendDue( self::now( '+1 minute' ) );

		$this->assertSame( array(), $this->sent[0]['bcc'] );
		$this->assertStringNotContainsString( "\n", $this->sent[0]['subject'] );
	}

	public function test_a_failed_send_is_retried_with_backoff_and_finally_marked_failed(): void {
		$this->post( self::valid() );
		add_filter(
			'pre_wp_mail',
			static function () {
				do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', 'SMTP down' ) );
				return false;
			}
		);
		$t = self::now( '+1 minute' );
		( new Enquiries() )->sendDue( $t );
		$row = self::rows()[0];
		$this->assertSame( array( 'pending', '1', 'SMTP down' ), array( $row['status'], $row['attempts'], $row['last_error'] ) );
		$this->assertGreaterThan( $t->format( 'Y-m-d H:i:s' ), $row['next_attempt_at'] );
		$this->assertSame( 0, ( new Enquiries() )->sendDue( $t ), 'not retried before its back-off' );

		for ( $i = 0; $i < Enquiries::MAX_ATTEMPTS; $i++ ) {
			$t = $t->modify( '+1 day' );
			( new Enquiries() )->sendDue( $t );
		}
		$this->assertSame( 'failed', self::rows()[0]['status'] );
		$this->assertSame( 1, ( new Enquiries() )->countFailed() );
	}

	public function test_enquiries_are_included_in_personal_data_export_and_erasure(): void {
		$this->post( self::valid() );
		$export = ( new PersonalData() )->export( 'ama@example.com' );
		$this->assertContains( 'ishot-enquiries', array_column( $export['data'], 'group_id' ) );

		$erase = ( new PersonalData() )->erase( 'ama@example.com' );
		$this->assertTrue( $erase['items_removed'] );
		$this->assertSame( array(), self::rows() );
	}

	public function test_staff_with_booking_management_rights_can_read_enquiries_escaped_and_others_cannot(): void {
		// The API strips tags on the way in; store a raw value to prove the screen escapes on the way out.
		$this->post( self::valid( array( 'name' => '<script>alert(1)</script>Ama' ) ) );
		$this->assertSame( 'Ama', self::rows()[0]['name'], 'input is sanitised' );
		( new Enquiries() )->store( array( 'name' => '<script>alert(1)</script>Kofi', 'email' => 'kofi@example.com', 'phone' => '', 'enquiry_type' => '', 'message' => 'Raw row from another path.' ) );
		$this->makeStaff();
		$render = static function (): string {
			ob_start();
			\IShot\Booking\Admin\EnquiriesScreen::page();
			return (string) ob_get_clean();
		};

		$this->actAs( 'ishot_manager' );
		$html = $render();
		$this->assertStringContainsString( 'ama@example.com', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
		$this->assertStringNotContainsString( '<script>alert', $html );

		$this->actAs( 'ishot_photographer' );
		$this->assertStringNotContainsString( 'ama@example.com', $render() );
		$this->removeStaff();
	}

	public function test_retention_deletes_old_enquiries(): void {
		global $wpdb;
		$this->post( self::valid() );
		$wpdb->update( Schema::enquiries(), array( 'created_at' => '2020-01-01 00:00:00' ), array( 'id' => self::rows()[0]['id'] ) );
		$this->post( self::valid( array( 'email' => 'recent@example.com' ) ) );

		( new Retention() )->purge( self::now() );

		$this->assertSame( array( 'recent@example.com' ), array_column( self::rows(), 'email' ) );
	}

	public function test_the_preferred_date_reaches_the_studio(): void {
		add_filter( 'pre_option_date_format', static fn() => 'j F Y' );
		$day = self::now( '+60 days' );
		$this->assertSame( 202, $this->post( self::valid( array( 'date' => $day->format( 'Y-m-d' ) ) ) )->get_status() );
		$this->assertSame( $day->format( 'Y-m-d' ), self::rows()[0]['preferred_date'] );

		( new Enquiries() )->sendDue( self::now( '+1 minute' ) );
		$this->assertStringContainsString( 'Preferred date', $this->sent[0]['body'] );
		$this->assertStringContainsString( $day->format( 'j F Y' ), $this->sent[0]['body'] );

		$this->makeStaff();
		$this->actAs( 'ishot_manager' );
		ob_start();
		\IShot\Booking\Admin\EnquiriesScreen::page();
		$html = (string) ob_get_clean();
		$this->removeStaff();
		$this->assertStringContainsString( 'Preferred date', $html );
		$this->assertStringContainsString( $day->format( 'j F Y' ), $html );
	}

	/** @return array<string, array{string}> */
	public static function farZones(): array {
		return array(
			'UTC+14' => array( 'Pacific/Kiritimati' ),
			'UTC-11' => array( 'Pacific/Pago_Pago' ),
		);
	}

	/** @dataProvider farZones */
	public function test_the_preferred_date_is_today_or_later_in_studio_time( string $zone ): void {
		update_option( 'timezone_string', $zone );
		$today = new DateTimeImmutable( 'today', new DateTimeZone( $zone ) );

		$past = $this->post( self::valid( array( 'date' => $today->modify( '-1 day' )->format( 'Y-m-d' ) ) ) );
		$this->assertSame( 400, $past->get_status() );
		$this->assertSame( array( 'date' ), array_keys( $past->get_data()['data']['params'] ) );
		$this->assertSame( array(), self::rows() );

		$this->assertSame( 202, $this->post( self::valid( array( 'date' => $today->format( 'Y-m-d' ) ) ) )->get_status() );
	}

	public function test_a_message_saved_before_midnight_can_be_sent_again_after_it(): void {
		global $wpdb;
		$key  = 'midnight-0123456789abcdef';
		$late = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
		$this->post( self::valid( array( 'date' => gmdate( 'Y-m-d' ) ) ), $key );
		$wpdb->update( Schema::enquiries(), array( 'preferred_date' => $late ), array( 'id' => self::rows()[0]['id'] ) );

		$this->assertSame( 202, $this->post( self::valid( array( 'date' => $late ) ), $key )->get_status() );
		$this->assertCount( 1, self::rows() );
		$this->assertSame( 400, $this->post( self::valid( array( 'date' => $late ) ), 'another-0123456789abcdef' )->get_status() );
	}

	/** Cleaning turns a lone "<" into "&lt;": that must not make a message too long. */
	public function test_a_message_of_the_full_length_is_accepted_whatever_characters_it_has(): void {
		$message = str_repeat( 'a', 1996 ) . ' < 3';
		$this->assertSame( 2000, strlen( $message ) );
		$this->assertSame( 202, $this->post( self::valid( array( 'message' => $message ) ) )->get_status() );
		$this->assertSame( sanitize_textarea_field( $message ), self::rows()[0]['message'], 'stored whole' );
	}

	public function test_the_preferred_date_is_optional(): void {
		$this->post( self::valid() );
		$this->post( self::valid( array( 'date' => '' ) ) ); // what an empty date field sends
		$this->assertSame( array( null, null ), array_column( self::rows(), 'preferred_date' ) );

		( new Enquiries() )->sendDue( self::now( '+1 minute' ) );
		$this->assertStringNotContainsString( 'Preferred date', $this->sent[0]['body'] );
	}

	public function test_contact_failed_insert_is_503(): void {
		$db               = DeadlockingWpdb::swapIn();
		$db->fail_pattern = '/^\s*INSERT INTO `?' . preg_quote( Schema::enquiries(), '/' ) . '\b/i';
		try {
			$response = $this->post( self::valid() );
		} finally {
			DeadlockingWpdb::restore();
		}

		$this->assertSame( array( 503, 'ishot_not_saved' ), array( $response->get_status(), $response->get_data()['code'] ) );
		$this->assertStringNotContainsString( 'Simulated', wp_json_encode( $response->get_data() ), 'no database detail leaks' );
		$this->assertSame( array(), self::rows() );
	}

	/** @return array{WP_REST_Response, string} The answer to a valid enquiry, and what it wrote to the error log. */
	private function postLogged( ?string $key = null, array $override = array() ): array {
		$file     = tempnam( sys_get_temp_dir(), 'ishot' );
		$previous = ini_set( 'error_log', $file );
		try {
			$response = $this->post( self::valid( $override ), $key );
			return array( $response, (string) file_get_contents( $file ) );
		} finally {
			ini_set( 'error_log', (string) $previous );
			unlink( $file );
		}
	}

	public function test_a_failed_enquiry_is_logged_with_its_cause_and_without_personal_data(): void {
		$enquiry          = self::valid();
		$db               = DeadlockingWpdb::swapIn();
		$db->fail_pattern = '/^\s*INSERT INTO `?' . preg_quote( Schema::enquiries(), '/' ) . '\b/i';
		$db->fail_error   = 'Incorrect value: ' . implode( ' ', array_slice( $enquiry, 0, 5 ) ); // MySQL quotes what it refuses
		try {
			[ $response, $log ] = $this->postLogged( 'enquiry-key-0001' );
		} finally {
			DeadlockingWpdb::restore();
		}

		$this->assertSame( 503, $response->get_status() );
		$this->assertStringContainsString( 'iShot Booking: an enquiry could not be saved. Cause: RuntimeException', $log );
		foreach ( array( 'name', 'email', 'phone', 'enquiry', 'message' ) as $field ) {
			$this->assertStringNotContainsString( $enquiry[ $field ], $log, $field );
		}
		$this->assertStringNotContainsString( 'enquiry-key-0001', $log );
	}

	public function test_the_log_names_the_database_error_number(): void {
		$table  = Schema::enquiries();
		$broken = static fn( string $query ): string => (string) preg_replace( "/^INSERT INTO `{$table}`/", "INSERT INTO `{$table}_gone`", $query );
		add_filter( 'query', $broken );
		[ $response, $log ] = $this->postLogged();
		remove_filter( 'query', $broken );

		$this->assertSame( 503, $response->get_status() );
		$this->assertStringContainsString( '(code 1146)', $log, 'the table does not exist' );
	}

	/** @return array<string, array{string, string, string}> The statement that fails, what is sent instead, and what the log says. */
	public static function brokenStatements(): array {
		return array(
			'starting' => array( '/^START TRANSACTION$/', 'START TRANSACTIONS', 'Cause: RuntimeException (code 1064)' ),
			'saving'   => array( '/^COMMIT$/', 'COMMITS', 'Cause: RuntimeException (code 1064)' ),
			'deadlock' => array( '/^INSERT INTO `?' . preg_quote( Schema::enquiries(), '/' ) . '\b.*/s', "SIGNAL SQLSTATE '40001' SET MYSQL_ERRNO = 1213, MESSAGE_TEXT = 'Deadlock found'", 'TransientLockError (code 1213)' ),
		);
	}

	/** @dataProvider brokenStatements */
	public function test_the_log_has_the_number_wherever_the_transaction_failed( string $statement, string $instead, string $expected ): void {
		$broken = static fn( string $query ): string => (string) preg_replace( $statement, $instead, $query );
		add_filter( 'query', $broken );
		[ $response, $log ] = $this->postLogged();
		remove_filter( 'query', $broken );

		$this->assertSame( 503, $response->get_status() );
		$this->assertStringContainsString( $expected, $log );
		$this->assertSame( array(), self::rows() );
	}

	/** Not every exception with a code comes from the database. */
	public function test_the_log_does_not_call_another_exceptions_code_a_database_error(): void {
		$this->assertSame( 'LogicException (code 42)', DbError::describe( new \LogicException( 'x', 42 ) ) );
	}

	public function test_a_saved_enquiry_logs_nothing(): void {
		$this->assertSame( '', $this->postLogged()[1] );
	}

	public function test_contact_failed_commit_is_503(): void {
		$db               = DeadlockingWpdb::swapIn();
		$db->fail_pattern = '/^\s*COMMIT\s*$/i';
		try {
			$response = $this->post( self::valid() );
		} finally {
			DeadlockingWpdb::restore();
		}
		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( array(), self::rows() );
	}

	public function test_contact_same_key_is_stored_once(): void {
		$first  = $this->post( self::valid(), 'enquiry-key-0001' );
		$second = $this->post( self::valid(), 'enquiry-key-0001' );

		$this->assertSame( array( 202, 202 ), array( $first->get_status(), $second->get_status() ) );
		$this->assertSame( $first->get_data(), $second->get_data() );
		$this->assertCount( 1, self::rows() );

		$this->post( self::valid(), 'enquiry-key-0002' );
		$this->post( self::valid() );
		$this->assertCount( 3, self::rows(), 'other keys, and no key, are separate messages' );
	}

	/** @return array<string, array{array<string, string>}> */
	public static function changes(): array {
		return array(
			'name'    => array( array( 'name' => 'Ama M.' ) ),
			'email'   => array( array( 'email' => 'ama.mensah@example.com' ) ),
			'phone'   => array( array( 'phone' => '' ) ),
			'enquiry' => array( array( 'enquiry' => '' ) ),
			'message' => array( array( 'message' => 'A different message with the same key.' ) ),
			'date'    => array( array( 'date' => gmdate( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) ) ),
		);
	}

	/** @dataProvider changes */
	public function test_a_key_used_again_with_other_content_is_409_and_stores_nothing( array $change ): void {
		$this->post( self::valid(), 'enquiry-key-0001' );
		$before = self::rows();

		[ $response, $log ] = $this->postLogged( 'enquiry-key-0001', $change );

		$this->assertSame( array( 409, 'ishot_key_reused' ), array( $response->get_status(), $response->get_data()['code'] ) );
		$this->assertSame( $before, self::rows(), 'the first one is untouched' );
		$this->assertStringNotContainsString( self::valid()['message'], (string) wp_json_encode( $response->get_data() ), 'nothing of the first one is shown' );
		$this->assertSame( '', $log, 'a mistake of the page, not a fault of the site' );
		$this->assertSame( 202, $this->post( self::valid(), 'enquiry-key-0001' )->get_status(), 'the first one again is still fine' );
	}

	public function test_the_key_of_an_erased_enquiry_is_free_again(): void {
		$this->post( self::valid(), 'enquiry-key-0001' );
		( new PersonalData() )->erase( 'ama@example.com' );

		$other = self::valid( array( 'message' => 'A different message with the same key.' ) );
		$this->assertSame( 202, $this->post( $other, 'enquiry-key-0001' )->get_status() );
		$this->assertSame( array( $other['message'] ), array_column( self::rows(), 'message' ) );
	}

	public function test_a_malformed_key_is_rejected(): void {
		$this->assertSame( 400, $this->post( self::valid(), 'short' )->get_status() );
		$this->assertSame( array(), self::rows() );
	}
}
