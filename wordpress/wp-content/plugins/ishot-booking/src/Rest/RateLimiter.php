<?php
namespace IShot\Booking\Rest;

use WP_Error;

/**
 * Fixed-window request counter per caller, kept in transients (or the object cache). A window
 * starts at the caller's first request and ends window_seconds later, however many follow.
 *
 * The caller is the client address unless one is named (a signed-in client: many people share one
 * mobile-carrier address). Uses REMOTE_ADDR only; behind a trusted proxy, supply the real address through the
 * ishot_booking_client_ip filter rather than trusting X-Forwarded-For from anyone.
 */
final class RateLimiter {

	public function __construct(
		private readonly string $bucket,
		private readonly int $limit,
		private readonly int $window_seconds
	) {}

	/** The usual answer when hit() says no. */
	public static function error(): WP_Error {
		return new WP_Error( 'ishot_rate_limited', __( 'Too many requests. Please wait a few minutes and try again.', 'ishot-booking' ), array( 'status' => 429 ) );
	}

	/**
	 * Counts this request; false once the caller has used up their allowance for the window.
	 *
	 * @param string|null $caller Who is asking, e.g. 'user:12'; null for the client address.
	 * @param int|null    $now    Unix time; null for the clock.
	 */
	public function hit( ?string $caller = null, ?int $now = null ): bool {
		$now    ??= time();
		$caller ??= (string) apply_filters( 'ishot_booking_client_ip', $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- hashed, never output.
		$key      = 'ishot_rl_' . $this->bucket . '_' . md5( $caller );

		// The end is stored with the count: every save sets a new expiry, and that must not move it.
		$window = get_transient( $key );
		if ( ! is_array( $window ) || $now >= $window['ends'] ) {
			$window = array(
				'count' => 0,
				'ends'  => $now + $this->window_seconds,
			);
		}
		if ( $window['count'] >= $this->limit ) {
			return false;
		}
		++$window['count'];
		set_transient( $key, $window, $window['ends'] - $now );
		return true;
	}
}
