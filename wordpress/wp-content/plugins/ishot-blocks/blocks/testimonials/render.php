<?php
/**
 * Testimonials: the prototype's Testimonials (src/components/Testimonials.jsx:13-69 at eafae59), from the published,
 * consented and approved testimonials. Prints nothing with fewer than three (or without the iShot Booking plugin, which
 * owns testimonials).
 *
 * @package IShot\Blocks
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\Testimonials::render( \IShot\Blocks\Testimonials::approved() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in Testimonials::render().
