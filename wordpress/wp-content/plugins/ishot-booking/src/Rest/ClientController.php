<?php
namespace IShot\Booking\Rest;

use DateTimeImmutable;
use IShot\Booking\Application\ChangeRefused;
use IShot\Booking\Application\ClientBookings;
use IShot\Booking\Frontend\BookingIcs;
use IShot\Booking\Frontend\ManageUrl;
use IShot\Booking\Persistence\ReadFailed;
use WP_Error;
use WP_HTTP_Response;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The client's manage-booking link: GET and PATCH /manage, with the token in the X-Ishot-Manage-Token header.
 * The token is the credential, so no route takes it in a URL, which would put it in access logs. Unknown tokens get 404 so a guess reveals nothing, and
 * every request counts against a per-address limit to make guessing pointless.
 */
final class ClientController {

	public function register(): void {
		$change_args = ClientChange::args();

		register_rest_route(
			PublicController::NAMESPACE,
			'/manage',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => BusyError::guard( array( $this, 'show' ) ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => BusyError::guard( array( $this, 'change' ) ),
					'permission_callback' => '__return_true',
					'args'                => $change_args,
				),
			)
		);

		register_rest_route(
			PublicController::NAMESPACE,
			BookingIcs::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => BusyError::guard( array( $this, 'calendar' ) ),
				'permission_callback' => '__return_true',
			)
		);

		foreach ( array(
			'/manage/availability'       => ClientChange::dayArgs(),
			'/manage/availability/month' => ClientChange::monthArgs(),
		) as $route => $args ) {
			register_rest_route(
				PublicController::NAMESPACE,
				$route,
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => BusyError::guard( array( $this, 'times' ) ),
					'permission_callback' => '__return_true',
					'args'                => $args,
				)
			);
		}
	}

	/** The token from the header, never from the URL; '' without one. */
	private static function token( WP_REST_Request $request ): string {
		return ManageUrl::tokenFromHeader( $request->get_header( 'x_ishot_manage_token' ) );
	}

	private static function limited(): ?WP_Error {
		$limiter = new RateLimiter( 'manage', (int) apply_filters( 'ishot_booking_manage_rate_limit', 30 ), 10 * MINUTE_IN_SECONDS );
		return $limiter->hit() ? null : RateLimiter::error();
	}

	private static function notFound(): WP_Error {
		return new WP_Error( 'ishot_not_found', __( 'We could not find that booking. The link may have expired.', 'ishot-booking' ), array( 'status' => 404 ) );
	}

	/**
	 * No cache may keep an answer about a booking, refusals included: everybody's link asks at the same address, and the token
	 * is only in a header.
	 */
	public static function neverStored( WP_HTTP_Response $response, WP_REST_Server $server, WP_REST_Request $request ): WP_HTTP_Response {
		if ( 1 === preg_match( '#^/' . PublicController::NAMESPACE . '/(?:manage|bookings|me)(?:/|$)#i', $request->get_route() ) ) {
			$response->header( 'Cache-Control', 'no-store, private' );
		}
		return $response;
	}

	/** @param array<string, mixed>|null $row Null: unknown, or no longer reachable. */
	private static function respond( ?array $row, ClientBookings $bookings, DateTimeImmutable $now ): WP_REST_Response|WP_Error {
		if ( null === $row ) {
			return self::notFound();
		}
		$response = new WP_REST_Response( ClientBookingPresenter::present( $row, $bookings, $now ) );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'X-Robots-Tag', 'noindex' );
		return $response;
	}

	/** The booking as a calendar file. CalendarFeed::serveRaw() sends it as it is; errors stay JSON. */
	public function calendar( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::limited();
		if ( null !== $limited ) {
			return $limited;
		}
		$now = new DateTimeImmutable( 'now' );
		$row = ClientBookings::fromSettings()->find( self::token( $request ), $now );
		if ( null === $row ) {
			return self::notFound();
		}
		$file = BookingIcs::file( $row, $now );
		if ( null === $file ) {
			return new WP_Error( 'ishot_' . ChangeRefused::NOT_CHANGEABLE, __( 'This booking no longer holds a time.', 'ishot-booking' ), array( 'status' => 422 ) );
		}
		$response = new WP_REST_Response( $file );
		$response->header( 'Content-Type', 'text/calendar; charset=utf-8' );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'X-Robots-Tag', 'noindex' );
		return $response;
	}

	/** Where the booking can move to; see ClientChange::times(). */
	public function times( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = PublicController::readsLimited();
		if ( null !== $limited ) {
			return $limited;
		}
		$now      = new DateTimeImmutable( 'now' );
		$bookings = ClientBookings::fromSettings();
		$row      = $bookings->find( self::token( $request ), $now );
		return null === $row ? self::notFound() : ClientChange::times( $bookings, $row, $request, $now );
	}

	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::limited();
		if ( null !== $limited ) {
			return $limited;
		}
		$now      = new DateTimeImmutable( 'now' );
		$bookings = ClientBookings::fromSettings();
		return self::respond( $bookings->find( self::token( $request ), $now ), $bookings, $now );
	}

	public function change( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::limited();
		if ( null !== $limited ) {
			return $limited;
		}
		$now      = new DateTimeImmutable( 'now' );
		$bookings = ClientBookings::fromSettings();
		$row      = $bookings->find( self::token( $request ), $now );
		if ( null === $row ) {
			return self::notFound();
		}
		$refused = ClientChange::apply( $bookings, $row, $request, $now );
		if ( null !== $refused ) {
			return $refused;
		}
		try { // the change is saved: never "not found", nor "nothing was changed"
			$row = $bookings->find( self::token( $request ), $now );
			return null === $row ? UnconfirmedError::create() : self::respond( $row, $bookings, $now );
		} catch ( ReadFailed $e ) {
			return UnconfirmedError::create();
		}
	}
}
