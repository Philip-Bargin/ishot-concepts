<?php
namespace IShot\Booking\Rest;

use DateTimeImmutable;
use IShot\Booking\Application\ChangeRefused;
use IShot\Booking\Application\ClientBookings;
use IShot\Booking\Frontend\BookingIcs;
use IShot\Booking\Frontend\ManageUrl;
use WP_Error;
use WP_HTTP_Response;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The client's manage-booking link: GET and PATCH /bookings/{token}.
 * The token is the credential. Unknown tokens get 404 so a guess reveals nothing, and
 * every request counts against a per-address limit to make guessing pointless.
 */
final class ClientController {

	public function register(): void {
		$change_args = ClientChange::args();

		// The standard route: the token travels in the X-Ishot-Manage-Token header, never in a URL
		// (see Frontend\ManageUrl).
		register_rest_route(
			PublicController::NAMESPACE,
			'/manage',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'change' ),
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
				'callback'            => array( $this, 'calendar' ),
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
					'callback'            => array( $this, 'times' ),
					'permission_callback' => '__return_true',
					'args'                => $args,
				)
			);
		}

		// Deprecated: the token in the path ends up in access logs. Kept for links and clients
		// made during testing; responses point to /manage.
		register_rest_route(
			PublicController::NAMESPACE,
			'/bookings/(?P<token>[0-9a-f]{64})',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'change' ),
					'permission_callback' => '__return_true',
					'args'                => $change_args,
				),
			)
		);
	}

	/** The token from the header (standard) or the path (deprecated route); '' if neither. */
	private static function token( WP_REST_Request $request ): string {
		// Only the deprecated route's path segment counts; a ?token= query string never does.
		$path = $request->get_url_params()['token'] ?? null;
		if ( null !== $path ) {
			return (string) $path;
		}
		return ManageUrl::tokenFromHeader( $request->get_header( 'x_ishot_manage_token' ) );
	}

	private static function withDeprecation( WP_REST_Response|WP_Error $response, WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( $response instanceof WP_REST_Response && isset( $request->get_url_params()['token'] ) ) {
			$response->header( 'Deprecation', 'true' );
			$response->header( 'Link', '<' . rest_url( PublicController::NAMESPACE . '/manage' ) . '>; rel="successor-version"' );
		}
		return $response;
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

	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::withDeprecation( $this->doShow( self::token( $request ) ), $request );
	}

	public function change( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::withDeprecation( $this->doChange( $request, self::token( $request ) ), $request );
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

	private function doShow( string $token ): WP_REST_Response|WP_Error {
		$limited = self::limited();
		if ( null !== $limited ) {
			return $limited;
		}
		$now      = new DateTimeImmutable( 'now' );
		$bookings = ClientBookings::fromSettings();
		return self::respond( $bookings->find( $token, $now ), $bookings, $now );
	}

	private function doChange( WP_REST_Request $request, string $token ): WP_REST_Response|WP_Error {
		$limited = self::limited();
		if ( null !== $limited ) {
			return $limited;
		}
		$now      = new DateTimeImmutable( 'now' );
		$bookings = ClientBookings::fromSettings();
		$row      = $bookings->find( $token, $now );
		if ( null === $row ) {
			return self::notFound();
		}
		$refused = ClientChange::apply( $bookings, $row, $request, $now );
		if ( null !== $refused ) {
			return $refused;
		}
		$row = $bookings->find( $token, $now );
		return null === $row ? UnconfirmedError::create() : self::respond( $row, $bookings, $now ); // the change is saved: never "not found"
	}
}
