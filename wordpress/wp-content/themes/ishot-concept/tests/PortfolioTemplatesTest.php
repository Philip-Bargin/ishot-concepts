<?php
/**
 * Task 3.4a: the Portfolio page and the category archive. Both templates (`page-portfolio.html`,
 * `taxonomy-ishot_category.html`) print the shared part `portfolio-body` (R-3-3): the compact page title, the gallery
 * section and the CTA band of src/pages/Portfolio.jsx:25-68 at eafae59. The category archive's document title is
 * "{term} · Portfolio · iShot Concept" (Portfolio.jsx:17, hooks.js usePageTitle). An unknown category is WordPress's
 * 404 (R-3-25); a category with no photos shows the gallery's empty state.
 *
 * @package IShot\Theme
 */

use IShot\Blocks\Tests\Support\ValidBlockMarkup;

/** The Portfolio page and the category archive. */
final class PortfolioTemplatesTest extends WP_UnitTestCase {
	use ValidBlockMarkup;

	private const TAXONOMY = 'ishot_category';

	private const TEMPLATES = array( 'page-portfolio', 'taxonomy-ishot_category' );

	/** @var array<string, int> category slug => term id */
	private array $terms = array();

	public function set_up(): void {
		parent::set_up();
		update_option( 'blogname', 'iShot Concept' );
		$this->set_permalink_structure( '/%postname%/' );
		foreach ( get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_term( (int) $id, self::TAXONOMY );
		}
		foreach ( array( 'portraits' => 'Portraits', 'studio' => 'Studio' ) as $slug => $label ) {
			$term                 = wp_insert_term( $label, self::TAXONOMY, array( 'slug' => $slug ) );
			$this->terms[ $slug ] = (int) $term['term_id'];
		}
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_name'   => 'portfolio',
				'post_title'  => 'Portfolio',
				'post_status' => 'publish',
			)
		);
		// One portrait, so `portraits` has a photo and `studio` has none.
		$photo = self::factory()->attachment->create_object(
			array(
				'file'           => 'portfolio-' . wp_generate_password( 8, false ) . '.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'A portrait',
				'menu_order'     => 1,
			)
		);
		update_post_meta( $photo, '_wp_attachment_image_alt', 'A portrait' );
		wp_set_object_terms( $photo, array( 'portraits' ), self::TAXONOMY );
	}

	public function tear_down(): void {
		unset( $GLOBALS['_wp_current_template_id'], $GLOBALS['_wp_current_template_content'] );
		$this->terms = array();
		parent::tear_down();
	}

	private static function file( string $path ): string {
		return (string) file_get_contents( get_theme_file_path( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
	}

	/** Requests $url and returns the block template WordPress picks for it, rendered, as on the front end. */
	private function request( string $url ): string {
		$this->go_to( $url );
		if ( is_404() ) {
			get_404_template();
		} elseif ( is_tax() ) {
			get_taxonomy_template();
		} elseif ( is_page() ) {
			get_page_template();
		} else {
			get_index_template();
		}
		return (string) get_the_block_template_html();
	}

	private static function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		return new DOMXPath( $doc );
	}

	private static function cls( string $name ): string {
		return "contains(concat(' ', normalize-space(@class), ' '), ' {$name} ')";
	}

	public function test_both_templates_and_the_part_are_registered_and_save_as_written(): void {
		foreach ( self::TEMPLATES as $slug ) {
			$this->assertNotNull( get_block_template( get_stylesheet() . '//' . $slug ), $slug );
			$this->assertValidBlockMarkup( self::file( "templates/{$slug}.html" ), "templates/{$slug}.html" );
		}
		$part = get_block_template( get_stylesheet() . '//portfolio-body', 'wp_template_part' );
		$this->assertNotNull( $part, 'parts/portfolio-body.html' );
		$this->assertSame( WP_TEMPLATE_PART_AREA_UNCATEGORIZED, $part->area, 'R-3-3: area uncategorized' );
		$this->assertValidBlockMarkup( self::file( 'parts/portfolio-body.html' ), 'parts/portfolio-body.html' );
	}

	public function test_each_template_is_the_frame_around_the_shared_part(): void {
		foreach ( self::TEMPLATES as $slug ) {
			$blocks = parse_blocks( self::file( "templates/{$slug}.html" ) );
			$blocks = array_values( array_filter( $blocks, static fn( $b ) => null !== $b['blockName'] ) );
			$this->assertCount( 1, $blocks, $slug );
			$this->assertSame( 'fo-root ish-app', $blocks[0]['attrs']['className'] ?? '', $slug );
			$inner = array_values( array_filter( $blocks[0]['innerBlocks'], static fn( $b ) => null !== $b['blockName'] ) );
			$this->assertSame( array( 'core/template-part', 'core/group', 'core/template-part' ), array_column( $inner, 'blockName' ), $slug );
			$this->assertSame( 'header', $inner[0]['attrs']['slug'], $slug );
			$this->assertSame( 'main', $inner[1]['attrs']['tagName'] ?? '', $slug );
			$this->assertSame( 'main', $inner[1]['attrs']['anchor'] ?? '', $slug );
			$main = array_values( array_filter( $inner[1]['innerBlocks'], static fn( $b ) => null !== $b['blockName'] ) );
			$this->assertSame( array( 'core/template-part' ), array_column( $main, 'blockName' ), "{$slug}: main holds the part only" );
			$this->assertSame( 'portfolio-body', $main[0]['attrs']['slug'], $slug );
			$this->assertSame( 'footer', $inner[2]['attrs']['slug'], $slug );
		}
	}

	public function test_the_portfolio_page_uses_its_template_and_prints_the_prototype_sections(): void {
		$html = $this->request( '/portfolio/' );
		$this->assertSame( get_stylesheet() . '//page-portfolio', $GLOBALS['_wp_current_template_id'] ?? '' );
		$xpath = self::xpath( $html );

		$this->assertSame( 1, $xpath->query( '//h1' )->length, 'one h1' );
		// PageTitle compact (ui.jsx:64-74): eyebrow "Our work", h1 "Portfolio", no lead.
		$title = $xpath->query( '//main//section[' . self::cls( 'fo-section' ) . ' and ' . self::cls( 'ish-title' ) . ' and ' . self::cls( 'ish-title--compact' ) . ']' );
		$this->assertSame( 1, $title->length, 'the compact title section' );
		$stack = $xpath->query( './div[' . self::cls( 'fo-container' ) . ' and ' . self::cls( 'ish-stack' ) . ']/*', $title->item( 0 ) );
		$this->assertSame( 2, $stack->length, 'eyebrow and h1 only' );
		$this->assertSame( 'p', $stack->item( 0 )->nodeName );
		$this->assertStringContainsString( 'fo-eyebrow', $stack->item( 0 )->getAttribute( 'class' ) );
		$this->assertSame( 'Our work', trim( $stack->item( 0 )->textContent ) );
		$this->assertSame( 'h1', $stack->item( 1 )->nodeName );
		$this->assertStringContainsString( 'fo-h1', $stack->item( 1 )->getAttribute( 'class' ) );
		$this->assertSame( 'Portfolio', trim( $stack->item( 1 )->textContent ) );

		// Portfolio.jsx:29-64: section.fo-section[aria-labelledby=gallery-title] > div.fo-container > the gallery.
		$gallery = $xpath->query( '//main//section[@aria-labelledby="gallery-title"]' );
		$this->assertSame( 1, $gallery->length, 'the gallery section, labelled by its title' );
		$this->assertSame( 'fo-section', trim( preg_replace( '/\bwp-\S+|\bis-layout-\S+/', '', $gallery->item( 0 )->getAttribute( 'class' ) ) ) );
		$this->assertSame( 1, $xpath->query( './div[' . self::cls( 'fo-container' ) . ']/h2[@id="gallery-title"]', $gallery->item( 0 ) )->length );
		$this->assertSame( 'All work', trim( $xpath->query( '//h2[@id="gallery-title"]' )->item( 0 )->textContent ) );
		$this->assertSame( 1, $xpath->query( '//main//*[' . self::cls( 'fo-masonry' ) . ']' )->length, 'the masonry' );
		$this->assertSame( 1, $xpath->query( '//main//*[' . self::cls( 'ish-count' ) . ']' )->length, 'the count' );

		// Portfolio.jsx:66: CtaBand "Picture yourself here" / "Every portfolio frame started with a booking." with its
		// default eyebrow and button (ui.jsx:76-98).
		$cta = $xpath->query( '//main//section[' . self::cls( 'fo-band' ) . ']' );
		$this->assertSame( 1, $cta->length, 'the CTA band' );
		$this->assertSame( 'cta-title', $cta->item( 0 )->getAttribute( 'aria-labelledby' ) );
		$this->assertSame( 'Ready when you are', trim( $xpath->query( './/p[' . self::cls( 'fo-eyebrow' ) . ']', $cta->item( 0 ) )->item( 0 )->textContent ) );
		$this->assertSame( 'Picture yourself here', trim( $xpath->query( './/h2[@id="cta-title"]', $cta->item( 0 ) )->item( 0 )->textContent ) );
		$this->assertSame( 'Every portfolio frame started with a booking.', trim( $xpath->query( './/p[' . self::cls( 'lead' ) . ']', $cta->item( 0 ) )->item( 0 )->textContent ) );
		$button = $xpath->query( './/a[' . self::cls( 'fo-btn--lg' ) . ']', $cta->item( 0 ) )->item( 0 );
		$this->assertSame( 'Book a session', trim( $button->textContent ) );
		$this->assertSame( '/book/', $button->getAttribute( 'href' ) );

		// The three sections in the prototype's order, nothing else in main.
		$sections = $xpath->query( '//main//section' );
		$this->assertSame( 3, $sections->length );
		$this->assertSame( $title->item( 0 ), $sections->item( 0 ) );
		$this->assertSame( $gallery->item( 0 ), $sections->item( 1 ) );
		$this->assertSame( $cta->item( 0 ), $sections->item( 2 ) );
	}

	public function test_the_category_archive_uses_its_template_with_the_category_active(): void {
		$html = $this->request( (string) get_term_link( $this->terms['portraits'] ) );
		$this->assertTrue( is_tax( self::TAXONOMY, 'portraits' ) );
		$this->assertSame( get_stylesheet() . '//taxonomy-ishot_category', $GLOBALS['_wp_current_template_id'] ?? '' );
		$xpath = self::xpath( $html );
		$this->assertSame( 1, $xpath->query( '//h1' )->length );
		$this->assertSame( 'Portfolio', trim( $xpath->query( '//h1' )->item( 0 )->textContent ), 'the static h1, not the term' );
		$this->assertSame( 'Portraits', trim( $xpath->query( '//h2[@id="gallery-title"]' )->item( 0 )->textContent ) );
		$this->assertSame( 'page', $xpath->query( '//a[' . self::cls( 'fo-chip' ) . ' and normalize-space(.)="Portraits"]' )->item( 0 )->getAttribute( 'aria-current' ) );
		$this->assertFalse( $xpath->query( '//a[' . self::cls( 'fo-chip' ) . ' and normalize-space(.)="All"]' )->item( 0 )->hasAttribute( 'aria-current' ) );
		$this->assertSame( 1, $xpath->query( '//main//section[' . self::cls( 'fo-band' ) . ']' )->length, 'the CTA band too' );
	}

	public function test_the_category_archive_title_names_the_category_and_the_portfolio(): void {
		$this->go_to( (string) get_term_link( $this->terms['portraits'] ) );
		$this->assertSame( 'Portraits · Portfolio · iShot Concept', wp_get_document_title() );

		$this->go_to( '/portfolio/' );
		$this->assertSame( 'Portfolio · iShot Concept', wp_get_document_title(), 'the page keeps its own title' );

		$this->go_to( '/?s=portrait' );
		$this->assertStringNotContainsString( '· Portfolio', wp_get_document_title(), 'only the category archive' );
	}

	public function test_a_category_with_no_photos_shows_the_empty_state(): void {
		$html = $this->request( (string) get_term_link( $this->terms['studio'] ) );
		$this->assertFalse( is_404(), 'an existing category is not a 404' );
		$xpath = self::xpath( $html );
		$empty = $xpath->query( '//main//*[' . self::cls( 'ish-empty' ) . ']' );
		$this->assertSame( 1, $empty->length );
		$this->assertStringContainsString( 'No work in this category yet.', $empty->item( 0 )->textContent );
		$this->assertSame( 0, $xpath->query( '//main//*[' . self::cls( 'fo-masonry' ) . ']' )->length );
	}

	public function test_an_unknown_category_is_a_404(): void {
		$html = $this->request( '/portfolio/no-such-category/' );
		$this->assertTrue( is_404(), 'R-3-25' );
		$this->assertSame( get_stylesheet() . '//404', $GLOBALS['_wp_current_template_id'] ?? '' );
		$this->assertStringContainsString( 'Page not found', $html );
	}
}
