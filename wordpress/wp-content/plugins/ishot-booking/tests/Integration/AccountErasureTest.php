<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Admin\AccountNotice;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Privacy\PersonalData;
use WP_UnitTestCase;

/**
 * F-1: erasing personal data never deletes a WordPress account, and never reads as if it had.
 *
 * WordPress's screen says "All of the personal data found for this user was erased" whenever no
 * eraser reports items_retained, so an account that is still there has to be reported as retained.
 */
final class AccountErasureTest extends WP_UnitTestCase {

	use BookingFixtures;

	private const EMAIL = 'ada@example.com';

	/** @var int[] Booking transactions really commit, so the test case's rollback does not remove these. */
	private array $created = array();

	public function set_up(): void {
		parent::set_up();
		$this->resetBookings();
	}

	public function tear_down(): void {
		set_current_screen( 'front' );
		wp_set_current_user( 0 );
		array_map( 'wp_delete_user', $this->created );
		$this->resetBookings();
		parent::tear_down();
	}

	private function account( string $email = self::EMAIL ): int {
		$id              = self::factory()->user->create(
			array(
				'user_email'   => $email,
				'display_name' => 'Ada Test',
				'role'         => 'ishot_client',
			)
		);
		$this->created[] = $id;
		return $id;
	}

	private function notice( string $screen, string $role ): string {
		$user            = self::factory()->user->create( array( 'role' => $role ) );
		$this->created[] = $user;
		wp_set_current_user( $user );
		set_current_screen( $screen );
		ob_start();
		do_action( 'admin_notices' );
		return (string) ob_get_clean();
	}

	public function test_an_account_that_remains_is_reported_as_retained_and_is_not_deleted(): void {
		$user_id = $this->account();
		$booking = $this->bookingAt( '2025-03-10 10:00:00' );

		$result = ( new PersonalData() )->erase( self::EMAIL );

		$this->assertTrue( $result['items_removed'] );
		$this->assertTrue( $result['items_retained'], 'or WordPress says that everything was erased' );
		$this->assertTrue( $result['done'], 'or WordPress would never finish the request' );
		$this->assertCount( 1, $result['messages'] );
		$this->assertStringContainsString( "user ID {$user_id}", $result['messages'][0] );
		$this->assertStringContainsString( 'was not deleted', $result['messages'][0] );
		$this->assertStringNotContainsString( 'Ada', $result['messages'][0] );
		$this->assertNotNull( $this->repo->find( $booking )['anonymised_at'], 'the bookings are erased as before' );

		$user = get_userdata( $user_id );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertSame( array( self::EMAIL, 'Ada Test' ), array( $user->user_email, $user->display_name ), 'the account is untouched' );
	}

	public function test_an_account_is_reported_even_when_the_person_has_no_bookings(): void {
		$this->account();
		$result = ( new PersonalData() )->erase( self::EMAIL );
		$this->assertSame( array( false, true, true ), array( $result['items_removed'], $result['items_retained'], $result['done'] ) );
	}

	public function test_a_kept_booking_and_the_account_are_both_explained(): void {
		$this->account();
		$upcoming = $this->bookingAt( gmdate( 'Y-m-d H:00:00', time() + 10 * DAY_IN_SECONDS ) );
		$messages = ( new PersonalData() )->erase( self::EMAIL )['messages'];
		$this->assertCount( 2, $messages );
		$this->assertStringContainsString( "#{$upcoming}", $messages[0] );
		$this->assertStringContainsString( 'account', $messages[1] );
	}

	public function test_the_account_is_explained_once_when_wordpress_calls_again(): void {
		$this->account();
		$this->bookingAt( '2025-03-10 10:00:00' );
		add_filter( 'ishot_booking_erasure_seconds', '__return_zero' );
		$first = ( new PersonalData() )->erase( self::EMAIL );
		remove_filter( 'ishot_booking_erasure_seconds', '__return_zero' );
		$last = ( new PersonalData() )->erase( self::EMAIL, 2 );

		$this->assertSame( array( false, false, array() ), array( $first['done'], $first['items_retained'], $first['messages'] ) );
		$this->assertTrue( $last['done'] );
		$this->assertCount( 1, $last['messages'] );
	}

	public function test_without_an_account_nothing_is_said_to_remain(): void {
		$this->account( 'someone-else@example.com' );
		$this->bookingAt( '2025-03-10 10:00:00' );
		$result = ( new PersonalData() )->erase( self::EMAIL );
		$this->assertSame( array( true, false, array(), true ), array( $result['items_removed'], $result['items_retained'], $result['messages'], $result['done'] ) );
	}

	public function test_after_the_account_is_deleted_running_the_erasure_again_reports_nothing_left(): void {
		$user_id = $this->account();
		$this->assertTrue( ( new PersonalData() )->erase( self::EMAIL )['items_retained'] );
		wp_delete_user( $user_id );
		$this->assertFalse( ( new PersonalData() )->erase( self::EMAIL )['items_retained'] );
	}

	/** Booked while signed in, with another address typed into the form. Anonymising removes the only link to that account. */
	private function linkedBooking( int $user_id, string $start_utc ): int {
		global $wpdb;
		$id = $this->bookingAt( $start_utc );
		$wpdb->update( Schema::bookings(), array( 'client_user_id' => $user_id ), array( 'id' => $id ) );
		return $id;
	}

