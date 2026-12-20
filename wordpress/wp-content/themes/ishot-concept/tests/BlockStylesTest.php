<?php
/**
 * Block styles (inc/BlockStyles.php), text-link markers (inc/buttons.php) and the reveal hook in the group filter
 * (inc/groups.php). Reference at 50e60f4: src/pages/Home.jsx:17-23, 55-75 (statement, strip, text link),
 * Home.jsx:126-133 (new-tab link), src/components/Reveal.jsx, src/index.css:151-175.
 *
 * @package IShot\Theme
 */

use IShot\Theme\BlockStyles;

/** Each registered style puts the design-system class on the element the design-system rule targets. */
final class BlockStylesTest extends WP_UnitTestCase {

	/** Core's arrow-right as the prototype's Icon prints it (Lucide, 16 px, aria-hidden). */
	private static function arrow(): string {
		return \IShot\Blocks\Icons::svg( 'arrow-right' );
	}

	/** Renders block markup the way the front end does (render_block and render_block_{name} filters). */
	private static function render( string $markup, array $context = array() ): string {
		$parsed = parse_blocks( $markup );
		$out    = '';
		foreach ( $parsed as $block ) {
			if ( null === $block['blockName'] ) {
				continue;
			}
			$out .= ( new WP_Block( $block, $context ) )->render();
		}
		return $out;
	}

	/** Renders as render() does, without the block-styles filter (what core alone prints). */
	private static function renderUnfiltered( string $markup, array $context = array() ): string {
		remove_filter( 'render_block', array( BlockStyles::class, 'render' ), 10 );
		try {
			return self::render( $markup, $context );
		} finally {
			add_filter( 'render_block', array( BlockStyles::class, 'render' ), 10, 2 );
		}
	}

	/** Classes of the first element matching $tag (and, optionally, carrying $with). */
	private static function classes( string $html, string $tag, string $with = '' ): array {
		$p     = new WP_HTML_Tag_Processor( $html );
		$query = array( 'tag_name' => $tag );
		if ( '' !== $with ) {
			$query['class_name'] = $with;
		}
		if ( ! $p->next_tag( $query ) ) {
			return array();
		}
		return iterator_to_array( $p->class_list() );
	}

	/** @return array<string, array{string, string, string}> block, style, label */
	public static function styles(): array {
		return array(
			'paragraph eyebrow'  => array( 'core/paragraph', 'eyebrow', 'Eyebrow' ),
			'heading statement'  => array( 'core/heading', 'statement', 'Statement' ),
			'button text'        => array( 'core/button', 'text', 'Text' ),
			'image portrait'     => array( 'core/image', 'portrait', 'Portrait 4:5' ),
			'image landscape'    => array( 'core/image', 'landscape', 'Landscape 4:3' ),
			'image square'       => array( 'core/image', 'square', 'Square 1:1' ),
			'image tall'         => array( 'core/image', 'tall', 'Tall 2:3' ),
			'image wide'         => array( 'core/image', 'wide', 'Wide 21:9' ),
			'gallery strip'      => array( 'core/gallery', 'strip', 'Photo strip (5 photos)' ),
			'group band'         => array( 'core/group', 'band', 'Band' ),
			'group mist'         => array( 'core/group', 'mist', 'Mist' ),
			'post terms eyebrow' => array( 'core/post-terms', 'eyebrow', 'Eyebrow' ),
		);
	}

	/** @dataProvider styles */
	public function test_every_style_is_registered_with_its_label( string $block, string $style, string $label ): void {
		$registered = WP_Block_Styles_Registry::get_instance()->get_registered( $block, $style );
		$this->assertIsArray( $registered, "{$block} {$style} is registered" );
		$this->assertSame( $label, $registered['label'] );
	}

	public function test_exactly_the_planned_styles_are_registered_by_the_theme(): void {
		$expected = array();
		foreach ( self::styles() as $row ) {
			$expected[ $row[0] ][] = $row[1];
		}
		$actual = array();
		foreach ( BlockStyles::STYLES as $block => $styles ) {
			$actual[ $block ] = array_keys( $styles );
		}
		$this->assertSame( $expected, $actual );
	}

