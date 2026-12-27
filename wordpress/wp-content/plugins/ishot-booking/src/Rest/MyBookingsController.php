<?php
namespace IShot\Booking\Rest;

use DateTimeImmutable;
use IShot\Booking\Accounts\ClientAccounts;
use IShot\Booking\Application\ClientBookings;
use IShot\Booking\Persistence\ReadFailed;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The signed-in client's own bookings ("My bookings"): GET /me/bookings lists them, GET and
 * PATCH /me/bookings/{id} open and change one under the same rules as the emailed link, and
 * GET /me/bookings/{id}/availability[/month] says where it can move to.
 *
 * Only accounts with read_own_ishot_bookings (the client role) may call them, and every query is
 * scoped to the caller: there is no parameter that names another user. Somebody else's booking
 * is a 404, the same as one that does not exist.
 */
final class MyBookingsController {

	public const MAX_PER_PAGE = 50;

	public function register(): void {
		register_rest_route(
			PublicController::NAMESPACE,
			'/me/bookings',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => BusyError::guard( array( $this, 'index' ) ),
				'permission_callback' => array( self::class, 'canRead' ),
				'args'                => array(
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => self::MAX_PER_PAGE,
						'default' => 10,
					),
					'when'     => array(
						'type'    => 'string',
						'enum'    => array( 'all', 'upcoming', 'past' ),
						'default' => 'all',
					),
				),
			)
		);

		register_rest_route(
			PublicController::NAMESPACE,
			'/me/bookings/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => BusyError::guard( array( $this, 'show' ) ),
					'permission_callback' => array( self::class, 'canRead' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => BusyError::guard( array( $this, 'change' ) ),
					'permission_callback' => array( self::class, 'canRead' ),
					'args'                => ClientChange::args(),
				),
			)
		);

		foreach ( array(
			'availability'       => ClientChange::dayArgs(),
			'availability/month' => ClientChange::monthArgs(),
		) as $route => $args ) {
			register_rest_route(
				PublicController::NAMESPACE,
				'/me/bookings/(?P<id>\d+)/' . $route,
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => BusyError::guard( array( $this, 'times' ) ),
					'permission_callback' => array( self::class, 'canRead' ),
					'args'                => $args,
				)
			);
		}
	}

	public static function canRead(): bool|WP_Error {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Sign in to see your bookings.', 'ishot-booking' ), array( 'status' => 401 ) );
		}
		return current_user_can( 'read_own_ishot_bookings' )
			? true
			: new WP_Error( 'rest_forbidden', __( 'This account has no client bookings.', 'ishot-booking' ), array( 'status' => 403 ) );
	}

	public function index( WP_REST_Request $request ): WP_REST_Response {
		$user_id  = get_current_user_id();
		$per_page = (int) $request['per_page'];
		$now      = new DateTimeImmutable( 'now' );
		$bookings = ClientBookings::fromSettings();
		$result   = $bookings->listOwned( $user_id, ClientAccounts::verifiedEmail( $user_id ), (string) $request['when'], $per_page, (int) $request['page'], $now );

		$response = self::response( array_map( static fn( array $row ): array => self::item( $row, $bookings, $now ), $result['rows'] ) );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $result['total'] / $per_page ) );
		return $response;
	}

	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::limited();
		if ( null !== $limited ) {
			return $limited;
		}
		$now      = new DateTimeImmutable( 'now' );
		$bookings = ClientBookings::fromSettings();
		$row      = self::owned( $request, $bookings, $now );
		return null === $row ? self::notFound() : self::response( self::item( $row, $bookings, $now ) );
	}

	public function change( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::limited();
		if ( null !== $limited ) {
			return $limited;
		}
		$now      = new DateTimeImmutable( 'now' );
		$bookings = ClientBookings::fromSettings();
		$row      = self::owned( $request, $bookings, $now );
		if ( null === $row ) {
			return self::notFound();
		}
		$refused = ClientChange::apply( $bookings, $row, $request, $now );
		if ( null !== $refused ) {
			return $refused;
		}
		try { // the change is saved: never "not found", nor "nothing was changed"
			$row = self::owned( $request, $bookings, $now );
			return null === $row ? UnconfirmedError::create() : self::response( self::item( $row, $bookings, $now ) );
		} catch ( ReadFailed $e ) {
			return UnconfirmedError::create();
		}
	}

	/** Where the booking can move to; see ClientChange::times(). */
	public function times( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = PublicController::readsLimited();
		if ( null !== $limited ) {
			return $limited;
		}
		$now      = new DateTimeImmutable( 'now' );
		$bookings = ClientBookings::fromSettings();
		$row      = self::owned( $request, $bookings, $now );
		return null === $row ? self::notFound() : ClientChange::times( $bookings, $row, $request, $now );
	}

	/** @return array<string, mixed>|null The booking in the URL, when it is the caller's. */
	private static function owned( WP_REST_Request $request, ClientBookings $bookings, DateTimeImmutable $now ): ?array {
		$user_id = get_current_user_id();
		// Only the URL names the booking: $request['id'] would prefer an "id" sent in the body or query string.
		return $bookings->findOwned( (int) $request->get_url_params()['id'], $user_id, ClientAccounts::verifiedEmail( $user_id ), $now );
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private static function item( array $row, ClientBookings $bookings, DateTimeImmutable $now ): array {
		return array( 'id' => (int) $row['id'] ) + ClientBookingPresenter::present( $row, $bookings, $now );
	}

	/** @param array<mixed> $data */
	private static function response( array $data ): WP_REST_Response {
		$response = new WP_REST_Response( $data );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/** Per account, not per address: clients behind one mobile-carrier address would share it. */
	private static function limited(): ?WP_Error {
		$limiter = new RateLimiter( 'my_booking', (int) apply_filters( 'ishot_booking_my_booking_rate_limit', 30 ), 10 * MINUTE_IN_SECONDS );
		return $limiter->hit( 'user:' . get_current_user_id() ) ? null : RateLimiter::error();
	}

	private static function notFound(): WP_Error {
		return new WP_Error( 'ishot_not_found', __( 'We could not find that booking.', 'ishot-booking' ), array( 'status' => 404 ) );
	}
}
