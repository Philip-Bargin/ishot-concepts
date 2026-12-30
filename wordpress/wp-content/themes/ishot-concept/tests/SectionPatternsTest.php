<?php
/**
 * Task 2.1c section patterns (section-heading, feature-list, stats, why-us, cta-band) and the theme filters they rely
 * on: `aria-labelledby` on a labelled `section` group, `--n` on `.ish-stats`, and the empty optional paragraphs.
 * Reference: src/components/ui.jsx (SectionHeading 46-61, CtaBand 76-98, FeatureList 145-157, Stats 159-170),
 * src/pages/Home.jsx:142-150 and src/data.js at eafae59.
 *
 * @package IShot\Theme
 */

use IShot\Blocks\Tests\Support\MarkupNormaliser;
use IShot\Blocks\Tests\Support\PrototypeContent;
use IShot\Blocks\Tests\Support\ValidBlockMarkup;

/** Each section pattern parses as the editor would, is content-only, and prints the prototype's markup and copy. */
final class SectionPatternsTest extends WP_UnitTestCase {
	use ValidBlockMarkup;
	use PrototypeContent;

	private const PATTERNS = array( 'section-heading', 'section-heading-plain', 'feature-list', 'stats', 'why-us', 'cta-band' );

	public function set_up(): void {
		parent::set_up();
		// The stats count the published services (imported placeholders, shown on a local site) and the categories.
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_true' );
		foreach ( get_posts( array( 'post_type' => 'ishot_service', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
		foreach ( get_terms( array( 'taxonomy' => 'ishot_category', 'hide_empty' => false, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_term( (int) $id, 'ishot_category' );
		}
	}

	private static function pattern( string $slug ): array {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'ishot-concept/' . $slug );
		self::assertIsArray( $pattern, "ishot-concept/{$slug} is registered" );
		return $pattern;
	}

	/** Rendered markup with WordPress-only classes (wp-*, is-layout-*) and the whitespace between tags removed. */
	private static function reduced( string $html ): string {
		$html = (string) preg_replace_callback(
			'/\sclass="([^"]*)"/',
			static function ( array $m ): string {
				$keep = array_filter(
					preg_split( '/\s+/', $m[1], -1, PREG_SPLIT_NO_EMPTY ),
					static fn( string $c ): bool => ! preg_match( '/^(wp-|is-layout-|has-global-padding)/', $c )
				);
				return array() === $keep ? '' : ' class="' . implode( ' ', $keep ) . '"';
			},
			$html
		);
		return trim( (string) preg_replace( '/>\s+</', '><', $html ) );
	}

	private static function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		return new DOMXPath( $doc );
	}

	/** @return array<string, array{0: string}> */
	public static function patterns(): array {
		return array_combine( self::PATTERNS, array_map( static fn( string $s ): array => array( $s ), self::PATTERNS ) );
	}

	public function test_the_sections_category_is_registered(): void {
		$this->assertTrue( WP_Block_Pattern_Categories_Registry::get_instance()->is_registered( 'ishot-sections' ) );
	}

	/** @dataProvider patterns */
	public function test_pattern_is_offered_in_the_sections_category( string $slug ): void {
		$pattern = self::pattern( $slug );
		$this->assertContains( 'ishot-sections', $pattern['categories'] );
		$this->assertTrue( $pattern['inserter'] ?? true, 'Inserter: yes' );
	}

	/** @dataProvider patterns */
	public function test_pattern_parses_with_no_invalid_blocks_and_no_html_block( string $slug ): void {
		$content = self::pattern( $slug )['content'];
		$this->assertValidBlockMarkup( $content, $slug );
		$this->assertStringNotContainsString( 'wp:html', $content );
		$this->assertStringNotContainsString( 'wp:freeform', $content );
	}

	/** @dataProvider patterns */
	public function test_pattern_outer_block_is_content_only( string $slug ): void {
		$blocks = array_values( array_filter( parse_blocks( self::pattern( $slug )['content'] ), static fn( array $b ): bool => null !== $b['blockName'] ) );
		$this->assertCount( 1, $blocks, 'one outer block' );
		$this->assertSame( 'core/group', $blocks[0]['blockName'] );
		$this->assertSame( 'contentOnly', $blocks[0]['attrs']['templateLock'] ?? null );
	}

	/** The shipped action link (Home.jsx:104-108 at eafae59: "View all" to the portfolio, a text link with the arrow). */
	private const ACTION = '<p><a class="fo-btn fo-btn--text" href="/portfolio/">View all</a></p>';

	/**
	 * The heading row's action links: [class, href, text] each, and whether each carries the arrow icon. As the
	 * prototype's SectionHeading (ui.jsx:46-61) puts its single `action` directly in `.fo-heading__row`, the link's
	 * class-less paragraph is a direct child of the row (Task 2.4a fix round 2; theme.css unwraps it).
	 */
	private static function actions( string $html ): array {
		$xpath = self::xpath( $html );
		$out   = array();
		foreach ( $xpath->query( '//div[contains(@class,"fo-heading__row")]/p[not(@class)]/a' ) as $a ) {
			$out[] = array( $a->getAttribute( 'class' ), $a->getAttribute( 'href' ), trim( $a->textContent ), 1 === $xpath->query( './/svg[contains(@class,"lucide-arrow-right")]', $a )->length );
		}
		return $out;
	}

	/**
	 * Fix round 1 (spec I1 / quality M1): the action slot ships the prototype's text link, so what the owner keeps or
	 * edits in contentOnly (text and URL; the link format keeps its classes) renders the prototype action.
	 */
	public function test_section_heading_ships_the_prototype_text_link_as_its_action(): void {
		$this->assertStringContainsString( self::ACTION, self::pattern( 'section-heading' )['content'] );
		$html = do_blocks( self::pattern( 'section-heading' )['content'] );
		$this->assertSame( array( array( 'fo-btn fo-btn--text', '/portfolio/', 'View all', true ) ), self::actions( $html ) );
		$xpath = self::xpath( $html );
		$this->assertSame( 'Our process', $xpath->query( '//div[contains(@class,"fo-heading__row")]/div[contains(@class,"ish-stack")]/h2[@id="process-title"]' )->item( 0 )->textContent );
		$this->assertSame( 0, $xpath->query( '//p[contains(@class,"ish-measure")]' )->length, 'the empty lead is not printed' );
		$this->assertSame( 0, $xpath->query( '//*[contains(@class,"ish-actions")]' )->length, 'no action row: the prototype has none for a single action' );
		$row = array();
		foreach ( $xpath->query( '//div[contains(@class,"fo-heading__row")]/*' ) as $child ) {
			$row[] = strtolower( $child->nodeName ) . ( $child->hasAttribute( 'class' ) ? '.' . implode( '.', array_filter( explode( ' ', $child->getAttribute( 'class' ) ), static fn( $c ) => ! str_starts_with( $c, 'wp-' ) && ! str_starts_with( $c, 'is-layout' ) ) ) : '' );
		}
		$this->assertSame( array( 'div.ish-stack', 'p' ), $row, 'the row holds the title stack and the action paragraph, nothing else' );
	}

	public function test_section_heading_action_keeps_the_prototype_link_when_the_owner_edits_its_text_and_address(): void {
		// The owner retypes the link text and edits the URL with the link control; the anchor keeps its classes.
		$content = str_replace( self::ACTION, '<p><a class="fo-btn fo-btn--text" href="/portfolio/portraits/">Full portfolio</a></p>', self::pattern( 'section-heading' )['content'] );
		$this->assertSame( array( array( 'fo-btn fo-btn--text', '/portfolio/portraits/', 'Full portfolio', true ) ), self::actions( do_blocks( $content ) ) );
	}

	public function test_section_heading_prints_no_action_row_when_the_owner_deletes_the_link_and_a_lead_when_typed(): void {
		// Deleting the link's text leaves the editor's empty paragraph; typing in the lead placeholder fills it.
		$content = str_replace( self::ACTION, '<p></p>', self::pattern( 'section-heading' )['content'] );
		$this->assertSame(
			MarkupNormaliser::normalise( '<div class="fo-heading"><div class="fo-heading__row"><div class="ish-stack"><p class="fo-eyebrow">How we work</p><h2 class="fo-h2">Our process</h2></div></div></div>' ),
			MarkupNormaliser::normalise( self::reduced( do_blocks( $content ) ) ),
			'the emptied action row and the empty lead are not printed'
		);
		$content = str_replace( '<p class="body-lg fo-muted ish-measure"></p>', '<p class="body-lg fo-muted ish-measure">A lead.</p>', $content );
		$this->assertSame( 'A lead.', self::xpath( do_blocks( $content ) )->query( '//div[contains(@class,"fo-heading")]/p[@class="body-lg fo-muted ish-measure"]' )->item( 0 )->textContent );
	}

	/** D4 (owner, 2026-12-19: yes): the section heading without its action row, so no link has to be deleted. */
	public function test_section_heading_plain_is_the_section_heading_without_the_action(): void {
		$pattern = self::pattern( 'section-heading-plain' );
		$this->assertSame( 'Section heading (no link)', $pattern['title'] );
		$this->assertStringNotContainsString( '<a ', $pattern['content'] );
		$this->assertSame(
			str_replace( "\n\n<!-- wp:paragraph {\"placeholder\":\"Link (optional)\"} -->\n" . self::ACTION . "\n<!-- /wp:paragraph -->", '', self::pattern( 'section-heading' )['content'] ),
			$pattern['content'],
			'the section-heading markup minus its action paragraph, nothing else'
		);
		$html = do_blocks( $pattern['content'] );
		$this->assertSame( array(), self::actions( $html ) );
		$this->assertSame(
			MarkupNormaliser::normalise( '<div class="fo-heading"><div class="fo-heading__row"><div class="ish-stack"><p class="fo-eyebrow">How we work</p><h2 class="fo-h2">Our process</h2></div></div></div>' ),
			MarkupNormaliser::normalise( self::reduced( $html ) )
		);
	}

	public function test_feature_list_prints_the_prototype_process_list(): void {
		$items = '';
		foreach (
			array(
				array( '01', 'Concept', 'We shape the idea, mood and story you want to tell.' ),
				array( '02', 'Direction', 'Styling, set and shot list, with every detail planned.' ),
				array( '03', 'Shoot', 'We capture it with precision, energy and creative craft.' ),
				array( '04', 'Deliver', 'Signature editing and fast, polished final delivery.' ),
			) as list( $n, $title, $text )
		) {
			// The prototype's numeral is a span; a core paragraph prints a p with the same class (R-2-4 markup note).
			$items .= '<li class="fo-feature"><p class="fo-numeral">' . $n . '</p><h3 class="fo-feature__title">' . $title . '</h3><p class="fo-feature__text">' . $text . '</p></li>';
		}
		$html = do_blocks( self::pattern( 'feature-list' )['content'] );
		$this->assertSame( MarkupNormaliser::normalise( '<ol class="fo-features ish-plain">' . $items . '</ol>' ), MarkupNormaliser::normalise( self::reduced( $html ) ) );
	}

	/** Q-3 (b), 2026-12-19: each value is bound to the ishot-blocks `ishot/counts` source; the labels stay as written. */
	public function test_stats_values_are_bound_to_the_live_counts(): void {
		$bound = array();
		$walk  = static function ( array $blocks ) use ( &$walk, &$bound ): void {
			foreach ( $blocks as $block ) {
				if ( 'core/paragraph' === $block['blockName'] && isset( $block['attrs']['metadata']['bindings'] ) ) {
					$bound[] = array( $block['attrs']['metadata']['bindings'], trim( $block['innerHTML'] ) );
				}
				$walk( $block['innerBlocks'] );
			}
		};
		$walk( parse_blocks( self::pattern( 'stats' )['content'] ) );
		$binding = static fn( string $key ): array => array(
			'content' => array(
				'source' => 'ishot/counts',
				'args'   => array( 'key' => $key ),
			),
		);
		$this->assertSame( array( array( $binding( 'services' ), '<p></p>' ), array( $binding( 'categories' ), '<p></p>' ) ), $bound, 'no figure saved: without the source nothing unsourced prints' );
	}

	/** The prototype's categories and services count as its figures, "06" and "07". */
	public function test_stats_prints_a_definition_list_with_the_prototype_figures_and_count(): void {
		$this->seedCategories();
		$this->seedServices();
		$html  = do_blocks( self::pattern( 'stats' )['content'] );
		$xpath = self::xpath( $html );
		$dl    = $xpath->query( '//dl[contains(@class,"fo-stats") and contains(@class,"ish-stats")]' )->item( 0 );
		$this->assertNotNull( $dl );
		$this->assertStringContainsString( '--n:2', $dl->getAttribute( 'style' ), 'the group filter sets --n to the number of stats' );
		$stats = $xpath->query( './div[@class="wp-block-group fo-stat is-layout-flow wp-block-group-is-layout-flow" or contains(concat(" ",@class," ")," fo-stat ")]', $dl );
		$this->assertSame( 2, $stats->length );
		$read = array();
		foreach ( $stats as $stat ) {
			$read[] = array(
				trim( $xpath->query( './dt[contains(@class,"fo-stat__label")]', $stat )->item( 0 )->textContent ),
				trim( $xpath->query( './dd[contains(@class,"fo-stat__value")]', $stat )->item( 0 )->textContent ),
			);
		}
		$this->assertSame( array( array( 'Signature services', '06' ), array( 'Portfolio categories', '07' ) ), $read );
	}

	public function test_stats_follow_the_published_services(): void {
		$this->seedCategories();
		$this->seedServices();
		$this->seedService( 'extra', 'Extra session', 7 );
		$this->seedService( 'extra-2', 'Second extra session', 8 );
		$this->assertStringContainsString( '<p>08</p>', do_blocks( self::pattern( 'stats' )['content'] ), 'two services added' );
		foreach ( array( 's1', 's2', 's3', 's4', 's5' ) as $key ) {
			wp_update_post( array( 'ID' => $this->service_ids[ $key ], 'post_status' => 'draft' ) );
		}
		$this->assertStringContainsString( '<p>03</p>', do_blocks( self::pattern( 'stats' )['content'] ), 'five unpublished' );
	}

	/** A count of 0 prints no stat ("00" is never stated); --n counts the stats printed. */
	public function test_a_stat_whose_count_is_zero_is_not_printed(): void {
		$this->seedCategories();
		$xpath = self::xpath( do_blocks( self::pattern( 'stats' )['content'] ) );
		$dl    = $xpath->query( '//dl[contains(@class,"ish-stats")]' )->item( 0 );
		$this->assertNotNull( $dl );
		$this->assertStringContainsString( '--n:1', $dl->getAttribute( 'style' ) );
		$this->assertSame( 1, $xpath->query( './div[contains(concat(" ",@class," ")," fo-stat ")]', $dl )->length );
		$this->assertSame( 'Portfolio categories', trim( $xpath->query( '//dt' )->item( 0 )->textContent ) );
		$this->assertSame( '07', trim( $xpath->query( '//dd' )->item( 0 )->textContent ) );
		$this->assertStringNotContainsString( 'Signature services', $dl->ownerDocument->saveHTML( $dl ) );
	}

	public function test_with_both_counts_zero_the_stats_row_is_not_printed(): void {
		$this->assertSame( '', trim( do_blocks( self::pattern( 'stats' )['content'] ) ) );
	}

	/** Without the source (ishot-blocks not active) the saved values are empty, so nothing unsourced is printed. */
	public function test_without_the_counts_source_the_stats_row_is_not_printed(): void {
		$this->seedCategories();
		$this->seedServices();
		$this->assertNotNull( get_block_bindings_source( 'ishot/counts' ) );
		unregister_block_bindings_source( 'ishot/counts' );
		try {
			$this->assertSame( '', trim( do_blocks( self::pattern( 'stats' )['content'] ) ) );
		} finally {
			\IShot\Blocks\CountsBinding::register();
		}
		$this->assertNotNull( get_block_bindings_source( 'ishot/counts' ) );
	}

	/** An owner's static stat with an empty value (cleared in contentOnly) is not printed either. */
	public function test_a_stat_with_an_empty_value_is_dropped_and_a_filled_one_kept(): void {
		$stat = static fn( string $value ): string => '<div class="wp-block-group fo-stat"><dt class="wp-block-group fo-stat__label"><p>Label</p></dt><dd class="wp-block-group fo-stat__value"><p>' . $value . '</p></dd></div>';
		$this->assertSame( '', ishot_theme_render_group( $stat( '' ) ) );
		$this->assertSame( '', ishot_theme_render_group( $stat( ' ' ) ) );
		$this->assertSame( $stat( '12' ), ishot_theme_render_group( $stat( '12' ) ) );
		$this->assertSame( '<div class="wp-block-group fo-stat"><dt class="wp-block-group fo-stat__label"><p>Label</p></dt></div>', ishot_theme_render_group( '<div class="wp-block-group fo-stat"><dt class="wp-block-group fo-stat__label"><p>Label</p></dt></div>' ), 'a stat without a value element is not ours to judge' );
	}

	public function test_why_us_prints_the_prototype_section(): void {
		$html  = do_blocks( self::pattern( 'why-us' )['content'] );
		$xpath = self::xpath( $html );
		$section = $xpath->query( '/html/body/section' )->item( 0 );
		$this->assertSame( 'why-title', $section->getAttribute( 'aria-labelledby' ) );
		$this->assertStringContainsString( 'fo-section', $section->getAttribute( 'class' ) );
		$this->assertSame( 1, $xpath->query( '/html/body/section/div[contains(@class,"fo-container") and contains(@class,"ish-split")]/div[contains(@class,"ish-reveal")]/div[contains(@class,"fo-heading")]' )->length );
		$this->assertSame( 'The iShot promise', $xpath->query( '//p[contains(@class,"fo-eyebrow")]' )->item( 0 )->textContent );
		$this->assertSame( 'Why clients choose us', $xpath->query( '//h2[@id="why-title"]' )->item( 0 )->textContent );
		$titles = array();
		foreach ( $xpath->query( '//div[contains(@class,"ish-reveal")]/ol[contains(@class,"fo-features")]/li/h3' ) as $h3 ) {
			$titles[] = $h3->textContent;
		}
		$this->assertSame( array( 'Gallery-grade images', 'Signature editing', 'Fast delivery', 'Creative storytelling' ), $titles );
		$this->assertSame( 'Concepts and direction that turn a shoot into a story worth telling.', $xpath->query( '//li[4]/p[contains(@class,"fo-feature__text")]' )->item( 0 )->textContent );
		$this->assertStringContainsString( '"className":"is-style-portrait"', self::pattern( 'why-us' )['content'], 'the photo is a portrait-style image block' );
		$this->assertStringNotContainsString( 'fo-reveal', $html, 'reveal never hides content on the server (R-2-3)' );
	}

	public function test_cta_band_prints_the_prototype_band(): void {
		$expected = '<section class="fo-section fo-section--tall fo-band" aria-labelledby="cta-title"><div class="fo-container fo-container--text fo-cta">'
			. '<span class="fo-spectrum" aria-hidden="true"><i></i><i></i><i></i><i></i></span>'
			. '<p class="fo-eyebrow">Ready when you are</p><h2 class="fo-h2">Let&#39;s create that magic</h2>'
			. '<p class="lead">Your story is waiting to be told. Let&#39;s make it unforgettable.</p>'
			. '<p><a class="fo-btn fo-btn--primary fo-btn--lg" href="/book/">Book a session</a></p></div></section>';
		$html     = do_blocks( self::pattern( 'cta-band' )['content'] );
		$this->assertSame( MarkupNormaliser::normalise( $expected ), MarkupNormaliser::normalise( self::reduced( $html ) ) );
		$this->assertStringContainsString( 'id="cta-title"', $html );
	}

	public function test_cta_band_with_an_empty_lead_prints_no_lead(): void {
		$content = (string) preg_replace( '#(<p class="lead">)[^<]*(</p>)#', '$1$2', self::pattern( 'cta-band' )['content'] );
		$html    = do_blocks( $content );
		$this->assertStringNotContainsString( 'class="lead"', $html, 'the About variant (text="") prints no lead' );
		$this->assertStringContainsString( 'fo-btn--primary', $html );
	}

	public function test_an_empty_lead_outside_a_cta_is_kept(): void {
		$html = do_blocks( '<!-- wp:paragraph {"className":"lead"} --><p class="lead"></p><!-- /wp:paragraph -->' );
		$this->assertStringContainsString( '<p class="lead"></p>', $html );
	}

	/** A section group holding the given pattern, as an owner or a page pattern would place it. */
	private static function inSection( string $slug ): string {
		return '<!-- wp:group {"tagName":"section","className":"fo-section","layout":{"type":"default"}} --><section class="wp-block-group fo-section">'
			. '<!-- wp:pattern {"slug":"ishot-concept/' . $slug . '"} /--></section><!-- /wp:group -->';
	}

	/**
	 * Each top-level section's own label and the id of its first heading, in page order.
	 *
	 * @return list<array{0: string, 1: string}>
	 */
	private static function labels( string $html ): array {
		$xpath = self::xpath( $html );
		$out   = array();
		foreach ( $xpath->query( '/html/body/section' ) as $section ) {
			$heading = $xpath->query( './/h2', $section )->item( 0 );
			$out[]   = array( $section->getAttribute( 'aria-labelledby' ), $heading ? $heading->getAttribute( 'id' ) : '' );
		}
		return $out;
	}

	/**
	 * Fix round 1 (quality I1 / spec M2): a pattern used twice on one page must not print the same heading id twice.
	 * The first use keeps the prototype id; a repeat gets a suffix, and each section's aria-labelledby follows its own
	 * heading (ishot_theme_label_section() reads the de-duplicated id, as inner blocks render first).
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function repeatable(): array {
		return array(
			'section-heading' => array( 'section-heading', 'process-title' ),
			'why-us'          => array( 'why-us', 'why-title' ),
			'cta-band'        => array( 'cta-band', 'cta-title' ),
		);
	}

	/** @dataProvider repeatable */
	public function test_a_pattern_used_twice_on_one_page_prints_unique_heading_ids_and_labels( string $slug, string $id ): void {
		$markup = 'section-heading' === $slug ? self::inSection( $slug ) : '<!-- wp:pattern {"slug":"ishot-concept/' . $slug . '"} /-->';
		$html   = do_blocks( $markup . $markup );
		$this->assertSame( array( array( $id, $id ), array( $id . '-2', $id . '-2' ) ), self::labels( $html ) );
	}

	public function test_two_different_section_headings_and_repeated_sections_on_one_page_have_no_duplicate_id(): void {
		$html = do_blocks( self::inSection( 'section-heading' ) . '<!-- wp:pattern {"slug":"ishot-concept/why-us"} /-->' . self::inSection( 'section-heading' ) . '<!-- wp:pattern {"slug":"ishot-concept/cta-band"} /--><!-- wp:pattern {"slug":"ishot-concept/why-us"} /-->' );
		preg_match_all( '/\sid="([^"]+)"/', $html, $m );
		$this->assertSame( array_unique( $m[1] ), $m[1], 'no id is printed twice' );
		$this->assertSame(
			array( array( 'process-title', 'process-title' ), array( 'why-title', 'why-title' ), array( 'process-title-2', 'process-title-2' ), array( 'cta-title', 'cta-title' ), array( 'why-title-2', 'why-title-2' ) ),
			self::labels( $html )
		);
	}

	public function test_a_suffixed_id_never_collides_with_an_anchor_the_owner_typed(): void {
		$h    = static fn( string $id ): string => '<!-- wp:heading {"anchor":"' . $id . '"} --><h2 class="wp-block-heading" id="' . $id . '">T</h2><!-- /wp:heading -->';
		$html = do_blocks( $h( 'x-title' ) . $h( 'x-title-2' ) . $h( 'x-title' ) );
		preg_match_all( '/\sid="([^"]+)"/', $html, $m );
		$this->assertSame( array( 'x-title', 'x-title-2', 'x-title-3' ), $m[1] );
	}

	public function test_a_heading_rendered_for_an_excerpt_does_not_reserve_its_id(): void {
		$heading = '<!-- wp:heading {"className":"fo-h2","anchor":"process-title"} --><h2 class="wp-block-heading fo-h2" id="process-title">Our process</h2><!-- /wp:heading -->';
		$post    = self::factory()->post->create( array( 'post_content' => $heading, 'post_excerpt' => '' ) );
		$this->assertStringContainsString( 'Our process', get_the_excerpt( $post ), 'core rendered the heading for the excerpt' );
		$this->assertSame( array( array( 'process-title', 'process-title' ) ), self::labels( do_blocks( self::inSection( 'section-heading' ) ) ) );
	}

	public function test_a_section_group_is_labelled_by_its_first_anchored_heading(): void {
		$in  = '<section class="wp-block-group fo-section"><div><p class="fo-eyebrow">E</p><h2 id="x-title" class="fo-h2">T</h2></div><h3 id="later">L</h3></section>';
		$out = ishot_theme_render_group( $in );
		$this->assertSame( 'x-title', self::xpath( $out )->query( '/html/body/section' )->item( 0 )->getAttribute( 'aria-labelledby' ) );
		$this->assertSame( 1, substr_count( $out, 'aria-labelledby' ) );
	}

	/** @return array<string, array{0: string}> */
	public static function unlabelled(): array {
		return array(
			'first heading has no id'  => array( '<section class="wp-block-group"><h2>T</h2><h3 id="x">L</h3></section>' ),
			'not a section'            => array( '<div class="wp-block-group"><h2 id="x">T</h2></div>' ),
			'label already set'        => array( '<section class="wp-block-group" aria-labelledby="own"><h2 id="x">T</h2></section>' ),
			'heading in a nested section' => array( '<section class="wp-block-group"><section class="wp-block-group"><h2 id="x">T</h2></section></section>' ),
			'no heading'               => array( '<section class="wp-block-group"><p>T</p></section>' ),
		);
	}

	/** @dataProvider unlabelled */
	public function test_other_groups_get_no_label( string $in ): void {
		$this->assertSame( $in, ishot_theme_render_group( $in ) );
	}

	/**
	 * Task 3.3a (Services.jsx:15, `aria-label="Featured services"`): core Group has no aria-label in WordPress 6.7, so a
	 * section group with no anchored heading of its own is labelled by its block name (metadata.name, List View).
	 */
	public function test_a_section_with_no_anchored_heading_is_labelled_by_its_block_name(): void {
		$block = array( 'attrs' => array( 'metadata' => array( 'name' => 'Featured services & "more"' ) ) );
		$out   = ishot_theme_render_group( '<section class="wp-block-group fo-section fo-band"><div><h3 class="fo-card__title">Tile</h3></div></section>', $block );
		$node  = self::xpath( $out )->query( '/html/body/section' )->item( 0 );
		$this->assertSame( 'Featured services & "more"', $node->getAttribute( 'aria-label' ) );
		$this->assertFalse( $node->hasAttribute( 'aria-labelledby' ) );
	}

	/** @return array<string, array{0: string, 1: string}> markup, attribute that must stay as it is */
	public static function namedButNotByName(): array {
		return array(
			'anchored heading wins' => array( '<section class="wp-block-group"><h2 id="x-title">T</h2></section>', 'aria-labelledby' ),
			'own aria-label kept'   => array( '<section class="wp-block-group" aria-label="Own"><p>T</p></section>', 'aria-label' ),
			'not a section'         => array( '<div class="wp-block-group"><p>T</p></div>', '' ),
		);
	}

	/** @dataProvider namedButNotByName */
	public function test_the_block_name_does_not_replace_another_label( string $in, string $kept ): void {
		$out = ishot_theme_render_group( $in, array( 'attrs' => array( 'metadata' => array( 'name' => 'Named' ) ) ) );
		$this->assertStringNotContainsString( 'Named', $out );
		if ( '' !== $kept ) {
			$this->assertSame( 1, substr_count( $out, $kept . '=' ) );
		}
		$this->assertSame( 0, substr_count( $out, 'aria-label="Named"' ) );
	}

	public function test_a_section_with_no_block_name_and_no_anchored_heading_gets_no_label(): void {
		$in = '<section class="wp-block-group fo-section ish-title"><div><h1 class="fo-h1">About</h1></div></section>';
		$this->assertSame( $in, ishot_theme_render_group( $in, array( 'attrs' => array( 'metadata' => array( 'name' => '  ' ) ) ) ) );
	}

	/** Task 3.2 (Q-3): --n is the number of stats printed (a stat with no value is dropped), and none printed drops the row. */
	public function test_the_stats_count_is_the_number_of_stats_printed_and_an_own_style_is_kept(): void {
		$block = array(
			'innerBlocks' => array(
				array( 'blockName' => 'core/group' ),
				array( 'blockName' => 'core/group' ),
				array( 'blockName' => 'core/group' ),
			),
		);
		$three = '<div class="fo-stat">a</div><div class="fo-stat">b</div><div class="fo-stat">c</div>';
		$this->assertSame( '<dl style="--n:3" class="wp-block-group fo-stats ish-stats">' . $three . '</dl>', ishot_theme_render_group( '<dl class="wp-block-group fo-stats ish-stats">' . $three . '</dl>', $block ) );
		$this->assertSame( '<dl style="--n:2" class="wp-block-group fo-stats ish-stats"><div class="fo-stat">a</div><div class="fo-stat">c</div></dl>', ishot_theme_render_group( '<dl class="wp-block-group fo-stats ish-stats"><div class="fo-stat">a</div><div class="fo-stat">c</div></dl>', $block ), 'one stat dropped' );
		$this->assertSame( '<dl class="wp-block-group ish-stats" style="color:red;--n:3">' . $three . '</dl>', ishot_theme_render_group( '<dl class="wp-block-group ish-stats" style="color:red">' . $three . '</dl>', $block ) );
		$this->assertSame( '<dl class="wp-block-group ish-stats" style="--n:5">' . $three . '</dl>', ishot_theme_render_group( '<dl class="wp-block-group ish-stats" style="--n:5">' . $three . '</dl>', $block ), 'an own --n is kept' );
		$this->assertSame( '', ishot_theme_render_group( "<dl class=\"wp-block-group fo-stats ish-stats\">\n\n</dl>", $block ), 'no stat printed: no empty row' );
	}

	/** Fix round 1 M5: the marquee toggle printed `hidden` until its module starts must stay hidden (.fo-icon-btn sets display). */
	public function test_theme_css_keeps_a_hidden_marquee_toggle_hidden(): void {
		$css = (string) file_get_contents( get_theme_file_path( 'assets/css/theme.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertMatchesRegularExpression( '/\.ish-marquee__toggle\[hidden\]\s*\{\s*display: none;\s*\}/', $css );
	}

	public function test_theme_css_lets_the_cta_button_paragraph_generate_no_box(): void {
		$css = (string) file_get_contents( get_theme_file_path( 'assets/css/theme.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertMatchesRegularExpression( '/\.fo-cta > p:is\(:not\(\[class\]\), \[class="wp-block-paragraph"\]\)\s*\{\s*display: contents;\s*\}/', $css );
	}

	public function test_theme_css_lets_a_lone_button_link_paragraph_in_a_stack_generate_no_box(): void {
		$css = (string) file_get_contents( get_theme_file_path( 'assets/css/theme.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertMatchesRegularExpression( '/\.ish-stack > p:is\(:not\(\[class\]\), \[class="wp-block-paragraph"\]\):has\(> a\.fo-btn:only-child\)\s*\{\s*display: contents;\s*\}/', $css );
	}
}
