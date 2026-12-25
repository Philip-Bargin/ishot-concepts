<?php
/**
 * ishot/manage-booking: an empty shell so far.
 *
 * @package IShot\Booking
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Booking\Frontend\Blocks::shell( 'ishot/manage-booking' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Blocks::shell().
