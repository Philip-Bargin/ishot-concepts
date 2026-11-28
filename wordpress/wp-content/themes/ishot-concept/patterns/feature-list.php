<?php
/**
 * Title: Feature list
 * Slug: ishot-concept/feature-list
 * Categories: ishot-sections
 * Description: A numbered list of four short features (number, title, text), as the prototype's FeatureList. Default copy: the studio's process.
 * Inserter: yes
 * Keywords: features, process, steps, numbered, list
 *
 * The prototype's FeatureList (src/components/ui.jsx:145-157 at eafae59): ol.fo-features.ish-plain > li.fo-feature >
 * numeral + h3.fo-feature__title + p.fo-feature__text. Core Group saves and validates with tagName `ol` and `li`, so
 * the list semantics are kept (ruling R-2-4). The numeral is a paragraph (`p.fo-numeral`; the prototype prints a
 * span): a grid item either way, so it lays out the same. Copy: src/data.js `process`.
 *
 * @package IShot\Theme
 */

?>
<!-- wp:group {"tagName":"ol","className":"fo-features ish-plain","templateLock":"contentOnly","layout":{"type":"default"}} -->
<ol class="wp-block-group fo-features ish-plain"><!-- wp:group {"tagName":"li","className":"fo-feature","layout":{"type":"default"}} -->
<li class="wp-block-group fo-feature"><!-- wp:paragraph {"className":"fo-numeral"} -->
<p class="fo-numeral">01</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3,"className":"fo-feature__title"} -->
<h3 class="wp-block-heading fo-feature__title">Concept</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"fo-feature__text"} -->
<p class="fo-feature__text">We shape the idea, mood and story you want to tell.</p>
<!-- /wp:paragraph --></li>
<!-- /wp:group -->

<!-- wp:group {"tagName":"li","className":"fo-feature","layout":{"type":"default"}} -->
<li class="wp-block-group fo-feature"><!-- wp:paragraph {"className":"fo-numeral"} -->
<p class="fo-numeral">02</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3,"className":"fo-feature__title"} -->
<h3 class="wp-block-heading fo-feature__title">Direction</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"fo-feature__text"} -->
<p class="fo-feature__text">Styling, set and shot list, with every detail planned.</p>
<!-- /wp:paragraph --></li>
<!-- /wp:group -->

<!-- wp:group {"tagName":"li","className":"fo-feature","layout":{"type":"default"}} -->
<li class="wp-block-group fo-feature"><!-- wp:paragraph {"className":"fo-numeral"} -->
<p class="fo-numeral">03</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3,"className":"fo-feature__title"} -->
<h3 class="wp-block-heading fo-feature__title">Shoot</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"fo-feature__text"} -->
<p class="fo-feature__text">We capture it with precision, energy and creative craft.</p>
<!-- /wp:paragraph --></li>
<!-- /wp:group -->

<!-- wp:group {"tagName":"li","className":"fo-feature","layout":{"type":"default"}} -->
<li class="wp-block-group fo-feature"><!-- wp:paragraph {"className":"fo-numeral"} -->
<p class="fo-numeral">04</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3,"className":"fo-feature__title"} -->
<h3 class="wp-block-heading fo-feature__title">Deliver</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"fo-feature__text"} -->
<p class="fo-feature__text">Signature editing and fast, polished final delivery.</p>
<!-- /wp:paragraph --></li>
<!-- /wp:group --></ol>
<!-- /wp:group -->
