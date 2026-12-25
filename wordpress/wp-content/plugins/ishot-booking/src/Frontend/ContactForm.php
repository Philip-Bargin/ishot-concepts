<?php
namespace IShot\Booking\Frontend;

use IShot\Booking\Catalog\ServiceCatalog;
use IShot\Booking\Studio;

/**
 * The enquiry form (src/pages/Contact.jsx), sent by blocks/contact-form/view.js to POST /contact. One difference from
 * the prototype, by owner decision Q-3: the message is required.
 *
 * Without the script nothing can be sent and nothing is asked: the ways to reach the studio take the fields' place.
 */
final class ContactForm {

	public const STORE = 'ishot/contact-form';

	/** The API's cap for the enquiry type (Rest\ContactController). */
	private const MAX_TYPE = 100;

	public static function markup(): string {
		wp_interactivity_state(
			self::STORE,
			array(
				'ready'      => false,
				'sending'    => false,
				'sent'       => false,
				'problem'    => '',
				'changes'    => 0,
				'hasProblem' => false,
				'busy'       => null,
				'texts'      => array(
					'messages' => FormMarkup::messages(),
					'date'     => __( 'Enter a full date, or leave it empty.', 'ishot-booking' ),
					'datePast' => __( 'Choose today or a later day.', 'ishot-booking' ),
					'problems' => self::problems(),
					'sending'  => __( 'Sending your message…', 'ishot-booking' ),
				),
			)
		);
		return Blocks::shell(
			self::STORE,
			'<div data-wp-bind--hidden="state.sent">' . self::form() . '</div>' . self::sent(),
			'class="ish-enquiry" data-wp-init="callbacks.start" data-wp-watch="callbacks.arrive"'
		);
	}

	private static function form(): string {
		$name    = __( 'Full name', 'ishot-booking' );
		$email   = __( 'Email address', 'ishot-booking' );
		$enquiry = __( 'Enquiry type', 'ishot-booking' );
		$date    = __( 'Preferred date', 'ishot-booking' );
		$message = __( 'Message', 'ishot-booking' );
		$max     = FormMarkup::MAX;
		// Printed twice, as in BookingFlow: a script that is blocked or broken is not seen by <noscript>.
		$no_script = FormMarkup::hasStudioLinks()
			? FormMarkup::contact( __( 'This form needs JavaScript. To reach us without it:', 'ishot-booking' ) )
			: FormMarkup::alert( 'info', '<p>' . esc_html__( 'This form needs JavaScript.', 'ishot-booking' ) . '</p>' );

		// The controls have no `name`, so the browser never puts what was typed into an address by itself.
		return '<form class="ish-form" novalidate aria-labelledby="form-title">'
			. '<h2 id="form-title" class="fo-h2">' . esc_html__( 'Send an enquiry', 'ishot-booking' ) . '</h2>'
			. '<noscript>' . $no_script . '</noscript>'
			. FormMarkup::errorSummary(
				'f-errors',
				array(
					'f-name'    => $name,
					'f-email'   => $email,
					'f-enquiry' => $enquiry,
					'f-date'    => $date,
					'f-message' => $message,
					'f-consent' => __( 'Consent', 'ishot-booking' ),
				)
			)
			. '<div class="ish-form__row">'
			. FormMarkup::field( 'f-name', $name, static fn( string $a ): string => "<input {$a} class=\"fo-input\" autocomplete=\"name\" maxlength=\"{$max['name']}\">", true )
			. FormMarkup::field( 'f-email', $email, static fn( string $a ): string => "<input {$a} class=\"fo-input\" type=\"email\" inputmode=\"email\" autocomplete=\"email\" maxlength=\"{$max['email']}\">", true )
			. '</div><div class="ish-form__row">'
			. FormMarkup::field( 'f-phone', __( 'Phone number', 'ishot-booking' ), static fn( string $a ): string => "<input {$a} class=\"fo-input\" type=\"tel\" inputmode=\"tel\" autocomplete=\"tel\" maxlength=\"{$max['phone']}\">", false, __( 'Optional. We may call or WhatsApp you.', 'ishot-booking' ) )
			. FormMarkup::field( 'f-enquiry', $enquiry, static fn( string $a ): string => "<select {$a} class=\"fo-select\">" . self::options() . '</select>', true )
			. '</div>'
			// `min` may be from a cached page: then it is too early, never too late, and the API still checks.
			. FormMarkup::field( 'f-date', $date, static fn( string $a ): string => "<input {$a} class=\"fo-input\" type=\"date\" min=\"" . esc_attr( (string) wp_date( 'Y-m-d' ) ) . '">', false, __( "Optional. We'll confirm availability.", 'ishot-booking' ) )
			. FormMarkup::field( 'f-message', $message, static fn( string $a ): string => "<textarea {$a} class=\"fo-textarea\" placeholder=\"" . esc_attr__( 'Tell us about your moment or idea', 'ishot-booking' ) . "\" maxlength=\"{$max['message']}\"></textarea>", true )
			. FormMarkup::consent( 'f-consent', FormMarkup::consentLabel( __( 'I agree to iShot Concept using these details to reply to my enquiry.', 'ishot-booking' ) ) )
			. FormMarkup::honeypot( 'f-botcheck' )
			. '<div class="ish-enquiry__wait" data-wp-bind--hidden="state.ready">' . $no_script . '</div>'
			. '<div id="f-problem" class="fo-alert fo-alert--danger" role="alert" data-wp-bind--hidden="!state.hasProblem">' . FormMarkup::icon( 'danger' ) . '<p data-wp-text="state.problem"></p></div>'
			. '<div class="ish-actions" data-wp-bind--hidden="!state.ready"><button type="submit" class="fo-btn fo-btn--primary" data-wp-bind--disabled="!state.ready" data-wp-bind--aria-busy="state.busy">' . esc_html__( 'Send message', 'ishot-booking' ) . '</button>'
			. '<p class="fo-help"><span aria-hidden="true">*</span> ' . esc_html__( 'Required. We never share your details.', 'ishot-booking' ) . '</p></div></form>';
	}

