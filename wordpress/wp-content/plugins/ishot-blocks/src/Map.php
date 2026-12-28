<?php
namespace IShot\Blocks;

/**
 * The `ishot/map` block (Task 3.3c, R-3-22; Q-8, owner decision 2026-12-21): the Contact page's Google map
 * (src/pages/Contact.jsx:230-237 at eafae59), placed from the block's `place` attribute or else the Studio address.
 * Nothing is loaded from Google with the page: the prototype's frame shows the place and a "Show map" link, and view.js
 * puts the prototype's embed in the frame when the link is pressed, with a link to Google Maps below it in case the
 * map does not load. Without JavaScript the link opens Google Maps.
 */
final class Map {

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

	/** The frame for a place, '' for an empty one. */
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
		return '<div class="fo-img ish-r-wide ish-map" data-ishot-map="' . esc_url( $embed ) . '" data-ishot-map-title="' . esc_attr( $title ) . '" data-ishot-map-link="' . esc_attr__( 'Open in Google Maps', 'ishot-blocks' ) . '">'
			. '<div class="ish-map__ask"><p class="h5">' . esc_html( $place ) . '</p>'
			. '<p class="small">' . esc_html__( 'The map comes from Google, which may set cookies.', 'ishot-blocks' ) . '</p>'
			. '<a class="fo-btn fo-btn--primary fo-btn--sm" href="' . esc_url( $link ) . '">' . esc_html__( 'Show map', 'ishot-blocks' ) . '</a></div></div>';
	}
}
