<?php
/**
 * Task 3.2 (R-3-2): the page patterns that site setup inserts as page content (inc/setup.php). `home` is the prototype's
 * Home (src/pages/Home.jsx:31-160 at eafae59) in its section order; Tasks 3.3a–3.3c add their pages here.
 *
 * @package IShot\Theme
 */

use IShot\Blocks\Tests\Support\PrototypeContent;
use IShot\Blocks\Tests\Support\ValidBlockMarkup;
use IShot\Booking\Content\Importer;

/** Each page pattern parses as the editor would, is made of locked sections, and carries the prototype's copy. */
final class PagePatternsTest extends WP_UnitTestCase {
	use ValidBlockMarkup;
	use PrototypeContent;

	/** The page patterns and the slug of the page each fills. */
	private const PAGES = array( 'home' );

	/** The strip's photos (Home.jsx:17-23), decorative. */
	private const STRIP = array( 'denimSmile', 'burgundyLounge', 'graduate', 'redFurSofa', 'gownStair' );

	/** The hero's slides (Home.jsx:15). */
	private const SLIDES = array( 'phoneBirthday', 'gownStair', 'graduate', 'denimSmile' );

	/** The pattern file's markup as it prints now (the registry caches its first include). */
	private static function markup( string $slug ): string {
		ob_start();
		include get_theme_file_path( "patterns/{$slug}.php" );
		return (string) ob_get_clean();
	}

	/** @return list<array<string, mixed>> The top-level blocks, without the whitespace between them. */
	private static function top( string $markup ): array {
		return array_values( array_filter( parse_blocks( $markup ), static fn( array $b ): bool => null !== $b['blockName'] ) );
	}

	/**
	 * Every block in $blocks and below, depth first.
	 *
	 * @param list<array<string, mixed>> $blocks Parsed blocks.
	 * @return list<array<string, mixed>>
	 */
	private static function flatten( array $blocks ): array {
		$out = array();
		foreach ( $blocks as $block ) {
			if ( null === $block['blockName'] ) {
				continue;
			}
			$out[] = $block;
			$out   = array_merge( $out, self::flatten( $block['innerBlocks'] ) );
		}
		return $out;
	}