	private static function sent(): string {
		return '<div id="f-sent" class="fo-alert fo-alert--success" role="status" data-wp-bind--hidden="!state.sent">' . FormMarkup::icon( 'success' )
			. '<div class="ish-stack"><strong>' . esc_html__( 'Message sent.', 'ishot-booking' ) . '</strong>'
			. '<p>' . esc_html__( "Thank you. We'll reply by email shortly to talk through your session.", 'ishot-booking' ) . '</p>'
			. '<button type="button" class="fo-btn fo-btn--text" data-wp-on--click="actions.again">' . esc_html__( 'Send another message', 'ishot-booking' ) . '</button></div></div>';
	}

	/** The prototype's `enquiryTypes`: the services, then "General question". */
	private static function options(): string {
		$options = '<option value="">' . esc_html__( 'Choose one', 'ishot-booking' ) . '</option>';
		foreach ( array_merge( ServiceCatalog::publishedTitles(), array( __( 'General question', 'ishot-booking' ) ) ) as $title ) {
			$value    = trim( mb_substr( $title, 0, self::MAX_TYPE ) );
			$options .= '<option' . ( $value === $title ? '' : ' value="' . esc_attr( $value ) . '"' ) . '>' . esc_html( $title ) . '</option>';
		}
		return $options;
	}

	/**
	 * Why the message was not sent, or may not have been, by the `kind` of blocks/contact-form/send.js. None says more
	 * than the server's answer guarantees; what was typed stays in every case.
	 *
	 * @return array<string, string>
	 */
	private static function problems(): array {
		$email = Studio::details()['email'];
		/* translators: %s: the studio's email address. */
		$or = '' === $email ? '' : ' ' . sprintf( __( 'Or email us at %s.', 'ishot-booking' ), $email );
		return array_map(
			static fn( string $text ): string => $text . $or,
			array(
				'invalid'  => __( 'Your message was not accepted. Please check your details and send it again.', 'ishot-booking' ),
				'limited'  => __( 'Too many messages. Please wait up to 30 minutes and send it again.', 'ishot-booking' ),
				'notSaved' => __( 'We could not save your message. Please send it again in a moment.', 'ishot-booking' ),
				'reused'   => __( 'This message was not sent, because an earlier version had already arrived. To send this one too, press Send message again.', 'ishot-booking' ),
				'refused'  => __( "We couldn't send your message.", 'ishot-booking' ),
				'unknown'  => __( "We couldn't confirm that your message arrived. Please send it again: unless you change it, we get it only once.", 'ishot-booking' ),
			)
		);
	}
}
