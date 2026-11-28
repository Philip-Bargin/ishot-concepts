<?php
/**
 * Title: Why us
 * Slug: ishot-concept/why-us
 * Categories: ishot-sections
 * Description: The "Why clients choose us" section: heading and four promises beside a portrait photo. Choose the photo after inserting.
 * Inserter: yes
 * Keywords: why us, promise, features, split
 *
 * The prototype's Why-us section (src/pages/Home.jsx:142-150 at eafae59): section.fo-section[aria-labelledby=why-title]
 * > div.fo-container.ish-split > (Reveal: SectionHeading + FeatureList `promises`) + Photo ratio portrait, alt "".
 * The Reveal wrapper is the hook class `ish-reveal` (ruling R-2-3; the server never hides it). The section label
 * comes from the group filter (inc/groups.php). The photo is a core image with the `portrait` block style, decorative
 * (alt ""); the theme cannot ship the studio's photo, so the owner picks it. Copy: src/data.js `promises`.
 *
 * @package IShot\Theme
 */

?>
<!-- wp:group {"tagName":"section","className":"fo-section","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section"><!-- wp:group {"className":"fo-container ish-split","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container ish-split"><!-- wp:group {"className":"ish-reveal","layout":{"type":"default"}} -->
<div class="wp-block-group ish-reveal"><!-- wp:group {"className":"fo-heading","layout":{"type":"default"}} -->
<div class="wp-block-group fo-heading"><!-- wp:group {"className":"fo-heading__row","layout":{"type":"default"}} -->
<div class="wp-block-group fo-heading__row"><!-- wp:group {"className":"ish-stack","layout":{"type":"default"}} -->
<div class="wp-block-group ish-stack"><!-- wp:paragraph {"className":"fo-eyebrow"} -->
<p class="fo-eyebrow">The iShot promise</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"className":"fo-h2","anchor":"why-title"} -->
<h2 class="wp-block-heading fo-h2" id="why-title">Why clients choose us</h2>
<!-- /wp:heading --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:group {"tagName":"ol","className":"fo-features ish-plain","layout":{"type":"default"}} -->
<ol class="wp-block-group fo-features ish-plain"><!-- wp:group {"tagName":"li","className":"fo-feature","layout":{"type":"default"}} -->
<li class="wp-block-group fo-feature"><!-- wp:paragraph {"className":"fo-numeral"} -->
<p class="fo-numeral">01</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3,"className":"fo-feature__title"} -->
<h3 class="wp-block-heading fo-feature__title">Gallery-grade images</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"fo-feature__text"} -->
<p class="fo-feature__text">Crisp, cinematic photography every single time.</p>
<!-- /wp:paragraph --></li>
<!-- /wp:group -->

<!-- wp:group {"tagName":"li","className":"fo-feature","layout":{"type":"default"}} -->
<li class="wp-block-group fo-feature"><!-- wp:paragraph {"className":"fo-numeral"} -->
<p class="fo-numeral">02</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3,"className":"fo-feature__title"} -->
<h3 class="wp-block-heading fo-feature__title">Signature editing</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"fo-feature__text"} -->
<p class="fo-feature__text">A retouching style that makes every image unmistakably yours.</p>
<!-- /wp:paragraph --></li>
<!-- /wp:group -->

<!-- wp:group {"tagName":"li","className":"fo-feature","layout":{"type":"default"}} -->
<li class="wp-block-group fo-feature"><!-- wp:paragraph {"className":"fo-numeral"} -->
<p class="fo-numeral">03</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3,"className":"fo-feature__title"} -->
<h3 class="wp-block-heading fo-feature__title">Fast delivery</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"fo-feature__text"} -->
<p class="fo-feature__text">Quick turnaround without compromising on quality.</p>
<!-- /wp:paragraph --></li>
<!-- /wp:group -->

<!-- wp:group {"tagName":"li","className":"fo-feature","layout":{"type":"default"}} -->
<li class="wp-block-group fo-feature"><!-- wp:paragraph {"className":"fo-numeral"} -->
<p class="fo-numeral">04</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3,"className":"fo-feature__title"} -->
<h3 class="wp-block-heading fo-feature__title">Creative storytelling</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"fo-feature__text"} -->
<p class="fo-feature__text">Concepts and direction that turn a shoot into a story worth telling.</p>
<!-- /wp:paragraph --></li>
<!-- /wp:group --></ol>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:image {"linkDestination":"none","className":"is-style-portrait"} -->
<figure class="wp-block-image is-style-portrait"><img alt=""/></figure>
<!-- /wp:image --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
