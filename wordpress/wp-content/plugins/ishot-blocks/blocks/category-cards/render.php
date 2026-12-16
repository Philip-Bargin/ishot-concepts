<?php
/**
 * Category cards: Home's explore-the-work grid (src/pages/Home.jsx:110-114, CategoryCard in src/components/ui.jsx:119-128
 * at eafae59), from the portfolio categories. Prints nothing when there is no card (or the iShot Booking plugin, which
 * owns the categories, is not active).
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\CategoryCards::render( \IShot\Blocks\CategoryCards::data( $attributes ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in CategoryCards::render() and Media.
