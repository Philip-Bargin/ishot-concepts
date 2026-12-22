<?php
namespace IShot\Blocks;

/**
 * The `ishot/post-card` block (Task 3.5a, R-3-8): a journal post, for the post of a Query Loop (block context `postId`).
 *
 * - `card`: BlogCard (src/components/ui.jsx:284-304 at eafae59): one link holding the photo (decorative: the title
 *   names the link), category and read time, title, two-line excerpt and date.
 * - `featured`: the journal's featured article (src/pages/Journal.jsx:59-81), after the sample-content notice while the
 *   post is a placeholder (`notice` is its message, R-3-11).
 *
 * No category leaves out the eyebrow and the dot, and no excerpt leaves out its paragraph; no photo gives the
 * placeholder frame.
 */
final class PostCard {

	public const CARD_SIZES     = '(min-width: 1024px) 33vw, (min-width: 768px) 50vw, 100vw';
	public const FEATURED_SIZES = '(min-width: 1024px) 58vw, 100vw';

	/**
	 * The block's markup for its variant; '' without a post.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param int                  $post_id    The loop's post (block context `postId`), 0 when none.
	 */
	public static function render( array $attributes, int $post_id ): string {
		$post = Posts::current( $post_id );
		if ( null === $post ) {
			return '';
		}
		return 'featured' === ( $attributes['variant'] ?? 'card' ) ? self::featured( $attributes, $post ) : self::card( $post );
	}

	/** BlogCard. */
	private static function card( \WP_Post $post ): string {
		$excerpt = Posts::excerpt( $post );
		return '<a class="fo-card" href="' . esc_url( (string) get_permalink( $post ) ) . '">'
			. Media::photo( (int) get_post_thumbnail_id( $post ), 'blog', self::CARD_SIZES, false, '' )
			. '<span class="fo-card__meta">' . self::meta( $post ) . '</span>'
			. '<h3 class="fo-card__title">' . esc_html( Posts::title( $post ) ) . '</h3>'
			. ( '' === $excerpt ? '' : '<p class="fo-card__text ish-clamp-2">' . esc_html( $excerpt ) . '</p>' )
			. self::date( $post, 'fo-card__meta' )
			. '</a>';
	}

	/**
	 * The notice, then the featured article.
	 *
	 * @param array<string, mixed> $attributes Block attributes (`notice`, `linkText`).
	 * @param \WP_Post             $post       The post.
	 */
	private static function featured( array $attributes, \WP_Post $post ): string {
		$notice  = is_string( $attributes['notice'] ?? null ) ? $attributes['notice'] : '';
		$link    = is_string( $attributes['linkText'] ?? null ) && '' !== trim( $attributes['linkText'] ) ? $attributes['linkText'] : __( 'Read the guide', 'ishot-blocks' );
		$title   = Posts::title( $post );
		$excerpt = Posts::excerpt( $post );
		return Notice::forPost( $post->ID, $notice )
			. '<article class="ish-featured">' . Media::photo( (int) get_post_thumbnail_id( $post ), 'blog', self::FEATURED_SIZES )
			. '<div class="ish-stack ish-stack--lg">'
			. '<p class="fo-card__meta">' . self::meta( $post ) . '</p>'
			. '<h2 id="featured-title" class="fo-h2">' . esc_html( $title ) . '</h2>'
			. ( '' === $excerpt ? '' : '<p class="body-lg fo-muted">' . esc_html( $excerpt ) . '</p>' )
			. self::date( $post, 'small fo-muted' )
			. '<a class="fo-btn fo-btn--text" href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html( $link ) . ' ' . Icons::svg( 'arrow-right' )
			. '<span class="fo-sr">: ' . esc_html( $title ) . '</span></a>'
			. '</div></article>';
	}

	/** Category (when there is one), a dot, and the read time. */
	private static function meta( \WP_Post $post ): string {
		$category = Posts::firstTermName( $post->ID, 'category' );
		return ( '' === $category ? '' : '<span class="fo-eyebrow">' . esc_html( $category ) . '</span><span aria-hidden="true">·</span>' )
			. '<span>' . esc_html( Posts::readTime( $post->ID ) ) . '</span>';
	}

	/** The date as the prototype's formatPostDate ("2 Nov 2026"). */
	private static function date( \WP_Post $post, string $css_class ): string {
		return '<time class="' . $css_class . '" datetime="' . esc_attr( (string) get_the_date( 'Y-m-d', $post ) ) . '">' . esc_html( (string) get_the_date( 'j M Y', $post ) ) . '</time>';
	}
}