	private static function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		return new DOMXPath( $doc );
	}

	private static function text( DOMNode $node ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $node->textContent ) );
	}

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

	/** @return array<string, array{0: string}> */
	public static function pages(): array {
		return array_combine( self::PAGES, array_map( static fn( string $s ): array => array( $s ), self::PAGES ) );
	}

	public function test_the_pages_category_is_registered(): void {
		$this->assertTrue( WP_Block_Pattern_Categories_Registry::get_instance()->is_registered( 'ishot-pages' ) );
	}

	/** @dataProvider pages */
	public function test_page_pattern_is_registered_in_the_pages_category_and_is_what_setup_inserts( string $slug ): void {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'ishot-concept/' . $slug );
		$this->assertIsArray( $pattern );
		$this->assertContains( 'ishot-pages', $pattern['categories'] );
		$this->assertFalse( $pattern['inserter'], 'inserted by site setup, not offered again (one h1, one founder)' );
		$this->assertSame( 'ishot-concept/' . $slug, ishot_theme_setup_pages()[ $slug ]['pattern'] );
	}

	/** @dataProvider pages */
	public function test_page_pattern_parses_with_no_invalid_blocks_and_no_pattern_or_html_block( string $slug ): void {
		$this->importPhotos( array_unique( array_merge( self::SLIDES, self::STRIP, array( 'founder' ) ) ) );
		$markup = self::markup( $slug );
		$this->assertValidBlockMarkup( $markup, $slug );
		$names = array_column( self::flatten( parse_blocks( $markup ) ), 'blockName' );
		$this->assertNotContains( 'core/pattern', $names, 'patterns are expanded: an owner edits the page, not a shared pattern' );
		$this->assertNotContains( 'core/html', $names, 'R-3-8: no raw markup in page content' );
		$this->assertNotContains( 'core/freeform', $names );
		$this->assertStringNotContainsString( 'wp:html', $markup );
	}

	/** @dataProvider pages */
	public function test_every_outer_section_is_content_only( string $slug ): void {
		foreach ( self::top( self::markup( $slug ) ) as $block ) {
			if ( 'core/group' !== $block['blockName'] ) {
				continue;
			}
			$this->assertSame( 'section', $block['attrs']['tagName'] ?? null );
			$this->assertSame( 'contentOnly', $block['attrs']['templateLock'] ?? null, (string) ( $block['attrs']['className'] ?? '' ) );
		}
	}

	public function test_home_sections_are_in_the_prototype_order_with_its_ids(): void {
		$order = array();
		foreach ( self::top( self::markup( 'home' ) ) as $block ) {
			if ( 'core/group' !== $block['blockName'] ) {
				$order[] = $block['blockName'];
				continue;
			}
			$anchor = '';
			foreach ( self::flatten( $block['innerBlocks'] ) as $inner ) {
				if ( 'core/heading' === $inner['blockName'] ) {
					$anchor = (string) ( $inner['attrs']['anchor'] ?? '' );
					break;
				}
			}
			$order[] = 'section#' . $anchor;
		}
		$this->assertSame(
			array(
				'ishot/hero-slideshow',
				'section#statement-title',
				'section#services-title',
				'section#categories-title',
				'section#recent-title',
				'section#why-title',
				'ishot/testimonials',
				'ishot/founder',
				'section#cta-title',
				'ishot/marquee',
			),
			$order
		);
	}

	public function test_home_rendered_sections_carry_the_prototype_classes_and_labels(): void {
		$this->seedCategories(); // the marquee's words
		$xpath    = self::xpath( do_blocks( self::markup( 'home' ) ) );
		$sections = array();
		foreach ( $xpath->query( '/html/body/section' ) as $section ) {
			$classes    = array_values( array_filter( explode( ' ', $section->getAttribute( 'class' ) ), static fn( string $c ): bool => str_starts_with( $c, 'fo-' ) ) );
			$sections[] = implode( '.', $classes ) . '|' . $section->getAttribute( 'aria-labelledby' );
		}
		// The hero (fo-hero), then Home.jsx's sections; testimonials print nothing without approved testimonials, the
		// founder prints its own section (founder-title), and the marquee (a section labelled by aria-label) closes the page.
		$this->assertSame(
			array(
				'fo-hero|',
				'fo-section.fo-section--tall|statement-title',
				'fo-section.fo-band|services-title',
				'fo-section|categories-title',
				'fo-section.fo-mist|recent-title',
				'fo-section|why-title',
				'fo-section|founder-title',
				'fo-section.fo-section--tall.fo-band|cta-title',
				'fo-marquee|',
			),
			$sections
		);
		$this->assertSame( 1, $xpath->query( '//h1' )->length, 'one h1: the hero title' );
	}

	public function test_home_hero_is_the_shared_home_hero(): void {
		$ids  = $this->importPhotos( self::SLIDES );
		$hero = self::top( self::markup( 'home' ) )[0];
		$this->assertSame( 'ishot/hero-slideshow', $hero['blockName'] );
		$this->assertSame( ishot_theme_home_hero_attributes(), $hero['attrs'] );
		$this->assertSame( array_map( static fn( string $k ): int => $ids[ $k ], self::SLIDES ), $hero['attrs']['slides'] );
		$this->assertSame( ishot_theme_home_hero_attributes(), parse_blocks( (string) ( static function (): string {
			ob_start();
			include get_theme_file_path( 'patterns/home-hero.php' );
			return (string) ob_get_clean();
		} )() )[0]['attrs'], 'home-hero.php uses the same attributes' );
		$this->assertFalse( WP_Block_Patterns_Registry::get_instance()->get_registered( 'ishot-concept/home-hero' )['inserter'] );
	}

	public function test_home_copy_is_the_prototype_copy(): void {
		$xpath = self::xpath( do_blocks( self::markup( 'home' ) ) );
		$texts = static function ( string $query ) use ( $xpath ): array {
			$out = array();
			foreach ( $xpath->query( $query ) as $node ) {
				$out[] = self::text( $node );
			}
			return $out;
		};
		$this->assertSame( array( 'Who we are', 'What we do', 'Portfolio', 'Recent work', 'The iShot promise', 'Ready when you are' ), $texts( '//section[@aria-labelledby and @aria-labelledby!="founder-title"]//p[contains(@class,"fo-eyebrow")]' ) );
		$this->assertSame( 'Your moments, made timeless', $texts( '//h2[@id="statement-title"][contains(@class,"fo-statement")]' )[0] );
		$this->assertSame( 'Our services', $texts( '//h2[@id="services-title"][contains(@class,"fo-h2")]' )[0] );
		$this->assertSame( 'Explore the work', $texts( '//h2[@id="categories-title"]' )[0] );
		$this->assertSame( 'Selected frames', $texts( '//h2[@id="recent-title"]' )[0] );
		$this->assertSame( 'Why clients choose us', $texts( '//h2[@id="why-title"]' )[0] );
		$this->assertSame( "Let's create that magic", $texts( '//h2[@id="cta-title"]' )[0] );
		$this->assertSame(
			array( 'iShot Concept captures emotion, identity and legacy, from intimate portraits to bold creative concepts. Every frame is crafted with intention, precision and a distinctly African creative excellence.' ),
			$texts( '//section[@aria-labelledby="statement-title"]//p[@class="body-lg fo-muted"]' )
		);
		$this->assertSame( array( "Your story is waiting to be told. Let's make it unforgettable." ), $texts( '//section[@aria-labelledby="cta-title"]//p[@class="lead"]' ) );
		$this->assertSame( array( 'Gallery-grade images', 'Signature editing', 'Fast delivery', 'Creative storytelling' ), $texts( '//section[@aria-labelledby="why-title"]//h3[contains(@class,"fo-feature__title")]' ) );

		$links = array();
		foreach ( $xpath->query( '//section[@aria-labelledby and @aria-labelledby!="founder-title"]//a[contains(@class,"fo-btn")]' ) as $a ) {
			$links[] = array( (string) preg_replace( '/\s*wp-\S+/', '', $a->getAttribute( 'class' ) ), $a->getAttribute( 'href' ), trim( (string) preg_replace( '/\s+/u', ' ', $a->firstChild ? $a->firstChild->textContent : '' ) ) );
		}
		$this->assertSame(
			array(
				array( 'fo-btn fo-btn--text', '/about/', 'Read our story' ),
				array( 'fo-btn fo-btn--primary', '/book/', 'Book now' ),
				array( 'fo-btn fo-btn--text', '/portfolio/', 'View all' ),
				array( 'fo-btn fo-btn--text', '/portfolio/', 'Full portfolio' ),
				array( 'fo-btn fo-btn--primary fo-btn--lg', '/book/', 'Book a session' ),
			),
			array_values( array_filter( $links, static fn( array $l ): bool => '' !== $l[1] && ! str_contains( $l[1], 'instagram' ) ) ),
			'the text links and buttons of Home.jsx (the founder block\'s own link and the gallery are blocks, checked elsewhere)'
		);
		$this->assertSame( array( 'Signature services', 'Portfolio categories' ), array_map( static fn( string $l ): string => $l, self::statLabels( self::markup( 'home' ) ) ) );
	}

	/** @return list<string> The stats labels in the pattern markup. */
	private static function statLabels( string $markup ): array {
		$labels = array();
		foreach ( self::flatten( parse_blocks( $markup ) ) as $block ) {
			if ( 'core/group' === $block['blockName'] && 'fo-stat__label' === ( $block['attrs']['className'] ?? '' ) ) {
				$labels[] = trim( wp_strip_all_tags( $block['innerBlocks'][0]['innerHTML'] ) );
			}
		}
		return $labels;
	}

	public function test_home_blocks_carry_the_prototype_settings(): void {
		$blocks = self::flatten( parse_blocks( self::markup( 'home' ) ) );
		$by     = static function ( string $name ) use ( $blocks ): array {
			return array_values( array_filter( $blocks, static fn( array $b ): bool => $name === $b['blockName'] ) );
		};
		$this->assertSame( array( array( 'limit' => 4 ) ), array_column( $by( 'ishot/service-tiles' ), 'attrs' ), 'services.slice(0, 4)' );
		$this->assertSame( array( array( 'slugs' => array( 'portraits', 'creative', 'studio', 'outdoor' ) ) ), array_column( $by( 'ishot/category-cards' ), 'attrs' ) );
		$this->assertSame( array( array( 'mode' => 'recent' ) ), array_column( $by( 'ishot/project-gallery' ), 'attrs' ) );
		$this->assertCount( 1, $by( 'ishot/testimonials' ) );
		$this->assertCount( 1, $by( 'ishot/marquee' ) );
		$this->assertSame( array(), $by( 'ishot/marquee' )[0]['attrs'], 'the categories as words, the default label' );

		$buttons = $by( 'core/button' );
		$this->assertCount( 1, $buttons, 'the Instagram text button' );
		$this->assertSame( array( 'url' => array( 'source' => 'ishot/studio', 'args' => array( 'key' => 'instagram_url' ) ) ), $buttons[0]['attrs']['metadata']['bindings'] );
		$this->assertSame( '_blank', $buttons[0]['attrs']['linkTarget'] );
		$this->assertSame( 'is-style-text', $buttons[0]['attrs']['className'] );

		$bound = array();
		foreach ( $by( 'core/paragraph' ) as $p ) {
			if ( isset( $p['attrs']['metadata']['bindings']['content'] ) ) {
				$bound[] = $p['attrs']['metadata']['bindings']['content'];
			}
		}
		$this->assertSame(
			array(
				array(
					'source' => 'ishot/counts',
					'args'   => array( 'key' => 'services' ),
				),
				array(
					'source' => 'ishot/counts',
					'args'   => array( 'key' => 'categories' ),
				),
			),
			$bound,
			'Q-3 (b): the stats are counted live'
		);
	}

	public function test_home_photos_resolve_to_the_imported_attachments(): void {
		$ids    = $this->importPhotos( array_unique( array_merge( self::SLIDES, self::STRIP, array( 'founder' ) ) ) );
		$blocks = self::flatten( parse_blocks( self::markup( 'home' ) ) );

		$gallery = array_values( array_filter( $blocks, static fn( array $b ): bool => 'core/gallery' === $b['blockName'] ) );
		$this->assertCount( 1, $gallery );
		$this->assertSame( 'is-style-strip', $gallery[0]['attrs']['className'] );
		$this->assertSame( array_map( static fn( string $k ): int => $ids[ $k ], self::STRIP ), array_map( static fn( array $b ): int => (int) $b['attrs']['id'], $gallery[0]['innerBlocks'] ) );
		foreach ( $gallery[0]['innerBlocks'] as $image ) {
			$this->assertStringContainsString( 'alt=""', $image['innerHTML'], 'decorative, as the prototype strip' );
		}

		$portrait = array_values( array_filter( $blocks, static fn( array $b ): bool => 'core/image' === $b['blockName'] && 'is-style-portrait' === ( $b['attrs']['className'] ?? '' ) ) );
		$this->assertCount( 1, $portrait );
		$this->assertSame( $ids['redFurSofa'], $portrait[0]['attrs']['id'] ?? null, 'why us: redFurSofa (D1: the owner may swap it)' );
		$this->assertStringContainsString( 'alt=""', $portrait[0]['innerHTML'] );

		$founder = array_values( array_filter( $blocks, static fn( array $b ): bool => 'ishot/founder' === $b['blockName'] ) );
		$this->assertSame( $ids['founder'], $founder[0]['attrs']['photo'] ?? null );
	}

	public function test_home_photos_are_left_out_when_not_imported(): void {
		$ids    = $this->importPhotos( array( 'graduate' ) );
		$blocks = self::flatten( parse_blocks( self::markup( 'home' ) ) );

		$gallery = array_values( array_filter( $blocks, static fn( array $b ): bool => 'core/gallery' === $b['blockName'] ) );
		$this->assertSame( array( $ids['graduate'] ), array_map( static fn( array $b ): int => (int) $b['attrs']['id'], $gallery[0]['innerBlocks'] ), 'only the imported strip photo' );
		$portrait = array_values( array_filter( $blocks, static fn( array $b ): bool => 'core/image' === $b['blockName'] && 'is-style-portrait' === ( $b['attrs']['className'] ?? '' ) ) );
		$this->assertArrayNotHasKey( 'id', $portrait[0]['attrs'], 'no photo: the empty image the owner fills' );
		$founder = array_values( array_filter( $blocks, static fn( array $b ): bool => 'ishot/founder' === $b['blockName'] ) );
		$this->assertArrayNotHasKey( 'photo', $founder[0]['attrs'] );

		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_attachment( (int) $id, true );
		}
		$markup = self::markup( 'home' );
		$this->assertStringNotContainsString( 'wp:gallery', $markup, 'no strip without photos' );
		$this->assertValidBlockMarkup( $markup, 'home without photos' );
	}

	public function test_home_founder_is_the_owner_supplied_founder_with_the_biography_pending(): void {
		$founder = array_values( array_filter( self::top( self::markup( 'home' ) ), static fn( array $b ): bool => 'ishot/founder' === $b['blockName'] ) );
		$this->assertCount( 1, $founder );
		$attrs = $founder[0]['attrs'];
		unset( $attrs['photo'] );
		$this->assertSame(
			array(
				'status' => 'approved',
				'name'   => 'Judah Darlington Lindah',
				'title'  => 'Founder',
				'bio'    => '',
			),
			$attrs,
			'data.js:40-45 `founder`, bio null: D34 (b)'
		);
		$html = do_blocks( self::markup( 'home' ) );
		$this->assertStringContainsString( 'Placeholder biography.', $html, 'the pending-biography state' );
	}

	/** Stage 2 minor: `multiple: false` is editor-only, so one founder block across every pattern, template and part. */
	public function test_one_founder_block_across_all_patterns_templates_and_parts(): void {
		$count = 0;
		foreach ( glob( get_theme_file_path( 'patterns/*.php' ) ) as $file ) {
			ob_start();
			include $file;
			$count += substr_count( (string) ob_get_clean(), '<!-- wp:ishot/founder' );
		}
		foreach ( array_merge( glob( get_theme_file_path( 'templates/*.html' ) ), glob( get_theme_file_path( 'parts/*.html' ) ) ) as $file ) {
			$count += substr_count( (string) file_get_contents( $file ), '<!-- wp:ishot/founder' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		}
		$this->assertSame( 1, $count );
	}
}