	/** @return array<string, array{string, string, string, list<string>}> markup, target tag, target class, expected design-system classes */
	public static function applied(): array {
		return array(
			'paragraph eyebrow' => array( '<!-- wp:paragraph {"className":"is-style-eyebrow"} --><p class="is-style-eyebrow">Who we are</p><!-- /wp:paragraph -->', 'P', '', array( 'fo-eyebrow' ) ),
			'heading statement' => array( '<!-- wp:heading {"className":"is-style-statement"} --><h2 class="wp-block-heading is-style-statement">Your moments, made timeless</h2><!-- /wp:heading -->', 'H2', '', array( 'fo-statement' ) ),
			'button text'       => array( '<!-- wp:button {"className":"is-style-text"} --><div class="wp-block-button is-style-text"><a class="wp-block-button__link wp-element-button" href="/about/">Read our story</a></div><!-- /wp:button -->', 'A', 'wp-block-button__link', array( 'fo-btn', 'fo-btn--text' ) ),
			'image portrait'    => array( '<!-- wp:image {"className":"is-style-portrait"} --><figure class="wp-block-image is-style-portrait"><img src="/a.jpg" alt=""/></figure><!-- /wp:image -->', 'FIGURE', '', array( 'fo-img', 'ish-r-portrait' ) ),
			'image landscape'   => array( '<!-- wp:image {"className":"is-style-landscape"} --><figure class="wp-block-image is-style-landscape"><img src="/a.jpg" alt=""/></figure><!-- /wp:image -->', 'FIGURE', '', array( 'fo-img', 'ish-r-landscape' ) ),
			'image square'      => array( '<!-- wp:image {"className":"is-style-square"} --><figure class="wp-block-image is-style-square"><img src="/a.jpg" alt=""/></figure><!-- /wp:image -->', 'FIGURE', '', array( 'fo-img', 'ish-r-square' ) ),
			'image tall'        => array( '<!-- wp:image {"className":"is-style-tall"} --><figure class="wp-block-image is-style-tall"><img src="/a.jpg" alt=""/></figure><!-- /wp:image -->', 'FIGURE', '', array( 'fo-img', 'ish-r-tall' ) ),
			'image wide'        => array( '<!-- wp:image {"className":"is-style-wide"} --><figure class="wp-block-image is-style-wide"><img src="/a.jpg" alt=""/></figure><!-- /wp:image -->', 'FIGURE', '', array( 'fo-img', 'ish-r-wide' ) ),
			'group band'        => array( '<!-- wp:group {"tagName":"section","className":"fo-section is-style-band"} --><section class="wp-block-group fo-section is-style-band"></section><!-- /wp:group -->', 'SECTION', '', array( 'fo-band' ) ),
			'group mist'        => array( '<!-- wp:group {"tagName":"section","className":"fo-section is-style-mist"} --><section class="wp-block-group fo-section is-style-mist"></section><!-- /wp:group -->', 'SECTION', '', array( 'fo-mist' ) ),
		);
	}

	/**
	 * @dataProvider applied
	 * @param list<string> $expected
	 */
	public function test_the_filter_adds_the_exact_design_system_classes( string $markup, string $tag, string $with, array $expected ): void {
		$before = self::classes( self::renderUnfiltered( $markup ), $tag, $with );
		$after  = self::classes( self::render( $markup ), $tag, $with );
		$this->assertSame( $expected, array_values( array_diff( $after, $before ) ) );
	}

	public function test_the_button_wrapper_does_not_get_the_link_class(): void {
		$html = self::render( '<!-- wp:button {"className":"is-style-text"} --><div class="wp-block-button is-style-text"><a class="wp-block-button__link wp-element-button" href="/about/">Read our story</a></div><!-- /wp:button -->' );
		$this->assertNotContains( 'fo-btn--text', self::classes( $html, 'DIV' ) );
		$this->assertNotContains( 'fo-btn', self::classes( $html, 'DIV' ) );
	}

