<?php
/**
 * Title: Stats
 * Slug: ishot-concept/stats
 * Categories: ishot-sections
 * Description: The number of published services and of portfolio categories, counted live, as the prototype's Stats row. A figure of zero is not shown.
 * Inserter: yes
 * Keywords: stats, figures, numbers
 *
 * The prototype's Stats (src/components/ui.jsx:159-170 at eafae59): dl.fo-stats.ish-stats[style=--n:{count}] >
 * div.fo-stat > dt.fo-stat__label + dd.fo-stat__value. Core Group saves and validates with tagName `dl`, `div`, `dt`
 * and `dd`, so the list semantics are kept (ruling R-2-4). A dt/dd group holds the text in a paragraph (Group holds
 * blocks, not text); the paragraph inherits the dt/dd type. Labels: the prototype's "Signature services" and
 * "Portfolio categories" (src/data.js `stats`). Values: owner decision Q-3 (b), 2026-12-19 (Task 3.2): counted live,
 * so they are sourced by construction. Each value paragraph's content is bound to the ishot-blocks `ishot/counts`
 * source (`services`: the published services the services band shows; `categories`: the portfolio categories the
 * gallery's chips show), a two-digit numeral as the prototype's "06" and "07". Nothing is saved as the figure, so
 * without the source no unsourced number prints. The group filter (inc/groups.php) leaves out a stat whose value is
 * empty (a count of 0), the whole row when none is left, and sets `--n` to the number of stats printed.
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
<dd class="wp-block-group fo-stat__value"><!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"ishot/counts","args":{"key":"services"}}}}} -->
<p></p>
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
<dd class="wp-block-group fo-stat__value"><!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"ishot/counts","args":{"key":"categories"}}}}} -->
<p></p>
<!-- /wp:paragraph --></dd>
<!-- /wp:group --></div>
<!-- /wp:group --></dl>
<!-- /wp:group -->
