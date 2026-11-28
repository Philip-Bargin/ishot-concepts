<?php
/**
 * Category marquee: the prototype's Marquee (src/components/ui.jsx:173-201), printed paused (the safe state). Prints
 * nothing when there are no `ishot_category` terms, or when the iShot Booking plugin (which owns them) is not active.
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\Marquee::fromTerms( (string) ( $attributes['label'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in Marquee::render().
