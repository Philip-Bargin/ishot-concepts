<?php
/**
 * Title: Home hero
 * Slug: ishot-concept/home-hero
 * Categories: ishot-sections
 * Description: The home page's photo slideshow with the studio name as the page heading. Part of the Home page pattern.
 * Inserter: no
 *
 * The prototype's Home hero (src/pages/Home.jsx:36-52 at eafae59): the `ishot/hero-slideshow` block (slideshow variant)
 * with the prototype's copy, and the four Home slides (Home.jsx:14: phoneBirthday, gownStair, graduate, denimSmile)
 * found among the imported photos by their importer key (ishot_theme_imported_photo_ids(), which needs the iShot
 * Booking plugin and returns nothing without it). A photo that is not imported is left out; with none the hero prints
 * no slides. The attributes are ishot_theme_home_hero_attributes() (inc/page-patterns.php), which the `home` page
 * pattern uses too; since Task 3.2 the front-page template prints the Home page's content instead of this pattern, which
 * stays registered (hidden from the inserter) for content that still references it.
 *
 * @package IShot\Theme
 */

echo get_comment_delimited_block_content( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup: core serialises the attributes (serialize_block_attributes() escapes <, >, &, " and --).
	'ishot/hero-slideshow',
	ishot_theme_home_hero_attributes(),
	''
);
