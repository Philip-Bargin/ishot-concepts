<?php
/**
 * Post media (R-3-19): the current post's featured image (cover, src/pages/Project.jsx:36-40) or its gallery rhythm
 * with the content as text (rhythm, Project.jsx:62-79) at eafae59. Prints nothing when there is nothing to show.
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var WP_Block             $block      The block, for its `postId` context.
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\PostMedia::render( (array) $attributes, (int) ( $block->context['postId'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in PostMedia and Media.
