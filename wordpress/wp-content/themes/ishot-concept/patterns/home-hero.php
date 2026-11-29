<?php
/**
 * Title: Home hero
 * Slug: ishot-concept/home-hero
 * Categories: ishot-sections
 * Description: The home page's photo slideshow with the studio name as the page heading. Placed by the front-page template.
 * Inserter: no
 *
 * The prototype's Home hero (src/pages/Home.jsx:36-52 at eafae59): the `ishot/hero-slideshow` block (slideshow variant)
 * with the prototype's copy, and the four Home slides (Home.jsx:14: phoneBirthday, gownStair, graduate, denimSmile)
 * found among the imported photos by their importer key (ishot_theme_imported_photo_ids(), which needs the iShot
 * Booking plugin and returns nothing without it). A photo that is not imported is left out; with none the hero prints
 * no slides. Task 2.2 (exception E-2): this is the front page's only section until Stage 3 (Task 3.2) replaces the
 * template body with the full home pattern.
 *
 * @package IShot\Theme
 */

echo get_comment_delimited_block_content( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup: core serialises the attributes (serialize_block_attributes() escapes <, >, &, " and --).
	'ishot/hero-slideshow',
	array(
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
	),
	''
);