	/**
	 * Task 2.1c fix round 1 (spec M1 / C1): the prototype has no text link without `fo-btn` (all 15 uses in src are
	 * `fo-btn fo-btn--text`), so the text button's link carries both, in that order, as a paragraph link does.
	 */
	public function test_the_text_button_link_carries_the_prototype_text_link_classes(): void {
		$html = self::render( '<!-- wp:button {"className":"is-style-text"} --><div class="wp-block-button is-style-text"><a class="wp-block-button__link wp-element-button" href="/about/">Read our story</a></div><!-- /wp:button -->' );
		$tags = new WP_HTML_Tag_Processor( $html );
		$tags->next_tag( array( 'tag_name' => 'A' ) );
		$this->assertTrue( $tags->has_class( 'fo-btn' ) );
		$this->assertTrue( $tags->has_class( 'fo-btn--text' ) );
		$this->assertSame( 'fo-btn fo-btn--text', BlockStyles::STYLES['core/button']['text'][1] );
	}

	public function test_post_terms_eyebrow_carries_the_eyebrow_class(): void {
		$post = self::factory()->post->create();
		$term = self::factory()->category->create( array( 'name' => 'Guides' ) );
		wp_set_post_categories( $post, array( $term ) );
		$html = self::render(
			'<!-- wp:post-terms {"term":"category","className":"is-style-eyebrow"} /-->',
			array(
				'postId'   => $post,
				'postType' => 'post',
			)
		);
		$this->assertStringContainsString( 'Guides', $html );
		$this->assertContains( 'fo-eyebrow', self::classes( $html, 'DIV', 'wp-block-post-terms' ) );
	}

	/** @return array<string, array{string}> */
	public static function unchanged(): array {
		return array(
			'unknown paragraph style' => array( '<!-- wp:paragraph {"className":"is-style-loud"} --><p class="is-style-loud">x</p><!-- /wp:paragraph -->' ),
			'no style'                => array( '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' ),
			'style of another block'  => array( '<!-- wp:paragraph {"className":"is-style-statement"} --><p class="is-style-statement">x</p><!-- /wp:paragraph -->' ),
			'core image rounded'      => array( '<!-- wp:image {"className":"is-style-rounded"} --><figure class="wp-block-image is-style-rounded"><img src="/a.jpg" alt=""/></figure><!-- /wp:image -->' ),
			'similar class name'      => array( '<!-- wp:group {"className":"is-style-banded"} --><div class="wp-block-group is-style-banded"></div><!-- /wp:group -->' ),
		);
	}

	/** @dataProvider unchanged */
	public function test_unknown_styles_are_unchanged( string $markup ): void {
		$block = parse_blocks( $markup )[0];
		$plain = BlockStyles::render( 'MARK', $block );
		$this->assertSame( 'MARK', $plain );
		$html = '<p class="x">y</p>';
		$this->assertSame( $html, BlockStyles::render( $html, $block ) );
	}

	public function test_the_filter_is_idempotent(): void {
		$block = parse_blocks( '<!-- wp:image {"className":"is-style-portrait"} --><figure class="wp-block-image is-style-portrait"><img src="/a.jpg" alt=""/></figure><!-- /wp:image -->' )[0];
		$once  = BlockStyles::render( $block['innerHTML'], $block );
		$this->assertSame( $once, BlockStyles::render( $once, $block ) );
	}

	/** A gallery as the editor saves it, with $n images. */
	private static function gallery( int $n, string $class = 'is-style-strip' ): string {
		$images = '';
		for ( $i = 1; $i <= $n; $i++ ) {
			$images .= '<!-- wp:image {"id":' . ( 900000 + $i ) . ',"sizeSlug":"large","linkDestination":"none"} --><figure class="wp-block-image size-large"><img src="/p' . $i . '.jpg" alt="Photo ' . $i . '" class="wp-image-' . ( 900000 + $i ) . '" sizes="(max-width: 683px) 100vw, 683px"/></figure><!-- /wp:image -->';
		}
		return '<!-- wp:gallery {"linkTo":"none","className":"' . $class . '"} --><figure class="wp-block-gallery has-nested-images columns-default is-cropped ' . $class . '">' . $images . '</figure><!-- /wp:gallery -->';
	}

	/** @return list<array{classes: list<string>, alt: ?string, sizes: ?string}> */
	private static function stripImages( string $html ): array {
		$p   = new WP_HTML_Tag_Processor( $html );
		$out = array();
		$p->next_tag( 'FIGURE' ); // the gallery
		while ( $p->next_tag( 'FIGURE' ) ) {
			$classes = iterator_to_array( $p->class_list() );
			$p->next_tag( 'IMG' );
			$out[] = array(
				'classes' => $classes,
				'alt'     => $p->get_attribute( 'alt' ),
				'sizes'   => $p->get_attribute( 'sizes' ),
			);
		}
		return $out;
	}

