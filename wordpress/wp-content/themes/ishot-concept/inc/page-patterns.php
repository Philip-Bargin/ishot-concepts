<?php
/**
 * Helpers for the page patterns (Task 3.2 onwards, R-3-2): the pages site setup fills (inc/setup.php) are built from the
 * section patterns and the imported photos, so a page pattern holds no `core/pattern` reference (the owner edits the
 * page, not a shared pattern) and no photo the site does not have.
 *
 * @package IShot\Theme
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'block_editor_settings_all', 'ishot_theme_can_lock_blocks' );

/**
 * D6 (approved): only administrators (`edit_theme_options`) can lock or unlock blocks, so the page sections' move and
 * remove lock (ishot_theme_lock_sections()) holds for managers and editors. Task 3.3a.
 *
 * @param array<string, mixed> $settings Block editor settings.
 * @return array<string, mixed>
 */
function ishot_theme_can_lock_blocks( array $settings ): array {
	$settings['canLockBlocks'] = current_user_can( 'edit_theme_options' );
	return $settings;
}

/**
 * D6: every top-level block of a page pattern gets `lock` {move, remove}, so a non-administrator can neither move nor
 * remove a section (`templateLock: contentOnly` locks only what is inside it). Re-serialised as the block editor saves
 * it. Task 3.3a.
 *
 * @param string $markup Page pattern block markup.
 */
function ishot_theme_lock_sections( string $markup ): string {
	$blocks = parse_blocks( $markup );
	foreach ( $blocks as $i => $block ) {
		if ( null !== $block['blockName'] ) {
			$blocks[ $i ]['attrs']['lock'] = array(
				'move'   => true,
				'remove' => true,
			);
		}
	}
	return serialize_blocks( $blocks );
}

/**
 * The Home hero's attributes (src/pages/Home.jsx:36-52 at eafae59), shared by the `home-hero` pattern and the `home`
 * page pattern: the slideshow with the prototype's copy and the four Home slides (Home.jsx:15: phoneBirthday, gownStair,
 * graduate, denimSmile) found among the imported photos by their importer key; a photo that is not imported is left out.
 *
 * @return array<string, mixed>
 */
function ishot_theme_home_hero_attributes(): array {
	return array(
		'variant'    => 'slideshow',
		'slides'     => ishot_theme_imported_photo_ids( array( 'phoneBirthday', 'gownStair', 'graduate', 'denimSmile' ) ),
		'eyebrow'    => 'Monrovia · Liberia',
		'titleLines' => array( 'iShot', 'Concept' ),
		'tagline'    => 'Premium photography that turns your moments into timeless visual stories.',
		'primary'    => array(
			'text' => 'Book a session',
			'url'  => '/book/',
		),
		'secondary'  => array(
			'text' => 'View gallery',
			'url'  => '/portfolio/',
		),
	);
}

/**
 * A core/image block of an attachment, as the block editor saves it (WordPress 6.7): size `large`, no link, optionally
 * with a block style. Its alt is "" (the prototype's decorative photos), or with $described the attachment's own alt
 * text (the prototype's `<Photo>` without `alt`, which prints `photo.alt`; the importer stores it). The same markup the
 * component fixtures use.
 *
 * @param int    $id        Attachment id.
 * @param string $style     Block style name (`portrait`, `tall`, `wide`, ...), or '' for none.
 * @param bool   $described Whether the image carries the attachment's alt text (Task 3.3a).
 */
function ishot_theme_image_block( int $id, string $style = '', bool $described = false ): string {
	$class = '' === $style ? '' : 'is-style-' . $style;
	return sprintf(
		'<!-- wp:image {"id":%1$d,"sizeSlug":"large","linkDestination":"none"%3$s} -->' . "\n"
		. '<figure class="wp-block-image size-large%4$s"><img src="%2$s" alt="%5$s" class="wp-image-%1$d"/></figure>' . "\n"
		. '<!-- /wp:image -->',
		$id,
		esc_url( (string) wp_get_attachment_image_url( $id, 'large' ) ),
		'' === $class ? '' : ',"className":"' . $class . '"',
		'' === $class ? '' : ' ' . $class,
		$described ? esc_attr( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) : ''
	);
}

/**
 * An empty core/image block with a block style: the slot the owner fills when the prototype's photo is not imported
 * (the `why-us` pattern's own empty image).
 *
 * @param string $style Block style name.
 */
function ishot_theme_empty_image_block( string $style ): string {
	return '<!-- wp:image {"linkDestination":"none","className":"is-style-' . $style . '"} -->' . "\n"
		. '<figure class="wp-block-image is-style-' . $style . '"><img alt=""/></figure>' . "\n"
		. '<!-- /wp:image -->';
}

/**
 * The imported photo by key as a styled image block, or the empty slot when it is not imported.
 *
 * @param string $key       Importer photo key (photo:{key}).
 * @param string $style     Block style name.
 * @param bool   $described Whether the image carries the attachment's alt text.
 */
function ishot_theme_photo_block( string $key, string $style, bool $described = false ): string {
	$id = ishot_theme_imported_photo_ids( array( $key ) )[0] ?? 0;
	return $id > 0 ? ishot_theme_image_block( $id, $style, $described ) : ishot_theme_empty_image_block( $style );
}

/**
 * The About media band's photo loads first and full width (About.jsx:18-22: `sizes="100vw" priority`, so eager and
 * `fetchpriority="high"`). Called by the group filter for a `.ish-media-band` group: its first image gets
 * `sizes="100vw"`, its attachment's srcset when it has none (so core's later content filter keeps both),
 * `loading="eager"` and `fetchpriority="high"`. Core gives no such hint reliably for an image inside page content
 * (its first-images heuristic depends on the image count before it), so the band sets it.
 *
 * @param string $content Rendered media band group.
 */
function ishot_theme_media_band_priority( string $content ): string {
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( ! $tags->next_tag( array( 'tag_name' => 'IMG' ) ) ) {
		return $content;
	}
	$src = $tags->get_attribute( 'src' );
	if ( ! is_string( $src ) || '' === $src ) {
		return $content; // the empty slot: nothing to load
	}
	if ( null === $tags->get_attribute( 'srcset' ) ) {
		$class = (string) $tags->get_attribute( 'class' );
		$id    = 1 === preg_match( '/(?:^|\s)wp-image-(\d+)(?:\s|$)/', $class, $m ) ? (int) $m[1] : 0;
		$set   = $id > 0 ? wp_get_attachment_image_srcset( $id, 'large' ) : false;
		if ( is_string( $set ) && '' !== $set ) {
			$tags->set_attribute( 'srcset', $set );
		}
	}
	$tags->set_attribute( 'sizes', '100vw' );
	$tags->set_attribute( 'loading', 'eager' );
	$tags->set_attribute( 'fetchpriority', 'high' );
	return $tags->get_updated_html();
}

/**
 * A section pattern's block markup as its file prints it (patterns/{slug}.php), serialised as the block editor saves it
 * (core escapes `--` in attribute values as `\u002d\u002d`, as the pattern registry's content does). Read from the file,
 * not the registry (which keeps the first include), so a page pattern built from it is the section pattern as it ships.
 *
 * @param string $slug Pattern file name without `.php` (`stats`, `why-us`, `cta-band`, ...).
 */
function ishot_theme_pattern_markup( string $slug ): string {
	$file = get_theme_file_path( 'patterns/' . sanitize_file_name( $slug ) . '.php' );
	if ( ! is_readable( $file ) ) {
		return '';
	}
	ob_start();
	include $file;
	return trim( serialize_blocks( parse_blocks( trim( (string) ob_get_clean() ) ) ) );
}
