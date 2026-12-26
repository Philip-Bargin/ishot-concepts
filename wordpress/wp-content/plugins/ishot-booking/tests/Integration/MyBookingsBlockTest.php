<?php
namespace IShot\Booking\Tests\Integration;

use DOMDocument;
use DOMXPath;
use IShot\Booking\Accounts\ClientAccounts;
use IShot\Booking\Frontend\AccountPage;
use IShot\Booking\Frontend\ManagePanel;
use IShot\Booking\Settings;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/** Phase 3e Task 7: what the server prints on My bookings for each visitor, and where a client's own booking can move to. */
final class MyBookingsBlockTest extends WP_UnitTestCase {

	use BookingFixtures;

	private mixed $interactivity;

	public function set_up(): void {
		parent::set_up();
		$this->interactivity = $GLOBALS['wp_interactivity'] ?? null;
		$this->resetBookings();
		$this->makeStaff();
	}

	public function tear_down(): void {
		$GLOBALS['wp_interactivity'] = $this->interactivity;
		$this->removeStaff();
		parent::tear_down();
	}

	private function html( ?string $role ): string {
		$this->actAs( $role );
		$GLOBALS['wp_interactivity'] = new \WP_Interactivity_API();
		return do_blocks( '<!-- wp:ishot/my-bookings /-->' );
	}

	private static function xpath( string $html ): DOMXPath {
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		return new DOMXPath( $dom );
	}

	/** @return list<string> Texts of what matches and is not inside something `hidden`. */
	private static function visible( DOMXPath $x, string $query ): array {
		$found = array();
		foreach ( $x->query( $query ) as $element ) {
			if ( 0 === $x->query( 'ancestor-or-self::*[@hidden]', $element )->length ) {
				$found[] = trim( (string) preg_replace( '/\s+/u', ' ', $element->textContent ) );
			}
		}
		return $found;
	}

	public function test_signed_out_there_are_the_ways_in_and_nothing_to_load(): void {
		$html = $this->html( null );
		$x    = self::xpath( $html );
		$this->assertSame( array( 'My bookings' ), self::visible( $x, '//h1' ) );
		$this->assertSame( array( 'Sign in', 'Set or reset your password', 'Book a session' ), self::visible( $x, '//a[contains(@class,"fo-btn")]' ) );
		$this->assertSame( wp_login_url( home_url( '/account/' ) ), $x->query( '//a[.="Sign in"]' )->item( 0 )->getAttribute( 'href' ) );
		$this->assertStringContainsString( 'once you have set your password from the link we email you', $html );
		$this->assertStringContainsString( 'when you book a session', $html );
		$this->assertSame( 0, $x->query( '//*[@data-wp-interactive="' . ManagePanel::STORE . '"]' )->length );
		$this->assertArrayNotHasKey( 'nonce', wp_interactivity_config( 'ishot/booking' ) );
	}

	public function test_accounts_that_are_switched_off_are_not_offered(): void {
		add_filter( 'ishot_booking_client_accounts', '__return_false' );
		$this->assertStringNotContainsString( 'No account yet?', $this->html( null ) );
	}

	public function test_staff_get_a_link_to_the_dashboard(): void {
		$x = self::xpath( $this->html( 'ishot_photographer' ) );
		$this->assertSame( array( 'Sign out', 'Go to the dashboard' ), self::visible( $x, '//a[contains(@class,"fo-btn")]' ) );
		$this->assertSame( 0, $x->query( '//*[@data-wp-interactive="' . ManagePanel::STORE . '"]' )->length );
	}

	public function test_a_client_sees_who_is_signed_in_the_lists_and_the_way_out(): void {
		wp_update_user( array( 'ID' => $this->users['ishot_client'], 'display_name' => 'Ada <b>K</b>' ) );
		$user = get_userdata( $this->users['ishot_client'] );
		$x    = self::xpath( $this->html( 'ishot_client' ) );
		$this->assertSame( array( 'My bookings' ), self::visible( $x, '//h1' ) );
		$this->assertSame( array( "Signed in as {$user->display_name} ({$user->user_email})." ), self::visible( $x, '//p[contains(@class,"lead")]' ) );
		$this->assertSame( array( 'Upcoming', 'Past & cancelled' ), self::visible( $x, '//h2' ) );
		parse_str( (string) wp_parse_url( $x->query( '//a[.="Sign out"]' )->item( 0 )->getAttribute( 'href' ), PHP_URL_QUERY ), $out );
		$this->assertSame( array( 'logout', home_url( '/account/' ), 1 ), array( $out['action'], $out['redirect_to'], wp_verify_nonce( $out['_wpnonce'], 'log-out' ) ) );
		$this->assertSame( 1, wp_verify_nonce( wp_interactivity_config( 'ishot/booking' )['nonce'], 'wp_rest' ) );
	}

