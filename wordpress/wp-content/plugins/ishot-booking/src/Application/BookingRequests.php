<?php
namespace IShot\Booking\Application;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use IShot\Booking\Catalog\Service;
use IShot\Booking\Domain\Availability;
use IShot\Booking\Domain\BookingPolicy;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Domain\TimeRange;
use IShot\Booking\Persistence\BookingRepository;
use IShot\Booking\Persistence\BookingUnconfirmed;
use IShot\Booking\Persistence\CalendarBusy;
use IShot\Booking\Persistence\NewBooking;
use IShot\Booking\Persistence\ReadFailed;
use IShot\Booking\Persistence\SlotConflict;
use IShot\Booking\Settings;

/**
 * Client-facing booking use cases: what is free, and asking for a time.
 * Policy is checked here; exclusivity is guaranteed by the repository's slot locks.
 */
final class BookingRequests {

	/** How many days past the requested date to search for alternatives. */
	private const ALTERNATIVE_SEARCH_DAYS = 14;

	private readonly Availability $availability;
	private readonly HoldExpiry $expiry;
	private bool $swept = false;

	public function __construct(
		private readonly BookingRepository $repo,
		private readonly BookingPolicy $policy,
		private readonly int $hold_hours
	) {
		$this->availability = new Availability( $policy );
		$this->expiry       = new HoldExpiry( $repo );
	}

	/** As the studio has set it up. */
	public static function fromSettings(): self {
		global $wpdb;
		return new self(
			new BookingRepository( $wpdb, Settings::int( 'granularity_minutes' ) ),
			Settings::policy(),
			Settings::int( 'hold_hours' )
		);
	}

	/** Helps the scheduled sweep along, once per request and only a little (see HoldExpiry). Answers do not depend on it. */
	public function tidyLapsedHolds( DateTimeImmutable $now ): void {
		if ( ! $this->swept ) {
			$this->expiry->runInRequest( $now );
			$this->swept = true;
		}
	}

