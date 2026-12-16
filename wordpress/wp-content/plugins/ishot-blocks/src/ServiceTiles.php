<?php
namespace IShot\Blocks;

/**
 * The `ishot/service-tiles` block (Task 2.4a): the prototype's ServiceTiles (src/components/ui.jsx:103-117 at eafae59).
 * `div.fo-tiles` > one `a.fo-tile[data-cat]` per service, linking to its details on the Services page
 * (`/services/#{slug}`, the service-list article id), with the two-digit numeral, the icon at 24 px and the short title
 * (the title when there is none). No price is printed (R-2-15). Nothing at all when there is no service.
 *
 * Icons: as the prototype, only its six names print (`SERVICE_ICONS`, ui.jsx:100) and anything else shows the camera.
 * That includes image, users, film and star, which the service's Icon field (iShot Booking Fields::ICONS) also offers:
 * the coordinator's interim ruling on D29 (2026-12-16, plan §1 "no design changes") while the owner decides whether
 * to allow all ten.
 */
final class ServiceTiles {

	/** The icons a tile prints: the prototype's SERVICE_ICONS (ui.jsx:100); any other value shows the camera (D29). */
	public const ICONS = array( 'camera', 'heart', 'briefcase', 'sparkles', 'video', 'sun' );

	/** The prototype's tiles: `services.slice(0, 4)`. */
	public const DEFAULT_LIMIT = 4;

	/**
	 * The `ids` attribute as positive, distinct integers in order ([] when missing or malformed). Shared by service-list.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return list<int>
	 */
	public static function ids( array $attributes ): array {
		$raw = $attributes['ids'] ?? array();
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$ids = array();
		foreach ( $raw as $value ) {
			if ( ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) && (int) $value > 0 ) {
				$ids[] = (int) $value;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * The `limit` attribute: a whole number of tiles, 0 for all; DEFAULT_LIMIT when missing or not a number.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public static function limit( array $attributes ): int {
		$limit = $attributes['limit'] ?? self::DEFAULT_LIMIT;
		return is_numeric( $limit ) ? max( 0, (int) $limit ) : self::DEFAULT_LIMIT;
	}

	/**
	 * The tile's label: the short title, else the title.
	 *
	 * @param array{short: string, title: string} $service From Services::published().
	 */
	public static function label( array $service ): string {
		return '' !== $service['short'] ? $service['short'] : $service['title'];
	}

	/**
	 * The tiles' markup; '' for no service. Every value is escaped here.
	 *
	 * @param list<array{id: int, slug: string, title: string, short: string, tag: string, cat: string, icon: string, thumb: int, long: string}> $services From Services::published().
	 */
	public static function render( array $services ): string {
		if ( array() === $services ) {
			return '';
		}
		$base  = home_url( '/services/' );
		$tiles = '';
		foreach ( array_values( $services ) as $i => $service ) {
			$icon   = in_array( $service['icon'], self::ICONS, true ) ? $service['icon'] : 'camera';
			$tiles .= '<a class="fo-tile"' . ( '' === $service['cat'] ? '' : ' data-cat="' . esc_attr( $service['cat'] ) . '"' ) . ' href="' . esc_url( $base . '#' . $service['slug'] ) . '">'
				. '<span class="fo-numeral">' . esc_html( ProjectGallery::pad2( $i + 1 ) ) . '</span>'
				. '<span class="fo-tile__icon">' . Icons::svg( $icon, '', 24 ) . '</span>'
				. '<span class="fo-tile__label">' . esc_html( self::label( $service ) ) . '</span></a>';
		}
		return '<div class="fo-tiles">' . $tiles . '</div>';
	}
}
