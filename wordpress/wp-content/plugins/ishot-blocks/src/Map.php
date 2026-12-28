<?php
namespace IShot\Blocks;

/**
 * The `ishot/map` block (Task 3.3c, R-3-22; Q-8, owner decision 2026-12-21): the Contact page's Google map
 * (src/pages/Contact.jsx:230-237 at eafae59), placed from the block's `place` attribute or else the Studio address.
 * Nothing is loaded from Google with the page: the prototype's frame shows the owner's notice (R-3, 2026-12-28) and a
 * "Show map" button, and view.js puts the prototype's embed in the frame when it is pressed. The link to Google Maps
 * below the frame is always there: before the map, when the map does not load, and without JavaScript, where the
 * theme hides the notice and the button.
 */
final class Map {

	private const GOOGLE_PRIVACY = 'https://policies.google.com/privacy';

	public static function boot(): void {
		add_action( 'admin_init', array( self::class, 'policyText' ) );
	}

	/** Offers the Google Maps section for the site's privacy policy page (Settings, Privacy, Policy guide). */
	public static function policyText(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( __( 'iShot Blocks', 'ishot-blocks' ), self::policyHtml() );
		}
	}

	/** The section, in the owner's words (R-3, 2026-12-28). It describes render() and view.js: change them together. */
	public static function policyHtml(): string {
		$link = '<a href="' . esc_url( self::GOOGLE_PRIVACY ) . '">' . esc_html__( "Google's Privacy Policy", 'ishot-blocks' ) . '</a>';
		return '<h2>' . esc_html__( 'Google Maps', 'ishot-blocks' ) . '</h2><p>'
			. esc_html__( "Our Contact page offers an interactive map provided by Google. The map does not load until you choose to display it. When activated, your browser connects to Google's servers, which may receive your IP address, browser information and other technical data. Google may also use cookies in connection with its services. You can view our contact information without loading the map.", 'ishot-blocks' )
			/* translators: %s: link with the text "Google's Privacy Policy" */
			. ' ' . sprintf( esc_html__( 'For more information, see %s.', 'ishot-blocks' ), $link ) . '</p>';
	}

	/**
	 * @param array<string, mixed> $attributes   Block attributes (`place`).
	 * @param string               $studio_class The Studio class (a test seam for "booking plugin not active").
	 */
	public static function fromAttributes( array $attributes, string $studio_class = 'IShot\Booking\Studio' ): string {
		$place = is_string( $attributes['place'] ?? null ) ? trim( $attributes['place'] ) : '';
		if ( '' === $place ) {
			$details = array( $studio_class, 'details' );
			if ( class_exists( $studio_class ) && is_callable( $details ) ) {
				$all   = (array) $details();
				$place = is_string( $all['address'] ?? null ) ? $all['address'] : '';
			}
		}
		return self::render( $place );
	}

	/** The frame for a place and the link below it, '' for an empty one. */
	public static function render( string $place ): string {
		$place = trim( (string) preg_replace( '/\s+/u', ' ', $place ) );
		if ( '' === $place ) {
			return '';
		}
		$query = urlencode( $place ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.urlencode_urlencode -- form encoding, spaces as `+`, as the prototype's `q=Monrovia,+Liberia`.
		$embed = 'https://www.google.com/maps?q=' . $query . '&z=12&output=embed';
		$link  = 'https://www.google.com/maps/search/?api=1&query=' . $query;
		/* translators: %s: the place shown on the map, e.g. "Monrovia, Liberia". */
		$title = sprintf( __( 'Map of %s', 'ishot-blocks' ), $place );
		$id    = wp_unique_id( 'ish-map-notice-' );
		return '<div class="fo-img ish-r-wide ish-map" data-ishot-map="' . esc_url( $embed ) . '" data-ishot-map-title="' . esc_attr( $title ) . '">'
			. '<div class="ish-map__ask"><p class="h5">' . esc_html__( 'Google Maps', 'ishot-blocks' ) . '</p>'
			. '<p class="small" id="' . esc_attr( $id ) . '">' . esc_html__( 'This map is provided by Google. If you choose to display it, your browser connects to Google, which receives your IP address and may use cookies.', 'ishot-blocks' ) . '</p>'
			. '<button type="button" class="fo-btn fo-btn--primary fo-btn--sm" aria-describedby="' . esc_attr( $id ) . '">' . esc_html__( 'Show map', 'ishot-blocks' ) . '</button></div></div>'
			. '<p class="small ish-map__link"><a href="' . esc_url( $link ) . '">' . esc_html__( 'Open in Google Maps', 'ishot-blocks' ) . '</a></p>';
	}
}
