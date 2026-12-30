<?php
/**
 * The base templates (index, page, single, 404, search), the front page (Task 2.2; Task 3.2 prints its content), the `page-title`
 * and `home-hero` patterns and the document title. Reference: src/App.jsx (App, NotFound),
 * src/components/ui.jsx (PageTitle) and src/pages/Home.jsx:36-52 at eafae59.
 *
 * @package IShot\Theme
 */

use IShot\Blocks\Tests\Support\MarkupNormaliser;
use IShot\Blocks\Tests\Support\ValidBlockMarkup;
use IShot\Booking\Content\Fields;
use IShot\Booking\Content\Importer;

/** Every template is header part + main#main[tabindex=-1] + footer part inside .fo-root.ish-app. */
final class TemplatesTest extends WP_UnitTestCase {
	use ValidBlockMarkup;

	private const TEMPLATES = array( '404', 'archive', 'front-page', 'home', 'index', 'page', 'page-account', 'page-book', 'page-manage-booking', 'page-portfolio', 'page-sections', 'search', 'single', 'single-ishot_project', 'single-post', 'taxonomy-ishot_category' );

	private const LEAD = 'The page you\'re looking for has moved or never existed.';

	/** @var int|null HTTP status sent through status_header() during the last request. */
	private ?int $status = null;

	public function set_up(): void {
		parent::set_up();
		update_option( 'blogname', 'iShot Concept' );
		$this->set_permalink_structure( '/%postname%/' );
		add_filter( 'status_header', array( $this, 'record_status' ), 10, 2 );
	}

	/** @var array<string, WP_Block_Type|null> Block types a test unregistered, restored in tear_down(). */
	private array $unregistered = array();

	public function tear_down(): void {
		foreach ( $this->unregistered as $type ) {
			if ( $type instanceof WP_Block_Type ) {
				register_block_type( $type );
			}
		}
		$this->unregistered = array();
		remove_filter( 'status_header', array( $this, 'record_status' ), 10 );
		unset( $GLOBALS['_wp_current_template_id'], $GLOBALS['_wp_current_template_content'] );
		parent::tear_down();
	}

	/** @internal status_header filter. */
	public function record_status( string $header, int $code ): string {
		$this->status = $code;
		return $header;
	}