	/** @throws CalendarBusy See HoldExpiry::releaseOn(). */
	public function releaseLapsedHoldsOn( TimeRange $blocked, DateTimeImmutable $now ): void {
		$this->expiry->releaseOn( $blocked, $now );
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed> The booking with its own lapsed hold taken into account.
	 */
	public function current( array $row, DateTimeImmutable $now ): array {
		return $this->expiry->current( $row, $now );
	}

	private function timezone(): DateTimeZone {
		return $this->policy->hours->timezone;
	}

	/**
	 * The booking a request with this key has saved already, whatever became of its answer. Ask before anything else
	 * can refuse the repetition: the rules, the opening hours or the service may have changed since.
	 *
	 * @throws BookingUnconfirmed See BookingRepository::savedEarlier().
	 */
	public function replay( ?string $idempotency_key ): ?RequestOutcome {
		$saved = null === $idempotency_key ? null : $this->repo->savedEarlier( $idempotency_key );
		return null === $saved ? null : RequestOutcome::replayed( $saved->id );
	}

	/** See BookingRepository::countOpenRequests(). */
	public function openRequests( string $email, DateTimeImmutable $now ): int {
		return $this->repo->countOpenRequests( $email, $now );
	}

	/**
	 * @param array{name: string, email: string, phone: string, location: string, notes: string} $client
	 * @throws CalendarBusy       Nothing was saved; try again.
	 * @throws ReadFailed         Nothing was saved; try again.
	 * @throws BookingUnconfirmed See BookingRepository::store().
	 */
	public function submit( Service $service, DateTimeImmutable $local_start, array $client, ?string $idempotency_key, DateTimeImmutable $now ): RequestOutcome {
		$session   = new TimeRange( $local_start, $local_start->add( new DateInterval( "PT{$service->duration_min}M" ) ) );
		$violation = $this->policy->check( $session, $now );
		if ( null !== $violation ) {
			return RequestOutcome::rejected( $violation );
		}

		$token = bin2hex( random_bytes( 32 ) );

		$booking = new NewBooking(
			session: $session,
			buffer_before_min: $service->buffer_before_min,
			buffer_after_min: $service->buffer_after_min,
			status: BookingStatus::Requested,
			client_name: $client['name'],
			client_email: $client['email'],
			idempotency_key: $idempotency_key,
			service_id: $service->id,
			client_phone: $client['phone'],
			location: $client['location'],
			notes: $client['notes'],
			hold_expires_at: $now->add( new DateInterval( "PT{$this->hold_hours}H" ) ),
			public_token_hash: hash( 'sha256', $token )
		);

		$this->releaseLapsedHoldsOn( $booking->blockedRange(), $now );
		try {
			$stored = $this->repo->store( $booking );
		} catch ( SlotConflict $e ) {
			return RequestOutcome::conflict( $this->alternatives( $service, $local_start, $now ) );
		}

		// A repeated idempotency key returns the earlier booking, which carries the earlier token.
		return $stored->is_new ? RequestOutcome::created( $stored->id, $token ) : RequestOutcome::replayed( $stored->id );
	}

	/**
	 * @param array<string, mixed>|null $moving The booking that is to move, if any: the time it holds now is free for it, but
	 *                                          its current start is no new one.
	 * @return string[] Free local start times 'H:i' on a studio date.
	 */
	public function startTimes( Service $service, string $local_date, DateTimeImmutable $now, ?array $moving = null ): array {
		$this->tidyLapsedHolds( $now );
		$day = new DateTimeImmutable( "{$local_date} 00:00", $this->timezone() );
		return $this->freeStarts( $service, $local_date, $this->lockedAround( $day, $day, $now, $moving ), $now, $moving );
	}

	/**
	 * The free starts of a studio date and how long a session can last from each, from one read of the locks.
	 *
	 * @return array{times: string[], min: int, step: int, longest: array<string, int>} Lengths in minutes: from `min`, in steps of `step`, to `longest`.
	 */
	public function sessions( Service $service, string $local_date, DateTimeImmutable $now ): array {
		$this->tidyLapsedHolds( $now );
		$day    = new DateTimeImmutable( "{$local_date} 00:00", $this->timezone() );
		$locked = $this->lockedAround( $day, $day, $now, null );
		$times  = $this->freeStarts( $service, $local_date, $locked, $now, null );
		return array(
			'times'   => $times,
			'min'     => $service->duration_min,
			'step'    => $this->policy->granularity_minutes,
			'longest' => $this->availability->longest( $local_date, $times, $service->duration_min, $service->buffer_after_min, $locked ),
		);
	}

	/**
	 * @param string[]                  $locked_units
	 * @param array<string, mixed>|null $moving
	 * @return string[]
	 */
	private function freeStarts( Service $service, string $local_date, array $locked_units, DateTimeImmutable $now, ?array $moving ): array {
		$starts = $this->availability->startTimes(
			$local_date,
			$service->duration_min,
			$service->buffer_before_min,
			$service->buffer_after_min,
			$locked_units,
			$now
		);
		if ( null === $moving ) {
			return $starts;
		}
		$own = ( new DateTimeImmutable( $moving['start_utc'], new DateTimeZone( 'UTC' ) ) )->setTimezone( $this->timezone() );
		return $own->format( 'Y-m-d' ) === $local_date ? array_values( array_diff( $starts, array( $own->format( 'H:i' ) ) ) ) : $starts;
	}

	/**
	 * The days of a studio month with at least one free start: the same answer as asking
	 * startTimes() day by day, with one read of the locks for the whole month.
	 *
	 * @param string                    $month  'Y-m'.
	 * @param array<string, mixed>|null $moving See startTimes().
	 * @return string[] 'Y-m-d', in order.
	 */
	public function openDays( Service $service, string $month, DateTimeImmutable $now, ?array $moving = null ): array {
		$window = $this->bookingWindow( $now );
		if ( $month < $window['first_month'] || $month > $window['last_month'] ) {
			return array();
		}
		$this->tidyLapsedHolds( $now );
		$first  = new DateTimeImmutable( "{$month}-01 00:00", $this->timezone() );
		$last   = $first->modify( 'last day of this month' );
		$locked = $this->lockedAround( $first, $last, $now, $moving );
		$open   = array();
		// By day number, not by adding days to a moment: in some zones the clock skips a midnight.
		foreach ( range( 1, (int) $last->format( 'j' ) ) as $number ) {
			$date = sprintf( '%s-%02d', $month, $number );
			if ( array() !== $this->freeStarts( $service, $date, $locked, $now, $moving ) ) {
				$open[] = $date;
			}
		}
		return $open;
	}

	/** @return array{today: string, first_month: string, last_month: string} In studio time: the months in which a start may be bookable. */
	public function bookingWindow( DateTimeImmutable $now ): array {
		$today = $now->setTimezone( $this->timezone() );
		return array(
			'today'       => $today->format( 'Y-m-d' ),
			'first_month' => $today->format( 'Y-m' ),
			'last_month'  => $this->policy->latestStart( $now )->setTimezone( $this->timezone() )->format( 'Y-m' ),
		);
	}

	/**
	 * Up to $limit free starts nearest the requested one, searching that day and the following days. Fewer, or none,
	 * when they cannot be read: they are only suggestions beside "that time is taken".
	 *
	 * @param array<string, mixed>|null $moving See startTimes().
	 * @return DateTimeImmutable[] In chronological order.
	 */
	public function alternatives( Service $service, DateTimeImmutable $requested, DateTimeImmutable $now, int $limit = 3, ?array $moving = null ): array {
		$requested = $requested->setTimezone( $this->timezone() );
		$found     = array();
		$day       = $requested->setTime( 0, 0 );
		for ( $i = 0; $i <= self::ALTERNATIVE_SEARCH_DAYS; $i++, $day = $day->modify( '+1 day' ) ) {
			if ( count( $found ) >= $limit ) {
				break;
			}
			$date = $day->format( 'Y-m-d' );
			try {
				$times = $this->startTimes( $service, $date, $now, $moving );
			} catch ( ReadFailed $e ) {
				break;
			}
			foreach ( $times as $time ) {
				$found[] = new DateTimeImmutable( "{$date} {$time}", $this->timezone() );
			}
		}

		$distance = static fn( DateTimeImmutable $t ) => abs( $t->getTimestamp() - $requested->getTimestamp() );
		usort( $found, static fn( $a, $b ) => $distance( $a ) <=> $distance( $b ) );
		$nearest  = array_slice( $found, 0, $limit );
		usort( $nearest, static fn( $a, $b ) => $a <=> $b );
		return $nearest;
	}

	/**
	 * @param array<string, mixed>|null $moving See startTimes().
	 * @return string[] Units held at $now that could touch a session on these local days, first and last included (buffers may spill over).
	 */
	private function lockedAround( DateTimeImmutable $first_day, DateTimeImmutable $last_day, DateTimeImmutable $now, ?array $moving ): array {
		$utc  = new DateTimeZone( 'UTC' );
		$from = $first_day->modify( '-1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$to   = $last_day->modify( '+2 days' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		return $this->repo->lockedUnits( 1, $from, $to, $now->setTimezone( $utc )->format( 'Y-m-d H:i:s' ), null === $moving ? null : (int) $moving['id'] );
	}
}
