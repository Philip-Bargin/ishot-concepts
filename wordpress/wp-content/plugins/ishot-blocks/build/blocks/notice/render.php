<?php
/**
 * Sample content notice: the prototype's PrototypeNotice (src/components/ui.jsx) for the current
 * post while its content_status is placeholder, otherwise nothing. The post comes from the block
 * context (singular templates, the editor preview), else the loop. The `message` attribute is the text after the label
 * (R-3-11), as the prototype's children.
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var WP_Block             $block      The block instance.
 */

defined( 'ABSPATH' ) || exit;

$ishot_post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();

$ishot_message = is_string( $attributes['message'] ?? null ) ? $attributes['message'] : '';

echo \IShot\Blocks\Notice::forPost( $ishot_post_id, $ishot_message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in Notice::render().
