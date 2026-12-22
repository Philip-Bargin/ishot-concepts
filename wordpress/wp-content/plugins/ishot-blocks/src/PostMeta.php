<?php
namespace IShot\Blocks;

/**
 * The `ishot/post-meta` block (Task 3.4b, R-3-8): a post's details as the prototype prints them, for the current post
 * (block context `postId`). Task 3.5b adds the article `eyebrow` and `byline`.
 *
 * - `badges` (src/pages/Project.jsx:49-52 at eafae59): `ul.ish-plain.ish-badges[aria-label="Project details"]` with
 *   a `li.fo-badge` for the category name (the first `ishot_category` term, lowest term_id) and one for the `location`
 *   meta; an empty item is left out, and with neither nothing is printed.
 * - `lead` (Project.jsx:56-60): `p.lead` with the post's own excerpt as plain text; '' when it has none (no excerpt is
 *   made from the content, which the page prints in the rhythm) or the post is password protected.
 */
final class PostMeta {

	/**
	 * The block's markup for its variant.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param int                  $post_id    The current post (block context `postId`), 0 when none.
	 */
	public static function render( array $attributes, int $post_id ): string {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post instanceof \WP_Post ) {
			return '';
		}
		return 'lead' === ( $attributes['variant'] ?? 'badges' ) ? self::lead( $post ) : self::badges( $post );
	}

	/** The category and location badges; '' when both are empty. */
	public static function badges( \WP_Post $post ): string {
		$items = array_filter( array( self::categoryName( $post->ID ), trim( (string) get_post_meta( $post->ID, 'location', true ) ) ), static fn( string $item ): bool => '' !== $item );
		if ( array() === $items ) {
			return '';
		}
		$html = '';
		foreach ( $items as $item ) {
			$html .= '<li class="fo-badge">' . esc_html( $item ) . '</li>';
		}
		return '<ul class="ish-plain ish-badges" aria-label="' . esc_attr__( 'Project details', 'ishot-blocks' ) . '">' . $html . '</ul>';
	}

	/** The excerpt lead; '' without an excerpt of its own or behind a password. */
	public static function lead( \WP_Post $post ): string {
		if ( post_password_required( $post ) ) {
			return '';
		}
		$text = Services::text( $post->post_excerpt );
		return '' === $text ? '' : '<p class="lead">' . esc_html( $text ) . '</p>';
	}

	/** The name of the post's first category (lowest term_id), as plain text, or ''. */
	private static function categoryName( int $post_id ): string {
		$terms = get_the_terms( $post_id, Portfolio::TAXONOMY );
		if ( ! is_array( $terms ) || array() === $terms ) {
			return '';
		}
		usort( $terms, static fn( \WP_Term $a, \WP_Term $b ): int => $a->term_id <=> $b->term_id );
		return Services::text( $terms[0]->name );
	}
}
