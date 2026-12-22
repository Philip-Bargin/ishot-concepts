<?php
/**
 * Title: Blog cards
 * Slug: ishot-concept/blog-card
 * Categories: ishot-sections
 * Description: The three newest journal posts as cards: photo, category, read time, title, excerpt and date. The cards follow the posts, so there is nothing to type.
 * Inserter: yes
 * Keywords: journal, blog, posts, cards
 *
 * The prototype's BlogCard (src/components/ui.jsx:284-304) in its three-column grid (src/pages/Journal.jsx:97-101 at
 * eafae59): core/query > core/post-template.fo-grid.ish-grid-3 > ishot/post-card (Task 3.5a, R-2-9). theme.css takes the
 * list's own boxes away, so each card is a grid cell.
 *
 * @package IShot\Theme
 */

?>
<!-- wp:query {"queryId":1,"query":{"perPage":3,"pages":0,"offset":0,"postType":"post","order":"desc","orderBy":"date","author":"","search":"","exclude":[],"sticky":"","inherit":false},"layout":{"type":"default"}} -->
<div class="wp-block-query"><!-- wp:post-template {"className":"fo-grid ish-grid-3","layout":{"type":"default"}} -->
<!-- wp:ishot/post-card /-->
<!-- /wp:post-template --></div>
<!-- /wp:query -->
