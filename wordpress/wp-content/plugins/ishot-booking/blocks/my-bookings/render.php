<?php
/**
 * ishot/my-bookings: an empty shell so far.
 *
 * @package IShot\Booking
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Booking\Frontend\Blocks::shell( 'ishot/my-bookings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Blocks::shell().
