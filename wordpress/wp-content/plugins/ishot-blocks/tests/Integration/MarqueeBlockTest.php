<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\Icons;
use IShot\Blocks\Marquee;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/** The `ishot/marquee` block: the prototype's Marquee (src/components/ui.jsx:173-201 at eafae59), ruling R-2-6. */
final class MarqueeBlockTest extends WP_UnitTestCase {

	/** The prototype's `categories` labels, in order (src/data.js). */
	private const WORDS = array( 'Portraits', 'Weddings', 'Corporate', 'Creative concepts', 'Studio', 'Outdoor', 'Reels & films' );

	public function set_up(): void {
		parent::set_up();
		foreach ( get_terms( array( 'taxonomy' => 'ishot_category', 'hide_empty' => false, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_term( (int) $id, 'ishot_category' );
		}
	}

	private static function seedTerms(): void {
		foreach ( self::WORDS as $word ) {
			wp_insert_term( $word, 'ishot_category' );
		}
	}

	/**
	 * The prototype's markup in its paused state (after the 5-minute stop, or a press of the toggle), as React
	 * serialises it: the server's safe state.
	 */
	private static function prototypePaused( string $label = 'Categories we shoot' ): string {
		$track = '';
		foreach ( array_merge( self::WORDS, self::WORDS ) as $word ) {
			$track .= '<span>' . esc_html( $word ) . '</span><span aria-hidden="true">●</span>';
		}
		return '<section class="fo-marquee is-paused" aria-label="' . esc_attr( $label ) . '">'
			. '<p class="fo-sr">' . esc_html( implode( ', ', self::WORDS ) ) . '</p>'
			. '<div class="fo-marquee__track" aria-hidden="true">' . $track . '</div>'
			. '<button type="button" class="fo-icon-btn ish-marquee__toggle" aria-label="Play scrolling categories">' . Icons::svg( 'play' ) . '</button>'
			. '</section>';
	}

	/**
	 * Interactivity directives are WordPress-only attributes, and so is the toggle's `hidden` (printed until the module
	 * starts, fix round 1 M5: without JavaScript the toggle could do nothing); R4 normalisation compares the rest.
	 */
	private static function withoutDirectives( string $html ): string {
		$html = (string) preg_replace( '/(<button type="button" class="fo-icon-btn ish-marquee__toggle") hidden/', '$1', $html );
		return (string) preg_replace( '/\sdata-wp-[a-z-]+(?:="[^"]*"|=\'[^\']*\')?/', '', $html );
	}

	public function test_block_is_registered_as_an_interactive_section_block(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/marquee' );
		$this->assertNotNull( $type );
		$this->assertSame( 3, $type->api_version );
		// Fix round 1 M4: an empty default, so render() uses the translated "Categories we shoot".
		$this->assertSame( '', $type->attributes['label']['default'] );
		$this->assertTrue( $type->supports['inserter'], 'a whole section: offered in the inserter' );
		// Fix round 1 M6: render() prints no wrapper attributes, so the inspector offers no class field that does nothing.
		$this->assertFalse( $type->supports['customClassName'] ?? true, 'no Additional CSS class field' );
		$this->assertFalse( $type->supports['className'] ?? true, 'no generated class' );
		$this->assertTrue( $type->supports['interactivity'] );
		$this->assertNotEmpty( $type->editor_script_handles, 'the editor needs an editorScript' );
		$this->assertNotEmpty( $type->view_script_module_ids, 'motion comes from an Interactivity API module' );
	}

	public function test_markup_matches_the_prototype_in_its_paused_state(): void {
		$html = Marquee::render( self::WORDS, 'Categories we shoot' );
		$this->assertSame( MarkupNormaliser::normalise( self::prototypePaused() ), MarkupNormaliser::normalise( self::withoutDirectives( $html ) ) );
		$this->assertSame( self::prototypePaused(), self::withoutDirectives( $html ), 'exact markup once the directives are removed' );
	}

	public function test_the_words_are_doubled_inside_the_hidden_track_and_listed_once_for_screen_readers(): void {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . Marquee::render( self::WORDS, 'Categories we shoot' ) . '</body>' );
		$xpath = new \DOMXPath( $doc );
		$track = $xpath->query( '//div[@class="fo-marquee__track"]' )->item( 0 );
		$this->assertSame( 'true', $track->getAttribute( 'aria-hidden' ) );
		$words = $xpath->query( './span[not(@aria-hidden)]', $track );
		$this->assertSame( 14, $words->length, 'every word twice' );
		$this->assertSame( 14, $xpath->query( './span[@aria-hidden="true"][.="●"]', $track )->length, 'a dot after each word' );
		$this->assertSame( 'Reels & films', $words->item( 13 )->textContent );
		$this->assertSame( 'Portraits, Weddings, Corporate, Creative concepts, Studio, Outdoor, Reels & films', $xpath->query( '//p[@class="fo-sr"]' )->item( 0 )->textContent );
	}

	public function test_the_server_prints_the_paused_safe_state_with_its_directives(): void {
		$html = Marquee::render( self::WORDS, 'Categories we shoot' );
		$tags = new \WP_HTML_Tag_Processor( $html );
		$tags->next_tag( 'section' );
		$this->assertTrue( $tags->has_class( 'is-paused' ), 'nothing moves before the module hydrates' );
		$this->assertSame( 'ishot/marquee', $tags->get_attribute( 'data-wp-interactive' ) );
		$this->assertSame( 'callbacks.start', $tags->get_attribute( 'data-wp-init' ) );
		$context = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );
		$this->assertSame( 'Play scrolling categories', $context['playLabel'] );
		$this->assertSame( 'Pause scrolling categories', $context['pauseLabel'] );
		$this->assertSame( Icons::svg( 'play' ), $context['playIcon'] );
		$this->assertSame( Icons::svg( 'pause' ), $context['pauseIcon'] );
		$this->assertSame( 300000, $context['stopAfter'], 'stops itself after 5 minutes (WCAG 2.2.2)' );
		$tags->next_tag( 'button' );
		$this->assertSame( 'Play scrolling categories', $tags->get_attribute( 'aria-label' ) );
		$this->assertSame( 'actions.toggle', $tags->get_attribute( 'data-wp-on--click' ) );
	}

