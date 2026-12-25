<?php
namespace IShot\Booking\Tests\Integration;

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
}
