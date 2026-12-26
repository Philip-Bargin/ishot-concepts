<?php
namespace IShot\Booking\Application;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use IShot\Booking\Catalog\Service;
use IShot\Booking\Catalog\ServiceCatalog;
use IShot\Booking\Domain\BookingPolicy;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Domain\TimeRange;
use IShot\Booking\Persistence\BookingRepository;
use IShot\Booking\Persistence\CalendarBusy;
use IShot\Booking\Persistence\SlotConflict;
use IShot\Booking\Persistence\StaleBooking;
use IShot\Booking\Settings;

/**
 * What a client can do with their own bookings, found by a manage-booking link (its token is the
 * credential) or by the account that owns them. Either way, changes are allowed only while the
 * booking holds a slot and before the cancellation cut-off.
 */
final class ClientBookings {

	/** The link keeps working this long after the session ends, then behaves as unknown. */
	public const LINK_DAYS_AFTER_SESSION = 30;

	public function __construct(
		private readonly BookingRepository $repo,
		private readonly BookingRequests $requests,
		private readonly BookingPolicy $policy,
		private readonly int $cutoff_hours
	) {}

	/** As the studio has set it up. */
	public static function fromSettings(): self {
		global $wpdb;
		return new self(
			new BookingRepository( $wpdb, Settings::int( 'granularity_minutes' ) ),
			BookingRequests::fromSettings(),
			Settings::policy(),
			Settings::int( 'cancel_cutoff_hours' )
		);
	}

	private static function utc( string $value ): DateTimeImmutable {
		return new DateTimeImmutable( $value, new DateTimeZone( 'UTC' ) );
	}

	/** @return array<string, mixed>|null The booking for a token, or null when unknown or long past. */
	public function find( string $token, DateTimeImmutable $now ): ?array {
		$this->requests->tidyLapsedHolds( $now );
		$row = $this->repo->findByTokenHash( hash( 'sha256', $token ) );
		if ( null === $row || 'booking' !== $row['kind'] ) {
			return null;
		}
		$link_ends = self::utc( $row['end_utc'] )->add( new DateInterval( 'P' . self::LINK_DAYS_AFTER_SESSION . 'D' ) );
		return $now > $link_ends ? null : $this->requests->current( $row, $now );
	}

	/**
	 * A booking owned by an account (see BookingRepository::findOwned()), as it stands now.
	 *
	 * @param string|null $verified_email The account's email address, only when it has proved it owns it.
	 * @return array<string, mixed>|null Null when it does not exist or is not theirs.
	 */
	public function findOwned( int $id, int $user_id, ?string $verified_email, DateTimeImmutable $now ): ?array {
		$row = $this->repo->findOwned( $id, $user_id, $verified_email );
		return null === $row ? null : $this->requests->current( $row, $now );
	}

	/**
	 * One page of an account's bookings, as they stand now. Reads only: up to 50 lapsed requests
	 * are shown as expired here and saved by the sweep.
	 *
	 * @param string $when 'all', 'upcoming' or 'past'; see BookingRepository::search().
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public function listOwned( int $user_id, ?string $verified_email, string $when, int $per_page, int $page, DateTimeImmutable $now ): array {
		$found         = $this->repo->search(
			array(
				'owner'       => $user_id,
				'owner_email' => $verified_email,
				'when'        => $when,
				'now'         => gmdate( 'Y-m-d H:i:s', $now->getTimestamp() ),
			),
			$per_page,
			$page
		);
		$found['rows'] = array_map( static fn( array $row ): array => HoldExpiry::asOf( $row, $now ), $found['rows'] );
		return $found;
	}

	/** @param array<string, mixed> $row */
	public function changeDeadline( array $row ): DateTimeImmutable {
		return self::utc( $row['start_utc'] )->sub( new DateInterval( "PT{$this->cutoff_hours}H" ) );
	}

	/** @param array<string, mixed> $row */
	public function canChange( array $row, DateTimeImmutable $now ): bool {
		return BookingStatus::from( $row['status'] )->holdsSlot() && $now < $this->changeDeadline( $row );
	}

	/**
	 * @param array<string, mixed> $row
	 * @throws ChangeRefused
	 * @throws StaleBooking
	 */
	public function cancel( array $row, DateTimeImmutable $now ): void {
		$this->assertChangeable( $row, $now );
		$this->repo->transition( (int) $row['id'], BookingStatus::Cancelled, (int) $row['version'], null, array(), array( 'by' => 'client' ) );
	}

