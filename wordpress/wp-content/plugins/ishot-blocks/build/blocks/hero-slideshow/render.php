<?php
/**
 * Photo hero: the prototype's HeroSlideshow (src/components/HeroSlideshow.jsx, Home.jsx:36-52) or the static Creative
 * hero (src/pages/Creative.jsx:16-42), printed in its safe (paused) state. The content is the block's own; images are
 * attachments, so the block needs no other plugin.
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\HeroSlideshow::render( \IShot\Blocks\HeroSlideshow::data( $attributes ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in HeroSlideshow::render() and Media::cover().
