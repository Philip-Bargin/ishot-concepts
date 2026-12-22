<?php
namespace IShot\Blocks;

/**
 * The `ishot/post-meta` block (Task 3.4b, R-3-8): a post's details as the prototype prints them, for the current post
 * (block context `postId`).
 *
 * - `badges` (src/pages/Project.jsx:49-52 at eafae59): `ul.ish-plain.ish-badges[aria-label="Project details"]` with
 *   a `li.fo-badge` for the category name (the first `ishot_category` term, lowest term_id) and one for the `location`
 *   meta; an empty item is left out, and with neither nothing is printed. Behind a password the location is left out
 *   (the category is public, as core prints it).
 * - `lead` (Project.jsx:56-60): `p.lead` with the post's own excerpt as plain text; '' when it has none (no excerpt is
 *   made from the content, which the page prints itself) or the post is password protected.
 * - `eyebrow` (Task 3.5b; src/pages/Article.jsx:86-88): `p.fo-eyebrow` "{first category} · {N} min read" (R-3-10); without
 *   a category the read time alone.
 * - `byline` (Article.jsx:92-101): `div.ish-byline` with the decorative initials, the name (attributes `initials` and
 *   `name`: the studio, not the WordPress author) and the date.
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
		return match ( $attributes['variant'] ?? 'badges' ) {
			'lead'    => self::lead( $post ),
			'eyebrow' => self::eyebrow( $post ),
			'byline'  => self::byline( $attributes, $post ),
			default   => self::badges( $post ),
		};
	}

	/** The category and location badges; '' when both are empty. */
	public static function badges( \WP_Post $post ): string {
		$location = post_password_required( $post ) ? '' : get_post_meta( $post->ID, 'location', true );
		$items    = array_filter( array( Posts::firstTermName( $post->ID, Portfolio::TAXONOMY ), is_string( $location ) ? trim( $location ) : '' ), static fn( string $item ): bool => '' !== $item );
		if ( array() === $items ) {
			return '';
		}
		$html = '';
		foreach ( $items as $item ) {
			$html .= '<li class="fo-badge">' . esc_html( $item ) . '</li>';
		}
		return '<ul class="ish-plain ish-badges" aria-label="' . esc_attr__( 'Project details', 'ishot-blocks' ) . '">' . $html . '</ul>';
	}

	/** The category and read time. */
	public static function eyebrow( \WP_Post $post ): string {
		$parts = array_filter( array( Posts::firstTermName( $post->ID, 'category' ), Posts::readTime( $post->ID ) ), static fn( string $part ): bool => '' !== $part );
		return '<p class="fo-eyebrow">' . esc_html( implode( ' · ', $parts ) ) . '</p>';
	}

	/**
	 * The initials, the name and the date; an empty initials or name is left out.
	 *
	 * @param array<string, mixed> $attributes Block attributes (`initials`, `name`).
	 * @param \WP_Post             $post       The post.
	 */
	public static function byline( array $attributes, \WP_Post $post ): string {
		$initials = is_string( $attributes['initials'] ?? null ) ? trim( $attributes['initials'] ) : '';
		$name     = is_string( $attributes['name'] ?? null ) ? trim( $attributes['name'] ) : '';
		return '<div class="ish-byline">'
			. ( '' === $initials ? '' : '<span class="ish-avatar-initials" aria-hidden="true">' . esc_html( $initials ) . '</span>' )
			. '<span class="small">' . ( '' === $name ? '' : '<strong>' . esc_html( $name ) . '</strong><br>' ) . Posts::date( $post ) . '</span></div>';
	}

	/** The excerpt lead; '' without an excerpt of its own or behind a password. */
	public static function lead( \WP_Post $post ): string {
		if ( post_password_required( $post ) ) {
			return '';
		}
		$text = Services::text( $post->post_excerpt );
		return '' === $text ? '' : '<p class="lead">' . esc_html( $text ) . '</p>';
	}
}
