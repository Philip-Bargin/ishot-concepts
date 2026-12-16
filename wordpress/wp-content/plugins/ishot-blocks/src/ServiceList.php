<?php
namespace IShot\Blocks;

/**
 * The `ishot/service-list` block (Task 2.4a): the Services page's service details (src/pages/Services.jsx:21-47 at
 * eafae59). One `article#{slug}.ish-detail.ish-split` per service (`ish-split--reverse` on odd places), labelled by its
 * title: the featured photo (portrait, the prototype Photo's default sizes) or the portrait placeholder, then the
 * numeral and tag, the category bar, `h3#{slug}-title`, the content as text and "Book this" (`/book/?service={ID}`).
 *
 * - No price, deposit or inclusions are printed (R-2-15); the booking flow (3e) shows prices.
 * - "Book this" always prints, as in the prototype; a service that cannot be booked is the 3e flow's concern (R-2-16).
 * - An empty content prints no paragraph, and a service without a category gets a bar without a colour key.
 * Nothing at all when there is no service.
 */
final class ServiceList {

	/** The prototype Photo's default `sizes` (ui.jsx:12). */
	public const SIZES = '(min-width: 768px) 50vw, 100vw';

	/**
	 * The list's markup; '' for no service. Every value is escaped here; photos are Media markup.
	 *
	 * @param list<array{id: int, slug: string, title: string, short: string, tag: string, cat: string, icon: string, thumb: int, long: string}> $services From Services::published().
	 */
	public static function render( array $services ): string {
		$out  = '';
		$book = home_url( '/book/' );
		foreach ( array_values( $services ) as $i => $service ) {
			$slug    = esc_attr( $service['slug'] );
			$eyebrow = '<span class="fo-numeral">' . esc_html( ProjectGallery::pad2( $i + 1 ) ) . '</span>' . ( '' === $service['tag'] ? '' : ' ' . esc_html( $service['tag'] ) );
			$out    .= '<article id="' . $slug . '" class="ish-detail ish-split' . ( 1 === $i % 2 ? ' ish-split--reverse' : '' ) . '" aria-labelledby="' . $slug . '-title">'
				. ( $service['thumb'] > 0 ? Media::photo( $service['thumb'], 'portrait', self::SIZES ) : Media::placeholder( 'portrait' ) )
				. '<div class="ish-stack ish-stack--lg">'
				. '<p class="fo-eyebrow ish-detail__eyebrow">' . $eyebrow . '</p>'
				. '<span class="fo-catbar"' . ( '' === $service['cat'] ? '' : ' data-cat="' . esc_attr( $service['cat'] ) . '"' ) . ' aria-hidden="true"></span>'
				. '<h3 id="' . $slug . '-title" class="ish-h3">' . esc_html( $service['title'] ) . '</h3>'
				. ( '' === $service['long'] ? '' : '<p class="body-lg fo-muted">' . esc_html( $service['long'] ) . '</p>' )
				. '<div class="ish-actions"><a href="' . esc_url( add_query_arg( 'service', (int) $service['id'], $book ) ) . '" class="fo-btn fo-btn--secondary">' . esc_html__( 'Book this', 'ishot-blocks' ) . '</a></div>'
				. '</div></article>';
		}
		return $out;
	}
}
