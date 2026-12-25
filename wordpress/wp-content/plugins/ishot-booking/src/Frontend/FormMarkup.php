<?php
namespace IShot\Booking\Frontend;

/**
 * Field markup shared by the booking and contact forms: the prototype's Field (src/components/ui.jsx), consent check
 * and honeypot. Each error line is printed empty and `hidden`; the script fills its <span>, shows it, and then adds its
 * id to the control's aria-describedby with aria-invalid.
 */
final class FormMarkup {

	/** Input length caps, the API's own; the same as MAX in blocks/shared/validation.js. */
	public const MAX = array(
		'name'     => 100,
		'email'    => 254,
		'phone'    => 30,
		'location' => 120,
		'message'  => 2000,
	);

	/** Lucide circle-alert, as in ishot-blocks (which needs this plugin, not the other way round). */
	private const ALERT = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="square" stroke-linejoin="round" class="lucide lucide-circle-alert" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"></circle><line x1="12" x2="12" y1="8" y2="12"></line><line x1="12" x2="12.01" y1="16" y2="16"></line></svg>';

	/**
	 * Label, control, help line and error line.
	 *
	 * @param string $id      The control's id; the help line is `{id}-help`, the error line `{id}-error`.
	 * @param string $label   Plain text.
	 * @param string $control HTML, already escaped, with this id (and aria-describedby="{id}-help" when there is help).
	 * @param bool   $required Shows the marker; the control carries its own aria-required.
	 * @param string $help    Plain text.
	 */
	public static function field( string $id, string $label, string $control, bool $required = false, string $help = '' ): string {
		return '<div class="fo-field"><label class="fo-label" for="' . esc_attr( $id ) . '">' . esc_html( $label )
			. ( $required ? '<span class="fo-req" aria-hidden="true"> *</span>' : '' ) . '</label>'
			. $control
			. ( '' === $help ? '' : '<p id="' . esc_attr( $id ) . '-help" class="fo-help">' . esc_html( $help ) . '</p>' )
			. self::error( $id ) . '</div>';
	}

	/**
	 * The required consent check.
	 *
	 * @param string $id    The checkbox's id.
	 * @param string $label HTML, already escaped (it may link to the privacy page).
	 */
	public static function consent( string $id, string $label ): string {
		return '<div class="fo-field"><label class="fo-check" for="' . esc_attr( $id ) . '"><input id="' . esc_attr( $id ) . '" type="checkbox" aria-required="true">'
			. '<span>' . $label . ' <span class="fo-req" aria-hidden="true">*</span></span></label>' . self::error( $id ) . '</div>';
	}

	/** The `website` field people never see: the API stores nothing when it is filled in. */
	public static function honeypot( string $id ): string {
		return '<div class="fo-sr" aria-hidden="true"><label for="' . esc_attr( $id ) . '">' . esc_html__( 'Leave this field empty', 'ishot-booking' ) . '</label>'
			. '<input id="' . esc_attr( $id ) . '" name="website" type="text" tabindex="-1" autocomplete="off"></div>';
	}

	/** @return array<string, string> The translated texts for validate() in blocks/shared/validation.js, by its keys. */
	public static function messages(): array {
		return array(
			'name'         => __( 'Enter your name.', 'ishot-booking' ),
			'email'        => __( 'Enter your email address.', 'ishot-booking' ),
			'email_format' => __( 'Enter an email address like name@example.com.', 'ishot-booking' ),
			'enquiry'      => __( 'Choose what your enquiry is about.', 'ishot-booking' ),
			'consent'      => __( 'Tick the box so we can reply to you.', 'ishot-booking' ),
			'message'      => __( 'Write at least 10 characters.', 'ishot-booking' ),
		);
	}

	private static function error( string $id ): string {
		return '<p id="' . esc_attr( $id ) . '-error" class="fo-error" hidden>' . self::ALERT . '<span></span></p>';
	}
}
