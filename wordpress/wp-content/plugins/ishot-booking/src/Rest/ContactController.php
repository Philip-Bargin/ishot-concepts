<?php
namespace IShot\Booking\Rest;

use IShot\Booking\Contact\Enquiries;
use IShot\Booking\Contact\KeyReused;
use IShot\Booking\Persistence\DbError;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * POST /contact: the site's enquiry form (replaces Web3Forms, so no third-party form key is
 * published in the page). Validated by schema, consent required, honeypot, per-address rate
 * limit. The enquiry is stored, then delivered by Contact\Enquiries.
 */
final class ContactController {

	public function register(): void {
		$text = static fn( int $min, int $max, bool $required, string $sanitize = 'sanitize_text_field' ): array => array(
			'type'              => 'string',
			'minLength'         => $min,
			'maxLength'         => $max,
			'required'          => $required,
			'sanitize_callback' => $sanitize,
			// A custom sanitizer otherwise skips schema checks. The cleaned text is checked as well:
			// ten spaces are not a message. It may be longer than what was typed ("<" becomes "&lt;"),
			// which only matters for the short fields: their columns are exactly that long.
			'validate_callback' => static function ( $value, WP_REST_Request $request, string $param ) use ( $sanitize, $max ): bool|WP_Error {
				$valid = rest_validate_request_arg( $value, $request, $param );
				if ( true !== $valid ) {
					return $valid;
				}
				$cleaned = $sanitize( (string) $value );
				return rest_validate_request_arg( 'sanitize_textarea_field' === $sanitize ? mb_substr( $cleaned, 0, $max ) : $cleaned, $request, $param );
			},
		) + ( $required ? array() : array( 'default' => '' ) );

		register_rest_route(
			PublicController::NAMESPACE,
			'/contact',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'name'    => $text( 1, 100, true ),
					'email'   => array(
						'type'      => 'string',
						'format'    => 'email',
						'maxLength' => 254,
						'required'  => true,
					),
					'phone'   => $text( 0, 30, false ),
					'enquiry' => $text( 0, 100, false ),
					'date'    => array(
						'description'       => 'The day the person would like, YYYY-MM-DD, today or later in studio time.',
						'type'              => 'string',
						'default'           => '',
						'validate_callback' => static function ( $value ): bool|WP_Error {
							if ( '' === $value ) {
								return true;
							}
							if ( ! is_string( $value ) || null === Format::localDate( $value ) ) {
								return new WP_Error( 'rest_invalid_param', __( 'Enter a valid date.', 'ishot-booking' ) );
							}
							return true; // Whether it is past: create(), after the key.
						},
					),
					'message' => $text( 10, 2000, true, 'sanitize_textarea_field' ),
					'consent' => array(
						'description' => 'The person agreed to the privacy notice.',
						'type'        => 'boolean',
						'enum'        => array( true ),
						'required'    => true,
					),
					// Honeypot: hidden from people, filled in by bots.
					'website' => array(
						'type'      => 'string',
						'maxLength' => 500,
						'default'   => '',
					),
				),
			)
		);
	}

	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limiter = new RateLimiter( 'contact', (int) apply_filters( 'ishot_booking_contact_rate_limit', 5 ), 30 * MINUTE_IN_SECONDS );
		if ( ! $limiter->hit() ) {
			return new WP_Error( 'ishot_rate_limited', __( 'Too many messages. Please wait a little and try again, or email us directly.', 'ishot-booking' ), array( 'status' => 429 ) );
		}

		$accepted = new WP_REST_Response( array( 'status' => 'received' ), 202 );
		if ( '' !== trim( (string) $request['website'] ) ) {
			return $accepted; // looks accepted to the bot; nothing is stored or sent
		}

		$key = $request->get_header( 'idempotency_key' );
		if ( null !== $key && ! preg_match( Format::IDEMPOTENCY_KEY, $key ) ) {
			return new WP_Error( 'rest_invalid_param', __( 'Invalid Idempotency-Key header.', 'ishot-booking' ), array( 'status' => 400 ) );
		}

		// Not before the key is looked up: a message that was saved yesterday, with its answer lost, is sent again as it was.
		if ( '' !== $request['date'] && $request['date'] < wp_date( 'Y-m-d' ) && ! ( new Enquiries() )->has( $key ) ) {
			$late = __( 'Choose today or a later day.', 'ishot-booking' );
			return new WP_Error(
				'rest_invalid_param',
				$late,
				array(
					'status' => 400,
					'params' => array( 'date' => $late ),
				)
			);
		}

		try {
			( new Enquiries() )->store(
				array(
					'name'            => (string) $request['name'],
					'email'           => sanitize_email( (string) $request['email'] ),
					'phone'           => (string) $request['phone'],
					'enquiry_type'    => (string) $request['enquiry'],
					'message'         => (string) $request['message'],
					'preferred_date'  => '' === $request['date'] ? null : (string) $request['date'],
					'idempotency_key' => $key,
				)
			);
		} catch ( KeyReused $e ) {
			return new WP_Error( 'ishot_key_reused', __( 'Your message has changed since it was first sent. Please send it again.', 'ishot-booking' ), array( 'status' => 409 ) );
		} catch ( RuntimeException $e ) {
			$cause = DbError::describe( $e );
			error_log( "iShot Booking: an enquiry could not be saved. Cause: {$cause}. The person was asked to try again or to email the studio." ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- operational: the studio has no other sign of it.
			do_action( 'ishot_booking_enquiry_not_saved', $e );
			return new WP_Error( 'ishot_not_saved', __( 'We could not save your message. Please try again in a moment, or email us directly.', 'ishot-booking' ), array( 'status' => 503 ) );
		}
		return $accepted;
	}
}
