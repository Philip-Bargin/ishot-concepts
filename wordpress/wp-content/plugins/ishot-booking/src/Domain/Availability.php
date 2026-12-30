<?php
namespace IShot\Booking\Domain;

use DateInterval;
use DateTimeImmutable;

/**
 * Free start times for a service on one studio day. Advisory only: the slot-lock insert
 * at booking time is the final authority.
 */
final class Availability {

	public function __construct( private readonly BookingPolicy $policy ) {}

	/**
	 * @param string   $local_date   Studio-local date 'Y-m-d'.
	 * @param int      $duration_min Session length.
	 * @param int      $buffer_before Minutes blocked before the session.
	 * @param int      $buffer_after  Minutes blocked after the session.
	 * @param string[] $locked_units Unit starts already locked (UTC 'Y-m-d H:i:s').
	 * @return string[] Local start times 'H:i'.
	 */
	public function startTimes( string $local_date, int $duration_min, int $buffer_before, int $buffer_after, array $locked_units, DateTimeImmutable $now ): array {
		$hours  = $this->policy->hours;
		$window = $hours->windowFor( $local_date );
		if ( null === $window ) {
			return array();
		}

		$locked = array_flip( $locked_units );
		$step   = new DateInterval( "PT{$this->policy->granularity_minutes}M" );
		$open   = new DateTimeImmutable( "{$local_date} {$window[0]}", $hours->timezone );
		$close  = new DateTimeImmutable( "{$local_date} {$window[1]}", $hours->timezone );

		$starts = array();
		for ( $start = $open; $start < $close; $start = $start->add( $step ) ) {
			$end = $start->add( new DateInterval( "PT{$duration_min}M" ) );
			if ( $end > $close ) {
				break;
			}
			$session = new TimeRange( $start, $end );
			if ( null !== $this->policy->check( $session, $now ) ) {
				continue;
			}
			$blocked = new TimeRange(
				$start->sub( new DateInterval( "PT{$buffer_before}M" ) ),
				$end->add( new DateInterval( "PT{$buffer_after}M" ) )
			);
			foreach ( SlotUnits::cover( $blocked, $this->policy->granularity_minutes ) as $unit ) {
				if ( isset( $locked[ $unit ] ) ) {
					continue 2;
				}
			}
			$starts[] = $start->format( 'H:i' );
		}
		return $starts;
	}

	/**
	 * How long a session can last from each of these starts: until the studio closes, the next booking begins (buffers kept) or the policy's longest session is reached.
	 *
	 * @param string   $local_date   Studio-local date 'Y-m-d'.
	 * @param string[] $starts       Starts of startTimes() for the same day, length, buffer and locks.
	 * @param int      $shortest_min The length they were found for.
	 * @param int      $buffer_after Minutes blocked after the session.
	 * @param string[] $locked_units Unit starts already locked (UTC 'Y-m-d H:i:s').
	 * @return array<string, int> Minutes by start: the shortest length plus whole steps of the calendar.
	 */
	public function longest( string $local_date, array $starts, int $shortest_min, int $buffer_after, array $locked_units ): array {
		$window = $this->policy->hours->windowFor( $local_date );
		if ( null === $window ) {
			return array();
		}
		$locked  = array_flip( $locked_units );
		$minutes = $this->policy->granularity_minutes;
		$step    = new DateInterval( "PT{$minutes}M" );
		$buffer  = new DateInterval( "PT{$buffer_after}M" );
		$close   = new DateTimeImmutable( "{$local_date} {$window[1]}", $this->policy->hours->timezone );
		$longest = array();
		foreach ( $starts as $start ) {
			$length = $shortest_min;
			$end    = ( new DateTimeImmutable( "{$local_date} {$start}", $this->policy->hours->timezone ) )->add( new DateInterval( "PT{$shortest_min}M" ) );
			for ( $later = $end->add( $step ); $later <= $close && $length + $minutes <= $this->policy->max_session_minutes; $later = $later->add( $step ) ) {
				// Only what the longer session adds: the rest is known to be free.
				$added = SlotUnits::cover( new TimeRange( $end->add( $buffer ), $later->add( $buffer ) ), $minutes );
				if ( array() !== array_intersect_key( array_flip( $added ), $locked ) ) {
					break;
				}
				$end     = $later;
				$length += $minutes;
			}
			$longest[ $start ] = $length;
		}
		return $longest;
	}
}
