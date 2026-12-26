<?php
/**
 * DEV ONLY. Makes (or, with the argument `remove`, deletes) a client account with one booking in each status and a day
 * without a free time, to look at the booking screens with the site's own API.
 *
 *   wp-env run cli wp eval-file wp-content/ishot-dev/booking-fixtures-dev.php
 *   wp-env run cli wp user update ishot-booking-fixture --user_pass=CHOOSE-ONE     # then sign in at /account/
 *   wp-env run cli wp eval-file wp-content/ishot-dev/booking-fixtures-dev.php remove
 *
 * Needs a published service that can be booked online. Every guard lives in IShot\Booking\Dev\DevGuard and is checked here
 * and again in BookingScreenFixtures. Otherwise it prints the reason and exits 1 having changed nothing.
 */

require_once __DIR__ . '/lib/guard.php';
ishot_dev_guard_or_exit();

use IShot\Booking\Dev\BookingScreenFixtures;

$ishot_args = array_values( array_map( 'strval', (array) ( $args ?? array() ) ) );
if ( ! in_array( $ishot_args, array( array(), array( 'remove' ) ), true ) ) {
	fwrite( STDERR, "Refused, nothing changed: the only argument is `remove`.\n" );
	exit( 1 );
}
$ishot_result = array() === $ishot_args ? BookingScreenFixtures::run() : BookingScreenFixtures::remove();
if ( ! $ishot_result['ok'] ) {
	fwrite( STDERR, 'Refused, nothing changed: ' . $ishot_result['reason'] . "\n" );
	exit( 1 );
}
if ( array( 'remove' ) === $ishot_args ) {
	echo 'Bookings deleted: ', $ishot_result['bookings'], '; account deleted: ', $ishot_result['user'] ? 'yes' : 'no', PHP_EOL;
	return;
}
foreach ( $ishot_result['bookings'] as $ishot_label => $ishot_id ) {
	echo $ishot_label, ': #', $ishot_id, PHP_EOL;
}
echo 'Day without a free time: ', $ishot_result['full_day'], PHP_EOL, 'Account: ', BookingScreenFixtures::LOGIN, PHP_EOL;
