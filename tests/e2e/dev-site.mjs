// Test rows on the wp-env dev site, through wp-cli. Every row carries a marker, and only rows with the marker AND the
// expected type are ever deleted: a service somebody named like one of ours, or their account, is never touched.
// Nothing is run anywhere but on the local wp-env dev site.
import { execFileSync } from 'node:child_process';

export const DEV_SITE = 'http://localhost:8888';
export const MARKER = '_ishot_e2e';

const docker = (...args) => execFileSync('docker', args, { encoding: 'utf8' });

/** The wp-cli container of the wp-env that answers on the dev site's port: another project's is never taken. */
function container(service) {
  const project = docker('ps', '--filter', `publish=${new URL(DEV_SITE).port}`, '--format', '{{.Label "com.docker.compose.project"}}').trim();
  const name = /^\w+$/.test(project) && docker('ps', '--filter', `label=com.docker.compose.project=${project}`, '--filter', `label=com.docker.compose.service=${service}`, '--format', '{{.Names}}').trim();
  if (!name) throw new Error(`No wp-env dev site on ${DEV_SITE}`);
  return name;
}

/**
 * Runs the body of a PHP function on the dev site and gives its return value.
 *
 * @param {string} php
 * @param {string} baseURL The site the tests look at: it must be the dev site.
 * @param {string} service Only to test the refusal.
 */
export function onDevSite(php, baseURL, service = 'cli') {
  if (new URL(baseURL).origin !== DEV_SITE) throw new Error(`Refused: ${baseURL} is not ${DEV_SITE}`);
  const guard = `if ( 'local' !== wp_get_environment_type() || '${DEV_SITE}' !== untrailingslashit( home_url() ) ) { echo '@@{"refused":true}@@'; exit; }`;
  const out = docker('exec', container(service), 'wp', 'eval', `${guard} require_once ABSPATH . 'wp-admin/includes/user.php'; echo '@@' . wp_json_encode( ( static function () { ${php} } )() ) . '@@';`);
  const result = JSON.parse(out.split('@@')[1]);
  if (result?.refused) throw new Error('Refused: this is not the local wp-env dev site');
  return result;
}

/** PHP that deletes the rows of an earlier run, or of this one, and gives their ids. For onDevSite(). */
export const clearMarked = (marker) => `
  $mine = array( 'meta_key' => '${MARKER}', 'meta_value' => '${marker}' );
  $services = array_filter( get_posts( $mine + array( 'post_type' => 'ishot_service', 'post_status' => array_keys( get_post_stati() ), 'numberposts' => -1, 'fields' => 'ids' ) ), static fn( $id ) => 'ishot_service' === get_post_type( $id ) && '${marker}' === get_post_meta( $id, '${MARKER}', true ) );
  $users = array_filter( get_users( $mine + array( 'role' => 'ishot_client' ) ), static fn( $user ) => array( 'ishot_client' ) === array_values( $user->roles ) && '${marker}' === get_user_meta( $user->ID, '${MARKER}', true ) );
  foreach ( $services as $id ) { wp_delete_post( $id, true ); }
  foreach ( $users as $user ) { wp_delete_user( $user->ID ); }
  $cleared = array( 'services' => array_values( $services ), 'users' => array_values( wp_list_pluck( $users, 'ID' ) ) );`;

/** PHP that deletes the bookings that a file's test clients made for the marked services, and the counters of the booking and
 *  manage rate limits, then the marked rows themselves. $gone is the number of bookings. For onDevSite(). */
export const clearBookings = (marker, ...emails) => `global $wpdb; $gone = 0;
  $tables = array( \\IShot\\Booking\\Persistence\\Schema::locks(), \\IShot\\Booking\\Persistence\\Schema::events(), \\IShot\\Booking\\Persistence\\Schema::notifications(), \\IShot\\Booking\\Persistence\\Schema::links() );
  $bookings = \\IShot\\Booking\\Persistence\\Schema::bookings();
  foreach ( get_posts( array( 'post_type' => 'ishot_service', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '${MARKER}', 'meta_value' => '${marker}' ) ) as $service ) {
    foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $bookings WHERE service_id = %d AND client_email IN ( ${emails.map(() => '%s').join(', ')} )", $service, ${emails.map((email) => `'${email}'`).join(', ')} ) ) as $id ) {
      foreach ( $tables as $table ) { $wpdb->delete( $table, array( 'booking_id' => $id ) ); }
      $gone += $wpdb->delete( $bookings, array( 'id' => $id ) );
    }
  }
  foreach ( $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE '\\\\_transient\\\\_ishot\\\\_rl\\\\_book\\\\_%' OR option_name LIKE '\\\\_transient\\\\_ishot\\\\_rl\\\\_manage\\\\_%'" ) as $name ) { delete_transient( substr( $name, 11 ) ); }
  ${clearMarked(marker)}`;
