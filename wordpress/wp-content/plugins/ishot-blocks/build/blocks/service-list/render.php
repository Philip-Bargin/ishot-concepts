<?php
/**
 * Service details: the Services page's list (src/pages/Services.jsx:21-47 at eafae59), from the published services.
 * Prints nothing when there is none (or the iShot Booking plugin, which owns services, is not active).
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\ServiceList::render( \IShot\Blocks\Services::published( \IShot\Blocks\ServiceTiles::ids( $attributes ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in ServiceList::render() and Media.
