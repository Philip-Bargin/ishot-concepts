<?php
namespace IShot\Booking\Application;

use DateTimeImmutable;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Domain\TimeRange;
use IShot\Booking\Persistence\BookingRepository;
use IShot\Booking\Persistence\CalendarBusy;
use IShot\Booking\Persistence\ReadFailed;
use IShot\Booking\Persistence\StaleBooking;
use IShot\Booking\Settings;
use InvalidArgumentException;
use RuntimeException;

/**
 * Expires unpaid requests whose hold has lapsed, releasing their slots.
 *
 * A lapsed hold never blocks anyone, released or not: availability leaves it out when reading, and
 * a booking or move first releases the lapsed holds on the time it wants. That leaves the clean-up
 * itself (status, emails) free to be late, so public requests only ever do a little of it, and
 * the five-minute sweep does the rest.
 */
final class HoldExpiry {

	public const HOOK     = 'ishot_booking_expire_holds';
	public const INTERVAL = 'ishot_five_minutes';

	/** Clean-up inside one public request: at most this many holds, and none started after this long. */
	public const REQUEST_LIMIT   = 5;
	public const REQUEST_SECONDS = 0.5;

	/** The sweep reads this many holds at a time, and starts none after this long. */
	private const SWEEP_BATCH   = 200;
	private const SWEEP_SECONDS = 20.0;

	/** The sweep waits this long for a clean-up already running (a request's takes a moment). */
	private const SWEEP_WAIT = 10;

	private readonly BookingRepository $cleaner;

	public function __construct( private readonly BookingRepository $repo ) {
		$this->cleaner = $repo->impatient();
	}

	private static function sql( DateTimeImmutable $now ): string {
		return gmdate( 'Y-m-d H:i:s', $now->getTimestamp() );
	}

	/** The scheduled sweep: works through the whole backlog, as far as its time allows. @return int How many bookings were expired. */
	public function run( DateTimeImmutable $now ): int {
		if ( false === $this->repo->claimSweep( self::SWEEP_WAIT ) ) {
			return 0; // another sweep is at work
		}
		try {
			return $this->expireBacklog( $now, PHP_INT_MAX, (float) apply_filters( 'ishot_booking_sweep_seconds', self::SWEEP_SECONDS ) );
		} finally {
			$this->repo->endSweep();
		}
	}

	/** A little clean-up inside a public request. Skipped when another request or the sweep is doing it. */
	public function runInRequest( DateTimeImmutable $now ): int {
		$limit   = (int) apply_filters( 'ishot_booking_request_sweep_limit', self::REQUEST_LIMIT );
		$seconds = (float) apply_filters( 'ishot_booking_request_sweep_seconds', self::REQUEST_SECONDS );
		if ( $limit < 1 || $seconds <= 0 || array() === $this->repo->lapsedHolds( self::sql( $now ), 1 ) || true !== $this->repo->claimSweep( 0 ) ) {
			return 0;
		}
		try {
			return $this->expireBacklog( $now, $limit, $seconds );
		} finally {
			$this->repo->endSweep();
		}
	}

	/** @param int $limit Holds to try, whether or not they can be expired. */
	private function expireBacklog( DateTimeImmutable $now, int $limit, float $seconds ): int {
		$stop_at = microtime( true ) + $seconds;
		$expired = 0;
		$last    = null;
		do {
			$size  = min( self::SWEEP_BATCH, $limit );
			$holds = $this->repo->lapsedHolds( self::sql( $now ), $size, $last );
			foreach ( $holds as $hold ) {
				if ( microtime( true ) >= $stop_at ) {
					return $expired;
				}
				try {
					$expired += (int) $this->expire( $this->cleaner, $hold );
				} catch ( CalendarBusy $e ) {
					// Someone is changing it: clean-up gives way, and a later run looks again.
					continue;
				} finally {
					$last = $hold;
				}
			}
			$limit -= $size;
			$more   = count( $holds ) === $size;
		} while ( $more && $limit > 0 );
		return $expired;
	}

