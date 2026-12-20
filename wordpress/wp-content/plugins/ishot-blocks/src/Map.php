<?php
namespace IShot\Blocks;

/**
 * The `ishot/map` block (Task 3.3c, ruling R-3-22): the Contact page's Google Maps embed (src/pages/Contact.jsx:230-237
 * at eafae59), `div.fo-img.ish-r-wide > iframe`, placed from the block's `place` attribute or else the Studio address.
 * Parity with the prototype; whether production keeps a third-party embed is owner question Q-8.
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

	/** The embed for a place, '' for an empty one. */
	public static function render( string $place ): string {
		$place = trim( $place );
		if ( '' === $place ) {
			return '';
		}
		$src = 'https://www.google.com/maps?q=' . urlencode( $place ) . '&z=12&output=embed'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.urlencode_urlencode -- form encoding, spaces as `+`, as the prototype's `q=Monrovia,+Liberia`.
		/* translators: %s: the place shown on the map, e.g. "Monrovia, Liberia". */
		$title = sprintf( __( 'Map of %s', 'ishot-blocks' ), $place );
		return '<div class="fo-img ish-r-wide"><iframe title="' . esc_attr( $title ) . '" src="' . esc_url( $src ) . '" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe></div>';
	}
}
