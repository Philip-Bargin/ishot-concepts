<?php
namespace IShot\Blocks;

/**
 * The `ishot/form-shell` block (ruling R-3-9; Task 3.3c): a form exactly as the prototype prints it at rest, which
 * sends nothing until Phase 3e replaces it with the booking plugin's own form.
 *
 * `enquiry` (default): the Contact page's ContactForm (src/pages/Contact.jsx:99-183, Field in
 * src/components/ui.jsx:207-239 at eafae59): the title, the six fields with the prototype's ids, types, autocomplete
 * and src/lib/validation.js `MAX` lengths, the consent check, the honeypot and the actions. The enquiry types are the
 * published services' titles (Services::published(), the prototype's `enquiryTypes`, data.js:130), then "General
 * question".
 *
 * Nothing is sent. The personal fields have no `name` (the prototype's controlled inputs have none either), so a
 * submit carries only the hidden marker `ishot_form_shell=enquiry`. With JavaScript, view.js stops the submit and
 * shows the alert the prototype prints when online enquiries are off (Contact.jsx:42-44, 168-173), which the form
 * carries in `data-ishot-failure`. Without it, the form posts to the same page and this block, seeing the marker,
 * prints the same alert. It reads no other field, stores nothing and echoes nothing back.
 *
 * `newsletter` (Task 3.5a): the journal's sign-up form (src/pages/Journal.jsx:25-42), the same way: a submit puts the
 * prototype's status (Journal.jsx:18-22, wording pending Q-7) in the form's place and the address is never sent.
 */
final class FormShell {

	public const MARKER  = 'ishot_form_shell';
	public const ENQUIRY = 'enquiry';

	public const NEWSLETTER = 'newsletter';

	/** src/lib/validation.js `MAX`. */
	private const MAX = array(
		'name'    => 100,
		'email'   => 254,
		'phone'   => 30,
		'message' => 2000,
	);

	/**
	 * The form, with the alert when this request is the form's own no-JS submit.
	 *
	 * @param array<string, mixed> $attributes   Block attributes (`variant`: `newsletter`; anything else is `enquiry`).
	 * @param array<string, mixed> $post         The request's POST fields (only the marker is read).
	 * @param string               $method       The request method.
	 * @param string               $studio_class The Studio class (a test seam for "booking plugin not active").
	 */
	public static function render( array $attributes, array $post, string $method, string $studio_class = 'IShot\Booking\Studio' ): string {
		if ( self::NEWSLETTER === ( $attributes['variant'] ?? '' ) ) {
			return self::newsletter( self::submitted( $post, $method, self::NEWSLETTER ) );
		}
		$failure = self::failure( self::email( $studio_class ) );
		$alert   = self::submitted( $post, $method, self::ENQUIRY ) ? $failure : '';

		// `action="#form-alert"` (review 3.3c r0, I-1): a no-JS submit reloads the same page opened at the alert, not at the
		// top of the page with the alert far below. With JavaScript the submit never leaves the page (view.js).
		$html  = '<form class="ish-form" method="post" action="#form-alert" novalidate aria-labelledby="form-title" data-ishot-failure="' . esc_attr( $failure ) . '">';
		$html .= '<h2 id="form-title" class="fo-h2">' . esc_html__( 'Send an enquiry', 'ishot-blocks' ) . '</h2>';
		$html .= '<div class="ish-form__row">'
			. self::field( 'f-name', __( 'Full name', 'ishot-blocks' ), true, '', '<input id="f-name" class="fo-input" aria-required="true" autocomplete="name" maxlength="' . self::MAX['name'] . '">' )
			. self::field( 'f-email', __( 'Email address', 'ishot-blocks' ), true, '', '<input id="f-email" class="fo-input" type="email" inputmode="email" aria-required="true" autocomplete="email" maxlength="' . self::MAX['email'] . '">' )
			. '</div>';
		$html .= '<div class="ish-form__row">'
			. self::field( 'f-phone', __( 'Phone number', 'ishot-blocks' ), false, __( 'Optional. We may call or WhatsApp you.', 'ishot-blocks' ), '<input id="f-phone" class="fo-input" type="tel" inputmode="tel" aria-describedby="f-phone-help" autocomplete="tel" maxlength="' . self::MAX['phone'] . '">' )
			. self::field( 'f-enquiry', __( 'Enquiry type', 'ishot-blocks' ), true, '', '<select id="f-enquiry" class="fo-select" aria-required="true">' . self::options() . '</select>' )
			. '</div>';
		$html .= self::field( 'f-date', __( 'Preferred date', 'ishot-blocks' ), false, __( "Optional. We'll confirm availability.", 'ishot-blocks' ), '<input id="f-date" class="fo-input" type="date" aria-describedby="f-date-help">' );
		$html .= self::field( 'f-message', __( 'Message', 'ishot-blocks' ), false, '', '<textarea id="f-message" class="fo-textarea" placeholder="' . esc_attr__( 'Tell us about your moment or idea', 'ishot-blocks' ) . '" maxlength="' . self::MAX['message'] . '"></textarea>' );
		$html .= '<div class="fo-field"><label class="fo-check" for="f-consent"><input id="f-consent" type="checkbox" aria-required="true"><span>'
			. esc_html__( 'I agree to iShot Concept using these details to reply to my enquiry.', 'ishot-blocks' ) . ' <span class="fo-req" aria-hidden="true">*</span></span></label></div>';
		$html .= '<div class="fo-sr" aria-hidden="true"><label for="f-botcheck">' . esc_html__( 'Leave this field empty', 'ishot-blocks' ) . '</label><input id="f-botcheck" type="text" tabindex="-1" autocomplete="off"></div>';
		$html .= $alert;
		$html .= '<div class="ish-actions"><button type="submit" class="fo-btn fo-btn--primary">' . esc_html__( 'Send message', 'ishot-blocks' ) . '</button>'
			. '<p class="fo-help"><span aria-hidden="true">*</span> ' . esc_html__( 'Required. We never share your details.', 'ishot-blocks' ) . '</p></div>';
		$html .= '<input type="hidden" name="' . self::MARKER . '" value="' . self::ENQUIRY . '">';
		return $html . '</form>';
	}

