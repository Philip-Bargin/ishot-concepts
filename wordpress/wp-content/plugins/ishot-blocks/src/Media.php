<?php
namespace IShot\Blocks;

/**
 * Photo and placeholder frames with the same markup as the prototype's Photo and Placeholder.
 * Image URLs, srcset and alt come from WordPress core; the focus point comes from the
 * `focus` attachment meta that ishot-booking registers.
 */
final class Media {

	/** Ratio => label printed on placeholders. video/blog labels follow src/index.css. */
	private const RATIO_LABEL = array(
		'portrait'  => '4:5',
		'landscape' => '4:3',
		'square'    => '1:1',
		'tall'      => '2:3',
		'strip'     => '1:2',
		'wide'      => '21:9',
		'video'     => '16:9',
		'blog'      => '3:2',
	);

	/** Image size whose file backs `src`; core builds the srcset from the attachment's other sizes. */
	private const SIZE = 'large';

	/**
	 * A responsive photo in a fixed-ratio frame; a placeholder frame when the attachment is not an image.
	 *
	 * @param int         $attachment_id Attachment (image) ID.
	 * @param string      $ratio         portrait|landscape|square|tall|wide|strip|video|blog.
	 * @param string      $sizes         The img sizes attribute. WordPress (6.7+) prefixes `auto, ` to it on lazy images, both here
	 *                                   and again when the page output passes through wp_filter_content_tags(); the browser
	 *                                   still sizes by the rest of the list, and layout is fixed by the .fo-img ratio frame.
	 * @param bool        $priority      True for the above-the-fold image: eager, high fetch priority.
	 * @param string|null $alt           null = the attachment's own alt text; '' = decorative.
	 * @param string      $inner         Markup printed inside the frame after the image (Task 3.3b: OverlayCard's overlay,
	 *                                   src/components/ui.jsx:131-142). The caller escapes it. With no image it goes inside
	 *                                   the placeholder frame, which is then not `aria-hidden` (it holds content).
	 */
	public static function photo( int $attachment_id, string $ratio = 'portrait', string $sizes = '100vw', bool $priority = false, ?string $alt = null, string $inner = '' ): string {
		$ratio = self::ratio( $ratio );
		if ( $attachment_id <= 0 || ! wp_attachment_is_image( $attachment_id ) ) {
			return self::framedPlaceholder( $ratio, $inner );
		}

		$attr = self::imageAttributes( $attachment_id, $sizes, $priority, $alt );

		// Core adds a class list (attachment-large size-large wp-image-N) that the prototype's img
		// does not have. Drop it for this attachment only, and always unhook, even on an exception.
		$drop_class = static function ( array $attributes, $attachment ) use ( $attachment_id ): array {
			if ( $attachment instanceof \WP_Post && $attachment->ID === $attachment_id ) {
				unset( $attributes['class'] );
			}
			return $attributes;
		};
		add_filter( 'wp_get_attachment_image_attributes', $drop_class, 10, 2 );
		try {
			$img = wp_get_attachment_image( $attachment_id, self::SIZE, false, $attr );
		} finally {
			remove_filter( 'wp_get_attachment_image_attributes', $drop_class, 10 );
		}
		if ( '' === $img ) {
			return self::framedPlaceholder( $ratio, $inner );
		}
		return '<span class="fo-img ish-r-' . $ratio . '">' . $img . $inner . '</span>';
	}

	/**
	 * A full-bleed `img.ish-cover` (no frame: the hero's `.fo-hero__media` box is the frame), as the prototype's hero
	 * images (src/components/HeroSlideshow.jsx:52-61, src/pages/Creative.jsx:19-26 at eafae59): srcset from core,
	 * `sizes="100vw"`, object-position from the `focus` meta, async decoding, and eager loading with high fetch
	 * priority for the above-the-fold image only. '' when the id is not an image attachment.
	 *
	 * @param int         $attachment_id Attachment (image) ID.
	 * @param bool        $priority      True for the first hero image: eager, high fetch priority; otherwise lazy.
	 * @param string|null $alt           null = the attachment's own alt text; '' = decorative.
	 */
	public static function cover( int $attachment_id, bool $priority = false, ?string $alt = null ): string {
		if ( $attachment_id <= 0 || ! wp_attachment_is_image( $attachment_id ) ) {
			return '';
		}
		// The class given here replaces core's class list (attachment-large size-large), so no filter is needed.
		$attr          = self::imageAttributes( $attachment_id, '100vw', $priority, $alt );
		$attr['class'] = 'ish-cover';
		return wp_get_attachment_image( $attachment_id, self::SIZE, false, $attr );
	}

	/**
	 * The attributes both image helpers pass to wp_get_attachment_image().
	 *
	 * @param int         $attachment_id Attachment (image) ID.
	 * @param string      $sizes         The img sizes attribute.
	 * @param bool        $priority      Eager with high fetch priority, or lazy.
	 * @param string|null $alt           null = the attachment's alt text.
	 * @return array<string, string>
	 */
	private static function imageAttributes( int $attachment_id, string $sizes, bool $priority, ?string $alt ): array {
		$attr = array(
			'sizes'    => $sizes,
			'loading'  => $priority ? 'eager' : 'lazy',
			'decoding' => 'async',
		);
		if ( $priority ) {
			$attr['fetchpriority'] = 'high';
		}
		if ( null !== $alt ) {
			$attr['alt'] = $alt;
		}
		$focus = self::focus( $attachment_id );
		if ( null !== $focus ) {
			$attr['style'] = 'object-position:' . $focus;
		}
		return $attr;
	}

	/**
	 * The attachment's `focus` meta (a CSS object-position such as "30% 20%"), or null when it is missing or not two
	 * percentages. The one validation for every caller (this class and the theme's block styles); anchored with \z so
	 * a trailing newline is rejected too.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function focus( int $attachment_id ): ?string {
		$focus = $attachment_id > 0 ? get_post_meta( $attachment_id, 'focus', true ) : '';
		return is_string( $focus ) && 1 === preg_match( '/^\d{1,3}(\.\d+)?% \d{1,3}(\.\d+)?%\z/', $focus ) ? $focus : null;
	}

	/** The design system's placeholder slot, shown where real photography is still to come. */
	public static function placeholder( string $ratio ): string {
		$ratio = self::ratio( $ratio );
		return '<span class="fo-img fo-img--ph ish-r-' . $ratio . '" data-ratio="' . self::RATIO_LABEL[ $ratio ] . '" aria-hidden="true"></span>';
	}

	/** The placeholder frame, or with $inner the same frame holding it (not aria-hidden: it carries content). */
	private static function framedPlaceholder( string $ratio, string $inner ): string {
		if ( '' === $inner ) {
			return self::placeholder( $ratio );
		}
		return '<span class="fo-img fo-img--ph ish-r-' . $ratio . '" data-ratio="' . self::RATIO_LABEL[ $ratio ] . '">' . $inner . '</span>';
	}

	private static function ratio( string $ratio ): string {
		return isset( self::RATIO_LABEL[ $ratio ] ) ? $ratio : 'portrait';
	}
}
