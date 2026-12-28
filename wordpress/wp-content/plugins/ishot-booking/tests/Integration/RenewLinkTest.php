<?php
namespace IShot\Booking\Tests\Integration;

use DateTimeImmutable;
use InvalidArgumentException;
use IShot\Booking\Admin\ActionHandler;
use IShot\Booking\Admin\BookingScreen;
use IShot\Booking\Application\StaffActions;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Notifications\Outbox;
use IShot\Booking\Notifications\Renderer;
use IShot\Booking\Persistence\ManageLinks;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;

/** E-8: staff withdraw every manage link of a booking (one may have leaked) and the client gets a new one by email. */
final class RenewLinkTest extends TestCase {

	use BookingFixtures;

	private string $token;

	protected function setUp(): void {
		DeadlockingWpdb::settle();
		$this->resetBookings();
		$this->makeStaff();
		$_SERVER['REMOTE_ADDR'] = sprintf( '2001:db8:%x:%x::1', wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ) );
		$this->token            = bin2hex( random_bytes( 32 ) );
	}

	protected function tearDown(): void {
		$this->removeStaff();
		DeadlockingWpdb::settle();
	}

	private function booking( BookingStatus $status = BookingStatus::Confirmed, int $day = 20 ): int {
		return $this->bookingAt( gmdate( 'Y-m-d 10:00:00', time() + $day * DAY_IN_SECONDS ), array( 'status' => $status, 'token' => 20 === $day ? $this->token : null ) );
	}

	private static function status( string $token ): int {
		$request = new WP_REST_Request( 'GET', '/ishot/v1/manage' );
		$request->set_header( 'X-Ishot-Manage-Token', $token );
		return rest_get_server()->dispatch( $request )->get_status();
	}

	public function test_every_old_link_stops_and_the_emailed_new_one_works(): void {
		$id       = $this->booking();
		$other    = $this->booking( BookingStatus::Confirmed, 21 );
		$emailed  = ( new ManageLinks() )->issue( $id )['token'];
		$somebody = ( new ManageLinks() )->issue( $other )['token'];
		$this->assertSame( array( 200, 200 ), array( self::status( $this->token ), self::status( $emailed ) ) );

		( new StaffActions( $this->repo ) )->perform( $id, 'renew_link', 1, 7 );

		$this->assertSame( array( 404, 404, 200 ), array( self::status( $this->token ), self::status( $emailed ), self::status( $somebody ) ) );
		$row = $this->repo->find( $id );
		$this->assertSame( array( 'confirmed', '2' ), array( $row['status'], $row['version'] ) );
		$events = $this->repo->events( $id );
		$this->assertSame( array( 'links_renewed', '7' ), array( end( $events )['action'], end( $events )['actor_user_id'] ) );

		$emails = ( new Outbox() )->forBooking( $id );
		$this->assertSame( 'link_renewed', end( $emails )['template'] );
		$mail = ( new Renderer() )->render( end( $emails ), new DateTimeImmutable( 'now' ) );
		$this->assertSame( 'ada@example.com', $mail->to );
		$this->assertSame( 1, preg_match( '/#token=([0-9a-f]{64})/', $mail->text, $m ) );
		$this->assertSame( 200, self::status( $m[1] ) );
		$this->assertStringNotContainsString( 'Ada Test', $mail->text, 'the address may not be proved yet: nothing typed is sent there' );
	}

	public function test_nothing_is_withdrawn_when_the_change_fails(): void {
		$id                     = $this->booking();
		$db                     = DeadlockingWpdb::connect();
		$db->allow_lock_inserts = true;
		$db->fail_pattern       = '/^\s*INSERT INTO `?\w*ishot_notifications\b/i';
		try {
			( new StaffActions( new \IShot\Booking\Persistence\BookingRepository( $db, 30 ) ) )->perform( $id, 'renew_link', 1, 1 );
			$this->fail( 'The email could not be queued.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 200, self::status( $this->token ) );
		}
	}

	/** Its link shows an expired request, and the next clean-up would expire it for good: there is nothing to send a link to. */
	public function test_a_lapsed_hold_gets_no_new_link(): void {
		$id  = $this->bookingAt( gmdate( 'Y-m-d 10:00:00', time() + 20 * DAY_IN_SECONDS ), array( 'hold' => '-1 hour' ) );
		$now = new DateTimeImmutable( 'now' );
		$this->actAs( 'ishot_manager' );
		$this->assertNotContains( 'renew_link', BookingScreen::availableActions( $this->repo->find( $id ), $now ) );
		$this->expectException( InvalidArgumentException::class );
		( new StaffActions( $this->repo ) )->perform( $id, 'renew_link', 1, 1 );
	}

	public function test_the_staff_route_withdraws_links_for_managers_only(): void {
		$id   = $this->booking();
		$send = static function () use ( $id ): int {
			$request = new WP_REST_Request( 'POST', "/ishot/v1/staff/bookings/{$id}/actions" );
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( '{"action":"renew_link","version":1}' );
			return rest_get_server()->dispatch( $request )->get_status();
		};
		$this->actAs( 'ishot_photographer' );
		$this->assertSame( array( 403, 200 ), array( $send(), self::status( $this->token ) ) );
		$this->actAs( 'ishot_manager' );
		$this->assertSame( array( 200, 404 ), array( $send(), self::status( $this->token ) ) );
	}

	public function test_only_managers_and_only_for_a_booking_that_can_still_happen(): void {
		$id   = $this->booking();
		$row  = $this->repo->find( $id );
		$now  = new DateTimeImmutable( 'now' );
		$post = static fn(): array => ActionHandler::process( array( 'booking' => (string) $id, 'version' => '1', 'booking_action' => 'renew_link', '_wpnonce' => wp_create_nonce( ActionHandler::nonceAction( $id ) ) ) );

		$this->actAs( 'ishot_photographer' );
		$this->assertNotContains( 'renew_link', BookingScreen::availableActions( $row, $now ) );
		$this->assertSame( 'forbidden', $post()['code'] );
		$this->actAs( 'ishot_manager' );
		$this->assertContains( 'renew_link', BookingScreen::availableActions( $row, $now ) );
		$this->assertSame( array( 'type' => 'success', 'code' => 'renew_link' ), $post() );
		$this->assertNotSame( '', ActionHandler::message( 'renew_link' ) );

		ob_start();
		BookingScreen::render( $id, $now );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Links withdrawn, email with a new one queued', $html, 'in the history: it may not have been sent yet' );
		$this->assertStringContainsString( 'Switched off', ActionHandler::message( 'renew_link' ), 'what the list of emails says when that email is off' );

		$this->repo->transition( $id, BookingStatus::Cancelled, 2 );
		$this->expectException( InvalidArgumentException::class );
		( new StaffActions( $this->repo ) )->perform( $id, 'renew_link', 3, 1 );
	}
}
