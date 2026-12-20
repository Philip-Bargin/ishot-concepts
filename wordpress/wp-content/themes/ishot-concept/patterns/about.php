<?php
/**
 * Title: About
 * Slug: ishot-concept/about
 * Categories: ishot-pages
 * Description: The About page: title, a full-width photo, the studio's story with its figures, vision and mission, and a closing call to action. Inserted by site setup as the About page's content.
 * Inserter: no
 *
 * The prototype's About (src/pages/About.jsx:7-58 at eafae59), in its order (Task 3.3a):
 *  1. title (12-16): the `page-title` markup with a static h1 (the page template `page-sections` prints no title);
 *  2. media band (18-22): div.fo-section.ish-media-band > div.fo-container > the redFurSofa photo, image style `wide`,
 *     loaded first and full width (inc/page-patterns.php ishot_theme_media_band_priority());
 *  3. story (24-45): the split (eyebrow, h2#story-title, the two paragraphs) beside the burgundyLounge photo, image
 *     style `tall`, then the `stats` pattern in its own content container, counted live (owner decision Q-3 b);
 *  4. values (47-54): mist section, a reveal group with the section heading without a link (D4) and the feature list
 *     of src/data.js `values`;
 *  5. CTA (56): the `cta-band` pattern with "Ready to tell your story?" and no lead (text="").
 * Both photos carry the attachment's alt text, as the prototype's `<Photo>` prints `photo.alt`. A photo that is not
 * imported leaves an empty image for the owner to fill. Every outer group is `contentOnly` and locked against move and remove (D6, ishot_theme_lock_sections()); no core/pattern and no
 * core/html (R-3-8).
 *
 * @package IShot\Theme
 */

$ishot_about_values = str_replace(
	array( 'How we work', '"anchor":"process-title"', 'id="process-title">Our process<' ),
	array( 'What guides us', '"anchor":"values-title"', 'id="values-title">Vision &amp; mission<' ),
	ishot_theme_pattern_markup( 'section-heading-plain' )
);

$ishot_about_cta = str_replace(
	array( 'Let&#39;s create that magic', '<p class="lead">Your story is waiting to be told. Let&#39;s make it unforgettable.</p>' ),
	array( 'Ready to tell your story?', '<p class="lead"></p>' ),
	ishot_theme_pattern_markup( 'cta-band' )
);

ob_start();
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup: the image URLs and alt text are escaped in ishot_theme_image_block(), the section patterns are the theme's own files.
?>
<!-- wp:group {"tagName":"section","className":"fo-section ish-title","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section ish-title"><!-- wp:group {"className":"fo-container ish-stack","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container ish-stack"><!-- wp:paragraph {"className":"fo-eyebrow"} -->
<p class="fo-eyebrow">Our story</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":1,"className":"fo-h1"} -->
<h1 class="wp-block-heading fo-h1">Rooted in Monrovia, made to last</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"lead fo-muted ish-measure"} -->
<p class="lead fo-muted ish-measure">A premium photography brand capturing timeless moments with creativity, precision and style.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<!-- wp:group {"className":"fo-section ish-media-band","templateLock":"contentOnly","layout":{"type":"default"}} -->
<div class="wp-block-group fo-section ish-media-band"><!-- wp:group {"className":"fo-container","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container"><?php echo ishot_theme_photo_block( 'redFurSofa', 'wide', true ); ?></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","className":"fo-section fo-section\u002d\u002dtall","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section fo-section--tall"><!-- wp:group {"className":"fo-container fo-container\u002d\u002dcontent ish-split","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container fo-container--content ish-split"><!-- wp:group {"className":"ish-stack ish-stack\u002d\u002dlg","layout":{"type":"default"}} -->
<div class="wp-block-group ish-stack ish-stack--lg"><!-- wp:paragraph {"className":"fo-eyebrow"} -->
<p class="fo-eyebrow">Who we are</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"className":"fo-h2","anchor":"story-title"} -->
<h2 class="wp-block-heading fo-h2" id="story-title">Capturing emotion, identity &amp; legacy</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"body-lg"} -->
<p class="body-lg">iShot Concept is a premium photography brand based in Monrovia. We believe your moments deserve more than just pictures: they deserve to be remembered, felt and celebrated.</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"className":"body-lg fo-muted"} -->
<p class="body-lg fo-muted">From birthdays and portraits to weddings, corporate brands and bold creative concepts, we bring an editorial eye and cinematic craft to every frame.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<?php echo ishot_theme_photo_block( 'burgundyLounge', 'tall', true ); ?></div>
<!-- /wp:group -->

<!-- wp:group {"className":"fo-container fo-container\u002d\u002dcontent","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container fo-container--content"><?php echo ishot_theme_pattern_markup( 'stats' ); ?></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","className":"fo-section fo-mist","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section fo-mist"><!-- wp:group {"className":"fo-container fo-container\u002d\u002dcontent","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container fo-container--content"><!-- wp:group {"className":"ish-reveal","layout":{"type":"default"}} -->
<div class="wp-block-group ish-reveal"><?php echo $ishot_about_values; ?>

<!-- wp:group {"tagName":"ol","className":"fo-features ish-plain","templateLock":"contentOnly","layout":{"type":"default"}} -->
<ol class="wp-block-group fo-features ish-plain"><!-- wp:group {"tagName":"li","className":"fo-feature","layout":{"type":"default"}} -->
<li class="wp-block-group fo-feature"><!-- wp:paragraph {"className":"fo-numeral"} -->
<p class="fo-numeral">01</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3,"className":"fo-feature__title"} -->
<h3 class="wp-block-heading fo-feature__title">Our vision</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"fo-feature__text"} -->
<p class="fo-feature__text">To become Africa&#39;s most trusted premium photography brand, turning everyday moments into legacy and ideas into unforgettable visual stories.</p>
<!-- /wp:paragraph --></li>
<!-- /wp:group -->

<!-- wp:group {"tagName":"li","className":"fo-feature","layout":{"type":"default"}} -->
<li class="wp-block-group fo-feature"><!-- wp:paragraph {"className":"fo-numeral"} -->
<p class="fo-numeral">02</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3,"className":"fo-feature__title"} -->
<h3 class="wp-block-heading fo-feature__title">Our mission</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"fo-feature__text"} -->
<p class="fo-feature__text">To capture timeless moments with creativity, precision and style: imagery our clients are proud to remember, feel and celebrate.</p>
<!-- /wp:paragraph --></li>
<!-- /wp:group --></ol>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<?php echo $ishot_about_cta; ?>

<?php
echo ishot_theme_lock_sections( (string) ob_get_clean() );
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
