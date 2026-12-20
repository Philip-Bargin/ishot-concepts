<?php
/**
 * Block styles (plan §4.3 as revised by ruling R-2-2).
 *
 * @package IShot\Theme
 */

namespace IShot\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the theme's block styles and makes each one carry the design-system class itself, on the element the
 * design-system rule targets, so bundle.css/app.css style it and no declaration is copied:
 * - front end: one `render_block` filter (HTML API), render();
 * - editor canvas: assets/js/block-styles-editor.js adds editorClasses() to the block wrapper
 *   (`editor.BlockListBlock`).
 * The text button is the exception: its design-system rule targets the link inside the block wrapper, so theme.css
 * aliases `.wp-block-button.is-style-text > .wp-block-button__link` to the fo-btn--text declarations (as the core
 * outline rule does) and the front end also gives the link the prototype's text-link classes `fo-btn fo-btn--text`
 * (every prototype text link has both, Task 2.1c fix round 1; fo-btn--text also brings the arrow, inc/buttons.php).
 * The alias (0,3,0) still outranks `.fo-btn` and `.fo-btn--text` (0,1,0) where they differ from the core button rules.
 * The editor canvas is not given the link classes (the editor script only reaches the block wrapper); there the alias
 * alone styles the link. Section and page patterns use a paragraph link instead of this block: the core Buttons
 * wrapper adds a line box around the link (Task 2.1c report, concern 1).
 *
 * Gallery `strip` (Home.jsx:17-23, 71-75; index.css:169-175):
 * - It is designed for five photos: 1:2, 1:2, 2:3 (the middle one), 1:2, 1:2. With another count every photo is 1:2
 *   and the row still scrolls sideways on mobile.
 * - Its photos are decorative, as in the prototype (Home.jsx:16, 73: `alt=""`): every image is printed with
 *   `alt=""`, so alt text typed in the editor is not used. Do not use the strip for photos that carry meaning.
 * - Both rules are shown to the owner: the label says "5 photos", and the editor script shows stripEditorConfig()'s
 *   help text in the gallery's inspector while the style is applied (register_block_style has no description field).
 */
final class BlockStyles {

	public const EDITOR_HANDLE = 'ishot-block-styles-editor';

	/**
	 * Block => style => [label, design-system classes, target]. Target `wrapper` is the block's own outer element;
	 * `link` is the button's `a.wp-block-button__link`.
	 *
	 * @var array<string, array<string, array{0: string, 1: string, 2: string}>>
	 */
	public const STYLES = array(
		'core/paragraph'  => array( 'eyebrow' => array( 'Eyebrow', 'fo-eyebrow', 'wrapper' ) ),
		'core/heading'    => array( 'statement' => array( 'Statement', 'fo-statement', 'wrapper' ) ),
		'core/button'     => array( 'text' => array( 'Text', 'fo-btn fo-btn--text', 'link' ) ),
		'core/image'      => array(
			'portrait'  => array( 'Portrait 4:5', 'fo-img ish-r-portrait', 'wrapper' ),
			'landscape' => array( 'Landscape 4:3', 'fo-img ish-r-landscape', 'wrapper' ),
			'square'    => array( 'Square 1:1', 'fo-img ish-r-square', 'wrapper' ),
			'tall'      => array( 'Tall 2:3', 'fo-img ish-r-tall', 'wrapper' ), // Task 3.3a (R-3-18): About.jsx:44.
			'wide'      => array( 'Wide 21:9', 'fo-img ish-r-wide', 'wrapper' ), // About.jsx:20, the media band.
		),
		'core/gallery'    => array( 'strip' => array( 'Photo strip (5 photos)', 'ish-strip', 'wrapper' ) ),
		'core/group'      => array(
			'band' => array( 'Band', 'fo-band', 'wrapper' ),
			'mist' => array( 'Mist', 'fo-mist', 'wrapper' ),
		),
		'core/post-terms' => array( 'eyebrow' => array( 'Eyebrow', 'fo-eyebrow', 'wrapper' ) ),
	);

