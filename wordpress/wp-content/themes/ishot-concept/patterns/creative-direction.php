<?php
/**
 * Title: Creative direction
 * Slug: ishot-concept/creative-direction
 * Categories: ishot-pages
 * Description: The Creative direction page: a static hero, the process beside a photo, the featured concepts and a call to action. Inserted by site setup as the Creative direction page's content.
 * Inserter: no
 *
 * The prototype's Creative (src/pages/Creative.jsx:12-66 at eafae59), in its order (Task 3.3b):
 *  1. hero (16-42): ishot/hero-slideshow `static`, the Stage 2 `hero-static` attributes with the imported gownStair; its
 *     button "Start a concept" goes to `/book/?service={ID}` of the imported service s4 (R-3-13, D28;
 *     ishot_theme_imported_post_id()), or to `/book/` when it is not imported;
 *  2. process (44-52): section > div.fo-container.ish-split > a reveal group with the section heading without a link
 *     (its default copy is the process heading) and the `feature-list` pattern (src/data.js `process`), then the
 *     phoneBirthday photo, image style `portrait`, decorative (alt="");
 *  3. featured concepts (54-62): mist section, the section heading "Selected" / "Featured concepts" #concepts-title
 *     without a link, and ishot/project-cards (overlay) with the imported birthday-call-concept and
 *     studio-portrait-series in that order (the first two projects when they are not imported);
 *  4. CTA (64): the `cta-band` pattern with "Your idea, our direction" / "Have a concept in mind?", no lead (text="") and
 *     "Start a concept" to the same service link.
 * A photo that is not imported is left out of the hero and leaves an empty image for the owner. Every top-level block
 * is locked against move and remove (D6, ishot_theme_lock_sections()) and every outer group is `contentOnly`; no
 * core/pattern and no core/html (R-3-8).
 *
 * @package IShot\Theme
 */

$ishot_creative_service = ishot_theme_imported_post_id( 'service:s4' );
$ishot_creative_book    = $ishot_creative_service > 0 ? '/book/?service=' . $ishot_creative_service : '/book/';

$ishot_creative_hero = array(
	'variant'    => 'static',
	'slides'     => ishot_theme_imported_photo_ids( array( 'gownStair' ) ),
	'eyebrow'    => 'Creative direction',
	'titleLines' => array( 'Ideas, directed into images' ),
	'tagline'    => 'From mood and styling to set and story, we direct the whole creative so every frame is intentional.',
	'primary'    => array(
		'text' => 'Start a concept',
		'url'  => $ishot_creative_book,
	),
);

$ishot_creative_projects = array_values(
	array_filter(
		array(
			ishot_theme_imported_post_id( 'project:birthday-call-concept' ),
			ishot_theme_imported_post_id( 'project:studio-portrait-series' ),
		)
	)
);

$ishot_creative_concepts = str_replace(
	array( 'How we work', '"anchor":"process-title"', 'id="process-title">Our process<' ),
	array( 'Selected', '"anchor":"concepts-title"', 'id="concepts-title">Featured concepts<' ),
	ishot_theme_pattern_markup( 'section-heading-plain' )
);

$ishot_creative_cta = str_replace(
	array( 'Ready when you are', 'Let&#39;s create that magic', '<p class="lead">Your story is waiting to be told. Let&#39;s make it unforgettable.</p>', 'href="/book/">Book a session<' ),
	array( 'Your idea, our direction', 'Have a concept in mind?', '<p class="lead"></p>', 'href="' . esc_url( $ishot_creative_book ) . '">Start a concept<' ),
	ishot_theme_pattern_markup( 'cta-band' )
);

ob_start();
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup: the hero and project-cards attributes are serialised by core (serialize_block_attributes() escapes <, >, &, " and --), the image URLs and the link are escaped, the section patterns are the theme's own files.
echo get_comment_delimited_block_content( 'ishot/hero-slideshow', $ishot_creative_hero, '' );
?>


<!-- wp:group {"tagName":"section","className":"fo-section","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section"><!-- wp:group {"className":"fo-container ish-split","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container ish-split"><!-- wp:group {"className":"ish-reveal","layout":{"type":"default"}} -->
<div class="wp-block-group ish-reveal"><?php echo ishot_theme_pattern_markup( 'section-heading-plain' ); ?>

<?php echo ishot_theme_pattern_markup( 'feature-list' ); ?></div>
<!-- /wp:group -->

<?php echo ishot_theme_photo_block( 'phoneBirthday', 'portrait' ); ?></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","className":"fo-section fo-mist","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section fo-mist"><!-- wp:group {"className":"fo-container","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container"><?php echo $ishot_creative_concepts; ?>

<?php echo get_comment_delimited_block_content( 'ishot/project-cards', array() === $ishot_creative_projects ? array() : array( 'ids' => $ishot_creative_projects ), '' ); ?></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<?php echo $ishot_creative_cta; ?>

<?php
echo ishot_theme_lock_sections( (string) ob_get_clean() );
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
