<?php
/**
 * Title: Section heading
 * Slug: ishot-concept/section-heading
 * Categories: ishot-sections
 * Description: Eyebrow and section title, with a text link and an optional lead, as the prototype's SectionHeading. Edit the link's text and address, or delete its text to hide it; leave the lead empty to hide it.
 * Inserter: yes
 * Keywords: heading, title, eyebrow, section
 *
 * The prototype's SectionHeading (src/components/ui.jsx:46-61 at eafae59): div.fo-heading > div.fo-heading__row >
 * (div.ish-stack > p.fo-eyebrow + h2.fo-h2[id]) + the optional action, then the optional lead
 * p.body-lg.fo-muted.ish-measure. The action is a class-less paragraph holding one `a.fo-btn…` link inside
 * div.ish-actions (Stage 1's button approach). It ships filled with the prototype's text link (Home.jsx:104-108:
 * "View all" to the portfolio; inc/buttons.php adds the arrow), because in contentOnly the owner can edit a link's text
 * and address but cannot give a new link its classes. Deleting its text leaves an empty paragraph, which is not printed,
 * and the empty action row neither (inc/templates.php, inc/groups.php); an empty lead or eyebrow is not printed either.
 * Default copy: the Services page's process heading.
 *
 * @package IShot\Theme
 */

?>
<!-- wp:group {"className":"fo-heading","templateLock":"contentOnly","layout":{"type":"default"}} -->
<div class="wp-block-group fo-heading"><!-- wp:group {"className":"fo-heading__row","layout":{"type":"default"}} -->
<div class="wp-block-group fo-heading__row"><!-- wp:group {"className":"ish-stack","layout":{"type":"default"}} -->
<div class="wp-block-group ish-stack"><!-- wp:paragraph {"className":"fo-eyebrow"} -->
<p class="fo-eyebrow">How we work</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"className":"fo-h2","anchor":"process-title"} -->
<h2 class="wp-block-heading fo-h2" id="process-title">Our process</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"ish-actions","layout":{"type":"default"}} -->
<div class="wp-block-group ish-actions"><!-- wp:paragraph {"placeholder":"<?php echo esc_attr__( 'Link (optional)', 'ishot-concept' ); ?>"} -->
<p><a class="fo-btn fo-btn--text" href="/portfolio/">View all</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:paragraph {"className":"body-lg fo-muted ish-measure","placeholder":"<?php echo esc_attr__( 'Lead (optional)', 'ishot-concept' ); ?>"} -->
<p class="body-lg fo-muted ish-measure"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
