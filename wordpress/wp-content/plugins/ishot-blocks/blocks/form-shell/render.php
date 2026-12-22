<?php
/**
 * Form shell (R-3-9): the Contact page's or the newsletter's form at rest; a no-JS submit (its marker only) prints the
 * "not switched on" alert or status. Nothing else of the request is read, stored or printed.
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

$ishot_method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get';
// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nothing is changed or stored: only the marker's presence is read, to print a fixed notice.
$ishot_post = isset( $_POST[ \IShot\Blocks\FormShell::MARKER ] ) && is_string( $_POST[ \IShot\Blocks\FormShell::MARKER ] ) ? array( \IShot\Blocks\FormShell::MARKER => sanitize_key( wp_unslash( $_POST[ \IShot\Blocks\FormShell::MARKER ] ) ) ) : array();

echo \IShot\Blocks\FormShell::render( (array) $attributes, $ishot_post, $ishot_method ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped in FormShell::render().
