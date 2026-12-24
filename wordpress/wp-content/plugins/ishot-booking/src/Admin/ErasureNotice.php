<?php
namespace IShot\Booking\Admin;

use IShot\Booking\Persistence\Schema;

/**
 * Tells administrators that personal data could not be erased. WordPress's own erasure screen shows
 * only "An error occurred…" and the daily retention job has no screen at all. Keeps booking numbers
 * and times, never client details.
 */
final class ErasureNotice {

	public const OPTION = 'ishot_booking_erasure_failures';

	/** A failure that names no booking (id 0) cannot be checked again, so it is shown for this long. */
	private const GENERAL_FOR = 2 * DAY_IN_SECONDS;

	private const KEEP = 50;

	public static function register(): void {
		add_action( 'ishot_booking_erasure_failed', array( self::class, 'record' ), 10, 2 );
		add_action( 'admin_notices', array( self::class, 'show' ) );
	}

	/** @param int $booking_id 0 when the failure was not about one booking. */
	public static function record( int $booking_id, ?\Throwable $why = null ): void {
		$where = 0 === $booking_id ? 'before or after the bookings; some data may already be gone' : "booking {$booking_id}; it is unchanged";
		// The kind of error only: a database message can quote the client's data.
		$cause = null === $why ? 'unknown' : implode( ' < ', array_map( 'get_class', array_filter( array( $why, $why->getPrevious() ) ) ) );
		error_log( "iShot Booking: personal data could not be erased ({$where}). Cause: {$cause}. Run the erasure again." ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- operational; also survives a database that is down.
		$failures = array( $booking_id => time() ) + self::failures();
		update_option( self::OPTION, array_slice( $failures, 0, self::KEEP, true ), false );
	}

	public static function show(): void {
		if ( ! current_user_can( 'erase_others_personal_data' ) || array() === self::failures() ) {
			return;
		}
		$failures = self::stillOpen( self::failures() );
		if ( array() === $failures ) {
			delete_option( self::OPTION );
			return;
		}
		$bookings = array_filter( array_keys( $failures ) );
		$text     = array() === $bookings
			? __( 'Some client data could not be erased because of a database problem.', 'ishot-booking' )
			/* translators: %s: comma-separated booking numbers, e.g. #12, #15 */
			: sprintf( __( 'Client data could not be erased from these bookings because of a database problem: %s.', 'ishot-booking' ), '#' . implode( ', #', $bookings ) );
		printf(
			'<div class="notice notice-error"><p>%s %s</p></div>',
			esc_html( $text ),
			esc_html__( 'If someone asked for this, run their request again under Tools → Erase Personal Data. The daily clean-up tries again by itself.', 'ishot-booking' )
		);
	}

	/** @return array<int, int> Booking id => when it failed. */
	private static function failures(): array {
		return (array) get_option( self::OPTION, array() );
	}

	/**
	 * @param array<int, int> $failures
	 * @return array<int, int> Without the bookings that have been anonymised since.
	 */
	private static function stillOpen( array $failures ): array {
		global $wpdb;
		$ids  = array_map( 'intval', array_keys( $failures ) );
		$done = $wpdb->get_col( 'SELECT id FROM ' . Schema::bookings() . ' WHERE anonymised_at IS NOT NULL AND id IN (' . implode( ',', $ids ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integers.
		return array_filter(
			array_diff_key( $failures, array_flip( $done ) ),
			static fn( int $at, int $id ): bool => $id > 0 || $at > time() - self::GENERAL_FOR,
			ARRAY_FILTER_USE_BOTH
		);
	}
}