	public function test_an_address_that_is_not_verified_gets_the_way_to_verify_it(): void {
		$link = '//a[.="Set your password by email"]';
		$this->assertCount( 1, self::visible( self::xpath( $this->html( 'ishot_client' ) ), $link ) );
		ClientAccounts::markEmailVerified( $this->users['ishot_client'] );
		$this->assertCount( 0, self::visible( self::xpath( $this->html( 'ishot_client' ) ), $link ) );
	}

	public function test_no_booking_is_printed(): void {
		$this->bookingAt( '2030-12-16 10:00:00', array( 'user' => $this->users['ishot_client'], 'name' => 'Secret Name' ) );
		$html = $this->html( 'ishot_client' );
		$this->assertStringNotContainsString( 'Secret Name', $html );
		$this->assertStringNotContainsString( '2030', $html );
		$this->assertStringNotContainsStringIgnoringCase( 'prototype', $html );
	}

	public function test_every_id_once_and_every_directive_has_a_value_on_the_server(): void {
		$html = $this->html( 'ishot_client' );
		preg_match_all( '/\sid="([^"]+)"/', $html, $m );
		$this->assertSame( array_unique( $m[1] ), $m[1] );
		$at = (int) strpos( $html, 'data-wp-interactive="' . ManagePanel::STORE . '"' );
		$this->assertGreaterThan( 0, $at );
		foreach ( array( AccountPage::STORE => substr( $html, 0, $at ), ManagePanel::STORE => substr( $html, $at ) ) as $store => $part ) {
			preg_match_all( '/data-wp-[a-z-]+="!?state\.(\w+)/', $part, $m );
			$this->assertNotSame( array(), $m[1] );
			$this->assertSame( array(), array_values( array_diff( array_unique( $m[1] ), array_keys( wp_interactivity_state( $store ) ) ) ), $store );
		}
	}

	private function times( int $id, array $query, string $month = '' ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', "/ishot/v1/me/bookings/{$id}/availability{$month}" );
		$request->set_query_params( $query );
		return rest_do_request( $request );
	}

	public function test_a_client_gets_the_times_of_their_own_booking_and_of_no_other(): void {
		Settings::update( array( 'lead_time_hours' => 48, 'cancel_cutoff_hours' => 48, 'weekly_hours' => array_fill_keys( range( 1, 7 ), array( '09:00', '12:00' ) ) ) );
		$_SERVER['REMOTE_ADDR'] = sprintf( '2001:db8:%x:%x::1', wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ) );
		$day    = gmdate( 'Y-m-d', strtotime( '+10 days' ) );
		$mine   = $this->bookingAt( "{$day} 09:00:00", array( 'user' => $this->users['ishot_client'] ) );
		$theirs = $this->bookingAt( "{$day} 11:00:00", array( 'user' => $this->users['ishot_manager'] ) );

		$this->assertSame( 401, $this->times( $mine, array( 'date' => $day ) )->get_status() );
		$this->actAs( 'ishot_photographer' );
		$this->assertSame( 403, $this->times( $mine, array( 'date' => $day ) )->get_status() );

		$this->actAs( 'ishot_client' );
		$this->assertSame( array( '09:30', '10:00' ), $this->times( $mine, array( 'date' => $day ) )->get_data()['times'] );
		$this->assertContains( $day, $this->times( $mine, array( 'month' => substr( $day, 0, 7 ) ), '/month' )->get_data()['open'] );
		$this->assertSame( 404, $this->times( $theirs, array( 'date' => $day ) )->get_status() );
		$this->assertSame( 404, $this->times( $theirs, array( 'date' => $day, 'id' => $mine ) )->get_status(), 'only the id in the address counts' );
		$this->assertSame( 404, $this->times( $theirs, array( 'month' => substr( $day, 0, 7 ), 'id' => $mine ), '/month' )->get_status() );
		$this->assertSame( 400, $this->times( $mine, array( 'date' => '2026-13-40' ) )->get_status() );
	}
}