	private static function source( string $slug ): string {
		return (string) file_get_contents( get_theme_file_path( "templates/{$slug}.html" ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
	}

	/**
	 * Requests $url, lets the block template loader pick the template as on the front end, and
	 * returns the template HTML (get_the_block_template_html(), which wraps it in .wp-site-blocks).
	 */
	private function request( string $url ): string {
		$this->status = null;
		$this->go_to( $url );
		if ( is_404() ) {
			get_404_template();
		} elseif ( is_front_page() && '' !== get_front_page_template() ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedElseif -- as wp-includes/template-loader.php: the first template found wins.
		} elseif ( is_home() && '' !== get_home_template() ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedElseif -- as above (R-3-23: posts on the front fall through to home).
		} elseif ( is_search() ) {
			get_search_template();
		} elseif ( is_page() ) {
			get_page_template();
		} elseif ( is_single() ) {
			get_single_template();
		} else {
			get_index_template();
		}
		return (string) get_the_block_template_html();
	}

	private static function dom( string $html ): DOMXPath {
		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		return new DOMXPath( $doc );
	}

	/** The first element matching $root with WordPress-only classes (wp-*, is-layout-*) and whitespace between tags removed. */
	private static function reduced( string $html, string $root ): string {
		$xpath = self::dom( $html );
		foreach ( iterator_to_array( $xpath->query( '//text()[normalize-space(.) = ""]' ) ) as $node ) {
			$node->parentNode->removeChild( $node );
		}
		foreach ( iterator_to_array( $xpath->query( '//*[@class]' ) ) as $el ) {
			$keep = array_filter( preg_split( '/\s+/', $el->getAttribute( 'class' ) ), static fn( $c ) => '' !== $c && ! str_starts_with( $c, 'wp-' ) && ! str_starts_with( $c, 'is-layout-' ) );
			if ( array() === $keep ) {
				$el->removeAttribute( 'class' );
			} else {
				$el->setAttribute( 'class', implode( ' ', $keep ) );
			}
		}
		$el = $xpath->query( $root )->item( 0 );
		return $el ? (string) $el->ownerDocument->saveHTML( $el ) : '';
	}

	public function test_the_theme_ships_the_base_templates_and_the_front_page(): void {
		$files = array_map( static fn( $f ) => basename( $f, '.html' ), (array) glob( get_theme_file_path( 'templates/*.html' ) ) );
		sort( $files );
		$this->assertSame( self::TEMPLATES, $files );
		foreach ( self::TEMPLATES as $slug ) {
			$this->assertNotNull( get_block_template( get_stylesheet() . '//' . $slug ), $slug );
		}
	}

	public function test_each_template_parses_into_registered_blocks_that_save_as_written(): void {
		foreach ( self::TEMPLATES as $slug ) {
			$this->assertValidBlockMarkup( self::source( $slug ), "templates/{$slug}.html" );
		}
	}

	public function test_page_title_pattern_holds_valid_blocks(): void {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'ishot-concept/page-title' );
		$this->assertIsArray( $pattern );
		$this->assertValidBlockMarkup( $pattern['content'], 'patterns/page-title.php' );
	}

	/** @return array<string, array{string}> */
	public static function frames(): array {
		return array_combine( self::TEMPLATES, array_map( static fn( $t ) => array( $t ), self::TEMPLATES ) );
	}

	/** @dataProvider frames */
	public function test_main_is_the_direct_focusable_child_of_the_app_wrapper_with_no_layout_geometry( string $slug ): void {
		$html  = do_blocks( self::source( $slug ) );
		$xpath = self::dom( $html );

		$root = $xpath->query( '/html/body/div' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $root );
		$this->assertSame( 'wp-block-group fo-root ish-app', preg_replace( '/\s+(?:wp-container-|is-layout-|wp-block-group-is-layout-)\S+/', '', $root->getAttribute( 'class' ) ) );

		$children = array_values( array_filter( iterator_to_array( $root->childNodes ), static fn( $n ) => $n instanceof DOMElement ) );
		$this->assertSame( array( 'div', 'main', 'div' ), array_map( static fn( $n ) => $n->tagName, $children ), 'header part, main, footer part' );
		$this->assertStringContainsString( 'wp-block-template-part', $children[0]->getAttribute( 'class' ) );
		$this->assertStringContainsString( 'wp-block-template-part', $children[2]->getAttribute( 'class' ) );

		$main = $children[1];
		$this->assertSame( 'main', $main->getAttribute( 'id' ) );
		$this->assertSame( '-1', $main->getAttribute( 'tabindex' ) );
		$this->assertSame( '', $main->getAttribute( 'style' ), 'no inline padding or gap' );
		$this->assertSame( 'wp-block-group is-layout-flow wp-block-group-is-layout-flow', $main->getAttribute( 'class' ), 'default (flow) layout only: no constrained layout, root padding or generated container rules' );
		$this->assertSame( 1, $xpath->query( '//*[@id="main"]' )->length, 'one skip-link target' );
	}

	public function test_tabindex_is_added_to_the_main_landmark_only(): void {
		$this->assertSame( '<main tabindex="-1" id="main" class="wp-block-group"><p>x</p></main>', ishot_theme_render_group( '<main id="main" class="wp-block-group"><p>x</p></main>' ) );
		// A value the owner set is kept; another main or a div with id="main" is left alone.
		$own = '<main id="main" tabindex="0" class="wp-block-group"></main>';
		$this->assertSame( $own, ishot_theme_render_group( $own ) );
		$other = '<main id="content" class="wp-block-group"></main>';
		$this->assertSame( $other, ishot_theme_render_group( $other ) );
		$div = '<div id="main" class="wp-block-group"></div>';
		$this->assertSame( $div, ishot_theme_render_group( $div ) );
		$this->assertSame( 10, has_filter( 'render_block_core/group', 'ishot_theme_render_group' ) );
	}

	/**
	 * The prototype's NotFound inside App's main (src/App.jsx), as React renders it, with the two
	 * accepted markup exceptions (docs/phase-3b-3c-progress.md, Task 1.4): each button sits in a
	 * class-less paragraph (an editable core Paragraph; theme.css gives it display: contents), and the
	 * gallery link has WordPress's trailing slash (`/portfolio/`; the prototype's Link renders `/portfolio`).
	 */
	private static function notFound(): string {
		return '<main id="main" tabindex="-1">'
			. '<section class="fo-section ish-title"><div class="fo-container ish-stack"><p class="fo-eyebrow">404</p><h1 class="fo-h1">Page not found</h1><p class="lead fo-muted ish-measure">' . self::LEAD . '</p></div></section>'
			. '<section class="fo-section"><div class="fo-container ish-actions"><p><a class="fo-btn fo-btn--primary" href="/">Go home</a></p><p><a class="fo-btn fo-btn--outline" href="/portfolio/">View gallery</a></p></div></section>'
			. '</main>';
	}

	public function test_404_returns_status_404_and_the_prototypes_not_found_markup(): void {
		$html = $this->request( '/this-page-does-not-exist/' );

		$this->assertTrue( is_404() );
		$this->assertSame( 404, $this->status );
		$this->assertSame( get_stylesheet() . '//404', $GLOBALS['_wp_current_template_id'] );
		$main = self::reduced( $html, '//main' );
		$this->assertSame( MarkupNormaliser::normalise( self::notFound() ), MarkupNormaliser::normalise( $main ) );
		// The normaliser ignores these; they matter for the skip link and the buttons.
		$this->assertMatchesRegularExpression( '#^<main (?=[^>]*id="main")(?=[^>]*tabindex="-1")#', $main );
		// Exact button markup, hrefs included (the normaliser ignores href).
		$this->assertStringContainsString( '<p><a class="fo-btn fo-btn--primary" href="/">Go home</a></p>', $html );
		$this->assertStringContainsString( '<p><a class="fo-btn fo-btn--outline" href="/portfolio/">View gallery</a></p>', $html );
		$this->assertStringContainsString( ">The page you&#39;re looking for has moved or never existed.</p>", $html, 'straight apostrophe, as in the source (not texturized)' );
	}

	public function test_document_title_uses_the_prototypes_separator(): void {
		$this->assertSame( '·', apply_filters( 'document_title_separator', '-' ) );
		$this->request( '/this-page-does-not-exist/' );
		$this->assertSame( 'Page not found · iShot Concept', wp_get_document_title() );
	}

	private function page( string $status ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'About',
				'post_name'    => 'about',
				'post_content' => '<!-- wp:paragraph --><p>Body copy.</p><!-- /wp:paragraph -->',
			)
		);
		update_post_meta( $id, 'content_status', $status );
		return $id;
	}

	/**
	 * The title block's stack children as "tag.class|text" (classes without wp-* / is-layout-*).
	 *
	 * @return list<string>
	 */
	private static function titleStack( string $html ): array {
		$xpath = self::dom( self::reduced( $html, '//main' ) );
		$out   = array();
		foreach ( $xpath->query( '//main/descendant::*[contains(concat(" ", @class, " "), " ish-title ")][1]/div/*' ) as $el ) {
			$out[] = $el->tagName . '.' . str_replace( ' ', '.', $el->getAttribute( 'class' ) ) . '|' . trim( preg_replace( '/\s+/', ' ', $el->textContent ) );
		}
		return $out;
	}

	public function test_page_uses_the_page_title_pattern_bound_to_the_post_title_then_the_content(): void {
		$id   = $this->page( Fields::APPROVED );
		$html = $this->request( get_permalink( $id ) );

		$this->assertSame( get_stylesheet() . '//page', $GLOBALS['_wp_current_template_id'] );
		// PageTitle with the post title; the template's empty eyebrow and lead are not printed, and
		// approved content prints no notice section at all.
		$this->assertSame( array( 'h1.fo-h1|About' ), self::titleStack( $html ) );
		$main = self::reduced( $html, '//main' );
		$this->assertMatchesRegularExpression( '#^<main[^>]*><section class="fo-section ish-title"><div class="fo-container ish-stack"><h1 class="fo-h1">About</h1></div></section><div class="entry-content"><p>Body copy.</p></div></main>$#', $main );
	}

	public function test_page_shows_the_sample_notice_in_its_own_section_after_the_title(): void {
		$id   = $this->page( Fields::PLACEHOLDER );
		$html = $this->request( get_permalink( $id ) );

		// PageTitle stays exactly PageTitle; the notice follows in the next section, as on the
		// prototype's Journal, Account and ManageBooking pages.
		$this->assertSame( array( 'h1.fo-h1|About' ), self::titleStack( $html ) );
		$main = self::reduced( $html, '//main' );
		$this->assertMatchesRegularExpression( '#^<main[^>]*><section class="fo-section ish-title">.*?</section><section class="fo-section"><div class="fo-container"><div class="fo-alert ish-alert--info ish-measure"><svg .*?</svg><p><strong>Sample content\.</strong> ?</p></div></div></section><div class="entry-content"><p>Body copy\.</p></div></main>$#s', $main );
	}

	public function test_a_group_holding_only_an_empty_notice_is_not_printed(): void {
		$section = parse_blocks( '<!-- wp:group {"tagName":"section","className":"fo-section"} --><section class="wp-block-group fo-section"><!-- wp:group {"className":"fo-container"} --><div class="wp-block-group fo-container"><!-- wp:ishot/notice /--></div><!-- /wp:group --></section><!-- /wp:group -->' )[0];
		$inner   = $section['innerBlocks'][0];

		$this->assertSame( '', ishot_theme_render_group( "<div class=\"wp-block-group fo-container\">\n</div>", $inner ) );
		$this->assertSame( '', ishot_theme_render_group( "<section class=\"wp-block-group fo-section\">\n\n</section>", $section ) );
		$shown = '<section class="wp-block-group fo-section"><div class="wp-block-group fo-container"><div class="fo-alert"><p><strong>Sample content.</strong> </p></div></div></section>';
		$this->assertSame( $shown, ishot_theme_render_group( $shown, $section ) );
		// Any other empty group is the owner's business.
		$other = parse_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p></p><!-- /wp:paragraph --></div><!-- /wp:group -->' )[0];
		$this->assertSame( '<div class="wp-block-group"><p></p></div>', ishot_theme_render_group( '<div class="wp-block-group"><p></p></div>', $other ) );
	}

	public function test_single_shows_the_notice_the_title_and_the_content(): void {
		$id = self::factory()->post->create(
			array(
				'post_title'   => 'What to wear for your portrait session',
				'post_content' => '<!-- wp:paragraph --><p>Body copy.</p><!-- /wp:paragraph -->',
			)
		);
		$html = $this->request( get_permalink( $id ) );
		$this->assertSame( get_stylesheet() . '//single-post', $GLOBALS['_wp_current_template_id'] );
		$byline = 'div.ish-byline|iSiShot Concept studio' . get_the_date( 'j M Y', $id );
		$this->assertSame( array( 'p.fo-eyebrow|Uncategorized · 1 min read', 'h1.fo-h1|What to wear for your portrait session', $byline ), self::titleStack( $html ) );
		$this->assertStringContainsString( '<p>Body copy.</p>', $html );

		update_post_meta( $id, 'content_status', Fields::PLACEHOLDER );
		$html = $this->request( get_permalink( $id ) );
		$this->assertSame( array( 'div.fo-alert.ish-alert--info.ish-measure|Sample content. This post demonstrates the article template.', 'p.fo-eyebrow|Uncategorized · 1 min read', 'h1.fo-h1|What to wear for your portrait session', $byline ), self::titleStack( $html ), 'notice first in the article header, as in the prototype Article' );
	}

	public function test_search_shows_the_query_title_and_a_result_list(): void {
		self::factory()->post->create( array( 'post_title' => 'Portrait tips' ) );
		$html = $this->request( '/?s=portrait' );

		$this->assertSame( get_stylesheet() . '//search', $GLOBALS['_wp_current_template_id'] );
		$this->assertMatchesRegularExpression( '#<h1 class="[^"]*wp-block-query-title[^"]*fo-h1|<h1 class="[^"]*fo-h1[^"]*wp-block-query-title#', $html );
		$this->assertStringContainsString( 'Portrait tips', $html );
		$this->assertStringContainsString( 'wp-block-post-template', $html );
	}

	public function test_page_title_pattern_is_exactly_page_title_and_not_in_the_inserter(): void {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'ishot-concept/page-title' );
		$this->assertStringNotContainsString( 'ishot/notice', $pattern['content'] );
		$this->assertFalse( $pattern['inserter'] );
	}

	public function test_page_title_pattern_matches_the_prototype_page_title(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Our services' ) );
		$this->go_to( get_permalink( $id ) );
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'ishot-concept/page-title' );
		// The owner fills the eyebrow and lead in the editor (src/pages/Services.jsx).
		$content = str_replace(
			array( '<p class="fo-eyebrow"></p>', '<p class="lead fo-muted ish-measure"></p>' ),
			array( '<p class="fo-eyebrow">What we do</p>', '<p class="lead fo-muted ish-measure">Six ways we tell your story, each one planned around you.</p>' ),
			$pattern['content']
		);
		$html = '';
		while ( have_posts() ) {
			the_post();
			$html = do_blocks( $content );
		}
		$prototype = '<section class="fo-section ish-title"><div class="fo-container ish-stack"><p class="fo-eyebrow">What we do</p><h1 class="fo-h1">Our services</h1><p class="lead fo-muted ish-measure">Six ways we tell your story, each one planned around you.</p></div></section>';
		$this->assertSame( MarkupNormaliser::normalise( $prototype ), MarkupNormaliser::normalise( self::reduced( $html, '//section' ) ) );
	}

	public function test_empty_eyebrow_and_lead_paragraphs_are_not_printed(): void {
		$this->assertSame( '', ishot_theme_render_title_paragraph( '<p class="fo-eyebrow"></p>', array( 'attrs' => array( 'className' => 'fo-eyebrow' ) ) ) );
		$this->assertSame( '', ishot_theme_render_title_paragraph( "<p class=\"lead fo-muted ish-measure\"> \n</p>", array( 'attrs' => array( 'className' => 'lead fo-muted ish-measure' ) ) ) );
		$filled = '<p class="fo-eyebrow">404</p>';
		$this->assertSame( $filled, ishot_theme_render_title_paragraph( $filled, array( 'attrs' => array( 'className' => 'fo-eyebrow' ) ) ) );
		// Task 2.4a fix round 2: the section heading's action paragraph directly in the heading row is optional too.
		$this->assertSame( '', ishot_theme_render_title_paragraph( '<p></p>', array( 'attrs' => array(), ISHOT_THEME_PARENT_CLASSES => 'fo-heading__row' ) ) );
		$this->assertSame( '<p class="x"></p>', ishot_theme_render_title_paragraph( '<p class="x"></p>', array( 'attrs' => array( 'className' => 'x' ), ISHOT_THEME_PARENT_CLASSES => 'fo-heading__row' ) ), 'a classed paragraph there is not the action' );
		// Any other empty paragraph is the owner's business.
		$plain = '<p></p>';
		$this->assertSame( $plain, ishot_theme_render_title_paragraph( $plain, array( 'attrs' => array() ) ) );
	}

	/**
	 * Task 2.4a fix round 2: a visually hidden heading (`.fo-sr`, DS bundle.css:14, which carries no typography) prints
	 * as the prototype's: theme.json's global heading styles (display face, -0.02em, line-height 1.1, uppercase, h2 size)
	 * are taken off, so it keeps the inherited text face and the browser's heading size, as in the prototype.
	 */
	public function test_theme_css_takes_the_global_heading_styles_off_visually_hidden_headings(): void {
		$css = (string) file_get_contents( get_theme_file_path( 'assets/css/theme.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertMatchesRegularExpression( '#\.fo-sr:is\(h1, h2, h3, h4, h5, h6\)\s*\{\s*font-family: inherit;\s*font-size: revert;\s*line-height: inherit;\s*letter-spacing: inherit;\s*text-transform: inherit;\s*\}#', $css );
	}

	public function test_theme_css_unwraps_the_action_paragraphs(): void {
		$css = (string) file_get_contents( get_theme_file_path( 'assets/css/theme.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertMatchesRegularExpression( '#\.ish-actions > p:is\(:not\(\[class\]\), \[class="wp-block-paragraph"\]\)\s*\{\s*display: contents;\s*\}#', $css );
		// Task 2.4a fix round 2: the section heading's single action paragraph sits directly in the heading row.
		$this->assertMatchesRegularExpression( '#\.fo-heading__row > p:is\(:not\(\[class\]\), \[class="wp-block-paragraph"\]\)\s*\{\s*display: contents;\s*\}#', $css );
		// No high-specificity margin reset in main: it beat the prototype's own margins (Task 1.4 review I3).
		$this->assertStringNotContainsString( '.ish-app > main', $css );
	}

	/**
	 * Core's flow layout adds a block gap between children, and its first/last-child rules (specificity
	 * 0,2,0) beat the design system's own margins (`.ish-strip`, `.fo-heading`, …). The design system
	 * spaces everything with its own classes, so the theme opts out of core's block gap styles
	 * (`settings.spacing.blockGap: null`): core prints no flow margin rule at all (Task 1.4 review I3).
	 */
	public function test_core_prints_no_flow_layout_margins(): void {
		$this->assertNull( wp_get_global_settings( array( 'spacing', 'blockGap' ) ) );
		$css = wp_get_global_stylesheet();
		$this->assertStringNotContainsString( 'is-layout-flow) > :first-child', $css );
		$this->assertStringNotContainsString( 'is-layout-flow) > *{margin-block-start', $css );
		// Flex and grid layouts keep core's fallback gap (owner rows and buttons still lay out).
		$this->assertStringContainsString( 'is-layout-flex', $css );

		// No per-block gap rule either, even for a Group asking for one.
		$html = do_blocks( '<!-- wp:group {"style":{"spacing":{"blockGap":"2rem"}},"layout":{"type":"default"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>a</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
		$this->assertStringNotContainsString( 'wp-container-', $html );
	}

	public function test_templates_carry_no_block_gap_attributes(): void {
		foreach ( self::TEMPLATES as $slug ) {
			$this->assertStringNotContainsString( 'blockGap', self::source( $slug ), $slug );
		}
	}

	/** The importer keys of the Home slides, in the prototype's order (Home.jsx:14). */
	private const HOME_SLIDES = array( 'phoneBirthday', 'gownStair', 'graduate', 'denimSmile' );

	/**
	 * Attachments imported under photo:{key}, as the prototype importer marks them.
	 *
	 * @param list<string> $keys Photo keys.
	 * @return array<string, int>
	 */
	private function importPhotos( array $keys ): array {
		$ids = array();
		foreach ( $keys as $key ) {
			$ids[ $key ] = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/33772.jpg' );
			update_post_meta( $ids[ $key ], Importer::KEY_META, 'photo:' . $key );
		}
		return $ids;
	}

	/** The home-hero pattern's block markup as its file prints it now (the registry caches the first include). */
	private static function homeHero(): string {
		ob_start();
		include get_theme_file_path( 'patterns/home-hero.php' );
		return (string) ob_get_clean();
	}

	/** Task 3.2 (R-3-2, refines R-2-21): main prints the front page's content, the home pattern inserted by setup. */
	public function test_front_page_is_the_frame_with_the_post_content_in_main(): void {
		$source = self::source( 'front-page' );
		$this->assertMatchesRegularExpression( '#<main id="main" class="wp-block-group"><!-- wp:post-content \{"layout":\{"type":"default"\}\} /--></main>#', $source, 'main holds the post content and nothing else' );
		$this->assertStringNotContainsString( 'ishot-concept/home-hero', $source );
	}

	/** A static front page (Task 3.1 sets one): front-page.html serves only then (R-3-23). */
	private function staticFrontPage(): int {
		$page = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Home',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page );
		return $page;
	}

	/** The home pattern's content, as setup stores it in the front page. */
	private static function homeContent(): string {
		ob_start();
		include get_theme_file_path( 'patterns/home.php' );
		return (string) ob_get_clean();
	}

	public function test_the_front_page_prints_its_content_inside_main_with_one_h1_in_the_hero(): void {
		wp_insert_term( 'Portraits', 'ishot_category', array( 'slug' => 'portraits' ) ); // the marquee's words
		$page = $this->staticFrontPage();
		wp_update_post(
			array(
				'ID'           => $page,
				'post_content' => self::homeContent(),
			)
		);
		$html = $this->request( home_url( '/' ) );

		$this->assertTrue( is_front_page() );
		$this->assertSame( get_stylesheet() . '//front-page', $GLOBALS['_wp_current_template_id'] );
		$xpath = self::dom( $html );
		$this->assertSame( 1, $xpath->query( '//h1' )->length, 'one h1 on the page (E-2)' );
		$this->assertSame( 1, $xpath->query( '//main[@id="main"]//h1' )->length, 'inside main#main' );
		$this->assertSame( 1, $xpath->query( '//main[@id="main"]//section[contains(concat(" ", @class, " "), " fo-hero ")]//h1' )->length, 'the h1 is the hero title' );
		$this->assertSame( 'iShot Concept', trim( (string) preg_replace( '/\s+/', ' ', $xpath->query( '//main//h1' )->item( 0 )->textContent ) ) );
		$labels = array();
		foreach ( $xpath->query( '//main[@id="main"]//section[@aria-labelledby]' ) as $section ) {
			$labels[] = $section->getAttribute( 'aria-labelledby' );
		}
		$this->assertSame( array( 'statement-title', 'services-title', 'categories-title', 'recent-title', 'why-title', 'founder-title', 'cta-title' ), $labels, 'the page content, in Home.jsx order, inside main' );
		$this->assertSame( 1, $xpath->query( '//main[@id="main"]//section[contains(@class, "fo-marquee")]' )->length );
		$this->assertSame( 0, $xpath->query( '//main//*[contains(@class, "fo-alert")][not(ancestor::section[@aria-labelledby="founder-title"])]' )->length, 'no page notice: the front page has no title or notice section (the founder block\'s own pending-biography notice is D34 b)' );
	}

	public function test_the_front_page_template_serves_a_static_front_page(): void {
		$this->staticFrontPage();
		$this->request( home_url( '/' ) );
		$this->assertSame( get_stylesheet() . '//front-page', $GLOBALS['_wp_current_template_id'] );
	}

	/** R-3-23: a site showing its posts on the front uses home.html (index.html until a home template exists). */
	public function test_the_front_page_template_is_skipped_when_the_front_shows_posts(): void {
		update_option( 'show_on_front', 'posts' );
		update_option( 'page_on_front', 0 );
		$this->request( home_url( '/' ) );
		$this->assertTrue( is_front_page() );
		$this->assertTrue( is_home() );
		$this->assertContains( $GLOBALS['_wp_current_template_id'], array( get_stylesheet() . '//home', get_stylesheet() . '//index' ) );
		$this->assertSame( array(), ishot_theme_frontpage_template_hierarchy( array( 'front-page' ) ) );
		update_option( 'show_on_front', 'page' );
		$this->assertSame( array( 'front-page' ), ishot_theme_frontpage_template_hierarchy( array( 'front-page' ) ) );
	}

	public function test_page_sections_is_the_frame_with_one_post_content_in_main_and_no_title_or_notice(): void {
		$source = self::source( 'page-sections' );
		$this->assertMatchesRegularExpression( '#<main id="main" class="wp-block-group"><!-- wp:post-content \{"layout":\{"type":"default"\}\} /--></main>#', $source, 'main holds the post content and nothing else' );
		$this->assertSame( 1, substr_count( $source, '<!-- wp:post-content' ) );
		$this->assertStringNotContainsString( 'ishot-concept/page-title', $source );
		$this->assertStringNotContainsString( 'wp:ishot/notice', $source );
		$this->assertStringNotContainsString( 'wp:post-title', $source );

		$main = null;
		foreach ( parse_blocks( $source )[0]['innerBlocks'] as $block ) {
			if ( 'core/group' === $block['blockName'] && 'main' === ( $block['attrs']['tagName'] ?? '' ) ) {
				$main = $block;
			}
		}
		$this->assertIsArray( $main );
		$this->assertSame( 'main', $main['attrs']['anchor'] );
		$this->assertSame( array( 'core/post-content' ), array_column( $main['innerBlocks'], 'blockName' ) );
		$this->assertSame( array( 'type' => 'default' ), $main['innerBlocks'][0]['attrs']['layout'] );
	}

	public function test_page_sections_is_a_custom_page_template_in_theme_json(): void {
		$expected = array(
			'name'      => 'page-sections',
			'title'     => 'Page sections (title inside the page)',
			'postTypes' => array( 'page' ),
		);
		foreach ( array( 'theme.base.json', 'theme.json' ) as $file ) {
			$json = json_decode( (string) file_get_contents( get_theme_file_path( $file ) ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
			$this->assertContains( $expected, $json['customTemplates'] ?? array(), $file );
		}
		$this->assertSame( 'Page sections (title inside the page)', wp_get_theme()->get_page_templates( null, 'page' )['page-sections'] ?? null );
	}

	public function test_a_page_on_page_sections_prints_its_content_without_the_title_block(): void {
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'sections-page',
				'post_title'   => 'About',
				'post_content' => '<!-- wp:paragraph {"className":"probe"} --><p class="probe">Body</p><!-- /wp:paragraph -->',
				'meta_input'   => array(
					'_wp_page_template' => 'page-sections',
					'content_status'    => 'placeholder',
				),
			)
		);
		$html  = $this->request( get_permalink( $page ) );
		$xpath = self::dom( $html );
		$this->assertSame( get_stylesheet() . '//page-sections', $GLOBALS['_wp_current_template_id'] );
		$this->assertSame( 1, $xpath->query( '//main[@id="main"]//p[contains(@class, "probe")]' )->length );
		$this->assertSame( 0, $xpath->query( '//h1' )->length, 'no title block' );
		$this->assertSame( 0, $xpath->query( '//*[contains(@class, "fo-alert")]' )->length, 'no notice, even on a placeholder page' );
	}

	public function test_home_hero_pattern_is_hidden_from_the_inserter_and_holds_valid_blocks(): void {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'ishot-concept/home-hero' );
		$this->assertIsArray( $pattern );
		$this->assertFalse( $pattern['inserter'] );
		$this->assertValidBlockMarkup( self::homeHero(), 'patterns/home-hero.php' );
	}

	public function test_home_hero_pattern_carries_the_prototype_copy(): void {
		$blocks = parse_blocks( self::homeHero() );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'ishot/hero-slideshow', $blocks[0]['blockName'] );
		$attrs = $blocks[0]['attrs'];
		$this->assertSame( 'slideshow', $attrs['variant'] );
		$this->assertSame( 'Monrovia · Liberia', $attrs['eyebrow'] );
		$this->assertSame( array( 'iShot', 'Concept' ), $attrs['titleLines'] );
		$this->assertSame( 'Premium photography that turns your moments into timeless visual stories.', $attrs['tagline'] );
		$this->assertSame(
			array(
				'text' => 'Book a session',
				'url'  => '/book/',
			),
			$attrs['primary']
		);
		$this->assertSame(
			array(
				'text' => 'View gallery',
				'url'  => '/portfolio/',
			),
			$attrs['secondary']
		);
	}

	public function test_home_hero_pattern_finds_the_slides_by_importer_key_in_the_prototype_order(): void {
		$ids = $this->importPhotos( array_reverse( self::HOME_SLIDES ) );
		$this->importPhotos( array( 'redFurSofa' ) );
		$attrs = parse_blocks( self::homeHero() )[0]['attrs'];
		$this->assertSame( array_map( static fn( string $k ): int => $ids[ $k ], self::HOME_SLIDES ), $attrs['slides'] );
	}

	public function test_home_hero_pattern_skips_missing_photos_and_prints_no_slides_without_any(): void {
		$attrs = parse_blocks( self::homeHero() )[0]['attrs'];
		$this->assertSame( array(), $attrs['slides'] ?? array(), 'nothing imported: no slides' );

		$ids   = $this->importPhotos( array( 'graduate' ) );
		$attrs = parse_blocks( self::homeHero() )[0]['attrs'];
		$this->assertSame( array( $ids['graduate'] ), $attrs['slides'] );
	}

	public function test_imported_photo_ids_returns_the_oldest_attachment_per_key(): void {
		$first  = $this->importPhotos( array( 'graduate' ) );
		$second = $this->importPhotos( array( 'graduate' ) );
		$this->assertSame( array( $first['graduate'] ), ishot_theme_imported_photo_ids( array( 'graduate', 'nope' ) ) );
		$this->assertNotSame( $first['graduate'], $second['graduate'] );
	}

	public function test_without_ishot_blocks_the_front_page_degrades_to_header_main_footer(): void {
		$page = $this->staticFrontPage();
		wp_update_post(
			array(
				'ID'           => $page,
				'post_content' => self::homeContent(),
			)
		);
		// The ishot-blocks plugin's blocks (its build/blocks folders); the theme's own frame blocks stay.
		foreach ( glob( WP_PLUGIN_DIR . '/ishot-blocks/build/blocks/*/block.json' ) as $file ) {
			$name = (string) ( wp_json_file_decode( $file, array( 'associative' => true ) )['name'] ?? '' );
			if ( WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
				$this->unregistered[ $name ] = WP_Block_Type_Registry::get_instance()->get_registered( $name );
				unregister_block_type( $name );
			}
		}

		$xpath    = self::dom( $this->request( home_url( '/' ) ) );
		$root     = $xpath->query( '//div[contains(concat(" ", @class, " "), " fo-root ")]' )->item( 0 );
		$children = array_values( array_filter( iterator_to_array( $root->childNodes ), static fn( $n ) => $n instanceof DOMElement ) );
		$this->assertSame( array( 'div', 'main', 'div' ), array_map( static fn( $n ) => $n->tagName, $children ) );
		$this->assertSame( 1, $xpath->query( '//header' )->length );
		$this->assertSame( 1, $xpath->query( '//footer' )->length );
		$this->assertSame( 1, $xpath->query( '//main[@id="main"]' )->length );
		$this->assertSame( 0, $xpath->query( '//main//*[contains(@class, "fo-hero") or contains(@class, "fo-tiles") or contains(@class, "fo-marquee")]' )->length, 'the plugin blocks print nothing' );
		$this->assertSame( 1, $xpath->query( '//main//h2[@id="statement-title"]' )->length, 'the core sections still print' );
	}

	public function test_theme_css_lets_the_hero_title_inherit_and_hides_the_controls_until_the_module_starts(): void {
		$css = (string) file_get_contents( get_theme_file_path( 'assets/css/theme.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertStringContainsString( ':where(.fo-hero) :is(h1, h2, h3, h4, h5, h6):not(svg) { color: inherit; }', $css );
		$this->assertMatchesRegularExpression( '#\.ish-hero__controls\[hidden\]\s*\{\s*display: none;\s*\}#', $css );
	}

	/** Fix round 1 (quality M2): one query for every key, whatever the number of keys, in the order the keys are listed. */
	public function test_imported_photo_ids_runs_one_query_in_the_listed_order(): void {
		global $wpdb;
		$ids = $this->importPhotos( array_reverse( self::HOME_SLIDES ) );
		$this->importPhotos( array( 'gownStair' ) ); // a later duplicate: the oldest one is used
		$before = $wpdb->num_queries;
		$found  = ishot_theme_imported_photo_ids( array_merge( self::HOME_SLIDES, array( 'notImported' ) ) );
		$this->assertSame( 1, $wpdb->num_queries - $before, 'one query' );
		$this->assertSame( array_map( static fn( string $k ): int => $ids[ $k ], self::HOME_SLIDES ), $found );
		$this->assertSame( array(), ishot_theme_imported_photo_ids( array() ) );
	}

	/** Fix round 1 (spec M5a): without the iShot Booking importer the lookup returns nothing (and runs no query). */
	public function test_imported_photo_ids_returns_nothing_without_the_importer(): void {
		global $wpdb;
		$this->importPhotos( array( 'graduate' ) );
		$before = $wpdb->num_queries;
		$this->assertSame( array(), ishot_theme_imported_photo_ids( array( 'graduate' ), '\IShot\Booking\Content\NoSuchImporter' ) );
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	/** Fix round 2 (r1 quality M4): an importer class without KEY_META gives nothing instead of a fatal error. */
	public function test_imported_photo_ids_returns_nothing_when_the_importer_has_no_key_meta(): void {
		global $wpdb;
		$this->importPhotos( array( 'graduate' ) );
		$before = $wpdb->num_queries;
		$this->assertSame( array(), ishot_theme_imported_photo_ids( array( 'graduate' ), '\WP_Query' ) );
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	/** Fix round 1 (spec M6): the rule's comment states its (0,0,2) intent, so `:not(svg)` is not "simplified" away. */
	public function test_theme_css_states_why_the_hero_heading_rule_has_not_svg(): void {
		$css = (string) file_get_contents( get_theme_file_path( 'assets/css/theme.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertMatchesRegularExpression( '#\(0,0,2\)[^*]*:not\(svg\)[^*]*\*/\s*:where\(\.fo-hero\)#s', $css );
	}
}
