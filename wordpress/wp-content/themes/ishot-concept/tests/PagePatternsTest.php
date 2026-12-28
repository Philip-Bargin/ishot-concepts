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
	private const PAGES = array( 'home', 'about', 'services', 'creative-direction', 'contact' );

	/** The About photos (About.jsx:20, 44): the media band and the story's tall photo, both described. */
	private const ABOUT_PHOTOS = array( 'redFurSofa', 'burgundyLounge' );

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
		$this->assertNotSame( '', trim( $markup ) );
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
			$class = (string) ( $block['attrs']['className'] ?? '' );
			$this->assertSame( str_contains( $class, 'ish-media-band' ) ? 'div' : 'section', $block['attrs']['tagName'] ?? 'div', $class . ': the About media band is a div (About.jsx:18), every other outer group a section' );
			$this->assertSame( 'contentOnly', $block['attrs']['templateLock'] ?? null, (string) ( $block['attrs']['className'] ?? '' ) );
		}
	}

	/** @return list<string> Each top-level block: a group as `{tag}#{first heading's anchor}`, any other block by name. */
	private static function order( string $slug ): array {
		$order = array();
		foreach ( self::top( self::markup( $slug ) ) as $block ) {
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
			$order[] = (string) ( $block['attrs']['tagName'] ?? 'div' ) . '#' . $anchor;
		}
		return $order;
	}

	/**
	 * The rendered top-level elements: `{fo- classes joined by .}|{aria-labelledby}|{aria-label}` (an ish-media-band div
	 * is listed by that class).
	 *
	 * @return list<string>
	 */
	private static function rendered( string $html ): array {
		$out = array();
		foreach ( self::xpath( $html )->query( '/html/body/*' ) as $el ) {
			$classes = array_values( array_filter( explode( ' ', $el->getAttribute( 'class' ) ), static fn( string $c ): bool => str_starts_with( $c, 'fo-' ) || 'ish-media-band' === $c || 'ish-title' === $c ) );
			$out[]   = $el->nodeName . '.' . implode( '.', $classes ) . '|' . $el->getAttribute( 'aria-labelledby' ) . '|' . $el->getAttribute( 'aria-label' );
		}
		return $out;
	}

	/** @return list<string> The normalised text of every node $query matches in $html. */
	private static function texts( string $html, string $query ): array {
		$out = array();
		foreach ( self::xpath( $html )->query( $query ) as $node ) {
			$out[] = self::text( $node );
		}
		return $out;
	}

	/** @return list<array{string, string, string}> class (wp- classes dropped), href, text of every a.fo-btn in $html. */
	private static function buttons( string $html ): array {
		$links = array();
		foreach ( self::xpath( $html )->query( '//a[contains(@class,"fo-btn")]' ) as $a ) {
			$links[] = array( trim( (string) preg_replace( '/\s*wp-\S+/', '', $a->getAttribute( 'class' ) ) ), $a->getAttribute( 'href' ), self::text( $a ) );
		}
		return $links;
	}

	public function test_home_sections_are_in_the_prototype_order_with_its_ids(): void {
		$order = array_map( static fn( string $o ): string => str_replace( 'section#', 'section#', $o ), self::order( 'home' ) );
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
		$attrs = $hero['attrs'];
		unset( $attrs['lock'] ); // D6 locks: test_every_top_level_section_is_locked_against_move_and_remove
		$this->assertSame( ishot_theme_home_hero_attributes(), $attrs );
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
		$this->assertSame( array( 'lock' => array( 'move' => true, 'remove' => true ) ), $by( 'ishot/marquee' )[0]['attrs'], 'the categories as words, the default label (and the D6 lock)' );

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
		unset( $attrs['photo'], $attrs['lock'] );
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

	public function test_about_sections_are_in_the_prototype_order_with_its_ids(): void {
		$this->assertSame( array( 'section#', 'div#', 'section#story-title', 'section#values-title', 'section#cta-title' ), self::order( 'about' ) );
	}

	public function test_about_renders_the_prototype_sections_one_h1_and_its_copy(): void {
		$this->importPhotos( self::ABOUT_PHOTOS );
		$html = do_blocks( self::markup( 'about' ) );
		$this->assertSame(
			array(
				'section.fo-section.ish-title||',
				'div.fo-section.ish-media-band||',
				'section.fo-section.fo-section--tall|story-title|',
				'section.fo-section.fo-mist|values-title|',
				'section.fo-section.fo-section--tall.fo-band|cta-title|',
			),
			self::rendered( $html )
		);
		$this->assertSame( array( 'Rooted in Monrovia, made to last' ), self::texts( $html, '//h1[contains(@class,"fo-h1")]' ), 'one h1, the static page title (About.jsx:14)' );
		$this->assertSame( array( 'Our story', 'Who we are', 'What guides us', 'Ready when you are' ), self::texts( $html, '//p[contains(@class,"fo-eyebrow")]' ) );
		$this->assertSame( array( 'A premium photography brand capturing timeless moments with creativity, precision and style.' ), self::texts( $html, '//section[contains(@class,"ish-title")]//p[@class="lead fo-muted ish-measure"]' ) );
		$this->assertSame( array( 'Capturing emotion, identity & legacy' ), self::texts( $html, '//h2[@id="story-title"][@class="wp-block-heading fo-h2"]' ) );
		$this->assertSame(
			array(
				'iShot Concept is a premium photography brand based in Monrovia. We believe your moments deserve more than just pictures: they deserve to be remembered, felt and celebrated.',
				'From birthdays and portraits to weddings, corporate brands and bold creative concepts, we bring an editorial eye and cinematic craft to every frame.',
			),
			self::texts( $html, '//section[@aria-labelledby="story-title"]//div[contains(@class,"ish-stack--lg")]/p[starts-with(@class,"body-lg")]' )
		);
		$this->assertSame( array( 'body-lg', 'body-lg fo-muted' ), array_map( static fn( DOMElement $p ): string => $p->getAttribute( 'class' ), iterator_to_array( self::xpath( $html )->query( '//section[@aria-labelledby="story-title"]//div[contains(@class,"ish-stack--lg")]/p[starts-with(@class,"body-lg")]' ) ) ) );
		$this->assertSame( 1, self::xpath( $html )->query( '//section[@aria-labelledby="story-title"]/div[contains(@class,"fo-container--content")][contains(@class,"ish-split")]' )->length );
		$this->assertSame( 1, self::xpath( $html )->query( '//section[@aria-labelledby="story-title"]/div[contains(@class,"fo-container--content")][not(contains(@class,"ish-split"))]' )->length, 'About.jsx:40-42: the stats in their own content container after the split' );
		$this->assertSame( array( 'Vision & mission' ), self::texts( $html, '//section[@aria-labelledby="values-title"]//div[contains(@class,"ish-reveal")]//h2[@id="values-title"]' ) );
		$this->assertSame( array( '01', '02' ), self::texts( $html, '//section[@aria-labelledby="values-title"]//ol[contains(@class,"fo-features")]/li/p[contains(@class,"fo-numeral")]' ) );
		$this->assertSame( array( 'Our vision', 'Our mission' ), self::texts( $html, '//section[@aria-labelledby="values-title"]//h3[contains(@class,"fo-feature__title")]' ) );
		$this->assertSame(
			array(
				"To become Africa's most trusted premium photography brand, turning everyday moments into legacy and ideas into unforgettable visual stories.",
				'To capture timeless moments with creativity, precision and style: imagery our clients are proud to remember, feel and celebrate.',
			),
			self::texts( $html, '//section[@aria-labelledby="values-title"]//p[contains(@class,"fo-feature__text")]' )
		);
		$this->assertSame( 0, self::xpath( $html )->query( '//section[@aria-labelledby="values-title"]//a' )->length, 'the values heading has no action (D4: section-heading-plain)' );
		$this->assertSame( array( 'Ready to tell your story?' ), self::texts( $html, '//h2[@id="cta-title"]' ) );
		$this->assertSame( 0, self::xpath( $html )->query( '//section[@aria-labelledby="cta-title"]//p[contains(@class,"lead")]' )->length, 'About.jsx:56 text="": no lead printed' );
		$this->assertSame( array( array( 'fo-btn fo-btn--primary fo-btn--lg', '/book/', 'Book a session' ) ), self::buttons( $html ) );
	}

	public function test_about_stats_are_the_live_counts_in_the_story_section(): void {
		$story = self::top( self::markup( 'about' ) )[2];
		$bound = array();
		foreach ( self::flatten( array( $story ) ) as $block ) {
			if ( isset( $block['attrs']['metadata']['bindings']['content'] ) ) {
				$bound[] = $block['attrs']['metadata']['bindings']['content']['args']['key'] ?? '';
			}
		}
		$this->assertSame( array( 'services', 'categories' ), $bound, 'About.jsx:41-43 <Stats items={stats} />, Q-3 (b): counted live' );
		$this->assertSame( array( 'Signature services', 'Portfolio categories' ), self::statLabels( self::markup( 'about' ) ) );
	}

	public function test_about_photos_are_the_imported_ones_with_the_tall_and_wide_styles_and_their_alt(): void {
		$ids = $this->importPhotos( self::ABOUT_PHOTOS );
		update_post_meta( $ids['redFurSofa'], '_wp_attachment_image_alt', 'Woman on a red fur sofa' );
		update_post_meta( $ids['burgundyLounge'], '_wp_attachment_image_alt', 'Man in a burgundy suit "lounging"' );
		$images = array_values( array_filter( self::flatten( parse_blocks( self::markup( 'about' ) ) ), static fn( array $b ): bool => 'core/image' === $b['blockName'] ) );
		$this->assertSame( array( 'is-style-wide', 'is-style-tall' ), array_map( static fn( array $b ): string => (string) ( $b['attrs']['className'] ?? '' ), $images ) );
		$this->assertSame( array( $ids['redFurSofa'], $ids['burgundyLounge'] ), array_map( static fn( array $b ): int => (int) ( $b['attrs']['id'] ?? 0 ), $images ) );
		$this->assertStringContainsString( 'alt="Woman on a red fur sofa"', $images[0]['innerHTML'], 'Photo alt={photo.alt}: described, not decorative' );
		$this->assertStringContainsString( 'alt="Man in a burgundy suit &quot;lounging&quot;"', $images[1]['innerHTML'] );
		$this->assertValidBlockMarkup( self::markup( 'about' ), 'about with described photos' );
	}

	public function test_about_media_band_photo_loads_first_full_width_and_the_story_photo_stays_lazy(): void {
		$this->importPhotos( self::ABOUT_PHOTOS );
		$xpath = self::xpath( apply_filters( 'the_content', self::markup( 'about' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		$band  = $xpath->query( '//div[contains(@class,"ish-media-band")]//figure[contains(@class,"ish-r-wide")]/img' );
		$this->assertSame( 1, $band->length );
		$img = $band->item( 0 );
		$this->assertSame( '100vw', $img->getAttribute( 'sizes' ), 'About.jsx:20 sizes="100vw"' );
		$this->assertNotSame( '', $img->getAttribute( 'srcset' ) );
		$this->assertSame( 'high', $img->getAttribute( 'fetchpriority' ), 'priority' );
		$this->assertNotSame( 'lazy', $img->getAttribute( 'loading' ), 'priority: not lazy' );
		$tall = $xpath->query( '//section[@aria-labelledby="story-title"]//figure[contains(@class,"ish-r-tall")]/img' );
		$this->assertSame( 1, $tall->length );
		$this->assertNotSame( 'high', $tall->item( 0 )->getAttribute( 'fetchpriority' ) );
	}

	public function test_about_photos_are_empty_images_for_the_owner_when_not_imported(): void {
		$images = array_values( array_filter( self::flatten( parse_blocks( self::markup( 'about' ) ) ), static fn( array $b ): bool => 'core/image' === $b['blockName'] ) );
		$this->assertCount( 2, $images );
		foreach ( $images as $image ) {
			$this->assertArrayNotHasKey( 'id', $image['attrs'] );
		}
		$this->assertValidBlockMarkup( self::markup( 'about' ), 'about without photos' );
	}

	public function test_services_sections_are_in_the_prototype_order_with_its_ids(): void {
		$this->assertSame( array( 'section#', 'section#', 'section#details-title', 'section#process-title', 'section#cta-title' ), self::order( 'services' ) );
		$featured = self::top( self::markup( 'services' ) )[1];
		$this->assertSame( 'Featured services', $featured['attrs']['metadata']['name'] ?? null, 'the block name labels the section (Services.jsx:15)' );
	}

	public function test_services_renders_the_prototype_sections_one_h1_and_its_copy(): void {
		$html = do_blocks( self::markup( 'services' ) );
		$this->assertSame(
			array(
				'section.fo-section.ish-title||',
				'section.fo-section.fo-band||Featured services',
				'section.fo-section|details-title|',
				'section.fo-section.fo-mist|process-title|',
				'section.fo-section.fo-section--tall.fo-band|cta-title|',
			),
			self::rendered( $html )
		);
		$this->assertSame( array( 'Our services' ), self::texts( $html, '//h1[contains(@class,"fo-h1")]' ) );
		$this->assertSame( array( 'Six ways we tell your story, each one planned around you.' ), self::texts( $html, '//section[contains(@class,"ish-title")]//p[@class="lead fo-muted ish-measure"]' ) );
		$this->assertSame( array( 'What we do', 'How we work', 'Not sure which fits?' ), self::texts( $html, '//section[not(@aria-label)]//p[contains(@class,"fo-eyebrow")][not(ancestor::article)]' ) );
		$this->assertSame( array( 'Service details' ), self::texts( $html, '//section[@aria-labelledby="details-title"]/div[contains(@class,"fo-container--content")][not(contains(@class,"ish-split"))]/h2[@id="details-title"][contains(@class,"fo-sr")]' ) );
		$this->assertSame( array( 'Our process' ), self::texts( $html, '//section[@aria-labelledby="process-title"]//div[contains(@class,"ish-reveal")]//h2[@id="process-title"]' ) );
		$this->assertSame( array( 'Concept', 'Direction', 'Shoot', 'Deliver' ), self::texts( $html, '//section[@aria-labelledby="process-title"]//h3[contains(@class,"fo-feature__title")]' ) );
		$this->assertSame( array( "Let's shape your concept" ), self::texts( $html, '//h2[@id="cta-title"]' ) );
		$this->assertSame( array( "Tell us your idea and we'll plan a session around it." ), self::texts( $html, '//section[@aria-labelledby="cta-title"]//p[@class="lead"]' ) );
		$this->assertSame( array( array( 'fo-btn fo-btn--primary fo-btn--lg', '/contact/', 'Start a concept' ) ), self::buttons( $html ), 'the process heading has no action; the tiles and details are blocks' );
	}

	public function test_services_blocks_carry_the_prototype_settings(): void {
		$blocks = self::flatten( parse_blocks( self::markup( 'services' ) ) );
		$by     = static fn( string $name ): array => array_values( array_filter( $blocks, static fn( array $b ): bool => $name === $b['blockName'] ) );
		$this->assertSame( array( array( 'limit' => 4 ) ), array_column( $by( 'ishot/service-tiles' ), 'attrs' ), 'services.slice(0, 4)' );
		$this->assertSame( array( array() ), array_column( $by( 'ishot/service-list' ), 'attrs' ), 'every published service, in order' );
		$this->assertSame( array(), $by( 'core/image' ) );
	}

	/** @return array<string, array{string, int}> The pages whose sections are locked against move and remove (D6, Task 3.3a; Home in the Task 3.2 fix round 2), with their section count. */
	public static function locked_pages(): array {
		return array(
			'home'               => array( 'home', 10 ), // Task 3.2 fix round 2 (review 3.3a r0, open item)
			'about'              => array( 'about', 5 ),
			'services'           => array( 'services', 5 ),
			'creative-direction' => array( 'creative-direction', 4 ),
			'contact'            => array( 'contact', 3 ),
		);
	}

	/** @dataProvider locked_pages */
	public function test_every_top_level_section_is_locked_against_move_and_remove( string $slug, int $count ): void {
		$this->importPhotos( self::ABOUT_PHOTOS );
		$top = self::top( self::markup( $slug ) );
		$this->assertCount( $count, $top );
		foreach ( $top as $block ) {
			$this->assertSame( array( 'move' => true, 'remove' => true ), $block['attrs']['lock'] ?? null, (string) ( $block['attrs']['className'] ?? $block['blockName'] ) . ': D6, a section is neither moved nor removed by a non-administrator' );
			if ( 'core/group' === $block['blockName'] ) {
				$this->assertSame( 'contentOnly', $block['attrs']['templateLock'] ?? null );
			}
		}
		$this->assertValidBlockMarkup( self::markup( $slug ), $slug . ' locked' );
	}

	/** The filter alone (get_block_editor_settings() needs the global styles a previous test may have reset). */
	/** Task 3.3b: a post imported under a key (service:s4, project:{slug}), as the prototype importer marks it. */
	private function importPost( string $type, string $key, string $status = 'draft' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => $type,
				'post_status' => $status,
				'post_title'  => $key,
				'meta_input'  => array( Importer::KEY_META => $key ),
			)
		);
	}

	public function test_imported_post_id_finds_the_post_under_its_import_key_of_any_status_but_trash(): void {
		$this->assertSame( 0, ishot_theme_imported_post_id( 'service:s4' ) );
		$s4 = $this->importPost( 'ishot_service', 'service:s4' );
		$this->assertSame( $s4, ishot_theme_imported_post_id( 'service:s4' ), 'a draft service still has its id (the link is fixed at setup)' );
		$photo = $this->importPhotos( array( 'gownStair' ) )['gownStair'];
		$this->assertSame( 0, ishot_theme_imported_post_id( 'photo:gownStair' ), 'attachments are ishot_theme_imported_photo_ids()' );
		$this->assertGreaterThan( 0, $photo );
		wp_trash_post( $s4 );
		$this->assertSame( 0, ishot_theme_imported_post_id( 'service:s4' ), 'trashed' );
		$this->assertSame( 0, ishot_theme_imported_post_id( 'service:s4', '\\IShot\\No\\Importer' ), 'plugin not active' );
		$this->assertSame( 0, ishot_theme_imported_post_id( '' ) );
	}

	public function test_creative_sections_are_in_the_prototype_order_with_its_ids(): void {
		$this->assertSame( array( 'ishot/hero-slideshow', 'section#process-title', 'section#concepts-title', 'section#cta-title' ), self::order( 'creative-direction' ) );
	}

	public function test_creative_hero_is_the_static_hero_with_the_prototype_copy_and_the_s4_service_link(): void {
		$photo = $this->importPhotos( array( 'gownStair' ) )['gownStair'];
		$s4    = $this->importPost( 'ishot_service', 'service:s4' );
		$hero  = self::top( self::markup( 'creative-direction' ) )[0];
		$this->assertSame( 'ishot/hero-slideshow', $hero['blockName'] );
		$attrs = $hero['attrs'];
		unset( $attrs['lock'] );
		$this->assertSame(
			array(
				'variant'    => 'static',
				'slides'     => array( $photo ),
				'eyebrow'    => 'Creative direction',
				'titleLines' => array( 'Ideas, directed into images' ),
				'tagline'    => 'From mood and styling to set and story, we direct the whole creative so every frame is intentional.',
				'primary'    => array(
					'text' => 'Start a concept',
					'url'  => '/book/?service=' . $s4,
				),
			),
			$attrs,
			'Creative.jsx:16-42; D28: the imported s4 service by its id'
		);
	}

	public function test_creative_links_to_book_without_the_imported_service_and_leaves_out_a_missing_photo(): void {
		$markup = self::markup( 'creative-direction' );
		$hero   = self::top( $markup )[0]['attrs'];
		$this->assertSame( '/book/', $hero['primary']['url'] );
		$this->assertSame( array(), $hero['slides'] );
		$html = do_blocks( $markup );
		$this->assertSame( array( array( 'fo-btn fo-btn--primary fo-btn--lg', '/book/', 'Start a concept' ) ), self::ctaButtons( $html ) );
		$this->assertValidBlockMarkup( $markup, 'creative without imports' );
	}

	public function test_creative_renders_the_process_concepts_and_cta_with_the_prototype_copy(): void {
		$ids = $this->importPhotos( array( 'gownStair', 'phoneBirthday' ) );
		$s4  = $this->importPost( 'ishot_service', 'service:s4' );
		$html = do_blocks( self::markup( 'creative-direction' ) );
		$xpath = self::xpath( $html );

		$this->assertSame( 1, $xpath->query( '//section[@aria-labelledby="process-title"]/div[contains(@class,"fo-container")][contains(@class,"ish-split")]' )->length, 'Creative.jsx:44-45' );
		$this->assertSame( array( 'How we work' ), self::texts( $html, '//section[@aria-labelledby="process-title"]//div[contains(@class,"ish-reveal")]//p[contains(@class,"fo-eyebrow")]' ) );
		$this->assertSame( array( 'Our process' ), self::texts( $html, '//section[@aria-labelledby="process-title"]//div[contains(@class,"ish-reveal")]//h2[@id="process-title"]' ) );
		$this->assertSame( array( 'Concept', 'Direction', 'Shoot', 'Deliver' ), self::texts( $html, '//section[@aria-labelledby="process-title"]//h3[contains(@class,"fo-feature__title")]' ) );
		$img = $xpath->query( '//section[@aria-labelledby="process-title"]/div/figure[contains(@class,"is-style-portrait")]/img' );
		$this->assertSame( 1, $img->length, 'the portrait photo beside the reveal group' );
		$this->assertSame( '', $img->item( 0 )->getAttribute( 'alt' ), 'Creative.jsx:51 alt=""' );
		$this->assertStringContainsString( 'wp-image-' . $ids['phoneBirthday'], $img->item( 0 )->getAttribute( 'class' ) );

		$this->assertSame( 1, $xpath->query( '//section[contains(@class,"fo-mist")][@aria-labelledby="concepts-title"]' )->length );
		$this->assertSame( array( 'Selected' ), self::texts( $html, '//section[@aria-labelledby="concepts-title"]//p[contains(@class,"fo-eyebrow")]' ) );
		$this->assertSame( array( 'Featured concepts' ), self::texts( $html, '//section[@aria-labelledby="concepts-title"]//h2[@id="concepts-title"]' ) );
		$this->assertSame( 0, $xpath->query( '//section[@aria-labelledby="concepts-title"]//a[contains(@class,"fo-btn")]' )->length, 'no action (Creative.jsx:56)' );

		$this->assertSame( array( 'Your idea, our direction' ), self::texts( $html, '//section[@aria-labelledby="cta-title"]//p[contains(@class,"fo-eyebrow")]' ) );
		$this->assertSame( array( 'Have a concept in mind?' ), self::texts( $html, '//h2[@id="cta-title"]' ) );
		$this->assertSame( 0, $xpath->query( '//section[@aria-labelledby="cta-title"]//p[contains(@class,"lead")]' )->length, 'Creative.jsx:64 text=""' );
		$this->assertSame( array( array( 'fo-btn fo-btn--primary fo-btn--lg', '/book/?service=' . $s4, 'Start a concept' ) ), self::ctaButtons( $html ) );
		$hero = $xpath->query( '//section[contains(@class,"fo-hero")]//a[contains(@class,"fo-btn--primary")]' );
		$this->assertSame( 1, $hero->length );
		$this->assertSame( '/book/?service=' . $s4, $hero->item( 0 )->getAttribute( 'href' ) );
		$this->assertSame( array( 'Ideas, directed into images' ), self::texts( $html, '//h1' ), 'one h1, the hero' );
	}

	/** @return list<array{string, string, string}> The CTA band's large buttons (the hero's button is not one). */
	private static function ctaButtons( string $html ): array {
		return array_values( array_filter( self::buttons( $html ), static fn( array $b ): bool => str_contains( $b[0], 'fo-btn--lg' ) ) );
	}

	public function test_creative_project_cards_carry_the_imported_projects_in_the_prototype_order(): void {
		$cards = static fn(): array => array_values( array_filter( self::flatten( parse_blocks( self::markup( 'creative-direction' ) ) ), static fn( array $b ): bool => 'ishot/project-cards' === $b['blockName'] ) );
		$this->assertSame( array( array() ), array_column( $cards(), 'attrs' ), 'not imported: the block shows the first two projects' );
		$series   = $this->importPost( 'ishot_project', 'project:studio-portrait-series' );
		$birthday = $this->importPost( 'ishot_project', 'project:birthday-call-concept' );
		$this->assertSame( array( array( 'ids' => array( $birthday, $series ) ) ), array_column( $cards(), 'attrs' ), 'Creative.jsx:57-60' );
	}

	public function test_contact_sections_are_in_the_prototype_order_with_its_ids(): void {
		$this->assertSame( array( 'section#contact-title', 'section#map-title', 'section#cta-title' ), self::order( 'contact' ) );
	}

	public function test_contact_blocks_carry_the_prototype_settings(): void {
		$blocks = self::flatten( parse_blocks( self::markup( 'contact' ) ) );
		$by     = static fn( string $name ): array => array_values( array_filter( $blocks, static fn( array $b ): bool => $name === $b['blockName'] ) );
		$this->assertSame( array( array( 'variant' => 'contact' ) ), array_column( $by( 'ishot/contact-details' ), 'attrs' ), 'Contact.jsx:200-218, the prototype notes (the block defaults)' );
		$this->assertCount( 1, $by( 'ishot/social-links' ) );
		$this->assertSame( array( array() ), array_column( $by( 'ishot/contact-form' ), 'attrs' ), 'iShot Booking\'s enquiry form' );
		$this->assertSame( array(), $by( 'ishot/form-shell' ), 'the form that sent nothing' );
		$this->assertSame( array( array() ), array_column( $by( 'ishot/map' ), 'attrs' ), 'placed from the Studio address' );
		$this->assertSame( array(), $by( 'core/image' ) );
	}

	public function test_contact_renders_the_title_form_map_and_cta_with_the_prototype_copy(): void {
		\IShot\Booking\Settings::update(
			array(
				'studio_phone'        => '0881405259',
				'studio_public_email' => 'ishotconcept01@gmail.com',
				'studio_address'      => 'Monrovia, Liberia',
			)
		);
		$html  = do_blocks( self::markup( 'contact' ) );
		$xpath = self::xpath( $html );
		$this->assertSame(
			array(
				'section.fo-section.ish-title|contact-title|',
				'section.fo-section|map-title|',
				'section.fo-section.fo-section--tall.fo-band|cta-title|',
			),
			self::rendered( $html )
		);
		$split = '//section[@aria-labelledby="contact-title"]/div[contains(@class,"fo-container--content")][contains(@class,"ish-split--top")][contains(@class,"ish-split")]';
		$this->assertSame( 1, $xpath->query( $split )->length, 'Contact.jsx:193' );
		$stack = $split . '/div[contains(@class,"ish-stack--lg")]';
		$this->assertSame( array( 'Get in touch' ), self::texts( $html, $stack . '/p[contains(@class,"fo-eyebrow")]' ) );
		$this->assertSame( array( "Let's talk" ), self::texts( $html, $stack . '/h1[@id="contact-title"][contains(@class,"fo-h1")]' ) );
		$this->assertSame( array( "Tell us about your moment and we'll shape the right session." ), self::texts( $html, $stack . '/p[@class="lead fo-muted"]' ) );
		$this->assertSame( array( 'Studio', 'Phone', 'Email' ), self::texts( $html, $stack . '/div[contains(@class,"ish-contact-list")]/div/p[contains(@class,"h5")]' ) );
		$this->assertSame( 3, $xpath->query( $stack . '/div[contains(@class,"ish-social")]//a | ' . $stack . '/div[contains(@class,"ish-social")]//span[contains(@class,"fo-icon-btn")]' )->length, 'SocialLinks: Instagram, Facebook, WhatsApp' );
		$this->assertSame( 1, $xpath->query( $split . '/div[contains(@class,"ish-enquiry")]//form[contains(@class,"ish-form")][@aria-labelledby="form-title"]' )->length, 'the form beside the stack (Contact.jsx:223)' );
		$this->assertSame( array( 'Find us' ), self::texts( $html, '//section[@aria-labelledby="map-title"]//p[contains(@class,"fo-eyebrow")]' ) );
		$this->assertSame( array( 'Monrovia, Liberia' ), self::texts( $html, '//section[@aria-labelledby="map-title"]//h2[@id="map-title"]' ) );
		$this->assertSame( 0, $xpath->query( '//section[@aria-labelledby="map-title"]//p[contains(@class,"ish-measure")]' )->length, 'no lead (Contact.jsx:229)' );
		$this->assertSame( 0, $xpath->query( '//section[@aria-labelledby="map-title"]//*[contains(@class,"fo-heading")]//a' )->length, 'no heading action' );
		$map = $xpath->query( '//section[@aria-labelledby="map-title"]/div[contains(@class,"fo-container")]/div[contains(@class,"fo-img")][contains(@class,"ish-r-wide")]' );
		$this->assertSame( 1, $map->length, 'Contact.jsx:230-237' );
		$this->assertSame( 'Map of Monrovia, Liberia', $map->item( 0 )->getAttribute( 'data-ishot-map-title' ) );
		$this->assertSame( 0, $xpath->query( '//iframe' )->length, 'Q-8: nothing loads from Google until Show map is pressed' );
		$this->assertSame( array( 'Show map' ), self::texts( $html, '//section[@aria-labelledby="map-title"]//button' ) );
		$this->assertSame( array( 'Open in Google Maps' ), self::texts( $html, '//section[@aria-labelledby="map-title"]//a' ) );
		$this->assertSame( array( 'Know your date?' ), self::texts( $html, '//section[@aria-labelledby="cta-title"]//p[contains(@class,"fo-eyebrow")]' ) );
		$this->assertSame( array( 'Book a session' ), self::texts( $html, '//h2[@id="cta-title"]' ) );
		$this->assertSame( array( 'Pick a service, a date and a time in a few steps.' ), self::texts( $html, '//section[@aria-labelledby="cta-title"]//p[@class="lead"]' ) );
		$this->assertSame(
			array(
				array( 'fo-btn fo-btn--primary fo-btn--lg', '/book/', 'Start booking' ),
			),
			self::buttons( $html )
		);
		$this->assertSame( array( "Let's talk" ), self::texts( $html, '//h1' ), 'one h1' );
	}

	public function test_contact_without_the_form_block_has_no_form_and_keeps_the_rest(): void {
		\IShot\Booking\Settings::update(
			array(
				'studio_phone'        => '0881405259',
				'studio_public_email' => 'ishotconcept01@gmail.com',
				'studio_address'      => 'Monrovia, Liberia',
			)
		);
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/contact-form' );
		unregister_block_type( 'ishot/contact-form' );
		$html = do_blocks( self::markup( 'contact' ) );
		register_block_type( $type );
		$this->assertStringNotContainsString( '<form', $html );
		$this->assertSame( array( 'Studio', 'Phone', 'Email' ), self::texts( $html, '//div[contains(@class,"ish-contact-list")]/div/p[contains(@class,"h5")]' ) );
	}

	public function test_only_administrators_can_unlock_blocks(): void {
		$context = new WP_Block_Editor_Context( array( 'name' => 'core/edit-post' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( apply_filters( 'block_editor_settings_all', array( 'canLockBlocks' => true ), $context )['canLockBlocks'], 'D6: an editor cannot unlock a section' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( apply_filters( 'block_editor_settings_all', array( 'canLockBlocks' => true ), $context )['canLockBlocks'], 'D6: an administrator (edit_theme_options) can' );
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
