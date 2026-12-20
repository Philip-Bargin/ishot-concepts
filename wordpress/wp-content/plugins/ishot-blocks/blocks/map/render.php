<?php
/**
 * Map (R-3-22): the prototype's Google Maps embed of the `place` attribute, else the Studio address; nothing when
 * neither is set.
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\Map::fromAttributes( (array) $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Map::render().
