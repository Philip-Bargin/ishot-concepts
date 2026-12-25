<?php
/**
 * ishot/manage-booking: src/pages/ManageBooking.jsx, printed by Frontend\ManagePanel. The server never sees the link's token.
 *
 * @package IShot\Booking
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in ManagePanel::markup() and Blocks::shell().
echo \IShot\Booking\Frontend\Blocks::shell( 'ishot/manage-booking', \IShot\Booking\Frontend\ManagePanel::markup(), 'data-wp-init="callbacks.start"' );
