<?php
/**
 * Child process for ClientRaceTest: its own WordPress boot and MySQL connection, calling the REST routes.
 *
 * Usage: php client-race.php <mode> <start-at-unix-float> [args]
 *   seed <n>                    empty the tables, make a client with <n> bookings on different days; print JSON
 *   move <user> <id> <start>    PATCH /me/bookings/<id> as that client; print "<http status>[ <code>]"
 *   contact [message]           POST /contact with one shared Idempotency-Key; print the same
 *   audit                       print JSON: each booking's start, version, locked units and moves
 *   enquiries                   print how many enquiries are stored
 */

[ , $mode, $start_at, $a, $b, $c ] = array_pad( $argv, 6, '' );

define( 'WP_USE_THEMES', false );
require '/var/www/html/wp-load.php';
require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php'; // works whether or not the plugin is activated

use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Domain\TimeRange;
use IShot\Booking\Persistence\BookingRepository;
use IShot\Booking\Persistence\NewBooking;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Rest\ContactController;
use IShot\Booking\Rest\MyBookingsController;
use IShot\Booking\Roles;

global $wpdb;
// phpcs:disable WordPress.DB.PreparedSQL -- table names and integers only.

if ( 'seed' === $mode ) {
	Schema::install();
	Roles::install();
	foreach ( Schema::tables() as $table ) {
		$wpdb->query( "TRUNCATE TABLE {$table}" );
	}
	delete_option( 'ishot_booking_settings' );
	update_option( 'timezone_string', 'Africa/Monrovia' ); // UTC+0
	$user   = wp_insert_user( array( 'user_login' => uniqid( 'racer' ), 'user_pass' => wp_generate_password(), 'user_email' => uniqid( 'racer' ) . '@example.com', 'role' => 'ishot_client' ) );
	$monday = ( new DateTimeImmutable( 'today', new DateTimeZone( 'UTC' ) ) )->modify( '+7 days' )->modify( 'next monday' );
	$repo   = new BookingRepository( $wpdb, 30 );
	$ids    = array();
	for ( $i = 0; $i < (int) $a; $i++ ) {
		$start = $monday->modify( "+{$i} days" )->setTime( 9, 0 );
		$ids[] = $repo->create( new NewBooking( session: new TimeRange( $start, $start->modify( '+60 minutes' ) ), buffer_before_min: 0, buffer_after_min: 0, status: BookingStatus::Confirmed, client_name: 'Racer', client_email: 'racer@example.com', client_user_id: $user ) );
	}
	echo wp_json_encode( array( 'user' => $user, 'ids' => $ids, 'monday' => $monday->format( 'Y-m-d' ) ) );
	exit;
}

if ( 'audit' === $mode ) {
	$found = array();
	foreach ( $wpdb->get_results( 'SELECT id, start_utc, version FROM ' . Schema::bookings() ) as $row ) {
		$found[ $row->id ] = array(
			'start'   => $row->start_utc,
			'version' => (int) $row->version,
			'units'   => $wpdb->get_col( 'SELECT unit_start_utc FROM ' . Schema::locks() . " WHERE booking_id = {$row->id} ORDER BY 1" ),
			'moves'   => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::events() . " WHERE booking_id = {$row->id} AND action = 'rescheduled'" ),
		);
	}
	echo wp_json_encode( $found );
	exit;
}

if ( 'enquiries' === $mode ) {
	echo (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::enquiries() );
	exit;
}

add_action(
	'rest_api_init',
	static function (): void {
		( new MyBookingsController() )->register();
		( new ContactController() )->register();
	}
);
add_filter( 'ishot_booking_my_booking_rate_limit', static fn() => 1000 );
add_filter( 'ishot_booking_contact_rate_limit', static fn() => 1000 );

// Every child stops where its change begins (the booking already read) until the shared instant.
$barrier = static function ( string $query ) use ( $start_at ): string {
	if ( preg_match( '/^\s*START TRANSACTION/i', $query ) ) {
		while ( microtime( true ) < (float) $start_at ) {
			usleep( 200 );
		}
	}
	return $query;
};
add_filter( 'query', $barrier );

if ( 'move' === $mode ) {
	wp_set_current_user( (int) $a );
	$request = new WP_REST_Request( 'PATCH', "/ishot/v1/me/bookings/{$b}" );
	$body    = array( 'action' => 'reschedule', 'start' => $c );
} else {
	$request = new WP_REST_Request( 'POST', '/ishot/v1/contact' );
	$request->set_header( 'Idempotency-Key', 'one-form-sent-twice' );
	$body = array( 'name' => 'Ama', 'email' => 'ama@example.com', 'message' => '' !== $a ? $a : 'The same message, sent twice.', 'consent' => true );
}
$request->set_header( 'content-type', 'application/json' );
$request->set_body( wp_json_encode( $body ) );
$response = rest_get_server()->dispatch( $request );
echo trim( $response->get_status() . ' ' . ( $response->get_data()['code'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
