<?php
namespace IShot\Booking\Privacy;

use DateTimeImmutable;
use DateTimeZone;
use IShot\Booking\Contact\Enquiries;
use IShot\Booking\Notifications\Queue;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Persistence\Transaction;
use IShot\Booking\Settings;
use RuntimeException;
use wpdb;

/**
 * Daily Action Scheduler job: anonymises client bookings whose session ended more than
 * Settings retention_months ago. 0 months turns it off.
 */
final class Retention {

	public const HOOK   = 'ishot_booking_retention';
	private const BATCH = 200;

	/** One run starts no more bookings after this long; the rest follows a minute later. */
	private const SECONDS = 20;

	private readonly wpdb $db;

	public function __construct( ?wpdb $db = null ) {
		global $wpdb;
		$this->db = $db ?? $wpdb;
	}

	public static function ensureScheduled(): void {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::HOOK, array(), Queue::GROUP ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::HOOK, array(), Queue::GROUP, true );
		}
	}

	public static function unschedule(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK ); // whatever its arguments (see continueSoon())
		}
	}

	/** @param int $after The last booking an unfinished run tried; 0 (the daily job) starts from the beginning. */
	public static function run( int $after = 0 ): void {
		( new self() )->purge( new DateTimeImmutable( 'now' ), $after );
	}

	/**
	 * A booking (or the enquiries) that cannot be cleared is left unchanged, reported through
	 * `ishot_booking_erasure_failed`, and tried again on the next daily run.
	 *
	 * @param int $after Only bookings with a higher id.
	 * @return int How many bookings were anonymised.
	 */
	public function purge( DateTimeImmutable $now, int $after = 0 ): int {
		$months = Settings::int( 'retention_months' );
		if ( $months <= 0 ) {
			return 0;
		}
		$cutoff = $now->setTimezone( new DateTimeZone( 'UTC' ) )->modify( "-{$months} months" )->format( 'Y-m-d H:i:s' );
		try {
			( new Enquiries( $this->db ) )->deleteOlderThan( $cutoff );
		} catch ( RuntimeException $e ) {
			do_action( 'ishot_booking_erasure_failed', 0, $e );
		}
		$txn        = new Transaction( $this->db );
		$anonymiser = new Anonymiser( $this->db );
		$stop_at    = microtime( true ) + (float) apply_filters( 'ishot_booking_retention_seconds', self::SECONDS );
		$done       = 0;
		$last       = $after;
		do {
			try {
				$ids = $txn->run( fn(): array => $txn->read( fn() => $this->db->get_col( $this->due( $cutoff, $last ) ), 'find the bookings' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			} catch ( RuntimeException $e ) {
				do_action( 'ishot_booking_erasure_failed', 0, $e );
				return $done;
			}
			$found = count( $ids );
			foreach ( $ids as $i => $id ) {
				try {
					$done += (int) $anonymiser->anonymise( (int) $id, 'retention' );
				} catch ( RuntimeException $e ) {
					do_action( 'ishot_booking_erasure_failed', (int) $id, $e );
				}
				$last = (int) $id; // one that failed is not tried twice in a run
				if ( microtime( true ) >= $stop_at ) {
					if ( $i + 1 < $found || self::BATCH === $found ) {
						self::continueSoon( $last ); // behind this one, so bookings that keep failing never hold up the rest
					}
					return $done;
				}
			}
		} while ( self::BATCH === $found );
		return $done;
	}

	/** Not a "unique" action: Action Scheduler refuses one while an action with its hook, this very job, is running. */
	private static function continueSoon( int $after ): void {
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + MINUTE_IN_SECONDS, self::HOOK, array( $after ), Queue::GROUP );
		}
	}

	private function due( string $cutoff_utc, int $after_id ): string {
		return $this->db->prepare( 'SELECT id FROM ' . Schema::bookings() . " WHERE anonymised_at IS NULL AND end_utc < %s AND kind = 'booking' AND id > %d ORDER BY id LIMIT %d", $cutoff_utc, $after_id, self::BATCH ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
}
