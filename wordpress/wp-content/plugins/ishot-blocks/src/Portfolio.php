<?php
namespace IShot\Blocks;

/**
 * The portfolio (ruling R-2-10): the image attachments that carry an `ishot_category` term, ordered `menu_order ASC,
 * ID ASC`. This is what the iShot Booking importer writes from the prototype's `portfolio` array (src/assets.js at
 * eafae59: `menu_order` = the photo's place in that array, one category term per photo), and what the owner manages in
 * the media library afterwards. The categories are the `ishot_category` terms in term_id order (the prototype's
 * `categories` order, as the marquee reads them), empty ones included.
 *
 * Everything is empty when the taxonomy is not registered (the booking plugin, which owns it, is not active).
 */
final class Portfolio {

	public const TAXONOMY = 'ishot_category';

	/**
	 * The portfolio photos, optionally of one category. `cat` and `label` come from the attachment's first term (term_id
	 * order): its slug, and its name decoded to plain text.
	 *
	 * @param string|null $category_slug A category slug, or null (or '') for every category.
	 * @param string      $taxonomy      The taxonomy to read (a test seam for "plugin not active").
	 * @return list<array{id: int, cat: string, label: string}>
	 */
	public static function photos( ?string $category_slug = null, string $taxonomy = self::TAXONOMY ): array {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$tax = null === $category_slug || '' === $category_slug
			? array(
				'taxonomy' => $taxonomy,
				'operator' => 'EXISTS',
			)
			: array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => array( $category_slug ),
			);

		$posts = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				'posts_per_page' => -1,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'tax_query'      => array( $tax ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- the portfolio is defined by its category terms (R-2-10): one query per gallery.
				'no_found_rows'  => true,
			)
		);

		$photos = array();
		foreach ( $posts as $post ) {
			$term = self::firstTerm( $post->ID, $taxonomy );
			if ( null === $term ) {
				continue;
			}
			$photos[] = array(
				'id'    => (int) $post->ID,
				'cat'   => $term->slug,
				'label' => self::text( $term->name ),
			);
		}
		return $photos;
	}

	/**
	 * The categories in term_id order, empty ones included, each with its archive link (`/portfolio/{slug}/`).
	 * A term whose link cannot be built is left out.
	 *
	 * @param string $taxonomy The taxonomy to read (a test seam for "plugin not active").
	 * @return list<array{slug: string, label: string, url: string}>
	 */
	public static function categories( string $taxonomy = self::TAXONOMY ): array {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'term_id',
				'order'      => 'ASC',
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$categories = array();
		foreach ( $terms as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			$url = get_term_link( $term );
			if ( ! is_string( $url ) ) {
				continue;
			}
			$categories[] = array(
				'slug'  => $term->slug,
				'label' => self::text( $term->name ),
				'url'   => $url,
			);
		}
		return $categories;
	}

	/** The attachment's first category term (lowest term_id), or null. */
	private static function firstTerm( int $attachment_id, string $taxonomy ): ?\WP_Term {
		$terms = get_the_terms( $attachment_id, $taxonomy );
		if ( ! is_array( $terms ) || array() === $terms ) {
			return null;
		}
		usort( $terms, static fn( \WP_Term $a, \WP_Term $b ): int => $a->term_id <=> $b->term_id );
		return $terms[0];
	}

	/** A term name as plain text (WordPress stores `&` as `&amp;`). */
	private static function text( string $value ): string {
		return trim( html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}