	public function test_an_account_with_another_address_that_made_the_bookings_is_reported(): void {
		$other = $this->account( 'other@example.com' );
		$this->linkedBooking( $other, '2025-03-10 10:00:00' );
		$this->linkedBooking( $other, '2025-03-11 10:00:00' );

		$result = ( new PersonalData() )->erase( self::EMAIL );

		$this->assertTrue( $result['items_retained'] );
		$this->assertCount( 1, $result['messages'] );
		$this->assertStringContainsString( "user ID {$other}", $result['messages'][0] );
		$this->assertStringNotContainsString( 'other@example.com', $result['messages'][0] );
		$this->assertInstanceOf( \WP_User::class, get_userdata( $other ) );
	}

	public function test_a_linked_account_found_by_an_earlier_call_is_still_reported_by_the_last(): void {
		$other = $this->account( 'other@example.com' );
		$this->linkedBooking( $other, '2025-03-10 10:00:00' );
		$only_after_the_first = static fn() => 0.0;
		add_filter( 'ishot_booking_erasure_seconds', $only_after_the_first );
		$first = ( new PersonalData() )->erase( self::EMAIL );
		remove_filter( 'ishot_booking_erasure_seconds', $only_after_the_first );
		( new \IShot\Booking\Privacy\Anonymiser() )->anonymise( (int) $this->idOfOnlyBooking(), 'test' ); // the link is gone before the last call

		$last = ( new PersonalData() )->erase( self::EMAIL, 2 );

		$this->assertSame( array( false, array() ), array( $first['done'], $first['messages'] ) );
		$this->assertStringContainsString( "user ID {$other}", implode( '', $last['messages'] ) );

		// The answer may never reach the screen: a lost connection, or another plugin's eraser that fails after this one.
		$this->assertSame( $last['messages'], ( new PersonalData() )->erase( self::EMAIL )['messages'], 'told again when run again' );
		wp_delete_user( $other );
		$this->assertFalse( ( new PersonalData() )->erase( self::EMAIL )['items_retained'], 'not once the account is deleted' );
	}

	public function test_a_failed_erasure_stays_an_error_and_the_retry_reports_the_linked_account(): void {
		$other = $this->account( 'other@example.com' );
		$this->linkedBooking( $other, '2025-03-10 10:00:00' );
		$bad              = $this->bookingAt( '2025-03-11 10:00:00' );
		$db               = DeadlockingWpdb::swapIn();
		$db->fail_pattern = '/^\s*SELECT .* WHERE id = ' . $bad . ' FOR UPDATE\s*$/is';
		try {
			$failed = ( new PersonalData( $db ) )->erase( self::EMAIL );
		} finally {
			DeadlockingWpdb::restore();
		}
		$this->assertInstanceOf( \WP_Error::class, $failed, 'the request stays open' );

		$retry = ( new PersonalData() )->erase( self::EMAIL );

		$this->assertTrue( $retry['done'] );
		$this->assertStringContainsString( "user ID {$other}", implode( '', $retry['messages'] ) );
	}

	public function test_an_unusable_address_reports_nothing(): void {
		$this->account();
		$result = ( new PersonalData() )->erase( 'not an email' );
		$this->assertSame( array( false, array(), true ), array( $result['items_retained'], $result['messages'], $result['done'] ) );
	}

	private function idOfOnlyBooking(): string {
		global $wpdb;
		return (string) $wpdb->get_var( 'SELECT id FROM ' . Schema::bookings() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function test_a_linked_account_that_no_longer_exists_is_not_reported(): void {
		$this->linkedBooking( 999999, '2025-03-10 10:00:00' );
		$this->assertFalse( ( new PersonalData() )->erase( self::EMAIL )['items_retained'] );
	}

	public function test_the_erasure_screen_warns_that_accounts_are_not_deleted(): void {
		$notice = $this->notice( 'erase-personal-data', 'administrator' );
		$this->assertStringContainsString( 'notice-warning', $notice );
		$this->assertStringContainsString( 'does not delete', $notice );
		$this->assertStringContainsString( 'separate step', $notice );
		$this->assertStringContainsString( esc_url( admin_url( 'users.php' ) ), $notice );
	}

	public function test_the_warning_is_only_on_the_erasure_screen_and_for_people_who_may_erase(): void {
		$this->assertStringNotContainsString( 'does not delete', $this->notice( 'dashboard', 'administrator' ) );
		$this->assertStringNotContainsString( 'does not delete', $this->notice( 'erase-personal-data', 'ishot_manager' ) );
	}

	/** WordPress tells the person that the request "has been completed", through its own email. */
	public function test_the_completion_email_does_not_claim_that_an_account_is_gone(): void {
		$this->account();
		$request = wp_create_user_request( self::EMAIL, 'remove_personal_data', array(), 'confirmed' );
		$this->assertIsInt( $request );
		wp_update_post(
			array(
				'ID'          => $request,
				'post_status' => 'request-completed',
			)
		);
		$body    = '';
		$capture = static function ( $sent, array $mail ) use ( &$body ): bool {
			$body = $mail['message'];
			return true;
		};
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		_wp_privacy_send_erasure_fulfillment_notification( $request );
		remove_filter( 'pre_wp_mail', $capture, 10 );
		wp_delete_post( $request, true );

		$this->assertStringContainsString( 'has been completed', $body );
		$this->assertStringContainsString( AccountNotice::emailText(), $body );
		$this->assertStringContainsString( 'does not delete an account on our website, and a booking that is still ahead is kept', AccountNotice::emailText() );
	}
}
