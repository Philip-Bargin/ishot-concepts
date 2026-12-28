<?php
namespace IShot\Booking\Rest;

use DateTimeImmutable;
use IShot\Booking\Application\ChangeRefused;
use IShot\Booking\Application\ClientBookings;
use IShot\Booking\Application\RequestOutcome;
use IShot\Booking\Persistence\CalendarBusy;
use IShot\Booking\Persistence\DbError;
use IShot\Booking\Persistence\ReadFailed;
use IShot\Booking\Persistence\StaleBooking;
use RuntimeException;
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

	/** @return array<string, array<string, mixed>> Route arguments of the times of one day. */
	public static function dayArgs(): array {
		return array(
			'date' => array(
				'type'     => 'string',
				'pattern'  => Format::DATE_PATTERN,
				'required' => true,
			),
		);
	}

	/** @return array<string, array<string, mixed>> Route arguments of the open days of a month. */
	public static function monthArgs(): array {
		return array(
			'month' => array(
				'type'     => 'string',
				'pattern'  => Format::MONTH_PATTERN,
				'required' => true,
			),
		);
	}

	/**
	 * Where the booking can move to: the answers of GET /availability and /availability/month, but by the booking's own
	 * length and buffers. The route ends in /month, with monthArgs(), or has dayArgs().
	 *
	 * @param array<string, mixed> $row
	 */
	public static function times( ClientBookings $bookings, array $row, WP_REST_Request $request, DateTimeImmutable $now ): WP_REST_Response|WP_Error {
		try {
			if ( str_ends_with( $request->get_route(), '/month' ) ) { // Only its own argument has been checked.
				$month = (string) $request['month'];
				$data  = array( 'month' => $month ) + $bookings->openDays( $row, $month, $now );
			} else {
				$date = (string) $request['date'];
				if ( null === Format::localDateTime( "{$date}T00:00" ) ) {
					return new WP_Error( 'rest_invalid_param', __( 'Invalid date.', 'ishot-booking' ), array( 'status' => 400 ) );
				}
				$data = array(
					'date'  => $date,
					'times' => $bookings->startTimes( $row, $date, $now ),
				);
			}
		} catch ( ChangeRefused $e ) {
			return self::refusal( $e );
		}
		$response = new WP_REST_Response( $data );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	private static function refusal( ChangeRefused $e ): WP_Error {
		return new WP_Error( 'ishot_' . $e->reason, $e->getMessage(), array( 'status' => 422 ) );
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
			return self::refusal( $e );
		} catch ( StaleBooking $e ) {
			return new WP_Error( 'ishot_stale', __( 'This booking was just updated. Reload the page and try again.', 'ishot-booking' ), array( 'status' => 409 ) );
		} catch ( CalendarBusy $e ) {
			return BusyError::create();
		} catch ( ReadFailed $e ) {
			return BusyError::unreadable();
		} catch ( RuntimeException $e ) {
			DbError::log( 'a booking change failed', $e );
			return UnconfirmedError::notKnown(); // any other database failure: COMMIT itself may have been the one
		}
	}
}
