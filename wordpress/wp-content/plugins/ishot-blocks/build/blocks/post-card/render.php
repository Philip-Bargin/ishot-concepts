<?php
/**
 * Journal post card (R-3-8): BlogCard (src/components/ui.jsx:284-304) or the journal's featured article
 * (src/pages/Journal.jsx:59-81) at eafae59, for the Query Loop's post. Prints nothing without a post.
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var WP_Block             $block      The block, for its `postId` context.
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\PostCard::render( (array) $attributes, (int) ( $block->context['postId'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in PostCard, Notice and Media.
