<?php
/**
 * Title: Services
 * Slug: ishot-concept/services
 * Categories: ishot-pages
 * Description: The Services page: title, the featured services, every service in detail, the process and a call to action to the contact page. Inserted by site setup as the Services page's content.
 * Inserter: no
 *
 * The prototype's Services (src/pages/Services.jsx:10-66 at eafae59), in its order (Task 3.3a):
 *  1. title (13): eyebrow "What we do", static h1 "Our services", the lead;
 *  2. featured band (15-19): section.fo-section.fo-band > div.fo-container > ishot/service-tiles (limit 4,
 *     services.slice(0, 4)). WordPress 6.7's Group has no aria-label, so the section's block name "Featured services"
 *     (metadata.name, shown in List View) is printed as its `aria-label` by the group filter (inc/groups.php);
 *  3. details (21-47): the Stage 2 `service-details` markup, the screen-reader h2#details-title and ishot/service-list
 *     (every published service, in order);
 *  4. process (49-56): mist section, a reveal group with the section heading without a link (D4; its default copy is
 *     the process heading) and the `feature-list` pattern (its default copy is src/data.js `process`);
 *  5. CTA (58-64): the `cta-band` pattern with "Not sure which fits?" / "Let's shape your concept" / the lead /
 *     "Start a concept" → /contact/.
 * Every outer section also carries `lock` {move, remove} (D6, ishot_theme_lock_sections()). Every outer section is `contentOnly`; no core/pattern and no core/html (R-3-8).
 *
 * @package IShot\Theme
 */

$ishot_services_cta = str_replace(
	array( 'Ready when you are', 'Let&#39;s create that magic', 'Your story is waiting to be told. Let&#39;s make it unforgettable.', 'href="/book/">Book a session<' ),
	array( 'Not sure which fits?', 'Let&#39;s shape your concept', 'Tell us your idea and we&#39;ll plan a session around it.', 'href="/contact/">Start a concept<' ),
	ishot_theme_pattern_markup( 'cta-band' )
);

ob_start();
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup: the section patterns are the theme's own files.
?>
<!-- wp:group {"tagName":"section","className":"fo-section ish-title","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section ish-title"><!-- wp:group {"className":"fo-container ish-stack","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container ish-stack"><!-- wp:paragraph {"className":"fo-eyebrow"} -->
<p class="fo-eyebrow">What we do</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":1,"className":"fo-h1"} -->
<h1 class="wp-block-heading fo-h1">Our services</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"lead fo-muted ish-measure"} -->
<p class="lead fo-muted ish-measure">Six ways we tell your story, each one planned around you.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","className":"fo-section fo-band","templateLock":"contentOnly","metadata":{"name":"Featured services"},"layout":{"type":"default"}} -->
<section class="wp-block-group fo-section fo-band"><!-- wp:group {"className":"fo-container","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container"><!-- wp:ishot/service-tiles {"limit":4} /--></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","className":"fo-section","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section"><!-- wp:group {"className":"fo-container fo-container\u002d\u002dcontent","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container fo-container--content"><!-- wp:heading {"className":"fo-sr","anchor":"details-title"} -->
<h2 class="wp-block-heading fo-sr" id="details-title">Service details</h2>
<!-- /wp:heading -->

<!-- wp:ishot/service-list /--></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","className":"fo-section fo-mist","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section fo-mist"><!-- wp:group {"className":"fo-container fo-container\u002d\u002dcontent","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container fo-container--content"><!-- wp:group {"className":"ish-reveal","layout":{"type":"default"}} -->
<div class="wp-block-group ish-reveal"><?php echo ishot_theme_pattern_markup( 'section-heading-plain' ); ?>

<?php echo ishot_theme_pattern_markup( 'feature-list' ); ?></div>
<!-- /wp:group --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<?php echo $ishot_services_cta; ?>

<?php
echo ishot_theme_lock_sections( (string) ob_get_clean() );
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
