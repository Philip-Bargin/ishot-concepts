<?php
namespace IShot\Blocks;

/**
 * The studio's contact lines from Studio::details(). Used by the `ishot/contact-details` block.
 *
 * - `footer` variant: the Visit column of the prototype's Footer (src/components/Footer.jsx), printed as direct
 *   children of the column with no wrapper of its own. Each line is left out when its value is empty.
 * - `contact` variant: the Contact page's list (src/pages/Contact.jsx:200-218 at eafae59),
 *   `div.ish-contact-list` > one `div` per Studio, Phone and Email. A group is left out when its value is empty,
 *   and the whole list when all three are. The two notes ("studio & on-location", "Call or WhatsApp") are block
 *   attributes with the prototype's defaults; an empty note is left out (ruling R-2-7).
 * In both, a phone without a dialable `phone_href` prints as text in a <span> (the prototype always linked `tel:`;
 * the booking plugin only gives a href for a number it can dial).
 */
final class ContactDetails {

	/**
	 * Markup for the studio's details. The booking plugin owns them; while it is not loaded, the saved ones are printed.
	 *
	 * @param string               $variant      Block variant.
	 * @param string               $studio_class The Studio class to read (a test seam for "plugin not active").
	 * @param array<string, mixed> $notes        `addressNote` and `phoneNote` (contact variant only).
	 */
	public static function fromStudio( string $variant = 'footer', string $studio_class = 'IShot\Booking\Studio', array $notes = array() ): string {
		$details = array( $studio_class, 'details' );
		if ( ! class_exists( $studio_class ) || ! is_callable( $details ) ) {
			return self::render( self::saved(), $variant, $notes );
		}
		return self::render( (array) $details(), $variant, $notes );
	}

	/**
	 * The details as iShot Booking stored them, for a site on which it is switched off: people must still be able to reach
	 * the studio. Stricter than Studio::details(): what the studio has not confirmed is left out on every site, and the
	 * phone number is not linked.
	 *
	 * @return array{phone: string, email: string, address: string}
	 */
	private static function saved(): array {
		$stored = get_option( 'ishot_booking_settings', array() );
		$stored = is_array( $stored ) ? $stored : array();
		$held   = is_array( $stored['studio_unconfirmed'] ?? null ) ? $stored['studio_unconfirmed'] : array();
		$get    = static fn( string $name, string $key ): string => is_string( $stored[ $key ] ?? null ) && ! in_array( $name, $held, true ) ? $stored[ $key ] : '';
		$email  = $get( 'email', 'studio_public_email' );
		return array(
			'phone'   => $get( 'phone', 'studio_phone' ),
			'email'   => is_email( $email ) ? $email : '',
			'address' => $get( 'address', 'studio_address' ),
		);
	}

	/**
	 * Pure: the markup for a details array. An unknown variant prints the footer lines.
	 *
	 * @param array{phone?: mixed, phone_href?: mixed, email?: mixed, address?: mixed} $details Studio::details() shape.
	 * @param string                                                                   $variant Block variant.
	 * @param array<string, mixed>                                                     $notes   `addressNote` and `phoneNote` (contact variant only).
	 */
	public static function render( array $details, string $variant = 'footer', array $notes = array() ): string {
		return match ( $variant ) {
			'contact' => self::contact( $details, $notes ),
			default   => self::footer( $details ),
		};
	}

	/**
	 * The trimmed values both variants print, with the dialable href (or '').
	 *
	 * @param array{phone?: mixed, phone_href?: mixed, email?: mixed, address?: mixed} $details Studio::details() shape.
	 * @return array{address: string, phone: string, href: string, email: string}
	 */
	private static function values( array $details ): array {
		return array(
			'address' => trim( (string) ( $details['address'] ?? '' ) ),
			'phone'   => trim( (string) ( $details['phone'] ?? '' ) ),
			'href'    => is_string( $details['phone_href'] ?? null ) ? esc_url( $details['phone_href'], array( 'tel' ) ) : '',
			'email'   => trim( (string) ( $details['email'] ?? '' ) ),
		);
	}

	/**
	 * The footer lines: address, phone, email.
	 *
	 * @param array{phone?: mixed, phone_href?: mixed, email?: mixed, address?: mixed} $details Studio::details() shape.
	 */
	private static function footer( array $details ): string {
		$v   = self::values( $details );
		$out = '';
		if ( '' !== $v['address'] ) {
			$out .= '<span class="small">' . esc_html( $v['address'] ) . '</span>';
		}
		if ( '' !== $v['phone'] ) {
			$out .= '' !== $v['href']
				? '<a href="' . $v['href'] . '">' . esc_html( $v['phone'] ) . '</a>'
				: '<span>' . esc_html( $v['phone'] ) . '</span>';
		}
		if ( '' !== $v['email'] ) {
			$out .= '<a href="' . esc_url( 'mailto:' . $v['email'], array( 'mailto' ) ) . '">' . esc_html( $v['email'] ) . '</a>';
		}
		return $out;
	}

	/**
	 * The Contact page list: Studio (address · note), Phone (link + note), Email (link).
	 *
	 * @param array{phone?: mixed, phone_href?: mixed, email?: mixed, address?: mixed} $details Studio::details() shape.
	 * @param array<string, mixed>                                                     $notes   `addressNote` and `phoneNote`.
	 */
	private static function contact( array $details, array $notes ): string {
		$v            = self::values( $details );
		$address_note = trim( is_string( $notes['addressNote'] ?? null ) ? $notes['addressNote'] : '' );
		$phone_note   = trim( is_string( $notes['phoneNote'] ?? null ) ? $notes['phoneNote'] : '' );
		$label        = static fn( string $text ): string => '<p class="h5 fo-display">' . esc_html( $text ) . '</p>';

		$groups = '';
		if ( '' !== $v['address'] ) {
			$line    = '' === $address_note ? $v['address'] : $v['address'] . ' · ' . $address_note;
			$groups .= '<div>' . $label( __( 'Studio', 'ishot-blocks' ) ) . '<p class="small fo-muted">' . esc_html( $line ) . '</p></div>';
		}
		if ( '' !== $v['phone'] ) {
			$phone   = '' !== $v['href']
				? '<a class="small" href="' . $v['href'] . '">' . esc_html( $v['phone'] ) . '</a>'
				: '<span class="small">' . esc_html( $v['phone'] ) . '</span>';
			$note    = '' === $phone_note ? '' : '<p class="small fo-muted">' . esc_html( $phone_note ) . '</p>';
			$groups .= '<div>' . $label( __( 'Phone', 'ishot-blocks' ) ) . $phone . $note . '</div>';
		}
		if ( '' !== $v['email'] ) {
			$groups .= '<div>' . $label( __( 'Email', 'ishot-blocks' ) ) . '<a class="small" href="' . esc_url( 'mailto:' . $v['email'], array( 'mailto' ) ) . '">' . esc_html( $v['email'] ) . '</a></div>';
		}
		return '' === $groups ? '' : '<div class="ish-contact-list">' . $groups . '</div>';
	}
}
