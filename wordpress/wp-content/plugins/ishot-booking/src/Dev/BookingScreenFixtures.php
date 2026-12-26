<?php
namespace IShot\Booking\Dev;

use DateTimeImmutable;
use DateTimeZone;
use IShot\Booking\Accounts\ClientAccounts;
use IShot\Booking\Application\StaffActions;
use IShot\Booking\Catalog\ServiceCatalog;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Domain\TimeRange;
use IShot\Booking\Persistence\BookingRepository;
use IShot\Booking\Persistence\NewBooking;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Persistence\SlotConflict;
use IShot\Booking\Settings;

/**
 * DEV ONLY. What the booking screens need to be looked at on a local site: a client account with one booking in each status,
 * one inside the change deadline, and a day without a free time. Used by wordpress/dev/booking-fixtures-dev.php and
 * nothing else.
 *
 * It fails safe: every DevGuard guard must pass before anything is written or deleted. The ids of what it made are kept in
 * OPTION, and remove() deletes a row only when it is listed there and is still this fixture's own (address or note).
 * No email is sent about these bookings.
 */
final class BookingScreenFixtures {

	public const OPTION = 'ishot_dev_booking_fixtures';
	public const EMAIL  = 'booking-fixture@ishot.test';
	public const LOGIN  = 'ishot-booking-fixture';
	public const REASON = 'Dev fixture: a full day';

	/** Label => status, days from today. Those in the past hold no time in the calendar. */
	private const BOOKINGS = array(
		'requested'       => array( BookingStatus::Requested, 14 ),
		'pending deposit' => array( BookingStatus::PendingDeposit, 15 ),
		'confirmed'       => array( BookingStatus::Confirmed, 16 ),
		'too late'        => array( BookingStatus::Confirmed, 1 ),
		'completed'       => array( BookingStatus::Completed, -40 ),
		'no show'         => array( BookingStatus::NoShow, -50 ),
		'cancelled'       => array( BookingStatus::Cancelled, 20 ),
		'expired'         => array( BookingStatus::Expired, 21 ),
	);

	/** A taken time is looked for again on the next days, this many at most. */
	private const TRIES = 30;

	/**
	 * Reads the guard inputs itself; callers cannot supply them.
	 *
	 * @return array{ok: bool, reason: string, bookings: array<string, int>, full_day: string}
	 */
	public static function run(): array {
		return self::execute( ...self::guardInputs() );
	}

	/** @return array{ok: bool, reason: string, bookings: int, user: bool} */
	public static function remove(): array {
		return self::undo( ...self::guardInputs() );
	}

	/** @return array{string, mixed, string} */
	private static function guardInputs(): array {
		return array( wp_get_environment_type(), defined( 'ISHOT_DEV_FIXTURES' ) ? constant( 'ISHOT_DEV_FIXTURES' ) : null, home_url() );
	}

	/**
	 * Private on purpose: the guard values must come from run(). Tests reach it by reflection.
	 *
	 * @return array{ok: bool, reason: string, bookings: array<string, int>, full_day: string}
	 */
	private static function execute( string $environment_type, mixed $opt_in, string $home_url ): array {
		$result  = array(
			'ok'       => false,
			'reason'   => DevGuard::blocked( $environment_type, $opt_in, $home_url ),
			'bookings' => array(),
			'full_day' => '',
		);
		$service = ServiceCatalog::allBookable()[0] ?? null;
		if ( '' !== $result['reason'] ) {
			return $result;
		}
		if ( false !== get_option( self::OPTION ) ) {
			$result['reason'] = 'The booking fixtures are there already; remove them first.';
		} elseif ( null === $service ) {
			$result['reason'] = 'No published service can be booked online.';
		} elseif ( false !== get_user_by( 'login', self::LOGIN ) || false !== get_user_by( 'email', self::EMAIL ) ) {
			$result['reason'] = 'An account with the name or address of the fixture exists.';
		}
		if ( '' !== $result['reason'] ) {
			return $result;
		}

		$user = wp_insert_user(
			array(
				'user_login'   => self::LOGIN,
				'user_email'   => self::EMAIL,
				'user_pass'    => wp_generate_password( 32 ),
				'display_name' => 'Ada Fixture',
				'role'         => 'ishot_client',
			)
		);
		if ( is_wp_error( $user ) ) {
			$result['reason'] = $user->get_error_message();
			return $result;
		}
		ClientAccounts::markEmailVerified( $user );
		$made = array(
			'user'     => $user,
			'bookings' => array(),
		);
		update_option( self::OPTION, $made, false ); // Before each next row, so that remove() finds what a broken run has left.

		$repo = self::repository();
		$keep = static function ( string $label, int $id ) use ( &$made, &$result ): void {
			$made['bookings'][] = $id;
			update_option( self::OPTION, $made, false );
			self::withoutEmails( $id );
			$result['bookings'][ $label ] = $id;
		};
		foreach ( self::BOOKINGS as $label => list( $status, $days ) ) {
			$keep( $label, self::book( $repo, $status, $days, $service->id, $service->duration_min, $user ) );
		}
		list( $day, $id )   = self::onAFreeDay( 25, static fn( DateTimeImmutable $day ): int => ( new StaffActions( $repo ) )->block( $day, $day->modify( '+1 day' ), self::REASON, 0 ) );
		$result['full_day'] = $day->setTimezone( wp_timezone() )->format( 'Y-m-d' );
		$keep( 'full day', $id );
		$result['ok'] = true;
		return $result;
	}

