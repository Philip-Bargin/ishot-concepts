<?php
namespace IShot\Blocks;

/**
 * The `ishot/post-media` block (Task 3.4b, R-3-19): a post's photos in the prototype's frames (src/pages/Project.jsx
 * at eafae59), for the current post (block context `postId`).
 *
 * - `cover` (Project.jsx:36-40): the featured image, `Media::photo( thumbnail, ratio, sizes, priority )`; `ratio`
 *   `video` | `wide` (default `video`), `sizes` (default `100vw`), `priority` (default true). '' without one.
 * - `rhythm` (Project.jsx:62-79): from the `gallery` meta (image attachment ids; anything else is skipped),
 *   `g[0]` wide and full width, the pair `g[1]`, `g[2]`, the post content as one plain-text paragraph, the trio
 *   `g[3..5]`. A group missing any of its photos is left out, and an empty content leaves the text out. A
 *   password-protected post prints core's password form here instead, in the text container, as core/post-content
 *   does: the template has no other place to type it (review 3.4b r0, I-1).
 */
final class PostMedia {

	/** Ratios the cover accepts (block.json enum); the first is the default. */
	private const COVER_RATIOS = array( 'video', 'wide' );

	/** The pair's `sizes` (Photo's default, ui.jsx) and the trio's (Project.jsx:74-76). */
	public const PAIR_SIZES = '(min-width: 768px) 50vw, 100vw';
	public const TRIO_SIZES = '(min-width: 768px) 33vw, 100vw';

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
		return 'rhythm' === ( $attributes['variant'] ?? 'cover' ) ? self::rhythm( $post ) : self::cover( $attributes, $post );
	}

	/**
	 * The featured image in its frame; '' without one.
	 *
	 * @param array<string, mixed> $attributes Block attributes (`ratio`, `sizes`, `priority`).
	 * @param \WP_Post             $post       The post.
	 */
	public static function cover( array $attributes, \WP_Post $post ): string {
		$thumbnail = (int) get_post_thumbnail_id( $post );
		if ( $thumbnail <= 0 || ! wp_attachment_is_image( $thumbnail ) ) {
			return '';
		}
		$ratio    = in_array( $attributes['ratio'] ?? null, self::COVER_RATIOS, true ) ? (string) $attributes['ratio'] : self::COVER_RATIOS[0];
		$sizes    = is_string( $attributes['sizes'] ?? null ) && '' !== trim( $attributes['sizes'] ) ? trim( $attributes['sizes'] ) : '100vw';
		$priority = array_key_exists( 'priority', $attributes ) ? (bool) $attributes['priority'] : true;
		return Media::photo( $thumbnail, $ratio, $sizes, $priority );
	}

	/** The gallery rhythm with the content as text; '' when there is neither. Behind a password: the password form. */
	public static function rhythm( \WP_Post $post ): string {
		if ( post_password_required( $post ) ) {
			return '<div class="fo-container fo-container--text">' . get_the_password_form( $post ) . '</div>';
		}
		$photos = self::gallery( $post->ID );
		$text   = Services::text( $post->post_content );
		$html   = '';
		if ( isset( $photos[0] ) ) {
			$html .= '<div class="fo-container">' . Media::photo( $photos[0], 'wide', '100vw' ) . '</div>';
		}
		if ( isset( $photos[1], $photos[2] ) ) {
			$html .= '<div class="fo-container ish-pair">' . Media::photo( $photos[1], 'portrait', self::PAIR_SIZES ) . Media::photo( $photos[2], 'portrait', self::PAIR_SIZES ) . '</div>';
		}
		if ( '' !== $text ) {
			$html .= '<div class="fo-container fo-container--text"><p class="body-lg">' . esc_html( $text ) . '</p></div>';
		}
		if ( isset( $photos[3], $photos[4], $photos[5] ) ) {
			$html .= '<div class="fo-container ish-trio">';
			foreach ( array( 3, 4, 5 ) as $i ) {
				$html .= Media::photo( $photos[ $i ], 'portrait', self::TRIO_SIZES );
			}
			$html .= '</div>';
		}
		return $html;
	}

	/**
	 * The `gallery` meta as image attachment ids, in order (deleted ids, other posts and malformed values left out).
	 *
	 * @return list<int>
	 */
	public static function gallery( int $post_id ): array {
		$raw = get_post_meta( $post_id, 'gallery', true );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$ids = array();
		foreach ( $raw as $id ) {
			if ( is_numeric( $id ) && (int) $id > 0 && wp_attachment_is_image( (int) $id ) ) {
				$ids[] = (int) $id;
			}
		}
		return $ids;
	}
}