	public function test_the_block_reads_the_category_terms_in_term_id_order(): void {
		self::seedTerms();
		$this->assertSame( self::WORDS, Marquee::words() );
		$html = do_blocks( '<!-- wp:ishot/marquee /-->' );
		$this->assertSame( self::prototypePaused(), self::withoutDirectives( trim( $html ) ) );
	}

	public function test_the_label_attribute_names_the_section(): void {
		self::seedTerms();
		$html = do_blocks( '<!-- wp:ishot/marquee {"label":"What we shoot"} /-->' );
		$this->assertStringContainsString( '<section class="fo-marquee is-paused" aria-label="What we shoot"', $html );
	}

	/** Fix round 1 M5: without JavaScript the toggle could do nothing, so it is printed hidden until the module starts. */
	public function test_the_toggle_is_printed_hidden_until_the_module_starts(): void {
		$tags = new \WP_HTML_Tag_Processor( Marquee::render( self::WORDS, '' ) );
		$tags->next_tag( 'button' );
		$this->assertTrue( $tags->get_attribute( 'hidden' ), 'hidden without JavaScript' );
		$view = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/marquee/view.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$this->assertMatchesRegularExpression( '/removeAttribute\(\s*\'hidden\'\s*\)/', $view, 'the module reveals it when it starts' );
	}

	/** Fix round 1 M4: the block's default label is the translated string. */
	public function test_the_default_label_is_translated(): void {
		self::seedTerms();
		$translate = static fn( string $t, string $text, string $domain ): string => ( 'ishot-blocks' === $domain && 'Categories we shoot' === $text ) ? 'Catégories photographiées' : $t;
		add_filter( 'gettext', $translate, 10, 3 );
		try {
			$html = do_blocks( '<!-- wp:ishot/marquee /-->' );
		} finally {
			remove_filter( 'gettext', $translate, 10 );
		}
		$this->assertStringContainsString( 'aria-label="Catégories photographiées"', $html );
	}

	public function test_an_empty_label_falls_back_to_the_default(): void {
		$this->assertStringContainsString( 'aria-label="Categories we shoot"', Marquee::render( self::WORDS, '  ' ) );
	}

	public function test_no_terms_prints_nothing(): void {
		$this->assertSame( array(), Marquee::words() );
		$this->assertSame( '', Marquee::render( array(), 'Categories we shoot' ) );
		$this->assertSame( '', trim( do_blocks( '<!-- wp:ishot/marquee /-->' ) ) );
	}

	public function test_without_the_taxonomy_the_block_prints_nothing(): void {
		$this->assertSame( array(), Marquee::words( 'ishot_no_such_taxonomy' ) );
	}

	public function test_values_are_escaped(): void {
		$html = Marquee::render( array( '<b>x</b>' ), '"><script>' );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringNotContainsString( '<script>', $html );
	}
}
