<?php
namespace IShot\Booking\Frontend;

use IShot\Booking\Studio;

/**
 * Field markup shared by the booking and contact forms: the prototype's Field and ErrorSummary
 * (src/components/ui.jsx), alerts, consent check and honeypot. Each error line is
 * printed empty and `hidden`; blocks/shared/errors.js fills its <span>, shows it, and then adds its id to the control's
 * aria-describedby with aria-invalid.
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

	/** Lucide icons, as in ishot-blocks (which needs this plugin, not the other way round). */
	private const CIRCLE_ALERT = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="square" stroke-linejoin="round" class="lucide lucide-circle-alert" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"></circle><line x1="12" x2="12" y1="8" y2="12"></line><line x1="12" x2="12.01" y1="16" y2="16"></line></svg>';
	private const CIRCLE_CHECK = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="square" stroke-linejoin="round" class="lucide lucide-circle-check" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"></circle><path d="m9 12 2 2 4-4"></path></svg>';
	private const INFO         = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="square" stroke-linejoin="round" class="lucide lucide-info" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"></circle><path d="M12 16v-4"></path><path d="M12 8h.01"></path></svg>';

	/** Alert type => classes, role, icon. An info box is part of the page, not news, so it has no role. */
	private const ALERTS = array(
		'danger'  => array( 'fo-alert fo-alert--danger', 'alert', self::CIRCLE_ALERT ),
		'success' => array( 'fo-alert fo-alert--success', 'status', self::CIRCLE_CHECK ),
		'info'    => array( 'fo-alert ish-alert--info', '', self::INFO ),
	);

	/**
	 * Label, control, help line and error line.
	 *
	 * @param string   $id       The control's id; the help line is `{id}-help`, the error line `{id}-error`.
	 * @param string   $label    Plain text.
	 * @param callable $control  Gets the attributes every control needs (id, aria-describedby for the help line,
	 *                           aria-required), escaped, and returns the control's HTML with them.
	 * @param bool     $required Shows the marker.
	 * @param string   $help     Plain text.
	 * @phpstan-param callable( string ): string $control
	 */
	public static function field( string $id, string $label, callable $control, bool $required = false, string $help = '' ): string {
		$attributes = 'id="' . esc_attr( $id ) . '"'
			. ( '' === $help ? '' : ' aria-describedby="' . esc_attr( $id ) . '-help"' )
			. ( $required ? ' aria-required="true"' : '' );
		return '<div class="fo-field"><label class="fo-label" for="' . esc_attr( $id ) . '">' . esc_html( $label )
			. ( $required ? '<span class="fo-req" aria-hidden="true"> *</span>' : '' ) . '</label>'
			. $control( $attributes )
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

	/**
	 * The label of a consent check, with a link to the privacy page when the site has one: HTML for consent().
	 *
	 * @param string $label Plain text.
	 */
	public static function consentLabel( string $label ): string {
		$privacy = get_privacy_policy_url();
		// A new tab: this page keeps nothing that was typed.
		return '' === $privacy ? esc_html( $label ) : esc_html( $label ) . ' <a href="' . esc_url( $privacy ) . '" target="_blank" rel="noopener">' . esc_html__( 'Privacy notice', 'ishot-booking' )
			. '<span class="fo-sr"> ' . esc_html__( '(opens in a new tab)', 'ishot-booking' ) . '</span></a>';
	}

	/**
	 * An optional check, unticked: a choice, so it has no marker and no error line.
	 *
	 * @param string $id    The checkbox's id; the help line is `{id}-help`.
	 * @param string $label Plain text.
	 * @param string $help  Plain text.
	 */
	public static function check( string $id, string $label, string $help ): string {
		return '<div class="fo-field"><label class="fo-check" for="' . esc_attr( $id ) . '"><input id="' . esc_attr( $id ) . '" type="checkbox" aria-describedby="' . esc_attr( $id ) . '-help">'
			. '<span>' . esc_html( $label ) . '</span></label><p id="' . esc_attr( $id ) . '-help" class="fo-help">' . esc_html( $help ) . '</p></div>';
	}

	/**
	 * The error summary, printed hidden with one hidden item per field. blocks/shared/errors.js fills it and
	 * shows it on a failed submit.
	 *
	 * @param string                $id     The summary's id.
	 * @param array<string, string> $fields Control id => label (plain text), in the form's order.
	 */
	public static function errorSummary( string $id, array $fields ): string {
		$items  = '';
		$titles = array();
		foreach ( $fields as $field => $label ) {
			$items .= '<li hidden><a href="#' . esc_attr( $field ) . '">' . esc_html( $label ) . ': <span></span></a></li>';
			$number = count( $titles ) + 1;
			/* translators: %d: number of fields with an error. */
			$titles[] = sprintf( _n( 'There is %d problem to fix.', 'There are %d problems to fix.', $number, 'ishot-booking' ), $number );
		}
		return '<div id="' . esc_attr( $id ) . '" tabindex="-1" class="fo-alert fo-alert--danger" role="alert" data-titles="' . esc_attr( (string) wp_json_encode( $titles ) ) . '" hidden>'
			. self::CIRCLE_ALERT . '<div><strong></strong><ul>' . $items . '</ul></div></div>';
	}

	/**
	 * An alert with its icon. moveFocus() can focus it as it is.
	 *
	 * @param string $type    danger, success or info.
	 * @param string $content HTML, already escaped: a <p>, or a <div class="ish-stack"> with several parts.
	 * @param string $id      Optional.
	 * @param bool   $hidden  Printed hidden, for the script to fill and show.
	 * @param string $css     More classes, such as `ish-measure`.
	 * @phpstan-param 'danger'|'success'|'info' $type
	 */
	public static function alert( string $type, string $content, string $id = '', bool $hidden = false, string $css = '' ): string {
		list( $classes, $role, $icon ) = self::ALERTS[ $type ];
		return '<div' . ( '' === $id ? '' : ' id="' . esc_attr( $id ) . '"' ) . ' class="' . $classes . ( '' === $css ? '' : ' ' . esc_attr( $css ) ) . '"'
			. ( '' === $role ? '' : ' role="' . $role . '"' ) . ( $hidden ? ' hidden' : '' ) . '>' . $icon . $content . '</div>';
	}

	/**
	 * The icon of an alert whose box the caller prints itself, for its directives.
	 *
	 * @param string $type As for alert().
	 * @phpstan-param 'danger'|'success'|'info' $type
	 */
	public static function icon( string $type ): string {
		return self::ALERTS[ $type ][2];
	}

	/**
	 * A lead and the ways to reach the studio.
	 *
	 * @param string $lead Plain text.
	 */
	public static function contact( string $lead ): string {
		return self::alert( 'info', '<div><p>' . esc_html( $lead ) . '</p>' . self::studioLinks() . '</div>', '', false, 'ish-measure' );
	}

	/** Whether the studio has confirmed any way to reach it. */
	public static function hasStudioLinks(): bool {
		return array() !== self::confirmedLinks();
	}

	/** The ways to reach the studio: those it has confirmed, else the contact page. */
	public static function studioLinks(): string {
		$links = self::confirmedLinks();
		if ( array() === $links ) {
			$links[] = '<a href="' . esc_url( home_url( '/contact/' ) ) . '">' . esc_html__( 'Contact', 'ishot-booking' ) . '</a>';
		}
		return '<ul><li>' . implode( '</li><li>', $links ) . '</li></ul>';
	}

	/** @return list<string> HTML. */
	private static function confirmedLinks(): array {
		$studio = Studio::details();
		$links  = array();
		if ( null !== $studio['phone_href'] ) {
			$links[] = esc_html__( 'Phone:', 'ishot-booking' ) . ' <a href="' . esc_url( $studio['phone_href'], array( 'tel' ) ) . '">' . esc_html( $studio['phone'] ) . '</a>';
		}
		if ( null !== $studio['whatsapp_url'] ) {
			$links[] = '<a href="' . esc_url( $studio['whatsapp_url'] ) . '">' . esc_html__( 'WhatsApp', 'ishot-booking' ) . '</a>';
		}
		if ( '' !== $studio['email'] ) {
			$links[] = esc_html__( 'Email:', 'ishot-booking' ) . ' <a href="' . esc_url( 'mailto:' . $studio['email'] ) . '">' . esc_html( $studio['email'] ) . '</a>';
		}
		return $links;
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
		return '<p id="' . esc_attr( $id ) . '-error" class="fo-error" hidden>' . self::CIRCLE_ALERT . '<span></span></p>';
	}
}
