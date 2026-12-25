<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Accounts\ClientAccounts;
use IShot\Booking\Frontend\AccountPage;
use WP_Error;
use WP_UnitTestCase;

/** Phase 3e Task 7: where clients land after signing in, wp-admin, the admin bar and the page's cache headers. */
final class AccountPageTest extends WP_UnitTestCase {

	use BookingFixtures;

	public function set_up(): void {
		parent::set_up();
		$this->resetBookings();
		$this->makeStaff();
	}

	public function tear_down(): void {
		$this->removeStaff();
		parent::tear_down();
	}

	private function login( string $requested, string $role = 'ishot_client' ): string {
		return apply_filters( 'login_redirect', '' === $requested ? admin_url() : $requested, $requested, get_userdata( $this->users[ $role ] ) );
	}

	/** @return array<string, array{string, string|null}> Requested, and where a client goes (null: My bookings). {home} is this site. */
	public static function destinations(): array {
		return array(
			'nothing'                => array( '', null ),
			'the page they were on'  => array( '{home}/book/?service=5', '{home}/book/?service=5' ),
			'the page, as a path'    => array( '/book/', '/book/' ),
			'the dashboard'          => array( '{home}/wp-admin/', null ),
			'the dashboard, bare'    => array( '{home}/wp-admin', null ),
			'an admin page'          => array( '/wp-admin/profile.php', null ),
			'hidden by encoding'     => array( '{home}/wp%2Dadmin/', null ),
			'in capitals'            => array( '{home}/WP-Admin/', null ),
			'the login page'         => array( '{home}/wp-login.php?action=logout', null ),
			'another site'           => array( 'https://evil.example/account/', null ),
			'another site, no scheme' => array( '//evil.example/', null ),
			'another site, slashes'  => array( '/\\evil.example/', '/evil.example/' ),
			'a script'               => array( 'javascript:alert(1)', null ),
		);
	}

	/** @dataProvider destinations */
	public function test_a_client_goes_back_to_the_site_and_never_elsewhere( string $requested, ?string $expected ): void {
		$home = static fn( ?string $url ): ?string => null === $url ? null : str_replace( '{home}', home_url(), $url );
		$this->assertSame( $home( $expected ) ?? home_url( '/account/' ), $this->login( (string) $home( $requested ) ) );
	}

	public function test_staff_and_failed_logins_go_where_wordpress_sends_them(): void {
		$this->assertSame( admin_url(), $this->login( '', 'ishot_photographer' ) );
		$this->assertSame( admin_url( 'edit.php' ), $this->login( admin_url( 'edit.php' ), 'ishot_manager' ) );
		$this->assertSame( admin_url(), apply_filters( 'login_redirect', admin_url(), '', new WP_Error( 'incorrect_password' ) ) );
	}

	public function test_what_another_plugin_passes_to_the_login_filter_stops_nobody(): void {
		$client = get_userdata( $this->users['ishot_client'] );
		$this->assertNull( apply_filters( 'login_redirect', null, null, null ) );
		$this->assertSame( 'x', apply_filters( 'login_redirect', 'x', array(), false ) );
		$this->assertSame( home_url( '/account/' ), apply_filters( 'login_redirect', null, null, $client ) );
		$this->assertFalse( apply_filters( 'show_admin_bar', null ) );
	}

	public function test_only_clients_leave_wp_admin_and_two_addresses_stay_open(): void {
		$client = get_userdata( $this->users['ishot_client'] );
		foreach ( array( 'index.php', 'profile.php', '' ) as $page ) {
			$this->assertTrue( AccountPage::mustLeaveAdmin( $client, $page ), $page );
		}
		$this->assertFalse( AccountPage::mustLeaveAdmin( $client, 'admin-ajax.php' ) );
		$this->assertFalse( AccountPage::mustLeaveAdmin( $client, 'admin-post.php' ) );
		$this->assertFalse( AccountPage::mustLeaveAdmin( get_userdata( $this->users['ishot_manager'] ), 'index.php' ) );
		$both = get_userdata( $this->users['ishot_photographer'] );
		$both->add_role( 'ishot_client' );
		$this->assertFalse( AccountPage::mustLeaveAdmin( $both, 'index.php' ), 'staff who also book' );
		$this->assertSame( 1, has_action( 'admin_init', array( AccountPage::class, 'leaveAdmin' ) ) );
	}

