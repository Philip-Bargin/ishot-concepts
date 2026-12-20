<?php
/**
 * Night mode toggle: the prototype's `ThemeToggle` button (`Footer.jsx`).
 *
 * The server cannot know the stored choice, so it always prints the cache-safe default
 * (`aria-pressed="false"`); view.js syncs it from the document on hydration.
 *
 * Task 3.2: until its Interactivity region hydrates the button can do nothing, so it is printed `hidden` and
 * revealed by callbacks.sync (`ready`). Without JavaScript it stays hidden: Night mode needs scripts.
 *
 * @package IShot\Theme
 */

defined( 'ABSPATH' ) || exit;

$ishot_context = wp_interactivity_data_wp_context(
	array(
		'storageKey' => ishot_theme_storage_key(),
		'pressed'    => false,
		'ready'      => false,
	)
);
?>
<button type="button" class="ish-linkbtn" aria-pressed="false" hidden data-wp-interactive="ishot/theme" <?php echo $ishot_context; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?> data-wp-init="callbacks.sync" data-wp-on--click="actions.toggle" data-wp-bind--aria-pressed="context.pressed" data-wp-bind--hidden="!context.ready"><?php echo esc_html__( 'Night mode', 'ishot-concept' ); ?></button>
