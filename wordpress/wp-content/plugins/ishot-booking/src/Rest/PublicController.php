<?php
namespace IShot\Booking\Rest;

use DateTimeImmutable;
use IShot\Booking\Accounts\ClientAccounts;
use IShot\Booking\Application\BookingRequests;
use IShot\Booking\Application\RequestOutcome;
use IShot\Booking\Catalog\Service;
use IShot\Booking\Catalog\ServiceCatalog;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Notifications\Renderer;
use IShot\Booking\Persistence\BookingRepository;
use IShot\Booking\Persistence\BookingUnconfirmed;
use IShot\Booking\Persistence\DbError;
use IShot\Booking\Persistence\CalendarBusy;
use IShot\Booking\Persistence\ReadFailed;
use IShot\Booking\Settings;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Public, unauthenticated routes used by the booking flow: services, availability and new
 * booking requests. Every write is rate-limited, honeypot-checked and policy-checked on the server.
 */
final class PublicController {

	public const NAMESPACE = 'ishot/v1';

	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/services',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'services' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/availability',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => BusyError::guard( array( $this, 'availability' ) ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'service' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'date'    => array(
						'type'     => 'string',
						'pattern'  => Format::DATE_PATTERN,
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/availability/month',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => BusyError::guard( array( $this, 'month' ) ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'service' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'month'   => array(
						'type'     => 'string',
						'pattern'  => Format::MONTH_PATTERN,
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/bookings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'service'        => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'start'          => array(
						'description' => 'Studio-local start, YYYY-MM-DDTHH:MM.',
						'type'        => 'string',
						'pattern'     => Format::DATETIME_PATTERN,
						'required'    => true,
					),
					'duration_min'   => array(
						'description' => 'The length the client chose, in minutes. Without it, the shortest session.',
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 1440,
					),
					'name'           => array(
						'type'              => 'string',
						'minLength'         => 1,
						'maxLength'         => 100,
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => 'rest_validate_request_arg', // a custom sanitizer otherwise skips schema checks.
					),
					'email'          => array(
						'type'      => 'string',
						'format'    => 'email',
						'maxLength' => 254,
						'required'  => true,
					),
					'phone'          => array(
						'type'              => 'string',
						'maxLength'         => 30,
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => 'rest_validate_request_arg', // a custom sanitizer otherwise skips schema checks.
					),
					'location'       => array(
						'type'              => 'string',
						'maxLength'         => 120,
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => 'rest_validate_request_arg', // a custom sanitizer otherwise skips schema checks.
					),
					'notes'          => array(
						'type'              => 'string',
						'maxLength'         => 2000,
						'default'           => '',
						'sanitize_callback' => 'sanitize_textarea_field',
						'validate_callback' => 'rest_validate_request_arg', // a custom sanitizer otherwise skips schema checks.
					),
					'consent'        => array(
						'description' => 'The client agreed to the privacy notice.',
						'type'        => 'boolean',
						'enum'        => array( true ),
						'required'    => true,
					),
					'create_account' => array(
						'description' => 'Guest asks for a client account (emailed a set-your-password link).',
						'type'        => 'boolean',
						'default'     => false,
					),
					// Honeypot: hidden from people, filled in by bots.
					'website'        => array(
						'type'      => 'string',
						'maxLength' => 500,
						'default'   => '',
					),
				),
			)
		);
	}

	private static function now(): DateTimeImmutable {
		return new DateTimeImmutable( 'now', wp_timezone() );
	}

	private static function unknownService(): WP_Error {
		return new WP_Error( 'ishot_unknown_service', __( 'That service is not available to book.', 'ishot-booking' ), array( 'status' => 422 ) );
	}

	public function services(): WP_REST_Response {
		return new WP_REST_Response( array_map( static fn( Service $s ) => $s->toPublic(), ServiceCatalog::allBookable() ) );
	}

	/** One allowance for every availability read: a person choosing a date uses days and times together. */
	public static function readsLimited(): ?WP_Error {
		$limiter = new RateLimiter( 'read', (int) apply_filters( 'ishot_booking_read_rate_limit', 120 ), 10 * MINUTE_IN_SECONDS );
		return $limiter->hit() ? null : RateLimiter::error();
	}

	/** The days of a month that still have a free start, for the calendar. Advisory, like availability(). */
	public function month( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::readsLimited();
		if ( null !== $limited ) {
			return $limited;
		}
		$service = ServiceCatalog::bookable( (int) $request['service'] );
		if ( null === $service ) {
			return self::unknownService();
		}

		$now      = self::now();
		$month    = (string) $request['month'];
		$requests = BookingRequests::fromSettings();
		$response = new WP_REST_Response(
			array( 'month' => $month ) + $requests->bookingWindow( $now ) + array( 'open' => $requests->openDays( $service, $month, $now ) )
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	public function availability( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::readsLimited();
		if ( null !== $limited ) {
			return $limited;
		}
		$service = ServiceCatalog::bookable( (int) $request['service'] );
		if ( null === $service ) {
			return self::unknownService();
		}
		$date = (string) $request['date'];
		if ( null === Format::localDateTime( "{$date}T00:00" ) ) {
			return new WP_Error( 'rest_invalid_param', __( 'Invalid date.', 'ishot-booking' ), array( 'status' => 400 ) );
		}

		$sessions            = BookingRequests::fromSettings()->sessions( $service, $date, self::now() );
		$sessions['longest'] = (object) $sessions['longest']; // Also an object in JSON when there is none.
		$response            = new WP_REST_Response( array( 'date' => $date ) + $sessions );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limiter = new RateLimiter( 'book', (int) apply_filters( 'ishot_booking_rate_limit', 10 ), 10 * MINUTE_IN_SECONDS );
		if ( ! $limiter->hit() ) {
			return RateLimiter::error();
		}

		if ( '' !== trim( (string) $request['website'] ) ) {
			// Looks accepted to the bot; nothing is stored or sent.
			return new WP_REST_Response( array( 'status' => 'received' ), 202 );
		}

		$key = $request->get_header( 'idempotency_key' );
		if ( null !== $key && ! preg_match( Format::IDEMPOTENCY_KEY, $key ) ) {
			return new WP_Error( 'rest_invalid_param', __( 'Invalid Idempotency-Key header.', 'ishot-booking' ), array( 'status' => 400 ) );
		}

		$start = Format::localDateTime( (string) $request['start'] );
		if ( null === $start ) {
			return new WP_Error( 'rest_invalid_param', __( 'Invalid start time.', 'ishot-booking' ), array( 'status' => 400 ) );
		}

		$requests = BookingRequests::fromSettings();
		try {
			$earlier = $requests->replay( $key );
		} catch ( BookingUnconfirmed $e ) {
			return UnconfirmedError::create();
		}
		if ( null !== $earlier ) {
			return $this->replayed( (int) $earlier->booking_id );
		}

		$service = ServiceCatalog::bookable( (int) $request['service'] );
		if ( null === $service ) {
			return self::unknownService();
		}
		if ( null !== $request['duration_min'] ) {
			$service = $service->lasting( (int) $request['duration_min'], Settings::int( 'granularity_minutes' ), Settings::int( 'max_session_minutes' ) );
			if ( null === $service ) {
				return new WP_Error( 'ishot_invalid_length', __( 'That session length cannot be booked. Please choose your times again.', 'ishot-booking' ), array( 'status' => 422 ) );
			}
		}

		try {
			$refusal = self::tooMany( $requests, sanitize_email( (string) $request['email'] ) );
			if ( null !== $refusal ) {
				return $refusal;
			}
			$outcome = $requests->submit(
				$service,
				$start,
				array(
					'name'     => (string) $request['name'],
					'email'    => sanitize_email( (string) $request['email'] ),
					'phone'    => (string) $request['phone'],
					'location' => (string) $request['location'],
					'notes'    => (string) $request['notes'],
				),
				$key,
				self::now()
			);
		} catch ( CalendarBusy $e ) {
			return BusyError::create();
		} catch ( ReadFailed $e ) {
			return BusyError::unreadable();
		} catch ( RuntimeException $e ) {
			DbError::log( 'a booking change failed', $e );
			return UnconfirmedError::create(); // BookingUnconfirmed, or any other database failure: COMMIT itself may have been the one
		}

		if ( RequestOutcome::CREATED === $outcome->kind ) {
			self::daily()->hit( self::caller() );
		}
		return match ( $outcome->kind ) {
			RequestOutcome::REJECTED => new WP_Error( 'ishot_' . $outcome->violation->value, $outcome->violation->message(), array( 'status' => 422 ) ),
			RequestOutcome::CONFLICT => new WP_Error(
				'ishot_slot_taken',
				__( 'That time has just been booked. Here are the nearest free times.', 'ishot-booking' ),
				array(
					'status'       => 409,
					'alternatives' => array_map( array( Format::class, 'iso' ), $outcome->alternatives ),
				)
			),
			RequestOutcome::REPLAYED => $this->replayed( $outcome->booking_id ),
			default                  => new WP_REST_Response(
				( $this->summary( $outcome->booking_id ) ?? self::asRequested( $outcome->booking_id, $service, $start ) )
					+ array( 'token' => $outcome->token ) + $this->account( $outcome->booking_id, $request ),
				201
			),
		};
	}

	/**
	 * A request holds a time for days and needs no proof of the address, so one visitor must not be able to fill the
	 * calendar, or have the studio write to a stranger again and again. Asked only for a new request, never for a repeated one.
	 */
	private static function tooMany( BookingRequests $requests, string $email ): ?WP_Error {
		if ( $requests->openRequests( $email, self::now() ) >= (int) apply_filters( 'ishot_booking_open_requests_limit', 3 ) ) {
			return new WP_Error( 'ishot_too_many_open', __( 'We cannot take another request online for this email address right now.', 'ishot-booking' ), array( 'status' => 422 ) );
		}
		return self::daily()->allows( self::caller() ) ? null : new WP_Error( 'ishot_too_many_today', __( 'We cannot take more requests online from your connection today.', 'ishot-booking' ), array( 'status' => 422 ) );
	}

	/** Counts the bookings that were made, not the attempts: many people can share one address. */
	private static function daily(): RateLimiter {
		return new RateLimiter( 'book_day', (int) apply_filters( 'ishot_booking_daily_rate_limit', 30 ), DAY_IN_SECONDS );
	}

	private static function caller(): ?string {
		return is_user_logged_in() ? 'user:' . get_current_user_id() : null;
	}

	/**
	 * Links a new booking to a client: the signed-in client's own account, or (when a guest asks)
	 * a new account that becomes theirs once they set its password from the email.
	 *
	 * @return array{account?: string}
	 */
	private function account( int $booking_id, WP_REST_Request $request ): array {
		global $wpdb;
		$repo = new BookingRepository( $wpdb, Settings::int( 'granularity_minutes' ) );
		if ( is_user_logged_in() ) {
			// Only client accounts own bookings; staff booking on someone's behalf stay unlinked.
			if ( current_user_can( 'read_own_ishot_bookings' ) && $repo->linkToUser( $booking_id, get_current_user_id() ) ) {
				return array( 'account' => ClientAccounts::LINKED );
			}
			return array();
		}
		if ( true !== $request['create_account'] ) {
			return array();
		}
		$result = ClientAccounts::requestForBooking( (string) $request['email'], (string) $request['name'] );
		if ( null !== $result['user_id'] ) {
			$repo->linkToUser( $booking_id, $result['user_id'] );
		}
		return array( 'account' => $result['status'] );
	}

	/** The earlier booking is saved, so when it cannot be read the answer must not be "busy", which promises that nothing changed. */
	private function replayed( int $booking_id ): WP_REST_Response {
		$summary = $this->summary( $booking_id );
		return null === $summary ? UnconfirmedError::create() : new WP_REST_Response( $summary + array( 'replayed' => true ), 200 );
	}

	/**
	 * The summary of a booking saved a moment ago, from the request itself. For when it cannot be
	 * read back: the token in the answer exists nowhere else, so this must not fail.
	 *
	 * @return array<string, string|null>
	 */
	private static function asRequested( int $booking_id, Service $service, DateTimeImmutable $start ): array {
		return array(
			'reference'       => Renderer::reference( $booking_id ),
			'status'          => BookingStatus::Requested->value,
			'start'           => Format::iso( $start ),
			'end'             => Format::iso( $start->modify( "+{$service->duration_min} minutes" ) ),
			'hold_expires_at' => null, // not known without the row; the email has it
		);
	}

	/** @return array<string, string|null>|null Null when the booking could not be read. */
	private function summary( int $booking_id ): ?array {
		global $wpdb;
		try {
			$row = ( new BookingRepository( $wpdb, Settings::int( 'granularity_minutes' ) ) )->find( $booking_id );
		} catch ( ReadFailed $e ) {
			return null;
		}
		if ( null === $row ) {
			return null;
		}
		$row = BookingRequests::fromSettings()->current( $row, self::now() ); // a replayed request's hold may have lapsed
		return array(
			'reference'       => Renderer::reference( $booking_id ),
			'status'          => (string) $row['status'],
			'start'           => Format::iso( $row['start_utc'] ),
			'end'             => Format::iso( $row['end_utc'] ),
			'hold_expires_at' => Format::iso( $row['hold_expires_at'] ),
		);
	}
}
