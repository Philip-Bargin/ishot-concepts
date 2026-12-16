<?php
namespace IShot\Blocks;

/**
 * The `ishot/category-cards` block (Task 2.4a): Home's "Explore the work" grid (src/pages/Home.jsx:24-29, 110-114 and
 * CategoryCard, src/components/ui.jsx:119-128 at eafae59). `div.fo-grid.ish-reveal` > one `a.fo-card` per category,
 * linking to its archive: the cover (landscape, `(min-width: 768px) 50vw, 100vw`) or the landscape placeholder, the
 * category bar keyed by the slug, `h3.fo-card__title` (the name) and `p.fo-card__text` (the description, left out when
 * empty).
 *
 * - The cover is the category's first portfolio photo by menu_order (R-2-17): no term meta, and with the imported
 *   portfolio it is exactly the prototype's featured photo of each category.
 * - `slugs` lists the categories in order (unknown ones left out); empty means every category that has a portfolio
 *   photo, by term_id.
 * - `data-cat` is the slug: the prototype's CSS keys the colours by slug, so a category the owner adds has no colour of
 *   its own (open question Q-1).
 * - The grid is the prototype's Reveal: the hook class `ish-reveal` and, when the shared module is registered, its
 *   directives (ruling R-2-3: the server never prints `fo-reveal`, so without JavaScript nothing is hidden).
 */
final class CategoryCards {

	/** CategoryCard's default `sizes` (ui.jsx:119). */
	public const SIZES = '(min-width: 768px) 50vw, 100vw';

	/**
	 * The `slugs` attribute: non-empty strings, distinct, in order ([] when missing or malformed).
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return list<string>
	 */
	public static function slugs( array $attributes ): array {
		$raw = $attributes['slugs'] ?? array();
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$slugs = array_filter( $raw, static fn( $slug ): bool => is_string( $slug ) && '' !== trim( $slug ) );
		return array_values( array_unique( array_map( 'trim', $slugs ) ) );
	}

	/**
	 * The category's first portfolio photo (menu_order, then ID), or 0: the first photo of Portfolio::photos( $slug ),
	 * read with one single-row query instead of the whole category (review 2.4a r0, quality M4).
	 */
	public static function cover( string $slug, string $taxonomy = Portfolio::TAXONOMY ): int {
		if ( '' === $slug || ! taxonomy_exists( $taxonomy ) ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'orderby'        => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- the portfolio is defined by its category terms (R-2-10): one single-row query per card.
					array(
						'taxonomy' => $taxonomy,
						'field'    => 'slug',
						'terms'    => array( $slug ),
					),
				),
				'no_found_rows'  => true,
			)
		);
		return array() === $ids ? 0 : (int) $ids[0];
	}

	/**
	 * The cards' values. `available` is false when the taxonomy is not registered.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $taxonomy   The categories' taxonomy (a test seam for "plugin not active").
	 * @return array{available: bool, cards: list<array{slug: string, label: string, text: string, url: string, cover: int}>}
	 */
	public static function data( array $attributes, string $taxonomy = Portfolio::TAXONOMY ): array {
		$data = array(
			'available' => taxonomy_exists( $taxonomy ),
			'cards'     => array(),
		);
		if ( ! $data['available'] ) {
			return $data;
		}
		$by_slug = array();
		foreach ( Portfolio::categories( $taxonomy ) as $category ) {
			$by_slug[ $category['slug'] ] = $category;
		}
		$slugs = self::slugs( $attributes );
		$all   = array() === $slugs;
		foreach ( $all ? array_keys( $by_slug ) : $slugs as $slug ) {
			if ( ! isset( $by_slug[ $slug ] ) ) {
				continue;
			}
			$cover = self::cover( (string) $slug, $taxonomy );
			if ( $all && 0 === $cover ) {
				continue;
			}
			$term            = get_term_by( 'slug', (string) $slug, $taxonomy );
			$data['cards'][] = array(
				'slug'  => (string) $slug,
				'label' => $by_slug[ $slug ]['label'],
				'text'  => $term instanceof \WP_Term ? Services::text( $term->description ) : '',
				'url'   => $by_slug[ $slug ]['url'],
				'cover' => $cover,
			);
		}
		return $data;
	}

	/**
	 * The grid's markup; '' when there is no card. Every value is escaped here; photos are Media markup.
	 *
	 * @param array{available: bool, cards: list<array{slug: string, label: string, text: string, url: string, cover: int}>} $data From data().
	 */
	public static function render( array $data ): string {
		if ( ! $data['available'] || array() === $data['cards'] ) {
			return '';
		}
		$cards = '';
		foreach ( $data['cards'] as $card ) {
			$cards .= '<a class="fo-card" href="' . esc_url( $card['url'] ) . '">'
				. ( $card['cover'] > 0 ? Media::photo( $card['cover'], 'landscape', self::SIZES ) : Media::placeholder( 'landscape' ) )
				. '<span class="fo-catbar" data-cat="' . esc_attr( $card['slug'] ) . '" aria-hidden="true"></span>'
				. '<h3 class="fo-card__title">' . esc_html( $card['label'] ) . '</h3>'
				. ( '' === $card['text'] ? '' : '<p class="fo-card__text">' . esc_html( $card['text'] ) . '</p>' )
				. '</a>';
		}
		$directives = '';
		if ( Reveal::enqueue() ) {
			foreach ( Reveal::DIRECTIVES as $name => $value ) {
				$directives .= ' ' . $name . '="' . esc_attr( $value ) . '"';
			}
		}
		return '<div class="fo-grid ish-reveal"' . $directives . '>' . $cards . '</div>';
	}
}
