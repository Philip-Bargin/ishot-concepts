<?php
namespace IShot\Blocks;

/**
 * The `ishot/post-meta` block (Task 3.4b, R-3-8): a post's details as the prototype prints them, for the current post
 * (block context `postId`). Task 3.5b adds the article `eyebrow` and `byline`.
 *
 * - `badges` (src/pages/Project.jsx:49-52 at eafae59): `ul.ish-plain.ish-badges[aria-label="Project details"]` with
 *   a `li.fo-badge` for the category name (the first `ishot_category` term, lowest term_id) and one for the `location`
 *   meta; an empty item is left out, and with neither nothing is printed. Behind a password the location is left out
 *   (the category is public, as core prints it).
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
		$post = Posts::current( $post_id );
		if ( null === $post ) {
			return '';
		}
		return 'lead' === ( $attributes['variant'] ?? 'badges' ) ? self::lead( $post ) : self::badges( $post );
	}

	/** The category and location badges; '' when both are empty. */
	public static function badges( \WP_Post $post ): string {
		$location = post_password_required( $post ) ? '' : get_post_meta( $post->ID, 'location', true );
		$items    = array_filter( array( self::categoryName( $post->ID ), is_string( $location ) ? trim( $location ) : '' ), static fn( string $item ): bool => '' !== $item );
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
