<?php
/**
 * ishot/contact-form: the enquiry form of src/pages/Contact.jsx, printed by Frontend\ContactForm.
 *
 * @package IShot\Booking
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Booking\Frontend\ContactForm::markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in ContactForm and Blocks::shell().