	public function test_the_strip_gallery_carries_the_prototype_region_attributes(): void {
		$html = self::render( self::gallery( 5 ) );
		$p    = new WP_HTML_Tag_Processor( $html );
		$p->next_tag( 'FIGURE' );
		$this->assertTrue( $p->has_class( 'ish-strip' ) );
		$this->assertSame( 'region', $p->get_attribute( 'role' ) );
		$this->assertSame( 'Studio photographs, scroll sideways', $p->get_attribute( 'aria-label' ) );
		$this->assertSame( '0', $p->get_attribute( 'tabindex' ) );
	}

	public function test_the_strip_images_get_the_prototype_ratios_with_the_middle_of_five_tall(): void {
		$images = self::stripImages( self::render( self::gallery( 5 ) ) );
		$this->assertCount( 5, $images );
		$ratios = array();
		foreach ( $images as $image ) {
			$this->assertContains( 'fo-img', $image['classes'] );
			$this->assertSame( '', $image['alt'], 'decorative, as in the prototype' );
			$this->assertSame( '(min-width: 768px) 20vw, 42vw', $image['sizes'] );
			$ratios[] = array_values( preg_grep( '/^ish-r-/', $image['classes'] ) );
		}
		$this->assertSame( array( array( 'ish-r-strip' ), array( 'ish-r-strip' ), array( 'ish-r-tall' ), array( 'ish-r-strip' ), array( 'ish-r-strip' ) ), $ratios );
	}

	public function test_a_strip_of_another_count_has_no_tall_image(): void {
		foreach ( array( 3, 4, 6 ) as $n ) {
			$images = self::stripImages( self::render( self::gallery( $n ) ) );
			$this->assertCount( $n, $images );
			foreach ( $images as $image ) {
				$this->assertSame( array( 'ish-r-strip' ), array_values( preg_grep( '/^ish-r-/', $image['classes'] ) ), "{$n} images" );
			}
		}
	}

	public function test_a_gallery_without_the_strip_style_is_unchanged(): void {
		$markup = self::gallery( 5, 'is-style-default' );
		$id     = static fn( string $html ): string => (string) preg_replace( '/wp-block-gallery-\d+/', 'wp-block-gallery-N', $html );
		$this->assertSame( $id( self::renderUnfiltered( $markup ) ), $id( self::render( $markup ) ) );
	}