	/**
	 * Releases the lapsed holds on a (buffered) time someone wants to use.
	 *
	 * @param int $except A booking to leave alone: the one being moved.
	 * @throws CalendarBusy One of them could not be released, so the time, though free, cannot be taken right now.
	 */
	public function releaseOn( TimeRange $blocked, DateTimeImmutable $now, int $except = 0 ): void {
		// Twice: a hold that staff change between the list and its release may still have lapsed.
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$holds = array_filter( $this->repo->lapsedHoldsOn( $blocked, self::sql( $now ) ), static fn( array $hold ) => (int) $hold['id'] !== $except );
			if ( array() === $holds ) {
				return;
			}
			$left = 0;
			foreach ( $holds as $hold ) {
				$left += $this->expire( $this->repo, $hold ) ? 0 : 1;
			}
			if ( 0 === $left ) {
				return;
			}
		}
		foreach ( $this->repo->lapsedHoldsOn( $blocked, self::sql( $now ) ) as $hold ) {
			if ( (int) $hold['id'] !== $except ) {
				throw new CalendarBusy( 'A lapsed hold on this time could not be released.' );
			}
		}
	}

	/**
	 * A booking as it stands now: when its own hold has lapsed it is expired, also when that
	 * cannot be saved at this moment.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	public function current( array $row, DateTimeImmutable $now ): array {
		if ( ! self::hasLapsed( $row, $now ) ) {
			return $row;
		}
		try {
			$this->expire( $this->cleaner, $row );
		} catch ( CalendarBusy $e ) {
			unset( $e ); // shown as expired below; a later run saves it
		}
		try {
			$row = $this->repo->find( (int) $row['id'] ) ?? $row;
		} catch ( ReadFailed $e ) {
			unset( $e ); // the row as it was read is still right about everything but its status
		}
		return self::asOf( $row, $now );
	}

	/**
	 * The same view without saving anything, for lists: a lapsed hold reads as expired and the
	 * sweep saves it later. (current() is one transaction per lapsed booking.)
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	public static function asOf( array $row, DateTimeImmutable $now ): array {
		return self::hasLapsed( $row, $now ) ? array( 'status' => BookingStatus::Expired->value ) + $row : $row;
	}

	/** @param array<string, mixed> $row */
	public static function hasLapsed( array $row, DateTimeImmutable $now ): bool {
		return in_array( $row['status'], array( BookingStatus::Requested->value, BookingStatus::PendingDeposit->value ), true )
			&& null !== $row['hold_expires_at'] && $row['hold_expires_at'] <= self::sql( $now );
	}

	/**
	 * @param array<string, mixed> $hold At least id and version.
	 * @return bool False when it was left alone.
	 * @throws CalendarBusy Its row is locked by another change; nothing changed.
	 */
	private function expire( BookingRepository $repo, array $hold ): bool {
		try {
			$repo->transition( (int) $hold['id'], BookingStatus::Expired, (int) $hold['version'], null, array(), array( 'reason' => 'hold_lapsed' ) );
			return true;
		} catch ( StaleBooking | InvalidArgumentException $e ) {
			return false; // Staff or the client acted on it at the same moment; their change stands.
		} catch ( CalendarBusy $e ) {
			throw $e;
		} catch ( RuntimeException $e ) {
			// Any other failure (nothing was changed: the transaction rolled back) must not stop the
			// holds behind it, nor the public request this may run inside. It is retried next run.
			do_action( 'ishot_booking_hold_expiry_failed', (int) $hold['id'], $e );
			return false;
		}
	}

	/** @param array<string, array{interval: int, display: string}> $schedules */
	public static function addInterval( array $schedules ): array {
		$schedules[ self::INTERVAL ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every five minutes', 'ishot-booking' ),
		);
		return $schedules;
	}

	public static function ensureScheduled(): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::INTERVAL, self::HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/** Cron callback: expires lapsed holds, then frees any lock row a failed change left behind. */
	public static function sweep(): void {
		global $wpdb;
		$repo = new BookingRepository( $wpdb, Settings::int( 'granularity_minutes' ) );
		( new self( $repo ) )->run( new DateTimeImmutable( 'now' ) );
		try {
			$repo->releaseOrphanLocks();
		} catch ( RuntimeException $e ) {
			// Nothing was released (rolled back); the next sweep tries again.
			do_action( 'ishot_booking_hold_expiry_failed', 0, $e );
		}
	}
}
