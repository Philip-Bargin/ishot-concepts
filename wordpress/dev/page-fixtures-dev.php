<?php
/**
 * DEV ONLY. Page-state dev data for Stage 3 (R-3-20), in positional modes:
 *
 *   wp-env run cli wp eval-file wp-content/ishot-dev/page-fixtures-dev.php retire-shells|run|remove
 *
 * - `retire-shells` (Task 3.1): deletes the empty Task 1.4 page shells (pages and posts carrying `_ishot_dev_shell`,
 *   any status) and lists them, so `wp ishot-theme setup` can create the real pages. A shell with content, or with
 *   anything under it, is kept.
 * - `run` (Task 3.3b): publishes the imported projects, recording each one's earlier status, and (Task 3.5a)
 *   creates the prototype's four sample journal posts with their categories, setting other published posts to draft
 *   meanwhile. `remove` deletes the sample posts and restores every recorded status.
 *
 * Dev order: `page-fixtures-dev.php retire-shells`, then `wp ishot-theme setup`, then `wp ishot-theme setup` again after
 * each page task (it fills the empty setup pages once their patterns exist).
 * Every guard lives in IShot\Booking\Dev\DevGuard and is checked twice: by ishot_dev_guard_or_exit() here and again
 * inside PageFixtures. (Modes are positional: `wp eval-file` rejects unknown --flags and passes only positional
 * arguments in $args.) Otherwise it prints the reason and exits 1 having changed nothing.
 *
 * @package ishot-dev
 */

require_once __DIR__ . '/lib/guard.php';
ishot_dev_guard_or_exit();

require_once __DIR__ . '/lib/PageFixtures.php';

use IShot\Dev\PageFixtures;

$ishot_command = PageFixtures::command( array_values( array_map( 'strval', (array) ( $args ?? array() ) ) ) );
if ( '' !== $ishot_command['error'] ) {
	fwrite( STDERR, 'Refused, nothing changed: ' . $ishot_command['error'] . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- WP-CLI script: the refusal goes to STDERR.
	exit( 1 );
}

$ishot_result = match ( $ishot_command['command'] ) {
	'run'    => PageFixtures::run(),
	'remove' => PageFixtures::remove(),
	default  => PageFixtures::retireShells(),
};
if ( ! $ishot_result['ok'] ) {
	fwrite( STDERR, 'Refused, nothing changed: ' . $ishot_result['reason'] . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- WP-CLI script: the refusal goes to STDERR.
	exit( 1 );
}
$ishot_list = static fn( array $items ): string => array() === $items ? 'none' : implode( ', ', $items );
if ( 'run' === $ishot_command['command'] ) {
	echo 'Imported projects published (remove restores them): ', $ishot_list( $ishot_result['published'] ), PHP_EOL;
	echo 'Sample journal posts created (remove deletes them): ', $ishot_list( $ishot_result['posts'] ), PHP_EOL;
	echo 'Other published posts set to draft (remove restores them): ', $ishot_list( $ishot_result['parked'] ), PHP_EOL;
} elseif ( 'remove' === $ishot_command['command'] ) {
	echo 'Projects put back to their earlier status: ', $ishot_list( $ishot_result['restored'] ), PHP_EOL;
	echo 'Sample journal posts deleted: ', $ishot_list( $ishot_result['deleted'] ), PHP_EOL;
	echo 'Sample posts kept because they were changed (now yours; to list one on a live site, delete its content_status meta): ', $ishot_list( $ishot_result['kept'] ), PHP_EOL;
	echo 'Other posts put back to their earlier status: ', $ishot_list( $ishot_result['unparked'] ), PHP_EOL;
} else {
	echo 'Shells retired (deleted): ', $ishot_list( $ishot_result['retired'] ), PHP_EOL;
	echo 'Kept: ', array() === $ishot_result['kept'] ? 'none' : implode( '; ', $ishot_result['kept'] ), PHP_EOL;
}
