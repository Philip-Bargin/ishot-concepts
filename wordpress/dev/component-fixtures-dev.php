<?php
/**
 * DEV ONLY. Creates (or, with the argument `remove`, deletes) the component fixture pages at /ishot-fixtures/{component}/
 * for the Stage 2 component visual gate (tests/visual/components.mjs, plan §6 Stage 2 R-2-C).
 *
 *   wp-env run cli wp eval-file wp-content/ishot-dev/component-fixtures-dev.php
 *   wp-env run cli wp eval-file wp-content/ishot-dev/component-fixtures-dev.php remove
 *
 * Needs the imported prototype photos and services (npm run wp:import). The services fixtures publish the imported
 * placeholder services (allowed on local and development sites only); `remove` puts each back to its earlier status.
 * Every guard lives in IShot\Booking\Dev\DevGuard and is checked twice: by ishot_dev_guard_or_exit() here and again inside ComponentFixtures. An existing
 * page with a fixture slug is never touched; `remove` deletes only pages carrying the fixture marker.
 * (`remove` is positional: `wp eval-file` rejects unknown --flags and passes only positional arguments in $args.)
 * Otherwise it prints the reason and exits 1 having changed nothing.
 *
 * @package ishot-dev
 */

require_once __DIR__ . '/lib/guard.php';
ishot_dev_guard_or_exit();

require_once __DIR__ . '/lib/ComponentFixtures.php';

use IShot\Dev\ComponentFixtures;

$ishot_command = ComponentFixtures::command( array_values( array_map( 'strval', (array) ( $args ?? array() ) ) ) );
if ( '' !== $ishot_command['error'] ) {
	fwrite( STDERR, 'Refused, nothing changed: ' . $ishot_command['error'] . "
" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- WP-CLI script: the refusal goes to STDERR.
	exit( 1 );
}
$ishot_remove = 'remove' === $ishot_command['command'];

if ( $ishot_remove ) {
	$ishot_result = ComponentFixtures::remove();
	if ( ! $ishot_result['ok'] ) {
		fwrite( STDERR, 'Refused, nothing changed: ' . $ishot_result['reason'] . "\n" );
		exit( 1 );
	}
	echo 'Fixture pages removed: ', array() === $ishot_result['removed'] ? 'none' : implode( ', ', $ishot_result['removed'] ), PHP_EOL;
	echo 'Kept: ', array() === $ishot_result['kept'] ? 'none' : implode( '; ', $ishot_result['kept'] ), PHP_EOL;
	echo 'Services restored to their earlier status: ', array() === $ishot_result['restored'] ? 'none' : implode( ', ', $ishot_result['restored'] ), PHP_EOL;
	echo 'Other services put back to their earlier status: ', array() === $ishot_result['unparked'] ? 'none' : implode( ', ', $ishot_result['unparked'] ), PHP_EOL;
	if ( array() !== $ishot_result['unpark_refused'] ) {
		echo 'NOT put back (this site refuses to publish placeholders; the record is kept, run remove again where it is allowed): ', implode( ', ', $ishot_result['unpark_refused'] ), PHP_EOL;
	}
	echo 'Fixture testimonials deleted: ', array() === $ishot_result['testimonials'] ? 'none' : implode( ', ', $ishot_result['testimonials'] ), PHP_EOL;
	return;
}

$ishot_result = ComponentFixtures::run();

if ( ! $ishot_result['ok'] ) {
	fwrite( STDERR, 'Refused, nothing changed: ' . $ishot_result['reason'] . "\n" );
	exit( 1 );
}

echo 'Fixture pages created (published, placeholder): ', array() === $ishot_result['created'] ? 'none' : implode( ', ', $ishot_result['created'] ), PHP_EOL;
echo 'Left unchanged: ', array() === $ishot_result['skipped'] ? 'none' : implode( ', ', $ishot_result['skipped'] ), PHP_EOL;
echo 'Imported services published for the fixtures (remove restores them): ', array() === $ishot_result['published'] ? 'none' : implode( ', ', $ishot_result['published'] ), PHP_EOL;
echo 'Other published services set to draft for the fixtures (remove restores them): ', array() === $ishot_result['parked'] ? 'none' : implode( ', ', $ishot_result['parked'] ), PHP_EOL;
echo 'Fixture testimonials created (dev only, prototype placeholder copy; remove deletes them): ', array() === $ishot_result['testimonials'] ? 'none' : implode( ', ', $ishot_result['testimonials'] ), PHP_EOL;
