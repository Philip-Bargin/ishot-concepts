<?php
namespace IShot\Blocks;

/** A row of filter chips that are links (R-2-11), used by `ishot/project-gallery` and `ishot/term-filters`. */
final class Chips {

	/**
	 * `div.{class}[role=group][aria-label] > a.fo-chip` per chip; `current` is its `aria-current` value ("page" when its
	 * address is the page shown, "true" when it is only the active choice, D13), or '' for none.
	 *
	 * @param list<array{label: string, url: string, current: string}> $chips The chips in order.
	 * @param string                                                   $label The group's accessible name.
	 * @param string                                                   $css_class The group's classes.
	 */
	public static function render( array $chips, string $label, string $css_class = 'fo-filters' ): string {
		$html = '';
		foreach ( $chips as $chip ) {
			$html .= '<a class="fo-chip" href="' . esc_url( $chip['url'] ) . '"' . ( '' === $chip['current'] ? '' : ' aria-current="' . esc_attr( $chip['current'] ) . '"' ) . '>' . esc_html( $chip['label'] ) . '</a>';
		}
		return '<div class="' . esc_attr( $css_class ) . '" role="group" aria-label="' . esc_attr( $label ) . '">' . $html . '</div>';
	}
}
