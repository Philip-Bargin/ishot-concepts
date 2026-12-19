<?php
/**
 * Title: Section heading (no link)
 * Slug: ishot-concept/section-heading-plain
 * Categories: ishot-sections
 * Description: Eyebrow and section title with an optional lead, without a link, as the prototype's SectionHeading with no action. Leave the lead empty to hide it.
 * Inserter: yes
 * Keywords: heading, title, eyebrow, section, no link
 *
 * Owner decision D4 (2026-12-19: yes; Task 3.2): the `section-heading` pattern's markup without its action paragraph,
 * so a heading that needs no link (Home.jsx:145, why us; the prototype's SectionHeading without `action`,
 * src/components/ui.jsx:46-61 at eafae59) is picked as it is instead of deleting the shipped "View all" link each time.
 * div.fo-heading > div.fo-heading__row > div.ish-stack > p.fo-eyebrow + h2.fo-h2[id], then the optional lead
 * p.body-lg.fo-muted.ish-measure (not printed while empty, inc/templates.php). Default copy: the same as
 * `section-heading` (the Services page's process heading).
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
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:paragraph {"className":"body-lg fo-muted ish-measure","placeholder":"<?php echo esc_attr__( 'Lead (optional)', 'ishot-concept' ); ?>"} -->
<p class="body-lg fo-muted ish-measure"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
