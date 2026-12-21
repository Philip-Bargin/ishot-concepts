<?php
/**
 * Title: Home
 * Slug: ishot-concept/home
 * Categories: ishot-pages
 * Description: The Home page: hero slideshow, statement, services, portfolio categories, recent work, why us, testimonials, founder, call to action and the category marquee. Inserted by site setup as the Home page's content.
 * Inserter: no
 *
 * The prototype's Home (src/pages/Home.jsx:31-160 at eafae59), in its order (Task 3.2, R-3-2; refines R-2-21):
 *  1. hero (Home.jsx:36-52): ishot/hero-slideshow with ishot_theme_home_hero_attributes(), shared with `home-hero`;
 *  2. statement (55-78): eyebrow, h2.fo-statement#statement-title, the copy, "Read our story" → /about/, the strip
 *     gallery (denimSmile, burgundyLounge, graduate, redFurSofa, gownStair; decorative) and the `stats` pattern, whose
 *     figures are counted live (owner decision Q-3 (b), 2026-12-19: the ishot-blocks `ishot/counts` source);
 *  3. services band (81-95): section heading with the primary "Book now" → /book/, then ishot/service-tiles (limit 4,
 *     services.slice(0, 4));
 *  4. explore (98-116): section heading with "View all" → /portfolio/, then the four featured category cards;
 *  5. recent work (119-139): "Full portfolio" and the Instagram text button bound to `ishot/studio` instagram_url
 *     (left out when the studio has none), then the gallery in `recent` mode;
 *  6. why us (142-150): the `why-us` pattern with the redFurSofa photo (D1: the owner may swap it);
 *  7. ishot/testimonials (153); 8. ishot/founder (154) approved with the owner-supplied name, title and photo and the
 *     biography still to come (data.js:40-45, D34 b); 9. the `cta-band` pattern (CtaBand defaults, 156); 10. the marquee
 *     (157).
 * Every outer section is `contentOnly`, so managers edit copy, links and photos, not structure (§9 item 6). The section
 * patterns are expanded here (no core/pattern) and no core/html is used (R-3-8). Photos are the imported attachments,
 * found by their importer key (ishot_theme_imported_photo_ids(), empty without iShot Booking); a missing photo is left
 * out: the strip prints the ones found (none: no strip), the why-us image stays empty for the owner to choose, and the
 * founder has no photo.
 *
 * @package IShot\Theme
 */

$ishot_home_photos = array_combine(
	array( 'denimSmile', 'burgundyLounge', 'graduate', 'redFurSofa', 'gownStair', 'founder' ),
	array_fill( 0, 6, 0 )
);
foreach ( array_keys( $ishot_home_photos ) as $ishot_home_key ) {
	$ishot_home_photos[ $ishot_home_key ] = ishot_theme_imported_photo_ids( array( $ishot_home_key ) )[0] ?? 0;
}

$ishot_home_strip = '';
foreach ( array( 'denimSmile', 'burgundyLounge', 'graduate', 'redFurSofa', 'gownStair' ) as $ishot_home_key ) {
	if ( $ishot_home_photos[ $ishot_home_key ] > 0 ) {
		$ishot_home_strip .= ishot_theme_image_block( $ishot_home_photos[ $ishot_home_key ] );
	}
}
$ishot_home_strip = '' === $ishot_home_strip ? '' : '<!-- wp:gallery {"linkTo":"none","className":"is-style-strip"} -->' . "\n"
	. '<figure class="wp-block-gallery has-nested-images columns-default is-cropped is-style-strip">' . $ishot_home_strip . '</figure>' . "\n"
	. '<!-- /wp:gallery -->' . "\n\n";

$ishot_home_why = ishot_theme_pattern_markup( 'why-us' );
if ( $ishot_home_photos['redFurSofa'] > 0 ) {
	$ishot_home_why = str_replace(
		'<!-- wp:image {"linkDestination":"none","className":"is-style-portrait"} -->' . "\n" . '<figure class="wp-block-image is-style-portrait"><img alt=""/></figure>' . "\n" . '<!-- /wp:image -->',
		ishot_theme_image_block( $ishot_home_photos['redFurSofa'], 'portrait' ),
		$ishot_home_why
	);
}

$ishot_home_founder = array(
	'status' => 'approved',
	'name'   => 'Judah Darlington Lindah',
	'title'  => 'Founder',
	'bio'    => '',
);
if ( $ishot_home_photos['founder'] > 0 ) {
	$ishot_home_founder['photo'] = $ishot_home_photos['founder'];
}

$ishot_home_link = esc_attr__( 'Link (optional)', 'ishot-concept' );
$ishot_home_lead = esc_attr__( 'Lead (optional)', 'ishot-concept' );

