<?php
namespace IShot\Blocks;

/**
 * The prototype's kinetic word row (`Marquee`, src/components/ui.jsx:173-201 at eafae59; ruling R-2-6). Used by the
 * `ishot/marquee` block.
 *
 * The words are the `ishot_category` term names in term_id order (the prototype's `categories` order). The server
 * prints the paused safe state (`is-paused`, "Play scrolling categories", the play icon): nothing moves until the
 * block's Interactivity API module hydrates, which plays the row unless the visitor prefers reduced motion, swaps
 * class, label and icon on the toggle, and stops the row itself after 5 minutes (WCAG 2.2.2). Without JavaScript the
 * row stays still and every word is readable, and the toggle, which could do nothing, is printed `hidden`: the module
 * removes that when it starts (app.css still hides the toggle under reduced motion, as in the prototype).
 * The block's `label` defaults to '' so the translated default name below is used.
 */
final class Marquee {

	public const TAXONOMY = 'ishot_category';

	/** WCAG 2.2.2: moving content stops itself after 5 minutes. */
	public const STOP_AFTER_MS = 300000;

	/**
	 * The category names in term_id order, decoded to plain text ('' names dropped). Empty when the taxonomy is not
	 * registered (the booking plugin, which owns it, is not active) or has no terms.
	 *
	 * @param string $taxonomy The taxonomy to read (a test seam for "plugin not active").
	 * @return list<string>
	 */
	public static function words( string $taxonomy = self::TAXONOMY ): array {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'term_id',
				'order'      => 'ASC',
				'fields'     => 'names',
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$words = array();
		foreach ( $terms as $name ) {
			$name = trim( html_entity_decode( (string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			if ( '' !== $name ) {
				$words[] = $name;
			}
		}
		return $words;
	}

	/** The block's markup from the category terms, or '' when there are none. */
	public static function fromTerms( string $label = '' ): string {
		return self::render( self::words(), $label );
	}

	/**
	 * Pure apart from the locale: the marquee for these words, or '' when there are none.
	 *
	 * @param list<string> $words Plain-text words, in order.
	 * @param string       $label The section's accessible name; empty uses the default "Categories we shoot".
	 */
	public static function render( array $words, string $label ): string {
		if ( array() === $words ) {
			return '';
		}
		$label = trim( $label );
		$label = '' === $label ? __( 'Categories we shoot', 'ishot-blocks' ) : $label;
		$play  = __( 'Play scrolling categories', 'ishot-blocks' );

		$track = '';
		foreach ( array_merge( $words, $words ) as $word ) {
			$track .= '<span>' . esc_html( $word ) . '</span><span aria-hidden="true">●</span>';
		}
		$context = wp_interactivity_data_wp_context(
			array(
				'playLabel'  => $play,
				'pauseLabel' => __( 'Pause scrolling categories', 'ishot-blocks' ),
				'playIcon'   => Icons::svg( 'play' ),
				'pauseIcon'  => Icons::svg( 'pause' ),
				'stopAfter'  => self::STOP_AFTER_MS,
			)
		);

		return '<section class="fo-marquee is-paused" aria-label="' . esc_attr( $label ) . '" data-wp-interactive="ishot/marquee" ' . $context . ' data-wp-init="callbacks.start">'
			. '<p class="fo-sr">' . esc_html( implode( ', ', $words ) ) . '</p>'
			. '<div class="fo-marquee__track" aria-hidden="true">' . $track . '</div>'
			. '<button type="button" class="fo-icon-btn ish-marquee__toggle" hidden aria-label="' . esc_attr( $play ) . '" data-wp-on--click="actions.toggle">' . Icons::svg( 'play' ) . '</button>'
			. '</section>';
	}
}