	/**
	 * Journal.jsx:25-42, or the status in its place after a no-JS submit. `action="#newsletter-title"`: the reply opens
	 * at the section's heading, right above the status, not at the top of the page.
	 */
	private static function newsletter( bool $submitted ): string {
		$status = self::newsletterStatus();
		if ( $submitted ) {
			return $status;
		}
		return '<form class="ish-stack" method="post" action="#newsletter-title" data-ishot-status="' . esc_attr( $status ) . '">'
			. '<label class="fo-label" for="nl-email">' . esc_html__( 'Email address', 'ishot-blocks' ) . '</label>'
			. '<div class="fo-newsletter"><input id="nl-email" class="fo-input" type="email" required autocomplete="email">'
			. '<button type="submit" class="fo-btn fo-btn--primary">' . esc_html__( 'Subscribe', 'ishot-blocks' ) . '</button></div>'
			. '<p class="fo-help">' . esc_html__( "One email when there's something worth reading. Unsubscribe any time.", 'ishot-blocks' ) . '</p>'
			. '<input type="hidden" name="' . self::MARKER . '" value="' . self::NEWSLETTER . '"></form>';
	}

	/** Journal.jsx:19-21. */
	public static function newsletterStatus(): string {
		return '<p class="body" role="status">' . esc_html__( 'Prototype: nothing was sent. Newsletter sign-up arrives in a later phase.', 'ishot-blocks' ) . '</p>';
	}

	/** Contact.jsx:168-173: the danger alert, "Online enquiries aren't switched on yet.", then the email sentence when there is an email. */
	public static function failure( string $email ): string {
		$text = __( "Online enquiries aren't switched on yet.", 'ishot-blocks' );
		if ( '' !== $email ) {
			/* translators: %s: the studio's email address. */
			$text .= ' ' . sprintf( __( 'Please email us at %s.', 'ishot-blocks' ), $email );
		}
		// `id="form-alert"`: the form action's target; the prototype's alert has no id (the one addition, fix round 1).
		return '<div id="form-alert" class="fo-alert fo-alert--danger" role="alert">' . Icons::svg( 'circle-alert' ) . '<p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * True for this form's own submit: a POST whose marker is exactly the variant.
	 *
	 * @param array<string, mixed> $post    The request's POST fields.
	 * @param string               $method  The request method.
	 * @param string               $variant This form's variant.
	 */
	private static function submitted( array $post, string $method, string $variant ): bool {
		return 'POST' === strtoupper( $method ) && isset( $post[ self::MARKER ] ) && $variant === $post[ self::MARKER ];
	}

	/** ui.jsx Field: label (with the required marker), the control, then the help line. */
	private static function field( string $id, string $label, bool $required, string $help, string $control ): string {
		return '<div class="fo-field"><label class="fo-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . ( $required ? '<span class="fo-req" aria-hidden="true"> *</span>' : '' ) . '</label>'
			. $control
			. ( '' === $help ? '' : '<p id="' . esc_attr( $id ) . '-help" class="fo-help">' . esc_html( $help ) . '</p>' )
			. '</div>';
	}

	private static function options(): string {
		$out = '<option value="">' . esc_html__( 'Choose one', 'ishot-blocks' ) . '</option>';
		foreach ( Services::published() as $service ) {
			$out .= '<option>' . esc_html( (string) $service['title'] ) . '</option>';
		}
		return $out . '<option>' . esc_html__( 'General question', 'ishot-blocks' ) . '</option>';
	}

	private static function email( string $studio_class ): string {
		$details = array( $studio_class, 'details' );
		if ( ! class_exists( $studio_class ) || ! is_callable( $details ) ) {
			return '';
		}
		$all = (array) $details();
		return is_string( $all['email'] ?? null ) ? $all['email'] : '';
	}
}