	public function test_a_client_is_sent_from_wp_admin_to_my_bookings(): void {
		$this->actAs( 'ishot_client' );
		$GLOBALS['pagenow'] = 'index.php';
		$to                 = '';
		$catch              = static function ( string $location ) use ( &$to ): never {
			$to = $location;
			throw new \RuntimeException( 'redirected' ); // Before `exit`.
		};
		add_filter( 'wp_redirect', $catch );
		try {
			AccountPage::leaveAdmin();
			$this->fail( 'no redirect' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( home_url( '/account/' ), $to );
		}
	}

	public function test_only_clients_see_no_admin_bar(): void {
		$this->actAs( 'ishot_client' );
		$this->assertFalse( apply_filters( 'show_admin_bar', true ) );
		$this->actAs( 'ishot_manager' );
		$this->assertTrue( apply_filters( 'show_admin_bar', true ) );
	}

	public function test_the_page_is_known_by_its_address_or_its_block(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$page = static fn( string $slug, string $content = '' ): string => get_permalink( self::factory()->post->create( array( 'post_type' => 'page', 'post_name' => $slug, 'post_title' => $slug, 'post_content' => $content ) ) );
		$this->go_to( $page( 'account' ) );
		$this->assertTrue( AccountPage::isPage() );
		$this->go_to( $page( 'elsewhere', '<!-- wp:ishot/my-bookings /-->' ) );
		$this->assertTrue( AccountPage::isPage() );
		$this->go_to( $page( 'other' ) );
		$this->assertFalse( AccountPage::isPage() );
		$this->go_to( home_url( '/' ) );
		$this->assertFalse( AccountPage::isPage() );
		$this->assertSame( 1, has_action( 'template_redirect', array( AccountPage::class, 'noStore' ) ) );
	}

	/** Security review of Phase 3e Task 7, S-1: an account prepared with somebody else's address. */
	public function test_setting_the_password_ends_application_passwords_before_the_address_counts(): void {
		$id = self::factory()->user->create( array( 'role' => 'ishot_client', 'user_email' => 'prepared@client.test' ) );
		\WP_Application_Passwords::create_new_application_password( $id, array( 'name' => 'kept' ) );
		$this->assertCount( 1, \WP_Application_Passwords::get_user_application_passwords( $id ) );
		do_action( 'after_password_reset', get_userdata( $id ), 'a-new-password' );
		$this->assertSame( array(), \WP_Application_Passwords::get_user_application_passwords( $id ) );
		$this->assertSame( 'prepared@client.test', ClientAccounts::verifiedEmail( $id ) );
	}

	public function test_clients_have_no_application_passwords_and_staff_keep_them(): void {
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		$client = self::factory()->user->create_and_get( array( 'role' => 'ishot_client' ) );
		$staff  = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$this->assertFalse( wp_is_application_passwords_available_for_user( $client ) );
		$this->assertTrue( wp_is_application_passwords_available_for_user( $staff ) );
		$staff->add_role( 'ishot_client' );
		$this->assertTrue( wp_is_application_passwords_available_for_user( $staff ) );
	}

	public function test_a_client_cannot_take_another_address_through_the_api_of_wordpress(): void {
		$client = self::factory()->user->create_and_get( array( 'role' => 'ishot_client', 'user_email' => 'mine@client.test' ) );
		wp_set_current_user( $client->ID );
		foreach ( array( '/wp/v2/users/me', '/wp/v2/users/' . $client->ID, '/WP/v2/Users/me' ) as $route ) {
			$request = new \WP_REST_Request( 'POST', $route );
			$request->set_param( 'email', 'theirs@client.test' );
			$this->assertSame( 403, rest_do_request( $request )->get_status(), $route );
		}
		$this->assertSame( 'mine@client.test', get_userdata( $client->ID )->user_email );
		$request = new \WP_REST_Request( 'POST', '/wp/v2/users/me' );
		$request->set_param( 'first_name', 'Ada' );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new \WP_REST_Request( 'POST', '/wp/v2/users/' . $client->ID );
		$request->set_param( 'email', 'new@client.test' );
		rest_do_request( $request );
		$this->assertSame( 'new@client.test', get_userdata( $client->ID )->user_email, 'the studio can' );
	}
}