ob_start();
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup: the hero and founder attributes are serialised by core (serialize_block_attributes() escapes <, >, &, " and --), the image URLs are esc_url()'d, the section patterns are the theme's own files.
echo get_comment_delimited_block_content( 'ishot/hero-slideshow', ishot_theme_home_hero_attributes(), '' );
?>


<!-- wp:group {"tagName":"section","className":"fo-section fo-section\u002d\u002dtall","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section fo-section--tall"><!-- wp:group {"className":"fo-container","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container"><!-- wp:group {"className":"ish-stack ish-center ish-measure","layout":{"type":"default"}} -->
<div class="wp-block-group ish-stack ish-center ish-measure"><!-- wp:paragraph {"className":"fo-eyebrow"} -->
<p class="fo-eyebrow">Who we are</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"className":"fo-statement","anchor":"statement-title"} -->
<h2 class="wp-block-heading fo-statement" id="statement-title">Your moments, made timeless</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"body-lg fo-muted"} -->
<p class="body-lg fo-muted">iShot Concept captures emotion, identity and legacy, from intimate portraits to bold creative concepts. Every frame is crafted with intention, precision and a distinctly African creative excellence.</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><a class="fo-btn fo-btn--text" href="/about/">Read our story</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<?php echo $ishot_home_strip . ishot_theme_pattern_markup( 'stats' ); ?></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","className":"fo-section fo-band","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section fo-band"><!-- wp:group {"className":"fo-container","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container"><!-- wp:group {"className":"fo-heading","layout":{"type":"default"}} -->
<div class="wp-block-group fo-heading"><!-- wp:group {"className":"fo-heading__row","layout":{"type":"default"}} -->
<div class="wp-block-group fo-heading__row"><!-- wp:group {"className":"ish-stack","layout":{"type":"default"}} -->
<div class="wp-block-group ish-stack"><!-- wp:paragraph {"className":"fo-eyebrow"} -->
<p class="fo-eyebrow">What we do</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"className":"fo-h2","anchor":"services-title"} -->
<h2 class="wp-block-heading fo-h2" id="services-title">Our services</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->

<!-- wp:paragraph {"placeholder":"<?php echo $ishot_home_link; ?>"} -->
<p><a class="fo-btn fo-btn--primary" href="/book/">Book now</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:paragraph {"className":"body-lg fo-muted ish-measure","placeholder":"<?php echo $ishot_home_lead; ?>"} -->
<p class="body-lg fo-muted ish-measure"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:ishot/service-tiles {"limit":4} /--></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","className":"fo-section","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section"><!-- wp:group {"className":"fo-container","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container"><!-- wp:group {"className":"fo-heading","layout":{"type":"default"}} -->
<div class="wp-block-group fo-heading"><!-- wp:group {"className":"fo-heading__row","layout":{"type":"default"}} -->
<div class="wp-block-group fo-heading__row"><!-- wp:group {"className":"ish-stack","layout":{"type":"default"}} -->
<div class="wp-block-group ish-stack"><!-- wp:paragraph {"className":"fo-eyebrow"} -->
<p class="fo-eyebrow">Portfolio</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"className":"fo-h2","anchor":"categories-title"} -->
<h2 class="wp-block-heading fo-h2" id="categories-title">Explore the work</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->

<!-- wp:paragraph {"placeholder":"<?php echo $ishot_home_link; ?>"} -->
<p><a class="fo-btn fo-btn--text" href="/portfolio/">View all</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:paragraph {"className":"body-lg fo-muted ish-measure","placeholder":"<?php echo $ishot_home_lead; ?>"} -->
<p class="body-lg fo-muted ish-measure"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:ishot/category-cards {"slugs":["portraits","creative","studio","outdoor"]} /--></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","className":"fo-section fo-mist","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section fo-mist"><!-- wp:group {"className":"fo-container","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container"><!-- wp:group {"className":"fo-heading","layout":{"type":"default"}} -->
<div class="wp-block-group fo-heading"><!-- wp:group {"className":"fo-heading__row","layout":{"type":"default"}} -->
<div class="wp-block-group fo-heading__row"><!-- wp:group {"className":"ish-stack","layout":{"type":"default"}} -->
<div class="wp-block-group ish-stack"><!-- wp:paragraph {"className":"fo-eyebrow"} -->
<p class="fo-eyebrow">Recent work</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"className":"fo-h2","anchor":"recent-title"} -->
<h2 class="wp-block-heading fo-h2" id="recent-title">Selected frames</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"ish-actions","layout":{"type":"default"}} -->
<div class="wp-block-group ish-actions"><!-- wp:paragraph {"placeholder":"<?php echo $ishot_home_link; ?>"} -->
<p><a class="fo-btn fo-btn--text" href="/portfolio/">Full portfolio</a></p>
<!-- /wp:paragraph -->

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button {"className":"is-style-text","linkTarget":"_blank","rel":"noreferrer noopener","metadata":{"bindings":{"url":{"source":"ishot/studio","args":{"key":"instagram_url"}}}}} -->
<div class="wp-block-button is-style-text"><a class="wp-block-button__link wp-element-button" target="_blank" rel="noreferrer noopener">Instagram</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:paragraph {"className":"body-lg fo-muted ish-measure","placeholder":"<?php echo $ishot_home_lead; ?>"} -->
<p class="body-lg fo-muted ish-measure"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:ishot/project-gallery {"mode":"recent"} /--></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<?php echo $ishot_home_why; ?>


<!-- wp:ishot/testimonials /-->

<?php echo get_comment_delimited_block_content( 'ishot/founder', $ishot_home_founder, '' ); ?>


<?php echo ishot_theme_pattern_markup( 'cta-band' ); ?>


<!-- wp:ishot/marquee /-->
<?php
// Task 3.2 fix round 2 (review 3.3a r0): every top-level block locked against move and remove (D6), as About.
echo ishot_theme_lock_sections( (string) ob_get_clean() );
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
