<?php
/**
 * Map (R-3-22, Q-8): the `place` attribute, else the Studio address, with a "Show map" button that loads the prototype's
 * Google Maps embed; nothing when neither is set.
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\Map::fromAttributes( (array) $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Map::render().
