<?php
/**
 * Post details: the current post's category and location badges (src/pages/Project.jsx:49-52) or its excerpt lead
 * (Project.jsx:56-60) at eafae59. Prints nothing when they are empty.
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var WP_Block             $block      The block, for its `postId` context.
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\PostMeta::render( (array) $attributes, (int) ( $block->context['postId'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in PostMeta.
