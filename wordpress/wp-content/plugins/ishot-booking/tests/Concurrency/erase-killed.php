<?php
/**
 * Child process for ErasureFailureTest: an erasure whose database connection the server really kills
 * just before the statement containing <marker>. Outside front-end pages WordPress then ends the
 * request (wp_die), so this needs its own process.
 *
 * Usage: php erase-killed.php <email> <marker>   (COMMIT: the booking's own, after its audit entry)
 * Prints "answered:<type>" only if the eraser got to answer.
 */

[ , $email, $marker ] = $argv;

define( 'WP_USE_THEMES', false );
require '/var/www/html/wp-load.php';
require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

global $wpdb;
$killer = mysqli_init();
[ $host, $port, $socket ] = $wpdb->parse_db_host( DB_HOST );
$killer->real_connect( $host, DB_USER, DB_PASSWORD, DB_NAME, (int) ( $port ?? 3306 ), $socket );
$audited = false;
$victim  = (int) $wpdb->get_var( 'SELECT CONNECTION_ID()' );
add_filter(
	'query',
	static function ( $sql ) use ( &$killer, &$audited, $victim, $marker ) {
		$audited = $audited || str_contains( $sql, 'INSERT INTO `wp_ishot_booking_events`' );
		if ( null !== $killer && str_contains( $sql, $marker ) && ( 'COMMIT' !== $marker || $audited ) ) {
			$killer->query( "KILL {$victim}" );
			$killer = null;
			usleep( 100000 );
		}
		return $sql;
	}
);

$result = ( new IShot\Booking\Privacy\PersonalData() )->erase( $email );
echo 'answered:' . ( is_wp_error( $result ) ? 'error' : ( $result['done'] ? 'done' : 'more' ) );
