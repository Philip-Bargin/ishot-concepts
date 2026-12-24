<?php
/**
 * Child process for HoldSweepConcurrencyTest: its own WordPress boot and MySQL connection.
 *
 * Usage: php lapsed-holds.php <mode> <start-at-unix-float> <n>
 *   seed   empty the tables, add <n> lapsed holds far from the slot under test, and one on it; print "ready"
 *   sweep  the scheduled sweep; print "swept:<n>"
 *   book   ask for the slot as a client; print "created", "conflict" or "busy"
 *   read   read that day's availability; print "read:<milliseconds>"
 *   audit  print JSON: what is stored, and anything inconsistent
 */

[ , $mode, $start_at, $n ] = array_pad( $argv, 4, '0' );

define( 'WP_USE_THEMES', false );
require '/var/www/html/wp-load.php';
require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

use IShot\Booking\Application\BookingRequests;
use IShot\Booking\Application\HoldExpiry;
use IShot\Booking\Catalog\Service;
use IShot\Booking\Persistence\BookingRepository;
use IShot\Booking\Persistence\CalendarBusy;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Settings;

global $wpdb;
// phpcs:disable WordPress.DB.PreparedSQL -- table names and integers only.
$bookings = Schema::bookings();
$locks    = Schema::locks();
$events   = Schema::events();
$outbox   = Schema::notifications();
$utc      = new DateTimeZone( 'UTC' );
$now      = new DateTimeImmutable( '2026-12-01 12:00', $utc );
$slot     = new DateTimeImmutable( '2026-12-14 10:00', $utc ); // a Monday
$repo     = new BookingRepository( $wpdb, 30 );
$service  = new Service( 1, 'Portrait session', 60, 0, 30, 0.0, 0.0, true );
$requests = new BookingRequests( $repo, Settings::policy(), 48 );

if ( 'seed' === $mode ) {
	Schema::install();
	foreach ( Schema::tables() as $table ) {
		$wpdb->query( "TRUNCATE TABLE {$table}" );
	}
	delete_option( 'ishot_booking_settings' );
	update_option( 'timezone_string', 'Africa/Monrovia' ); // UTC+0
	$rows  = array( "(1, 'requested', '2026-12-14 10:00:00', '2026-12-14 11:00:00', '2026-12-14 10:00:00', '2026-12-14 11:00:00', '2026-12-01 11:59:59', NOW(), NOW())" );
	$units = array( "(1, '2026-12-14 10:00:00', 1)", "(1, '2026-12-14 10:30:00', 1)" );
	for ( $i = 2; $i < (int) $n + 2; $i++ ) {
		$at      = gmdate( 'Y-m-d H:i:s', 1577836800 + $i * 3600 );
		$rows[]  = "({$i}, 'requested', '{$at}', '{$at}', '{$at}', '{$at}', '2026-12-01 11:00:00', NOW(), NOW())";
		$units[] = "(1, '{$at}', {$i})";
	}
	$wpdb->query( "INSERT INTO {$bookings} (id, status, start_utc, end_utc, block_start_utc, block_end_utc, hold_expires_at, created_at, updated_at) VALUES " . implode( ',', $rows ) );
	$wpdb->query( "INSERT INTO {$locks} (resource_id, unit_start_utc, booking_id) VALUES " . implode( ',', $units ) );
	echo 'ready';
	exit;
}

if ( 'audit' === $mode ) {
	echo wp_json_encode(
		array(
			'live_on_slot'  => (int) $wpdb->get_var( "SELECT COUNT(DISTINCT booking_id) FROM {$locks} WHERE unit_start_utc >= '2026-12-14'" ),
			'slot_units'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$locks} WHERE unit_start_utc >= '2026-12-14'" ),
			'new_bookings'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$bookings} WHERE client_email LIKE 'racer%'" ),
			'expired'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$bookings} WHERE status = 'expired'" ),
			'stale_locks'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$locks} l JOIN {$bookings} b ON b.id = l.booking_id WHERE b.status = 'expired'" ),
			'lost_locks'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$bookings} b LEFT JOIN {$locks} l ON l.booking_id = b.id WHERE b.status = 'requested' AND l.booking_id IS NULL" ),
			'expiry_events' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$events} WHERE to_status = 'expired'" ),
			'expiry_emails' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$outbox} WHERE template LIKE 'hold_expired%'" ),
		)
	);
	exit;
}

while ( microtime( true ) < (float) $start_at ) {
	usleep( 200 );
}

if ( 'sweep' === $mode ) {
	add_filter( 'ishot_booking_sweep_seconds', static fn() => 300 ); // slow machines: finishing is under test, not the budget
	echo 'swept:' . ( new HoldExpiry( $repo ) )->run( $now );
} elseif ( 'read' === $mode ) {
	$from  = microtime( true );
	$times = $requests->startTimes( $service, '2026-12-14', $now );
	echo ( array() === $times ? 'empty:' : 'read:' ) . (int) round( 1000 * ( microtime( true ) - $from ) );
} elseif ( 'book' === $mode ) {
	try {
		$client = array(
			'name'     => 'Racer',
			'email'    => 'racer' . getmypid() . '@example.com',
			'phone'    => '',
			'location' => '',
			'notes'    => '',
		);
		echo $requests->submit( $service, $slot, $client, null, $now )->kind; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	} catch ( CalendarBusy $e ) {
		echo 'busy';
	}
}
