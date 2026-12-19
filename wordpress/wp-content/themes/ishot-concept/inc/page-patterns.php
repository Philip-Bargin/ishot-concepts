<?php
/**
 * Helpers for the page patterns (Task 3.2 onwards, R-3-2): the pages site setup fills (inc/setup.php) are built from the
 * section patterns and the imported photos, so a page pattern holds no `core/pattern` reference (the owner edits the
 * page, not a shared pattern) and no photo the site does not have.
 *
 * @package IShot\Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Home hero's attributes (src/pages/Home.jsx:36-52 at eafae59), shared by the `home-hero` pattern and the `home`
 * page pattern: the slideshow with the prototype's copy and the four Home slides (Home.jsx:15: phoneBirthday, gownStair,
 * graduate, denimSmile) found among the imported photos by their importer key; a photo that is not imported is left out.
 *
 * @return array<string, mixed>
 */
function ishot_theme_home_hero_attributes(): array {
	return array(
		'variant'    => 'slideshow',
		'slides'     => ishot_theme_imported_photo_ids( array( 'phoneBirthday', 'gownStair', 'graduate', 'denimSmile' ) ),
		'eyebrow'    => 'Monrovia · Liberia',
		'titleLines' => array( 'iShot', 'Concept' ),
		'tagline'    => 'Premium photography that turns your moments into timeless visual stories.',
		'primary'    => array(
			'text' => 'Book a session',
			'url'  => '/book/',
		),
		'secondary'  => array(
			'text' => 'View gallery',
			'url'  => '/portfolio/',
		),
	);
}

/**
 * A core/image block of an attachment, as the block editor saves it (WordPress 6.7): size `large`, no link, alt ""
 * (the prototype's decorative photos), optionally with a block style. The same markup the component fixtures use.
 *
 * @param int    $id    Attachment id.
 * @param string $style Block style name (`portrait`, ...), or '' for none.
 */
function ishot_theme_image_block( int $id, string $style = '' ): string {
	$class = '' === $style ? '' : 'is-style-' . $style;
	return sprintf(
		'<!-- wp:image {"id":%1$d,"sizeSlug":"large","linkDestination":"none"%3$s} -->' . "\n"
		. '<figure class="wp-block-image size-large%4$s"><img src="%2$s" alt="" class="wp-image-%1$d"/></figure>' . "\n"
		. '<!-- /wp:image -->',
		$id,
		esc_url( (string) wp_get_attachment_image_url( $id, 'large' ) ),
		'' === $class ? '' : ',"className":"' . $class . '"',
		'' === $class ? '' : ' ' . $class
	);
}

/**
 * A section pattern's block markup as its file prints it (patterns/{slug}.php), serialised as the block editor saves it
 * (core escapes `--` in attribute values as `\u002d\u002d`, as the pattern registry's content does). Read from the file,
 * not the registry (which keeps the first include), so a page pattern built from it is the section pattern as it ships.
 *
 * @param string $slug Pattern file name without `.php` (`stats`, `why-us`, `cta-band`, ...).
 */
function ishot_theme_pattern_markup( string $slug ): string {
	$file = get_theme_file_path( 'patterns/' . sanitize_file_name( $slug ) . '.php' );
	if ( ! is_readable( $file ) ) {
		return '';
	}
	ob_start();
	include $file;
	return trim( serialize_blocks( parse_blocks( trim( (string) ob_get_clean() ) ) ) );
}
