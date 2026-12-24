<?php
namespace IShot\Booking\Rest;

use DateTimeImmutable;
use IShot\Booking\Application\BookingRequests;
use IShot\Booking\Application\ChangeRefused;
use IShot\Booking\Application\ClientBookings;
use IShot\Booking\Application\RequestOutcome;
use IShot\Booking\Persistence\BookingRepository;
use IShot\Booking\Persistence\CalendarBusy;
use IShot\Booking\Persistence\StaleBooking;
use IShot\Booking\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * A client's cancel or reschedule, whichever way they reached the booking: the emailed link
 * (ClientController) or My bookings (MyBookingsController). The caller has already established
 * that the booking is theirs; everything after that is the same and lives here.
 */
final class ClientChange {

	/** @return array<string, array<string, mixed>> Route arguments of both PATCH routes. */
	public static function args(): array {
		return array(
			'action' => array(
				'type'     => 'string',
				'enum'     => array( 'cancel', 'reschedule' ),
				'required' => true,
			),
			'start'  => array(
				'description' => 'New studio-local start for a reschedule, YYYY-MM-DDTHH:MM.',
				'type'        => 'string',
				'pattern'     => Format::DATETIME_PATTERN,
			),
		);
	}

	public static function bookings(): ClientBookings {
		global $wpdb;
		$repo   = new BookingRepository( $wpdb, Settings::int( 'granularity_minutes' ) );
		$policy = Settings::policy();
		return new ClientBookings(
			$repo,
			new BookingRequests( $repo, $policy, Settings::int( 'hold_hours' ) ),
			$policy,
			Settings::int( 'cancel_cutoff_hours' )
		);
	}

	/**
	 * @param array<string, mixed> $row The booking as read at the start of this request.
	 * @return WP_REST_Response|WP_Error|null The answer when nothing was changed; null when it was.
	 */
	public static function apply( ClientBookings $bookings, array $row, WP_REST_Request $request, DateTimeImmutable $now ): WP_REST_Response|WP_Error|null {
		try {
			if ( 'cancel' === $request['action'] ) {
				$bookings->cancel( $row, $now );
				return null;
			}
			$start = Format::localDateTime( (string) $request['start'] );
			if ( null === $start ) {
				return new WP_Error( 'rest_invalid_param', __( 'Choose a new time.', 'ishot-booking' ), array( 'status' => 400 ) );
			}
			$outcome = $bookings->reschedule( $row, $start, $now );
			if ( RequestOutcome::REJECTED === $outcome->kind ) {
				return new WP_Error( 'ishot_' . $outcome->violation->value, $outcome->violation->message(), array( 'status' => 422 ) );
			}
			if ( RequestOutcome::CONFLICT === $outcome->kind ) {
				return new WP_Error(
					'ishot_slot_taken',
					__( 'That time has just been booked. Here are the nearest free times.', 'ishot-booking' ),
					array(
						'status'       => 409,
						'alternatives' => array_map( array( Format::class, 'iso' ), $outcome->alternatives ),
					)
				);
			}
			return null;
		} catch ( ChangeRefused $e ) {
			return new WP_Error( 'ishot_' . $e->reason, $e->getMessage(), array( 'status' => 422 ) );
		} catch ( StaleBooking $e ) {
			return new WP_Error( 'ishot_stale', __( 'This booking was just updated. Reload the page and try again.', 'ishot-booking' ), array( 'status' => 409 ) );
		} catch ( CalendarBusy $e ) {
			return BusyError::create();
		}
	}
}