	/** The strip's accessible name and image sizes (Home.jsx:72-74). */
	private const STRIP_LABEL = 'Studio photographs, scroll sideways';
	private const STRIP_SIZES = '(min-width: 768px) 20vw, 42vw';

	/** The strip's image figure classes, and which image of how many is the tall one (Home.jsx:17-23). */
	private const STRIP_ITEM       = 'fo-img ish-r-strip';
	private const STRIP_TALL       = 'fo-img ish-r-tall';
	private const STRIP_COUNT      = 5;
	private const STRIP_TALL_INDEX = 3;

	public static function boot(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_filter( 'render_block', array( self::class, 'render' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueueEditor' ) );
	}

	/** `init` callback. Labels are translated here (constants cannot call __()). */
	public static function register(): void {
		$labels = array(
			'Eyebrow'                => __( 'Eyebrow', 'ishot-concept' ),
			'Statement'              => __( 'Statement', 'ishot-concept' ),
			'Text'                   => __( 'Text', 'ishot-concept' ),
			'Portrait 4:5'           => __( 'Portrait 4:5', 'ishot-concept' ),
			'Landscape 4:3'          => __( 'Landscape 4:3', 'ishot-concept' ),
			'Square 1:1'             => __( 'Square 1:1', 'ishot-concept' ),
			'Photo strip (5 photos)' => __( 'Photo strip (5 photos)', 'ishot-concept' ),
			'Band'                   => __( 'Band', 'ishot-concept' ),
			'Mist'                   => __( 'Mist', 'ishot-concept' ),
		);
		foreach ( self::STYLES as $block => $styles ) {
			foreach ( $styles as $name => $style ) {
				register_block_style(
					$block,
					array(
						'name'  => $name,
						'label' => $labels[ $style[0] ] ?? $style[0],
					)
				);
			}
		}
	}

	/**
	 * Block => style => wrapper classes, for the editor script. Styles that target an inner element (the text
	 * button's link) are left out: the theme.css alias styles that link in the canvas.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function editorClasses(): array {
		$map = array();
		foreach ( self::STYLES as $block => $styles ) {
			foreach ( $styles as $name => $style ) {
				if ( 'wrapper' === $style[2] ) {
					$map[ $block ][ $name ] = $style[1];
				}
			}
		}
		return $map;
	}

	/**
	 * What the editor script needs to show the strip as the front end does: the image figure classes, the tall
	 * image's position, and the help text shown in the gallery inspector (the five-photo design, decorative photos).
	 *
	 * @return array{item: string, tall: string, count: int, tallIndex: int, title: string, help: string}
	 */
	public static function stripEditorConfig(): array {
		return array(
			'item'      => self::STRIP_ITEM,
			'tall'      => self::STRIP_TALL,
			'count'     => self::STRIP_COUNT,
			'tallIndex' => self::STRIP_TALL_INDEX,
			'title'     => __( 'Photo strip', 'ishot-concept' ),
			'help'      => __( 'Designed for five photos, the middle one taller. With another number every photo has the same narrow crop. The photos are decorative: alt text is not used, so do not rely on it to describe them.', 'ishot-concept' ),
		);
	}

	/** `enqueue_block_editor_assets` callback. */
	public static function enqueueEditor(): void {
		$path = 'assets/js/block-styles-editor.js';
		wp_enqueue_script(
			self::EDITOR_HANDLE,
			get_theme_file_uri( $path ),
			array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-data', 'wp-core-data', 'wp-block-editor', 'wp-components' ),
			(string) filemtime( get_theme_file_path( $path ) ),
			true
		);
		wp_add_inline_script(
			self::EDITOR_HANDLE,
			'window.ishotBlockStyles = ' . wp_json_encode( self::editorClasses() ) . ";\nwindow.ishotStrip = " . wp_json_encode( self::stripEditorConfig() ) . ';',
			'before'
		);
	}

	/**
	 * `render_block` filter. A block using one of STYLES gets its design-system classes on the target element; the
	 * strip gallery also gets the prototype's region attributes and image ratios. Anything else is unchanged.
	 *
	 * @param string               $content Rendered block.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public static function render( string $content, array $block ): string {
		$name  = is_string( $block['blockName'] ?? null ) ? $block['blockName'] : '';
		$style = self::styleOf( $block );
		if ( '' === $style || ! isset( self::STYLES[ $name ][ $style ] ) ) {
			return $content;
		}
		[ , $classes, $target ] = self::STYLES[ $name ][ $style ];

		$tags  = new \WP_HTML_Tag_Processor( $content );
		$query = 'link' === $target ? array( 'class_name' => 'wp-block-button__link' ) : null;
		if ( ! $tags->next_tag( $query ) ) {
			return $content;
		}
		foreach ( explode( ' ', $classes ) as $class ) {
			$tags->add_class( $class );
		}
		if ( 'core/image' === $name && $tags->next_tag( array( 'tag_name' => 'IMG' ) ) ) {
			self::focus( $tags );
		}
		if ( 'core/gallery' === $name && 'strip' === $style ) {
			return self::strip( $tags );
		}
		return $tags->get_updated_html();
	}

	/**
	 * The style name from the block's className (`is-style-{name}`), or ''.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function styleOf( array $block ): string {
		$class_name = $block['attrs']['className'] ?? '';
		if ( ! is_string( $class_name ) || 1 !== preg_match( '/(?:^|\s)is-style-([a-z0-9-]+)(?:\s|$)/', $class_name, $m ) ) {
			return '';
		}
		return $m[1];
	}

	/**
	 * The strip, with the processor on the gallery figure: region role, label and tabindex (it scrolls sideways on
	 * mobile, so it must be focusable, WCAG 2.1.1); each image figure fo-img ish-r-strip, the middle of five
	 * ish-r-tall; images decorative with the prototype's sizes.
	 */
	private static function strip( \WP_HTML_Tag_Processor $tags ): string {
		$tags->set_attribute( 'role', 'region' );
		$tags->set_attribute( 'aria-label', self::STRIP_LABEL );
		$tags->set_attribute( 'tabindex', '0' );
		$html = $tags->get_updated_html();

		$count = 0;
		$scan  = new \WP_HTML_Tag_Processor( $html );
		$scan->next_tag( array( 'tag_name' => 'FIGURE' ) );
		while ( $scan->next_tag(
			array(
				'tag_name'   => 'FIGURE',
				'class_name' => 'wp-block-image',
			)
		) ) {
			++$count;
		}

		$tags = new \WP_HTML_Tag_Processor( $html );
		$tags->next_tag( array( 'tag_name' => 'FIGURE' ) );
		$index = 0;
		while ( $tags->next_tag() ) {
			if ( 'FIGURE' === $tags->get_tag() && true === $tags->has_class( 'wp-block-image' ) ) {
				++$index;
				foreach ( explode( ' ', self::STRIP_COUNT === $count && self::STRIP_TALL_INDEX === $index ? self::STRIP_TALL : self::STRIP_ITEM ) as $class ) {
					$tags->add_class( $class );
				}
				continue;
			}
			if ( 'IMG' === $tags->get_tag() ) {
				$tags->set_attribute( 'alt', '' );
				$tags->set_attribute( 'sizes', self::STRIP_SIZES );
				self::focus( $tags );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * With the processor on an image: when its attachment has a valid `focus` (the content model's attachment meta,
	 * validated by IShot\Blocks\Media::focus(), the one validation), the image gets the prototype's `object-position`
	 * (ui.jsx Photo). An existing inline style is kept. Without the ishot-blocks plugin the image keeps core's centred
	 * crop (the theme never calls a plugin class it has not checked for).
	 */
	private static function focus( \WP_HTML_Tag_Processor $tags ): void {
		if ( null !== $tags->get_attribute( 'style' ) || ! class_exists( '\IShot\Blocks\Media' ) ) {
			return;
		}
		$id = 0;
		foreach ( $tags->class_list() as $class ) {
			if ( 1 === preg_match( '/^wp-image-(\d+)$/', $class, $m ) ) {
				$id = (int) $m[1];
			}
		}
		$focus = \IShot\Blocks\Media::focus( $id );
		if ( null !== $focus ) {
			$tags->set_attribute( 'style', 'object-position:' . $focus );
		}
	}
}
