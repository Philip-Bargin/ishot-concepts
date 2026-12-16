<?php
/**
 * Meet the founder: the prototype's Founder (src/components/Founder.jsx:10-37 at eafae59), in its placeholder state
 * (labelled, with the notice) until the owner approves it. An approved profile without a name or biography prints
 * nothing. The content is the block's own, so the block needs no other plugin.
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\Founder::render( \IShot\Blocks\Founder::data( $attributes ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in Founder::render() and Media.
