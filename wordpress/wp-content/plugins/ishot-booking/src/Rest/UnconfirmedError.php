<?php
namespace IShot\Booking\Rest;

use WP_REST_Response;

/**
 * The REST answer when a booking or a change is, or may be, saved but cannot be read back. Unlike
 * BusyError it never says that nothing changed. Same shape and Retry-After as BusyError.
 */
final class UnconfirmedError {

	/** For staff: a second try could clash with their own change. */
	public static function forStaff(): WP_REST_Response {
		return self::create( __( 'We cannot tell whether the change was saved. Check the booking or the calendar before you try again.', 'ishot-booking' ) );
	}

	/**
	 * For a client's change that may or may not be saved. Another code than create()'s: on a change that one says that it was
	 * saved, and the pages tell people so (blocks/shared/manage-panel.js, my-bookings). This one they take as "not known".
	 */
	public static function notKnown(): WP_REST_Response {
		return self::create( null, 'ishot_unknown' );
	}

	public static function create( ?string $message = null, string $code = 'ishot_unconfirmed' ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'code'    => $code,
				'message' => $message ?? __( 'We could not check your booking just now. It may already be saved. Please try again.', 'ishot-booking' ),
				'data'    => array(
					'status'      => 503,
					'retry_after' => BusyError::RETRY_AFTER,
				),
			),
			503,
			array( 'Retry-After' => (string) BusyError::RETRY_AFTER )
		);
	}
}
