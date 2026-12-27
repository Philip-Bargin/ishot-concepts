<?php
namespace IShot\Booking\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use IShot\Booking\Frontend\ManageUrl;
use IShot\Booking\Persistence\ManageLinks;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Settings;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The manage-booking link convention: /manage-booking/#token=<token>. The token stays in the URL
 * fragment (never sent to a server or in Referer) and reaches the API in a header, never a path.
 */
final class ManageUrlTest extends TestCase {

	private int $service;
	private string $monday;

	protected function setUp(): void {
		global $wpdb;
		Schema::install();
		foreach ( Schema::tables() as $table ) {
			$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		update_option( 'timezone_string', 'Africa/Monrovia' );
		update_option(
			'ishot_booking_settings',
			array(
				'lead_time_hours'     => 48,
				'cancel_cutoff_hours' => 72,
				'weekly_hours'        => array_fill_keys( array( 1, 2, 3, 4, 5, 6 ), array( '09:00', '18:00' ) ),
			)
		);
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
		wp_delete_post( $this->service, true );
	}

	private static function call( string $method, string $route, ?string $token = null, array $body = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/ishot/v1' . $route );
		if ( null !== $token ) {
			$request->set_header( 'X-Ishot-Manage-Token', $token );
		}
		if ( array() !== $body ) {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}
		return rest_get_server()->dispatch( $request );
	}

	private function book( string $time ): string {
		$response = self::call(
			'POST',
			'/bookings',
			null,
			array(
				'service' => $this->service,
				'start'   => "{$this->monday}T{$time}",
				'name'    => 'Ada Test',
				'email'   => 'ada@example.com',
				'consent' => true,
			)
		);
		return $response->get_data()['token'];
	}

	public function test_the_link_carries_the_token_only_in_the_fragment(): void {
		$token = str_repeat( 'ab', 32 );
		$url   = ManageUrl::for( $token );

		$this->assertSame( Settings::manageUrl() . '#token=' . $token, $url );
		$this->assertStringNotContainsString( $token, (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$this->assertNull( wp_parse_url( $url, PHP_URL_QUERY ) );
	}

	public function test_the_header_route_shows_and_changes_a_booking(): void {
		$token = $this->book( '10:00' );

		$show = self::call( 'GET', '/manage', $token );
		$this->assertSame( 200, $show->get_status() );
		$this->assertSame( 'requested', $show->get_data()['status'] );
		$this->assertSame( 'no-store', $show->get_headers()['Cache-Control'] );

		$cancel = self::call( 'PATCH', '/manage', $token, array( 'action' => 'cancel' ) );
		$this->assertSame( 'cancelled', $cancel->get_data()['status'] );
	}

	public function test_a_missing_malformed_or_unknown_token_is_a_plain_404(): void {
		$this->assertSame( 404, self::call( 'GET', '/manage' )->get_status() );
		$this->assertSame( 404, self::call( 'GET', '/manage', 'not-a-token' )->get_status() );
		$this->assertSame( 404, self::call( 'GET', '/manage', str_repeat( 'c', 64 ) )->get_status() );
	}

	public function test_the_standard_route_ignores_a_token_put_in_the_query_string(): void {
		$token   = $this->book( '10:00' );
		$request = new WP_REST_Request( 'GET', '/ishot/v1/manage' );
		$request->set_query_params( array( 'token' => $token ) );
		$this->assertSame( 404, rest_get_server()->dispatch( $request )->get_status(), 'never accept the token from a URL' );
	}

	public function test_links_from_emails_already_sent_keep_working(): void {
		$token  = $this->book( '10:00' );
		global $wpdb;
		$id     = (int) $wpdb->get_var( 'SELECT id FROM ' . Schema::bookings() . ' ORDER BY id DESC LIMIT 1' ); // phpcs:ignore
		$issued = ( new ManageLinks() )->issue( $id );

		$this->assertSame( 200, self::call( 'GET', '/manage', $issued['token'] )->get_status(), 'emailed per-message token' );
		$this->assertSame( 200, self::call( 'GET', '/manage', $token )->get_status(), 'token returned at booking time' );
	}

	public function test_a_token_in_a_path_opens_nothing(): void {
		$token = $this->book( '10:00' );

		foreach ( array( 'GET', 'PATCH' ) as $method ) {
			$response = self::call( $method, "/bookings/{$token}", null, 'PATCH' === $method ? array( 'action' => 'cancel' ) : array() );
			$this->assertSame( array( 404, 'rest_no_route' ), array( $response->get_status(), $response->get_data()['code'] ) );
		}
		$this->assertSame( 'requested', self::call( 'GET', '/manage', $token )->get_data()['status'] );
	}

	/** @return iterable<string, array{string, bool, bool}> Address, on a local site, accepted. The site is https://ishot.example/studio. */
	public static function addresses(): iterable {
		yield 'this site' => array( 'https://ishot.example/studio/manage-booking/', false, true );
		yield 'plain permalinks' => array( 'https://ishot.example/?page_id=12', false, true );
		yield 'capitals in the host' => array( 'https://iShot.Example/manage/', false, true );
		yield 'the usual port' => array( 'https://ishot.example:443/manage/', false, true );
		yield 'http' => array( 'http://ishot.example/manage-booking/', false, false );
		yield 'http on a local site' => array( 'http://ishot.example/manage-booking/', true, true );
		yield 'another site' => array( 'https://evil.example/manage-booking/', false, false );
		yield 'another site, on a local site' => array( 'https://evil.example/manage-booking/', true, false );
		yield 'a subdomain' => array( 'https://www.ishot.example/manage-booking/', false, false );
		yield 'another port' => array( 'https://ishot.example:8443/manage-booking/', false, false );
		yield 'a name before the host' => array( 'https://ishot.example@evil.example/', false, false );
		yield 'a user name' => array( 'https://me:pw@ishot.example/manage/', false, false );
		yield 'a backslash' => array( 'https://evil.example\\@ishot.example/', false, false );
		yield 'a fragment, where the token goes' => array( 'https://ishot.example/manage/#top', false, false );
		yield 'another scheme' => array( 'javascript:alert(1)', false, false );
		yield 'a path' => array( '/manage-booking/', false, false );
	}

	/** @dataProvider addresses */
	public function test_only_a_page_of_this_site_may_receive_the_token( string $url, bool $local, bool $accepted ): void {
		$this->assertSame( $accepted, ManageUrl::accepts( $url, 'https://ishot.example/studio', $local ) );
	}

	public function test_a_stored_address_of_another_site_is_not_used(): void {
		Settings::update( array( 'manage_url' => 'https://old-domain.example/manage-booking/' ) );
		$this->assertSame( home_url( '/manage-booking/' ), Settings::manageUrl() );
		Settings::update( array( 'manage_url' => home_url( '/my-session/' ) ) );
		$this->assertSame( home_url( '/my-session/' ), Settings::manageUrl() );
	}

	public function test_the_manage_page_is_recognised_for_its_privacy_headers(): void {
		$path = (string) wp_parse_url( Settings::manageUrl(), PHP_URL_PATH );
		$this->assertTrue( ManageUrl::isManagePath( $path ) );
		$this->assertTrue( ManageUrl::isManagePath( rtrim( $path, '/' ) ) );
		$this->assertFalse( ManageUrl::isManagePath( '/manage-bookings-archive/' ) );
		$this->assertSame( 'no-referrer', ManageUrl::HEADERS['Referrer-Policy'] );
	}

	public function test_the_manage_page_blocks_third_party_scripts_and_exfiltration(): void {
		$csp = ManageUrl::headers()['Content-Security-Policy'];
		foreach ( array( "script-src 'self'", "connect-src 'self'", "img-src 'self'", "frame-ancestors 'none'", "form-action 'self'", "base-uri 'self'" ) as $directive ) {
			$this->assertStringContainsString( $directive, $csp );
		}
		$this->assertDoesNotMatchRegularExpression( '#https?:|\*#', $csp, 'no third-party origins or wildcards' );

		add_filter( 'ishot_booking_manage_csp', static fn( array $d ) => array( 'img-src' => "'self' data: https://cdn.example" ) + $d );
		$this->assertStringContainsString( 'img-src \'self\' data: https://cdn.example', ManageUrl::headers()['Content-Security-Policy'], 'site owner can extend deliberately' );
		remove_all_filters( 'ishot_booking_manage_csp' );
	}
}
