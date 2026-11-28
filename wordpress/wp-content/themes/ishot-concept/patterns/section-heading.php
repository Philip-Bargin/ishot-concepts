<?php
/**
 * Title: Section heading
 * Slug: ishot-concept/section-heading
 * Categories: ishot-sections
 * Description: Eyebrow and section title, with an optional link row and lead, as the prototype's SectionHeading. Leave the link and lead empty to hide them.
 * Inserter: yes
 * Keywords: heading, title, eyebrow, section
 *
 * The prototype's SectionHeading (src/components/ui.jsx:46-61 at eafae59): div.fo-heading > div.fo-heading__row >
 * (div.ish-stack > p.fo-eyebrow + h2.fo-h2[id]) + the optional action, then the optional lead
 * p.body-lg.fo-muted.ish-measure. The action is a class-less paragraph holding one `a.fo-btn…` link inside
 * div.ish-actions (Stage 1's button approach). An empty link paragraph, lead or eyebrow is not printed, and an empty
 * action row neither (inc/templates.php, inc/groups.php). Default copy: the Services page's process heading.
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
<p></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:paragraph {"className":"body-lg fo-muted ish-measure","placeholder":"<?php echo esc_attr__( 'Lead (optional)', 'ishot-concept' ); ?>"} -->
<p class="body-lg fo-muted ish-measure"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
