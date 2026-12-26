<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Accounts\ClientAccounts;
use IShot\Booking\Dev\BookingScreenFixtures;
use IShot\Booking\Persistence\Schema;
use PHPUnit\Framework\TestCase;

/** The dev-only booking fixtures: refused outside a local site, one booking per status, and only their own rows deleted. */
final class BookingScreenFixturesTest extends TestCase {
	use BookingFixtures;

	private const LOCAL = array( 'local', true, 'http://localhost:8888' );
	private int $service;

	protected function setUp(): void {
		$this->resetBookings();
		$this->service = (int) wp_insert_post(
			array(
				'post_type'   => 'ishot_service',
				'post_status' => 'publish',
				'post_title'  => 'Portrait',
				'meta_input'  => array(
					'bookable'     => '1',
					'duration_min' => 90,
				),
			)
		);
	}

	protected function tearDown(): void {
		self::call( 'undo', self::LOCAL );
		wp_delete_post( $this->service, true );
	}

	/**
	 * @param array{string, mixed, string} $guards
	 * @return array<string, mixed>
	 */
	private static function call( string $method, array $guards ): array {
		return ( new \ReflectionMethod( BookingScreenFixtures::class, $method ) )->invoke( null, ...$guards );
	}

	private static function rows( string $table ): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public function test_one_booking_in_each_status_a_full_day_and_a_verified_client(): void {
		$result = self::call( 'execute', self::LOCAL );
		$this->assertTrue( $result['ok'], $result['reason'] );
		$statuses = array();
		foreach ( $result['bookings'] as $label => $id ) {
			$row = $this->repo->find( $id );
			if ( 'full day' === $label ) {
				$this->assertSame( 'block', $row['kind'] );
				continue;
			}
			$statuses[] = $row['status'];
			$this->assertSame( BookingScreenFixtures::EMAIL, $row['client_email'] );
		}
		sort( $statuses );
		$this->assertSame( array( 'cancelled', 'completed', 'confirmed', 'confirmed', 'expired', 'no_show', 'pending_deposit', 'requested' ), $statuses );
		$user = get_user_by( 'login', BookingScreenFixtures::LOGIN );
		$this->assertTrue( ClientAccounts::isOnlyClient( $user ) );
		$this->assertSame( BookingScreenFixtures::EMAIL, ClientAccounts::verifiedEmail( $user->ID ) );
		$this->assertSame( 0, self::rows( Schema::notifications() ), 'no email waits to be sent' );

		$this->assertFalse( self::call( 'execute', self::LOCAL )['ok'], 'not twice' );
	}

	public function test_a_taken_day_is_passed_over(): void {
		$day = ( new \DateTimeImmutable( 'today', wp_timezone() ) )->modify( '+16 days' );
		$own = $this->bookingAt( $day->format( 'Y-m-d' ) . ' 10:00:00' );
		$this->assertTrue( self::call( 'execute', self::LOCAL )['ok'] );
		$this->assertNotNull( $this->repo->find( $own ) );
	}

	public function test_remove_deletes_its_own_rows_only(): void {
		$own = $this->bookingAt( gmdate( 'Y-m-d', strtotime( '+60 days' ) ) . ' 10:00:00' );
		$ids = self::call( 'execute', self::LOCAL )['bookings'];
		// A row that is no longer the fixture's, though its id is listed.
		global $wpdb;
		$wpdb->update( Schema::bookings(), array( 'client_email' => 'real@example.com' ), array( 'id' => $ids['confirmed'] ) );

		$result = self::call( 'undo', self::LOCAL );
		$this->assertSame( array( true, 8, true ), array( $result['ok'], $result['bookings'], $result['user'] ) );
		$this->assertNotNull( $this->repo->find( $own ) );
		$this->assertNotNull( $this->repo->find( $ids['confirmed'] ) );
		$this->assertSame( 2, self::rows( Schema::bookings() ) );
		$this->assertFalse( get_user_by( 'login', BookingScreenFixtures::LOGIN ) );
		$this->assertFalse( get_option( BookingScreenFixtures::OPTION ) );
	}

	/** @return array<string, array{string, mixed, string}> */
	public static function refused(): array {
		return array(
			'production'  => array( 'production', true, 'http://localhost:8888' ),
			'staging'     => array( 'staging', true, 'http://localhost:8888' ),
			'no opt-in'   => array( 'local', null, 'http://localhost:8888' ),
			'public host' => array( 'local', true, 'https://ishotconcept.com' ),
		);
	}

	/** @dataProvider refused */
	public function test_each_guard_alone_stops_both( string $type, mixed $opt_in, string $home ): void {
		$this->assertFalse( self::call( 'execute', array( $type, $opt_in, $home ) )['ok'] );
		$this->assertSame( 0, self::rows( Schema::bookings() ) );
		self::call( 'execute', self::LOCAL );
		$this->assertFalse( self::call( 'undo', array( $type, $opt_in, $home ) )['ok'] );
		$this->assertSame( 9, self::rows( Schema::bookings() ) );
	}

	public function test_without_a_bookable_service_nothing_is_made(): void {
		update_post_meta( $this->service, 'bookable', '' );
		$this->assertFalse( self::call( 'execute', self::LOCAL )['ok'] );
		$this->assertFalse( get_user_by( 'login', BookingScreenFixtures::LOGIN ) );
	}
}
