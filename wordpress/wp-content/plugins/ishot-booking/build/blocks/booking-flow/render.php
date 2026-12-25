<?php
/**
 * ishot/booking-flow: src/pages/Book.jsx below its title, printed by Frontend\BookingFlow. `?service=ID` (from "Book
 * this") chooses the service.
 *
 * @package IShot\Booking
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a link anyone may follow; it only preselects a service.
$ishot_service = isset( $_GET['service'] ) && is_string( $_GET['service'] ) ? sanitize_text_field( wp_unslash( $_GET['service'] ) ) : '';

echo \IShot\Booking\Frontend\BookingFlow::markup( $ishot_service ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in BookingFlow::markup().
