<?php
/**
 * ishot/my-bookings: src/pages/Account.jsx, printed by Frontend\AccountPage for this visitor, with the page's title.
 *
 * @package IShot\Booking
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in AccountPage::markup() and Blocks::shell().
echo \IShot\Booking\Frontend\Blocks::shell( 'ishot/my-bookings', \IShot\Booking\Frontend\AccountPage::markup(), 'data-wp-init="callbacks.start"' );