	public function test_styled_images_take_the_attachment_focus_as_the_prototype_photo_does(): void {
		$id = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) );
		update_post_meta( $id, 'focus', '30% 20%' );
		$image = '<!-- wp:image {"id":' . $id . ',"className":"is-style-portrait"} --><figure class="wp-block-image is-style-portrait"><img src="/a.jpg" alt="" class="wp-image-' . $id . '"/></figure><!-- /wp:image -->';
		$this->assertStringContainsString( 'style="object-position:30% 20%"', self::render( $image ) );
		$strip = str_replace( 'wp-image-900002"', 'wp-image-' . $id . '"', self::gallery( 5 ) );
		$this->assertSame( 1, substr_count( self::render( $strip ), 'style="object-position:30% 20%"' ) );
		update_post_meta( $id, 'focus', 'center; color:red' );
		$this->assertStringNotContainsString( 'style=', self::render( $image ), 'an invalid focus is ignored' );
	}

	public function test_the_strip_is_idempotent(): void {
		$block = parse_blocks( self::gallery( 5 ) )[0];
		$once  = ( new WP_Block( $block ) )->render();
		$this->assertSame( $once, BlockStyles::render( $once, $block ) );
	}

	/** @return array<string, array{string}> */
	public static function textLinks(): array {
		return array(
			'paragraph link' => array( '<!-- wp:paragraph --><p><a class="fo-btn fo-btn--text" href="/about/">Read our story</a></p><!-- /wp:paragraph -->' ),
			'text button'    => array( '<!-- wp:button {"className":"is-style-text"} --><div class="wp-block-button is-style-text"><a class="wp-block-button__link wp-element-button" href="/about/">Read our story</a></div><!-- /wp:button -->' ),
		);
	}

	/** @dataProvider textLinks */
	public function test_a_text_link_gets_the_arrow_icon_once( string $markup ): void {
		$html = self::render( $markup );
		$this->assertSame( 1, substr_count( $html, self::arrow() ), $html );
		$this->assertMatchesRegularExpression( '#Read our story ?' . preg_quote( self::arrow(), '#' ) . '</a>#', $html );
		$this->assertSame( $html, ishot_theme_text_link_markers( $html, self::arrow() ), 'idempotent' );
	}

	public function test_a_new_tab_text_link_gets_the_new_tab_marker_instead(): void {
		$html = self::render( '<!-- wp:paragraph --><p><a class="fo-btn fo-btn--text" href="https://instagram.com/x" target="_blank" rel="noopener noreferrer">Instagram</a></p><!-- /wp:paragraph -->' );
		$this->assertStringContainsString( 'Instagram <span aria-hidden="true">↗</span><span class="fo-sr"> (opens in a new tab)</span></a>', $html );
		$this->assertStringNotContainsString( '<svg', $html );
		$this->assertSame( $html, ishot_theme_text_link_markers( $html, self::arrow() ), 'idempotent' );
	}

	public function test_markers_already_in_the_saved_link_are_not_added_again(): void {
		$saved = '<p><a class="fo-btn fo-btn--text" href="/about/">Read our story ' . self::arrow() . '</a></p>';
		$this->assertSame( $saved, ishot_theme_text_link_markers( $saved, self::arrow() ) );
		$tab = '<p><a class="fo-btn fo-btn--text" href="https://x.test/" target="_blank">X <span aria-hidden="true">↗</span><span class="fo-sr"> (opens in a new tab)</span></a></p>';
		$this->assertSame( $tab, ishot_theme_text_link_markers( $tab, self::arrow() ) );
	}

	public function test_other_links_are_unchanged(): void {
		foreach ( array( '<p><a href="/about/">About</a></p>', '<p><a class="fo-btn fo-btn--primary" href="/book/">Book</a></p>', '<p>No link</p>' ) as $html ) {
			$this->assertSame( $html, ishot_theme_text_link_markers( $html, self::arrow() ) );
		}
	}

	public function test_without_the_icons_no_arrow_is_added(): void {
		$html = '<p><a class="fo-btn fo-btn--text" href="/about/">Read our story</a></p>';
		$this->assertSame( $html, ishot_theme_text_link_markers( $html, '' ) );
	}

	public function test_reveal_groups_get_the_interactivity_directives_when_the_module_is_available(): void {
		$html = ishot_theme_reveal_directives( '<div class="wp-block-group ish-reveal fo-grid"><p>x</p></div>', true );
		$p    = new WP_HTML_Tag_Processor( $html );
		$p->next_tag();
		$this->assertSame( 'ishot/reveal', $p->get_attribute( 'data-wp-interactive' ) );
		$this->assertSame( 'callbacks.observe', $p->get_attribute( 'data-wp-init' ) );
		$this->assertFalse( $p->has_class( 'fo-reveal' ), 'never hidden server-side' );
	}

	public function test_reveal_groups_stay_static_without_the_module(): void {
		$html = '<div class="wp-block-group ish-reveal"><p>x</p></div>';
		$this->assertSame( $html, ishot_theme_reveal_directives( $html, false ) );
	}

	public function test_other_groups_get_no_reveal_directives(): void {
		$html = '<div class="wp-block-group ish-revealing"><p>x</p></div>';
		$this->assertSame( $html, ishot_theme_reveal_directives( $html, true ) );
	}

	public function test_a_rendered_reveal_group_enqueues_the_module(): void {
		$html = self::render( '<!-- wp:group {"className":"ish-reveal"} --><div class="wp-block-group ish-reveal"><!-- wp:paragraph --><p>x</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
		$this->assertStringContainsString( 'data-wp-interactive="ishot/reveal"', $html );
		ob_start();
		wp_script_modules()->print_enqueued_script_modules();
		$printed = (string) ob_get_clean();
		$this->assertStringContainsString( 'ishot-blocks/assets/reveal.js', $printed );
		wp_dequeue_script_module( '@ishot/reveal' );
	}

	public function test_the_editor_script_adds_the_same_wrapper_classes(): void {
		do_action( 'enqueue_block_editor_assets' );
		$this->assertTrue( wp_script_is( BlockStyles::EDITOR_HANDLE, 'enqueued' ) );
		$script = wp_scripts()->registered[ BlockStyles::EDITOR_HANDLE ];
		$this->assertStringEndsWith( 'assets/js/block-styles-editor.js', (string) $script->src );
		$this->assertContains( 'wp-hooks', $script->deps );
		$map = BlockStyles::editorClasses();
		$this->assertSame( 'fo-eyebrow', $map['core/paragraph']['eyebrow'] );
		$this->assertSame( 'fo-img ish-r-portrait', $map['core/image']['portrait'] );
		$this->assertSame( 'fo-img ish-r-tall', $map['core/image']['tall'], 'Task 3.3a (R-3-18)' );
		$this->assertSame( 'fo-img ish-r-wide', $map['core/image']['wide'] );
		$this->assertSame( 'ish-strip', $map['core/gallery']['strip'] );
		$this->assertArrayNotHasKey( 'core/button', $map, 'the text button is styled on its link by the theme.css alias' );
		$inline = implode( "\n", (array) wp_scripts()->get_data( BlockStyles::EDITOR_HANDLE, 'before' ) );
		$this->assertStringContainsString( wp_json_encode( $map ), $inline );
	}

	public function test_theme_css_aliases_the_text_button_and_neutralises_the_strip_gallery(): void {
		$css = (string) file_get_contents( get_theme_file_path( 'assets/css/theme.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertStringContainsString( '.wp-block-button.is-style-text > .wp-block-button__link', $css );
		$this->assertStringContainsString( '.wp-block-gallery.has-nested-images.ish-strip figure.wp-block-image:not(#individual-image)', $css );
	}

	/** Theme.css with comments removed, so a rule named only in a comment does not count. */
	private static function themeCss(): string {
		$css = (string) file_get_contents( get_theme_file_path( 'assets/css/theme.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		return (string) preg_replace( '#/\*.*?\*/#s', '', $css );
	}

	/** Fix round 1, I1: app.css `.fo-band .fo-btn--text { color: var(--on-band) }` must survive the alias, at rest and on hover. */
	public function test_theme_css_keeps_a_text_button_in_a_band_on_band(): void {
		$css = self::themeCss();
		$this->assertMatchesRegularExpression( '#\.fo-band \.wp-block-button\.is-style-text > \.wp-block-button__link,\s*\.fo-band \.wp-block-button\.is-style-text > \.wp-block-button__link:hover \{ color: var\(--on-band\); \}#', $css );
	}

	/** Fix round 1, I2: post-terms links read as the eyebrow itself (muted, no underline), at rest, on hover and on focus. */
	public function test_theme_css_shows_post_terms_eyebrow_links_as_the_eyebrow(): void {
		$css = self::themeCss();
		$this->assertMatchesRegularExpression( '#\.wp-block-post-terms\.fo-eyebrow a,\s*\.wp-block-post-terms\.fo-eyebrow a:hover,\s*\.wp-block-post-terms\.fo-eyebrow a:focus \{ color: inherit; text-decoration: none; \}#', $css );
		// Task 2.3c fix round 1: the only `outline: none` allowed is the lightbox dialog's own (it is focused by a pointer only,
		// never by Tab; ProjectGalleryThemeTest guards it). Every other focus outline, these links' included, is kept.
		$this->assertStringNotContainsString( 'outline: none', str_replace( '.fo-lightbox:focus { outline: none; }', '', $css ), 'the focus outline is kept' );
	}

	/**
	 * Fix round 1, M6: the band heading rule beats theme.json's `h1…h6 { color }` (0,0,1) wherever it is printed (0,0,2)
	 * and yields to any single-class colour rule (0,1,0), so it no longer depends on stylesheet order.
	 */
	public function test_theme_css_band_heading_rule_does_not_depend_on_stylesheet_order(): void {
		$css = self::themeCss();
		$this->assertStringContainsString( ':where(.fo-band) :is(h1, h2, h3, h4, h5, h6):not(svg) { color: inherit; }', $css );
		$this->assertStringNotContainsString( '.fo-band :where(h1', $css );
	}

	/** Fix round 1, M7: no inert declarations in the strip grid. */
	public function test_theme_css_strip_rule_has_no_flex_wrap(): void {
		$this->assertStringNotContainsString( 'flex-wrap', self::themeCss() );
	}

	/** Fix round 1, M4: the screen-reader text of the new-tab marker is translatable (text domain ishot-concept). */
	public function test_the_new_tab_marker_is_translatable(): void {
		$translate = static fn( string $translation, string $text, string $domain ): string => ( 'ishot-concept' === $domain && '(opens in a new tab)' === $text ) ? "(s'ouvre dans un nouvel onglet)" : $translation;
		add_filter( 'gettext', $translate, 10, 3 );
		try {
			$html = self::render( '<!-- wp:paragraph --><p><a class="fo-btn fo-btn--text" href="https://x.test/" target="_blank">X</a></p><!-- /wp:paragraph -->' );
		} finally {
			remove_filter( 'gettext', $translate, 10 );
		}
		$this->assertStringContainsString( '<span class="fo-sr"> (s&#039;ouvre dans un nouvel onglet)</span>', $html );
	}

	/** Fix round 1, M5: the focus is validated by IShot\Blocks\Media (one source, anchored with \z), not a theme copy. */
	public function test_the_focus_comes_from_the_shared_media_validation(): void {
		$id = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) );
		$image = '<!-- wp:image {"id":' . $id . ',"className":"is-style-portrait"} --><figure class="wp-block-image is-style-portrait"><img src="/a.jpg" alt="" class="wp-image-' . $id . '"/></figure><!-- /wp:image -->';
		update_post_meta( $id, 'focus', "30% 20%\n" );
		$this->assertStringNotContainsString( 'style=', self::render( $image ), 'a trailing newline is rejected, as Media::focus() does' );
		update_post_meta( $id, 'focus', '30% 20%' );
		$this->assertSame( '30% 20%', \IShot\Blocks\Media::focus( $id ) );
		$this->assertStringContainsString( 'style="object-position:30% 20%"', self::render( $image ) );
	}

	/** Fix round 1, M11: an `ish-reveal` footer column still gets the column handling, and the directives. */
	public function test_a_reveal_group_also_gets_the_footer_column_handling(): void {
		$empty = '<div class="wp-block-group fo-footer__col ish-reveal"><p class="fo-eyebrow">Explore</p></div>';
		$this->assertSame( '', ishot_theme_render_group( $empty ), 'an empty column is not printed' );
		$nav = ishot_theme_render_group( '<nav class="wp-block-group fo-footer__col ish-reveal"><p id="explore" class="fo-eyebrow">Explore</p><a href="/about/">About</a></nav>' );
		$p   = new WP_HTML_Tag_Processor( $nav );
		$p->next_tag();
		$this->assertSame( 'explore', $p->get_attribute( 'aria-labelledby' ) );
		$this->assertSame( 'ishot/reveal', $p->get_attribute( 'data-wp-interactive' ) );
		wp_dequeue_script_module( '@ishot/reveal' );
	}

	/** Fix round 1, M1/M2/M3: the editor gets the strip's figure classes, the five-photo rule and the owner help text. */
	public function test_the_editor_gets_the_strip_configuration_and_help(): void {
		$config = BlockStyles::stripEditorConfig();
		$this->assertSame( 'fo-img ish-r-strip', $config['item'] );
		$this->assertSame( 'fo-img ish-r-tall', $config['tall'] );
		$this->assertSame( 5, $config['count'] );
		$this->assertSame( 3, $config['tallIndex'] );
		$this->assertStringContainsString( 'five photos', $config['help'] );
		$this->assertStringContainsString( 'alt text', $config['help'] );
		do_action( 'enqueue_block_editor_assets' );
		$script = wp_scripts()->registered[ BlockStyles::EDITOR_HANDLE ];
		foreach ( array( 'wp-data', 'wp-core-data', 'wp-block-editor', 'wp-components' ) as $dep ) {
			$this->assertContains( $dep, $script->deps );
		}
		$inline = implode( "
", (array) wp_scripts()->get_data( BlockStyles::EDITOR_HANDLE, 'before' ) );
		$this->assertStringContainsString( 'window.ishotStrip = ' . wp_json_encode( $config ), $inline );
	}
}
