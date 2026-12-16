<?php
/**
 * Share links: the prototype's Share (src/pages/Article.jsx:26-56 at eafae59) for the current post: WhatsApp and email
 * share links and a Copy link button. The post comes from the block context (singular templates), else the loop (the
 * editor preview); without a post nothing is printed.
 *
 * @package IShot\Blocks
 *
 * @var WP_Block $block The block instance.
 */

defined( 'ABSPATH' ) || exit;

$ishot_post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();

echo \IShot\Blocks\ShareLinks::render( \IShot\Blocks\ShareLinks::data( $ishot_post_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in ShareLinks::render().