	private static function book( BookingRepository $repo, BookingStatus $status, int $days, int $service, int $minutes, int $user ): int {
		list( , $id ) = self::onAFreeDay(
			$days,
			static function ( DateTimeImmutable $day ) use ( $repo, $status, $service, $minutes, $user ): int {
				$start = $day->modify( '+10 hours' );
				return $repo->create(
					new NewBooking(
						session: new TimeRange( $start, $start->modify( "+{$minutes} minutes" ) ),
						buffer_before_min: 0,
						buffer_after_min: 0,
						status: $status,
						client_name: 'Ada Fixture',
						client_email: self::EMAIL,
						service_id: $service,
						client_user_id: $user,
						hold_expires_at: in_array( $status, array( BookingStatus::Requested, BookingStatus::PendingDeposit ), true ) ? new DateTimeImmutable( '+2 days', new DateTimeZone( 'UTC' ) ) : null
					)
				);
			}
		);
		return $id;
	}

	/**
	 * The studio's day `$days` from now, or the first one after it on which `$make` meets no other booking.
	 *
	 * @param callable(DateTimeImmutable): int $make From the day's midnight, in UTC.
	 * @return array{DateTimeImmutable, int}
	 * @throws SlotConflict Every day tried is taken.
	 */
	private static function onAFreeDay( int $days, callable $make ): array {
		for ( $try = 0; ; $try++ ) {
			$day = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( sprintf( '%+d days', $days + $try ) )->setTimezone( new DateTimeZone( 'UTC' ) );
			try {
				return array( $day, $make( $day ) );
			} catch ( SlotConflict $e ) {
				if ( $try >= self::TRIES ) {
					throw $e;
				}
			}
		}
	}

	private static function repository(): BookingRepository {
		global $wpdb;
		return new BookingRepository( $wpdb, Settings::int( 'granularity_minutes' ) );
	}

	private static function withoutEmails( int $id ): void {
		global $wpdb;
		$wpdb->delete( Schema::notifications(), array( 'booking_id' => $id ), array( '%d' ) );
	}

	/** @return array{ok: bool, reason: string, bookings: int, user: bool} */
	private static function undo( string $environment_type, mixed $opt_in, string $home_url ): array {
		global $wpdb;
		$result = array(
			'ok'       => false,
			'reason'   => DevGuard::blocked( $environment_type, $opt_in, $home_url ),
			'bookings' => 0,
			'user'     => false,
		);
		if ( '' !== $result['reason'] ) {
			return $result;
		}
		$result['ok'] = true;
		$made         = get_option( self::OPTION );
		if ( ! is_array( $made ) ) {
			return $result;
		}
		$repo = self::repository();
		foreach ( (array) ( $made['bookings'] ?? array() ) as $id ) {
			$row = $repo->find( (int) $id );
			if ( null === $row || ( self::EMAIL !== $row['client_email'] && self::REASON !== $row['notes'] ) ) {
				continue;
			}
			foreach ( array( Schema::locks(), Schema::events(), Schema::notifications(), Schema::links() ) as $table ) {
				$wpdb->delete( $table, array( 'booking_id' => (int) $id ), array( '%d' ) );
			}
			$result['bookings'] += (int) $wpdb->delete( Schema::bookings(), array( 'id' => (int) $id ), array( '%d' ) );
		}
		$user = get_userdata( (int) ( $made['user'] ?? 0 ) );
		if ( false !== $user && self::LOGIN === $user->user_login && ClientAccounts::isOnlyClient( $user ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			$result['user'] = wp_delete_user( $user->ID );
		}
		delete_option( self::OPTION );
		return $result;
	}
}
