<?php
namespace IShot\Booking\Rest;

use Closure;
use IShot\Booking\Persistence\ReadFailed;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The REST answer to CalendarBusy: every attempt lost a database deadlock while the time was
 * still free, so nothing changed and the same request (same Idempotency-Key) can simply be sent
 * again. A response rather than a WP_Error so it can carry Retry-After (WordPress drops headers
 * from WP_Error); the body has the same {code, message, data} shape as every other REST error.
 * Never includes the database's own error text.
 */
final class BusyError {

	/** Seconds a client should wait before sending the request again. */
	public const RETRY_AFTER = 2;

	/** For ReadFailed: the booking may well be there, so never "not found". Same code: nothing changed, ask again. */
	public static function unreadable(): WP_REST_Response {
		return self::create( __( 'We could not look that up just now. Nothing was changed. Please try again in a moment.', 'ishot-booking' ) );
	}

	/**
	 * Wraps a route's callback, so that a booking it could not read is answered with unreadable().
	 * A callback that has already saved something must catch ReadFailed itself (see UnconfirmedError).
	 *
	 * @param callable(WP_REST_Request): (WP_REST_Response|WP_Error) $callback
	 */
	public static function guard( callable $callback ): Closure {
		return static function ( WP_REST_Request $request ) use ( $callback ): WP_REST_Response|WP_Error {
			try {
				return $callback( $request );
			} catch ( ReadFailed $e ) {
				return self::unreadable();
			}
		};
	}

	public static function create( ?string $message = null ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'code'    => 'ishot_busy',
				'message' => $message ?? __( 'The calendar is busy right now. Nothing was changed. Please try again in a moment.', 'ishot-booking' ),
				'data'    => array(
					'status'      => 503,
					'retry_after' => self::RETRY_AFTER,
				),
			),
			503,
			array( 'Retry-After' => (string) self::RETRY_AFTER )
		);
	}
}
