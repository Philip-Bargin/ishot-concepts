<?php
/**
 * DEV ONLY. Test data for tests/e2e/project-gallery.spec.mjs (Task 2.3a fix round 1), so the e2e can page the gallery
 * (the dev site holds only the prototype's 6 photos) and check the bound Instagram button with and without an address.
 *
 *   wp-env run cli wp eval-file wp-content/ishot-dev/e2e-gallery-dev.php seed 11      adds 11 tagged photos
 *   wp-env run cli wp eval-file wp-content/ishot-dev/e2e-gallery-dev.php remove       deletes every photo seed added
 *   wp-env run cli wp eval-file wp-content/ishot-dev/e2e-gallery-dev.php instagram    prints the studio Instagram setting
 *   wp-env run cli wp eval-file wp-content/ishot-dev/e2e-gallery-dev.php instagram set https://www.instagram.com/x/
 *   wp-env run cli wp eval-file wp-content/ishot-dev/e2e-gallery-dev.php instagram clear
 *
 * Guarded like every dev script (lib/guard.php: local/development environment, ISHOT_DEV_FIXTURES, local host).
 * - seed: removes earlier seeded photos first, then sideloads N copies of a small prototype image (each attachment has
 *   its own file, so deleting it never touches an imported photo), tags them `portraits`, orders them after the
 *   portfolio (menu_order 1000+) and marks them with MARKER. Prints the new ids.
 * - remove: deletes only attachments carrying MARKER (and their own files). Prints how many.
 * - instagram: reads or writes the `studio_instagram_url` setting only (the e2e restores the value it read).
 * Anything else prints the usage and exits 1, having changed nothing.
 *
 * @package ishot-dev
 */

require_once __DIR__ . '/lib/guard.php';
ishot_dev_guard_or_exit();

use IShot\Booking\Settings;

const ISHOT_E2E_GALLERY_MARKER = '_ishot_e2e_gallery';
const ISHOT_E2E_GALLERY_SOURCE = 'ishot-prototype-images/birthday-480.webp';

$ishot_args = array_values( array_map( 'strval', (array) ( $args ?? array() ) ) );

/** Deletes the seeded attachments; returns how many. */
function ishot_e2e_gallery_remove(): int {
	$ids = get_posts(
		array(
			'post_type'        => 'attachment',
			'post_status'      => array( 'inherit', 'private', 'trash' ),
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'meta_key'         => ISHOT_E2E_GALLERY_MARKER,
			'suppress_filters' => true,
		)
	);
	$n = 0;
	foreach ( $ids as $id ) {
		if ( '1' === (string) get_post_meta( (int) $id, ISHOT_E2E_GALLERY_MARKER, true ) && false !== wp_delete_attachment( (int) $id, true ) ) {
			++$n;
		}
	}
	return $n;
}

/**
 * Adds $count tagged photos; returns their ids.
 *
 * @return list<int>
 */
function ishot_e2e_gallery_seed( int $count ): array {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$source = WP_CONTENT_DIR . '/' . ISHOT_E2E_GALLERY_SOURCE;
	if ( ! is_readable( $source ) ) {
		fwrite( STDERR, "Refused: {$source} not found (the prototype images mapping).\n" );
		exit( 1 );
	}
	if ( ! term_exists( 'portraits', 'ishot_category' ) ) {
		fwrite( STDERR, "Refused: the portraits category is missing (run npm run wp:import).\n" );
		exit( 1 );
	}
	$ids = array();
	for ( $i = 1; $i <= $count; $i++ ) {
		$tmp = wp_tempnam( 'ishot-e2e-gallery' );
		copy( $source, $tmp );
		$id = media_handle_sideload(
			array(
				'name'     => 'ishot-e2e-gallery-' . $i . '.webp',
				'tmp_name' => $tmp,
			),
			0,
			'e2e gallery photo ' . $i
		);
		if ( is_wp_error( $id ) ) {
			fwrite( STDERR, 'Seeding failed: ' . $id->get_error_message() . "\n" );
			ishot_e2e_gallery_remove();
			exit( 1 );
		}
		update_post_meta( $id, ISHOT_E2E_GALLERY_MARKER, '1' );
		update_post_meta( $id, '_wp_attachment_image_alt', 'e2e gallery photo ' . $i );
		wp_update_post(
			array(
				'ID'         => $id,
				'menu_order' => 1000 + $i,
			)
		);
		wp_set_object_terms( $id, array( 'portraits' ), 'ishot_category' );
		$ids[] = (int) $id;
	}
	return $ids;
}

$ishot_command = implode( ' ', array_slice( $ishot_args, 0, 2 ) );
if ( 'seed' === ( $ishot_args[0] ?? '' ) && isset( $ishot_args[1] ) && 1 === preg_match( '/^\d{1,2}\z/', $ishot_args[1] ) && 2 === count( $ishot_args ) ) {
	ishot_e2e_gallery_remove();
	echo implode( ' ', ishot_e2e_gallery_seed( (int) $ishot_args[1] ) ), PHP_EOL;
} elseif ( array( 'remove' ) === $ishot_args ) {
	echo ishot_e2e_gallery_remove(), PHP_EOL;
} elseif ( array( 'instagram' ) === $ishot_args ) {
	echo (string) Settings::all()['studio_instagram_url'], PHP_EOL;
} elseif ( 'instagram set' === $ishot_command && 3 === count( $ishot_args ) && 1 === preg_match( '#^https://(www\.)?instagram\.com/[A-Za-z0-9_./-]*\z#', $ishot_args[2] ) ) {
	Settings::update( array( 'studio_instagram_url' => $ishot_args[2] ) );
	echo 'set', PHP_EOL;
} elseif ( array( 'instagram', 'clear' ) === $ishot_args ) {
	Settings::update( array( 'studio_instagram_url' => '' ) );
	echo 'cleared', PHP_EOL;
} else {
	fwrite( STDERR, "Usage: seed N | remove | instagram | instagram set https://www.instagram.com/x/ | instagram clear\n" );
	exit( 1 );
}