	/**
	 * Moves the booking to a new studio-local start, under the same policy as a new request.
	 *
	 * @param array<string, mixed> $row
	 * @throws ChangeRefused
	 * @throws StaleBooking
	 * @throws CalendarBusy
	 */
	public function reschedule( array $row, DateTimeImmutable $local_start, DateTimeImmutable $now ): RequestOutcome {
		$this->assertChangeable( $row, $now );

		$this->assertMayMoveAgain( $row );

		$duration  = self::utc( $row['end_utc'] )->getTimestamp() - self::utc( $row['start_utc'] )->getTimestamp();
		$session   = new TimeRange( $local_start, $local_start->modify( "+{$duration} seconds" ) );
		$violation = $this->policy->check( $session, $now );
		if ( null !== $violation ) {
			return RequestOutcome::rejected( $violation );
		}

		$this->requests->releaseLapsedHoldsOn( BookingRepository::movedTo( $row, $local_start )['blocked'], $now );
		try {
			$this->repo->reschedule( (int) $row['id'], $local_start, (int) $row['version'] );
		} catch ( SlotConflict $e ) {
			return RequestOutcome::conflict( $this->requests->alternatives( $this->serviceFor( $row ), $local_start, $now, moving: $row ) );
		}
		return RequestOutcome::changed( (int) $row['id'] );
	}

	/**
	 * The free start times the booking can move to on a studio date, by its own length and buffers: what reschedule()
	 * would accept now. Advisory, like every availability.
	 *
	 * @param array<string, mixed> $row
	 * @return string[] 'H:i'.
	 * @throws ChangeRefused
	 */
	public function startTimes( array $row, string $local_date, DateTimeImmutable $now ): array {
		$this->assertChangeable( $row, $now );
		return $this->requests->startTimes( $this->serviceFor( $row ), $local_date, $now, $row );
	}

	/**
	 * The days of a studio month with such a time, and the months there are.
	 *
	 * @param array<string, mixed> $row
	 * @return array{today: string, first_month: string, last_month: string, open: string[]}
	 * @throws ChangeRefused
	 */
	public function openDays( array $row, string $month, DateTimeImmutable $now ): array {
		$this->assertChangeable( $row, $now );
		return $this->requests->bookingWindow( $now ) + array( 'open' => $this->requests->openDays( $this->serviceFor( $row ), $month, $now, $row ) );
	}

	/**
	 * Each move emails the client, and until the studio has answered nobody knows that the address is theirs.
	 *
	 * @param array<string, mixed> $row
	 */
	private function assertMayMoveAgain( array $row ): void {
		if ( BookingStatus::Requested->value !== $row['status'] ) {
			return;
		}
		$moves = array_filter( $this->repo->events( (int) $row['id'] ), static fn( array $event ): bool => 'rescheduled' === $event['action'] && null === $event['actor_user_id'] );
		if ( count( $moves ) >= (int) apply_filters( 'ishot_booking_request_moves_limit', 3 ) ) {
			throw new ChangeRefused( ChangeRefused::TOO_MANY, __( 'This request has been moved several times already. Please wait for our answer, or contact the studio.', 'ishot-booking' ) );
		}
	}

	/** @param array<string, mixed> $row */
	private function assertChangeable( array $row, DateTimeImmutable $now ): void {
		if ( ! BookingStatus::from( $row['status'] )->holdsSlot() ) {
			throw new ChangeRefused( ChangeRefused::NOT_CHANGEABLE, __( 'This booking can no longer be changed.', 'ishot-booking' ) );
		}
		if ( $now >= $this->changeDeadline( $row ) ) {
			throw new ChangeRefused(
				ChangeRefused::PAST_CUTOFF,
				sprintf(
					/* translators: %d: hours before the session */
					__( 'Changes close %d hours before your session. Please contact the studio.', 'ishot-booking' ),
					$this->cutoff_hours
				)
			);
		}
	}

	/**
	 * The service as booked: its timings come from the booking itself, so alternatives stay right
	 * even if the service was since edited or withdrawn.
	 *
	 * @param array<string, mixed> $row
	 */
	private function serviceFor( array $row ): Service {
		$ts      = static fn( string $col ) => self::utc( $row[ $col ] )->getTimestamp();
		$catalog = null === $row['service_id'] ? null : ServiceCatalog::bookable( (int) $row['service_id'] );
		return new Service(
			(int) $row['service_id'],
			$catalog->title ?? '',
			intdiv( $ts( 'end_utc' ) - $ts( 'start_utc' ), 60 ),
			intdiv( $ts( 'start_utc' ) - $ts( 'block_start_utc' ), 60 ),
			intdiv( $ts( 'block_end_utc' ) - $ts( 'end_utc' ), 60 ),
			$catalog->price_from ?? 0.0,
			$catalog->deposit_amount ?? 0.0,
			true
		);
	}
}
