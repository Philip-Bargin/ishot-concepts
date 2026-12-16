<?php
/**
 * Service tiles: the prototype's ServiceTiles (src/components/ui.jsx:103-117 at eafae59), from the published services.
 * Prints nothing when there is none (or the iShot Booking plugin, which owns services, is not active).
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\ServiceTiles::render( \IShot\Blocks\Services::published( \IShot\Blocks\ServiceTiles::ids( $attributes ), \IShot\Blocks\ServiceTiles::limit( $attributes ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in ServiceTiles::render().
