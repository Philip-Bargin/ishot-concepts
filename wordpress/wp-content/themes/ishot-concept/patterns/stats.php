<?php
/**
 * Title: Stats
 * Slug: ishot-concept/stats
 * Categories: ishot-sections
 * Description: Figures with a label, as the prototype's Stats row. Only use figures the studio has confirmed.
 * Inserter: yes
 * Keywords: stats, figures, numbers
 *
 * The prototype's Stats (src/components/ui.jsx:159-170 at eafae59): dl.fo-stats.ish-stats[style=--n:{count}] >
 * div.fo-stat > dt.fo-stat__label + dd.fo-stat__value. Core Group saves and validates with tagName `dl`, `div`, `dt`
 * and `dd`, so the list semantics are kept (ruling R-2-4). A dt/dd group holds the text in a paragraph (Group holds
 * blocks, not text); the paragraph inherits the dt/dd type. The group filter (inc/groups.php) sets `--n` to the
 * number of stats. Values: the prototype's "06 Signature services" and "07 Portfolio categories" (src/data.js
 * `stats`). Plan §4.2: not placed on a page until the owner confirms the figures (Stage 3, open question Q-3).
 *
 * @package IShot\Theme
 */

?>
<!-- wp:group {"tagName":"dl","className":"fo-stats ish-stats","templateLock":"contentOnly","layout":{"type":"default"}} -->
<dl class="wp-block-group fo-stats ish-stats"><!-- wp:group {"className":"fo-stat","layout":{"type":"default"}} -->
<div class="wp-block-group fo-stat"><!-- wp:group {"tagName":"dt","className":"fo-stat__label","layout":{"type":"default"}} -->
<dt class="wp-block-group fo-stat__label"><!-- wp:paragraph -->
<p>Signature services</p>
<!-- /wp:paragraph --></dt>
<!-- /wp:group -->

<!-- wp:group {"tagName":"dd","className":"fo-stat__value","layout":{"type":"default"}} -->
<dd class="wp-block-group fo-stat__value"><!-- wp:paragraph -->
<p>06</p>
<!-- /wp:paragraph --></dd>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"fo-stat","layout":{"type":"default"}} -->
<div class="wp-block-group fo-stat"><!-- wp:group {"tagName":"dt","className":"fo-stat__label","layout":{"type":"default"}} -->
<dt class="wp-block-group fo-stat__label"><!-- wp:paragraph -->
<p>Portfolio categories</p>
<!-- /wp:paragraph --></dt>
<!-- /wp:group -->

<!-- wp:group {"tagName":"dd","className":"fo-stat__value","layout":{"type":"default"}} -->
<dd class="wp-block-group fo-stat__value"><!-- wp:paragraph -->
<p>07</p>
<!-- /wp:paragraph --></dd>
<!-- /wp:group --></div>
<!-- /wp:group --></dl>
<!-- /wp:group -->
