<?php
/**
 * Task 2.3a theme support for the recent-work and portfolio sections: the bound Instagram button of the recent-work
 * heading (src/pages/Home.jsx:127-135 at eafae59) is dropped when its address is empty (inc/buttons.php), an emptied
 * Buttons wrapper goes with it, the gallery's screen-reader title stays unique (inc/headings.php), and the theme.css
 * rules for the action row and the filter chips (ruling R-2-11).
 *
 * @package IShot\Theme
 */

use IShot\Booking\Settings;

/** The theme's part of the recent-work and portfolio sections. */
final class ProjectGalleryThemeTest extends WP_UnitTestCase {

	private const INSTAGRAM = 'https://www.instagram.com/ishot_concept/';

	/** The bound text button inside its Buttons block, as the editor saves it (the fixture's markup). */
	private const BOUND = '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button {"className":"is-style-text","linkTarget":"_blank","rel":"noreferrer noopener","metadata":{"bindings":{"url":{"source":"ishot/studio","args":{"key":"instagram_url"}}}}} --><div class="wp-block-button is-style-text"><a class="wp-block-button__link wp-element-button" target="_blank" rel="noreferrer noopener">Instagram</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';

	/** The recent-work heading's action row: the paragraph link and the bound button (Home.jsx:127-135). */
	private const ACTIONS = '<!-- wp:group {"className":"ish-actions","layout":{"type":"default"}} --><div class="wp-block-group ish-actions"><!-- wp:paragraph --><p><a class="fo-btn fo-btn--text" href="/portfolio/">Full portfolio</a></p><!-- /wp:paragraph -->' . self::BOUND . '</div><!-- /wp:group -->';

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	private static function css(): string {
		return (string) file_get_contents( get_theme_file_path( 'assets/css/theme.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
	}

	public function test_a_bound_button_with_an_address_prints_the_prototype_instagram_link(): void {
		Settings::update( array( 'studio_instagram_url' => self::INSTAGRAM ) );
		$html = do_blocks( self::BOUND );
		$tags = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( array( 'tag_name' => 'A' ) ) );
		$this->assertSame( self::INSTAGRAM, $tags->get_attribute( 'href' ) );
		$this->assertTrue( $tags->has_class( 'fo-btn' ) );
		$this->assertTrue( $tags->has_class( 'fo-btn--text' ) );
		// Home.jsx:130-133: the new-tab marker (Task 2.1b, inc/buttons.php), no arrow.
		$this->assertStringContainsString( 'Instagram <span aria-hidden="true">↗</span><span class="fo-sr"> (opens in a new tab)</span></a>', $html );
		$this->assertStringNotContainsString( '<svg', $html );
	}

	public function test_a_bound_button_whose_address_is_empty_is_not_printed(): void {
		$this->assertSame( '', trim( do_blocks( self::BOUND ) ) );
		$this->assertSame( '', ishot_theme_drop_empty_bound_button( '<div class="wp-block-button"><a class="wp-block-button__link" href=" ">X</a></div>', array( 'attrs' => array( 'metadata' => array( 'bindings' => array( 'url' => array( 'source' => 'ishot/studio' ) ) ) ) ) ) );
	}

	public function test_a_bound_button_is_dropped_when_its_source_is_not_registered(): void {
		Settings::update( array( 'studio_instagram_url' => self::INSTAGRAM ) );
		$source = get_block_bindings_source( 'ishot/studio' );
		$this->assertNotNull( $source );
		unregister_block_bindings_source( 'ishot/studio' );
		try {
			$html = do_blocks( self::BOUND );
		} finally {
			register_block_bindings_source(
				'ishot/studio',
				array(
					'label'              => $source->label,
					'get_value_callback' => array( \IShot\Blocks\StudioBinding::class, 'value' ),
				)
			);
		}
		$this->assertSame( '', trim( $html ), 'ishot-blocks not active: the saved link has no address, so nothing is printed' );
	}

	public function test_buttons_without_a_bound_address_are_left_alone(): void {
		$plain = '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">No link yet</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
		$this->assertStringContainsString( 'No link yet', do_blocks( $plain ), 'only bound addresses are checked' );
		$block = array( 'attrs' => array( 'metadata' => array( 'bindings' => array( 'text' => array( 'source' => 'ishot/studio' ) ) ) ) );
		$this->assertSame( '<a href="">x</a>', ishot_theme_drop_empty_bound_button( '<a href="">x</a>', $block ), 'a binding of another attribute' );
	}

	public function test_an_empty_buttons_wrapper_is_not_printed_but_a_filled_one_is(): void {
		$this->assertSame( '', ishot_theme_drop_empty_buttons( '<div class="wp-block-buttons is-layout-flex wp-block-buttons-is-layout-flex"></div>' ) );
		$filled = '<div class="wp-block-buttons"><div class="wp-block-button"><a href="/x">X</a></div></div>';
		$this->assertSame( $filled, ishot_theme_drop_empty_buttons( $filled ) );
		$this->assertSame( '<p>x</p>', ishot_theme_drop_empty_buttons( '<p>x</p>' ), 'not a Buttons wrapper' );
	}

	public function test_the_action_row_keeps_the_portfolio_link_when_instagram_is_not_set(): void {
		$html = do_blocks( self::ACTIONS );
		$this->assertStringContainsString( 'Full portfolio', $html );
		$this->assertStringNotContainsString( 'Instagram', $html );
		$this->assertStringNotContainsString( 'wp-block-buttons', $html );
		$this->assertStringContainsString( 'ish-actions', $html );
	}

	public function test_the_action_row_prints_both_links_when_instagram_is_set(): void {
		Settings::update( array( 'studio_instagram_url' => self::INSTAGRAM ) );
		$html = do_blocks( self::ACTIONS );
		$this->assertMatchesRegularExpression( '#Full portfolio <svg[^>]*lucide-arrow-right#', $html, 'Home.jsx:128-129' );
		$this->assertStringContainsString( 'href="' . self::INSTAGRAM . '"', $html );
	}

	public function test_two_portfolio_galleries_print_unique_titles(): void {
		$html = do_blocks( '<!-- wp:ishot/project-gallery {"mode":"portfolio"} /--><!-- wp:ishot/project-gallery {"mode":"portfolio"} /-->' );
		$this->assertSame( 1, substr_count( $html, 'id="gallery-title"' ) );
		$this->assertSame( 1, substr_count( $html, 'id="gallery-title-2"' ) );
	}

	public function test_theme_css_lets_a_buttons_block_in_an_action_row_generate_no_box(): void {
		$this->assertMatchesRegularExpression( '/\.ish-actions > \.wp-block-buttons,\s*\.ish-actions > \.wp-block-buttons > \.wp-block-button\s*\{\s*display: contents;\s*\}/', self::css() );
	}

	/** R-2-11, D13: the active chip link ("page" or "true") mirrors bundle.css `.fo-chip[aria-pressed="true"]`, tokens only. */
	/**
	 * Task 2.3c fix round 1 (D23): the open lightbox dialog (tabindex=-1, focused by a click on its photo) shows no ring,
	 * even when a key press makes it match :focus-visible; the rule names the dialog only, so its controls keep the ring.
	 */
	public function test_theme_css_hides_the_ring_on_the_lightbox_dialog_itself_only(): void {
		$css = self::css();
		$this->assertStringContainsString( '.fo-lightbox:focus { outline: none; }', $css );
		$this->assertSame( 1, substr_count( $css, 'outline: none' ), 'no other rule removes a focus outline' );
		$this->assertDoesNotMatchRegularExpression( '#\.fo-lightbox[^{]*\s(?:\.|button|a\b)[^{]*\{[^}]*outline: none#', $css, 'nothing inside the dialog loses its ring' );
	}

	public function test_theme_css_aliases_the_pressed_chip_to_aria_current(): void {
		$css    = self::css();
		$bundle = (string) file_get_contents( get_theme_file_path( 'assets/css/bundle.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertSame( 1, preg_match( '/\.fo-chip\[aria-pressed="true"\]\s*\{([^}]*)\}/', $bundle, $pressed ) );
		$this->assertSame( 1, preg_match( '/\.fo-chip\[aria-current="page"\],\s*\.fo-chip\[aria-current="true"\],\s*\.fo-chip\[aria-current="page"\]:hover,\s*\.fo-chip\[aria-current="true"\]:hover\s*\{([^}]*)\}/', $css, $alias ) );
		$this->assertSame( trim( $pressed[1] ), trim( $alias[1] ), 'the same declarations as the design system' );
		$this->assertStringContainsString( 'bundle.css', $css );
	}

	/**
	 * Fix round 1 (spec I2): Load more is `a.fo-btn.fo-btn--secondary`; theme.json's link hover would make its text accent,
	 * while bundle.css `.fo-btn--secondary` keeps it ink on hover (its :hover sets no colour).
	 */
	public function test_theme_css_keeps_the_load_more_link_ink_on_hover(): void {
		$bundle = (string) file_get_contents( get_theme_file_path( 'assets/css/bundle.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertMatchesRegularExpression( '/\.fo-btn--secondary\s*\{[^}]*color: var\(--ink\);/', $bundle );
		$this->assertDoesNotMatchRegularExpression( '/\.fo-btn--secondary:hover\s*\{[^}]*[^-]color:/', $bundle, 'the design system keeps the text colour on hover' );
		$this->assertMatchesRegularExpression( '/a\.fo-btn--secondary:hover\s*\{\s*color: var\(--ink\);\s*\}/', self::css() );
	}

	public function test_theme_css_undoes_the_link_underline_and_hover_colour_on_chips(): void {
		$css = self::css();
		$this->assertMatchesRegularExpression( '/a\.fo-chip\s*\{\s*text-decoration: none;\s*\}/', $css );
		$this->assertMatchesRegularExpression( '/a\.fo-chip:hover\s*\{\s*color: var\(--ink\);\s*\}/', $css );
	}
}
