<?php
/**
 * Project cards: the Creative page's featured concepts (overlay, src/pages/Creative.jsx:54-62) or a project's previous
 * and next (adjacent, src/pages/Project.jsx:82-97) at eafae59, from the published projects. Prints nothing when there
 * is nothing to show (or the iShot Booking plugin, which owns the projects, is not active).
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var WP_Block             $block      The block, for its `postId` context.
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\ProjectCards::render( $attributes, (int) ( $block->context['postId'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in ProjectCards and Media.
