<?php
/**
 * Share links: the prototype's Share (src/pages/Article.jsx:26-56 at eafae59) for the current post: WhatsApp and email
 * share links and a Copy link button. Only on a singular view (the block context's post, else the global post) or in the
 * editor preview (the post being edited); anywhere else, and without a post, nothing is printed (ShareLinks::postIdFor).
 *
 * @package IShot\Blocks
 *
 * @var WP_Block $block The block instance.
 */

defined( 'ABSPATH' ) || exit;

$ishot_post_id = \IShot\Blocks\ShareLinks::postIdFor( $block->context, is_singular(), wp_is_serving_rest_request(), (int) get_the_ID() );

echo \IShot\Blocks\ShareLinks::render( \IShot\Blocks\ShareLinks::data( $ishot_post_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in ShareLinks::render().
