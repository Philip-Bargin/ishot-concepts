<?php
/**
 * Title: Call-to-action band
 * Slug: ishot-concept/cta-band
 * Categories: ishot-sections
 * Description: The navy closing band: spectrum bars, eyebrow, title, an optional lead and one large button. Leave the lead empty to hide it.
 * Inserter: yes
 * Keywords: cta, call to action, band, book
 *
 * The prototype's CtaBand (src/components/ui.jsx:76-98 at eafae59): section.fo-section.fo-section--tall.fo-band
 * [aria-labelledby=cta-title] > div.fo-container.fo-container--text.fo-cta > Spectrum + p.fo-eyebrow +
 * h2#cta-title.fo-h2 + p.lead + a.fo-btn.fo-btn--primary.fo-btn--lg. Unsynced (ruling R-2-5): every page has its
 * own CTA copy, so each insertion is edited in place. The button is a class-less paragraph holding the link
 * (Stage 1's button approach; theme.css lets that paragraph generate no box). An empty lead is not printed
 * (inc/templates.php), as CtaBand prints none for `text=""`. Default copy: CtaBand's defaults (Home).
 *
 * @package IShot\Theme
 */

?>
<!-- wp:group {"tagName":"section","className":"fo-section fo-section--tall fo-band","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section fo-section--tall fo-band"><!-- wp:group {"className":"fo-container fo-container--text fo-cta","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container fo-container--text fo-cta"><!-- wp:ishot/spectrum /-->

<!-- wp:paragraph {"className":"fo-eyebrow"} -->
<p class="fo-eyebrow">Ready when you are</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"className":"fo-h2","anchor":"cta-title"} -->
<h2 class="wp-block-heading fo-h2" id="cta-title">Let&#39;s create that magic</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"lead","placeholder":"<?php echo esc_attr__( 'Lead (optional)', 'ishot-concept' ); ?>"} -->
<p class="lead">Your story is waiting to be told. Let&#39;s make it unforgettable.</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><a class="fo-btn fo-btn--primary fo-btn--lg" href="/book/">Book a session</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
