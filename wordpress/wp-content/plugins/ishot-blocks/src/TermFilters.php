<?php
namespace IShot\Blocks;

/**
 * The `ishot/term-filters` block (Task 3.5a, R-3-16): the journal's category chips (src/pages/Journal.jsx:90-96 at
 * eafae59) as links: "All" to the posts page, then every term with a published post, by term_id, to its archive. The
 * shown one has `aria-current="page"`; on any other page none has. '' when there is no such term.
 */
final class TermFilters {

	/**
	 * The chips.
	 *
	 * @param array<string, mixed> $attributes Block attributes (`taxonomy`, `label`, `allLabel`).
	 */
	public static function render( array $attributes ): string {
		$text     = static fn( string $key, string $fallback ): string => is_string( $attributes[ $key ] ?? null ) && '' !== trim( $attributes[ $key ] ) ? $attributes[ $key ] : $fallback;
		$taxonomy = $text( 'taxonomy', 'category' );
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return '';
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'orderby'    => 'term_id',
				'order'      => 'ASC',
			)
		);
		if ( is_array( $terms ) && ! Services::placeholdersShown() ) {
			$terms = array_filter( $terms, array( self::class, 'hasListedPost' ) );
		}
		if ( ! is_array( $terms ) || array() === $terms ) {
			return '';
		}
		$queried = get_queried_object();
		$shown   = $queried instanceof \WP_Term && $queried->taxonomy === $taxonomy ? $queried->term_id : 0;
		$chips   = array(
			array(
				'label'   => $text( 'allLabel', __( 'All', 'ishot-blocks' ) ),
				'url'     => (string) get_post_type_archive_link( 'post' ), // the posts page, or the front page showing posts
				'current' => is_home() ? 'page' : '',
			),
		);
		foreach ( $terms as $term ) {
			$url = get_term_link( $term );
			if ( is_string( $url ) ) {
				$chips[] = array(
					'label'   => Services::text( $term->name ),
					'url'     => $url,
					'current' => $term->term_id === $shown ? 'page' : '',
				);
			}
		}
		return Chips::render( $chips, $text( 'label', __( 'Filter posts by category', 'ishot-blocks' ) ) );
	}

	/** Whether the term's archive lists a post where placeholders are hidden (Posts::hidePlaceholders() applies here too). */
	private static function hasListedPost( \WP_Term $term ): bool {
		$query = new \WP_Query(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- one post per journal category, on a live site only.
					array(
						'taxonomy' => $term->taxonomy,
						'terms'    => $term->term_id,
					),
				),
			)
		);
		return array() !== $query->posts;
	}
}
