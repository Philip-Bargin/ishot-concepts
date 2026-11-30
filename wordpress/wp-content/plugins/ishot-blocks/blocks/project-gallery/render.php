<?php
/**
 * Portfolio gallery: the prototype's Gallery (src/components/Gallery.jsx, Home.jsx:137) or the Portfolio page's gallery
 * (src/pages/Portfolio.jsx:29-64), from the category-tagged attachments (ruling R-2-10). Prints nothing when the iShot
 * Booking plugin (which owns the categories) is not active, and nothing in `recent` mode when there is no photo.
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\ProjectGallery::render( \IShot\Blocks\ProjectGallery::data( $attributes ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in ProjectGallery::render() and Media::photo().
