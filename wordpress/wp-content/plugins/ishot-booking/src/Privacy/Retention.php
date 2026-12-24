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
			as_unschedule_all_actions( self::HOOK, array(), Queue::GROUP );
		}
	}

	public static function run(): void {
		( new self() )->purge( new DateTimeImmutable( 'now' ) );
	}

	/**
	 * A booking (or the enquiries) that cannot be cleared is left unchanged, reported through
	 * `ishot_booking_erasure_failed`, and tried again on the next daily run.
	 *
	 * @return int How many bookings were anonymised.
	 */
	public function purge( DateTimeImmutable $now ): int {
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
		$txn = new Transaction( $this->db );
		try {
			$ids = $txn->run( fn(): array => $txn->read( fn() => $this->db->get_col( $this->due( $cutoff ) ), 'find the bookings' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		} catch ( RuntimeException $e ) {
			do_action( 'ishot_booking_erasure_failed', 0, $e );
			return 0;
		}

		$anonymiser = new Anonymiser( $this->db );
		$done       = 0;
		foreach ( $ids as $id ) {
			try {
				$done += (int) $anonymiser->anonymise( (int) $id, 'retention' );
			} catch ( RuntimeException $e ) {
				do_action( 'ishot_booking_erasure_failed', (int) $id, $e );
			}
		}
		if ( $done > 0 && self::BATCH === count( $ids ) && function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, array(), Queue::GROUP, true ); // more to do: continue soon
		}
		return $done;
	}

	private function due( string $cutoff_utc ): string {
		return $this->db->prepare( 'SELECT id FROM ' . Schema::bookings() . " WHERE anonymised_at IS NULL AND end_utc < %s AND kind = 'booking' ORDER BY id LIMIT %d", $cutoff_utc, self::BATCH ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
}
