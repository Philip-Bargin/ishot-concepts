<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Booking\Content\Fields;
use IShot\Booking\Content\Importer;
use IShot\Booking\Dev\DevGuard;
use IShot\Dev\ComponentFixtures;
use WP_UnitTestCase;

/**
 * The dev-only component fixture pages (Task 2.1a, ruling R-2-1): /ishot-fixtures/{component}/ pages for the
 * Stage 2 component visual gate. The class lives in wordpress/dev/lib (no plugin autoloads it); the tests
 * container maps wordpress/dev to wp-content/ishot-dev (Task 2.0), so the real file is loaded here.
 */
final class ComponentFixturesTest extends WP_UnitTestCase {

	private const LOCAL = 'http://localhost:8888';

	/** @var array<string, int> photo key => attachment id */
	private array $photos = array();

	/** @var array<string, int> service key => post id (the importer's `service:{key}` posts, drafts as imported) */
	private array $services = array();

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		$file = WP_CONTENT_DIR . '/ishot-dev/lib/ComponentFixtures.php';
		if ( ! is_readable( $file ) ) {
			self::fail( "{$file} not found: wp-content/ishot-dev must be mapped in .wp-env.json env.tests.mappings." );
		}
		require_once $file;
	}

	public function set_up(): void {
		parent::set_up();
		foreach ( ComponentFixtures::photoKeys() as $key ) {
			$id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/33772.jpg' );
			update_post_meta( $id, Importer::KEY_META, 'photo:' . $key );
			$this->photos[ $key ] = $id;
		}
		// Task 2.4a: the imported placeholder services, drafts as the importer leaves them (Importer::service()).
		foreach ( ComponentFixtures::serviceKeys() as $i => $key ) {
			$id = self::factory()->post->create(
				array(
					'post_type'   => 'ishot_service',
					'post_status' => 'draft',
					'post_name'   => 'fixture-service-' . $key,
					'post_title'  => 'Service ' . $key,
					'menu_order'  => $i + 1,
				)
			);
			update_post_meta( $id, Importer::KEY_META, 'service:' . $key );
			update_post_meta( $id, 'content_status', Fields::PLACEHOLDER );
			$this->services[ $key ] = $id;
		}
	}

	public function tear_down(): void {
		// The rollback removes the rows but not the uploaded files (about 2 MB per test otherwise piles up in uploads/).
		foreach ( $this->photos as $id ) {
			wp_delete_attachment( $id, true );
		}
		$this->photos   = array();
		$this->services = array();
		parent::tear_down();
	}

	/** @return array{ok: bool, reason: string, created: list<string>, skipped: list<string>, published: list<string>} */
	private static function exec( string $env, mixed $opt_in, string $home ): array {
		return ( new \ReflectionMethod( ComponentFixtures::class, 'execute' ) )->invoke( null, $env, $opt_in, $home );
	}

	/** @return array{ok: bool, reason: string, removed: list<string>, kept: list<string>, restored: list<string>} */
	private static function execRemove( string $env, mixed $opt_in, string $home ): array {
		return ( new \ReflectionMethod( ComponentFixtures::class, 'executeRemove' ) )->invoke( null, $env, $opt_in, $home );
	}

	/** Every page and post with status, parent, content and meta, for before/after comparisons. */
	private static function snapshot(): string {
		$posts = get_posts(
			array(
				'post_type'      => array( 'page', 'post', 'ishot_testimonial' ), // Task 2.4b: the fixture testimonials too
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		return serialize( array_map( static fn( $p ) => array( $p->ID, $p->post_name, $p->post_parent, $p->post_status, $p->post_content, get_post_meta( $p->ID ) ), $posts ) );
	}

	private static function page( string $path ): ?\WP_Post {
		return get_page_by_path( $path, OBJECT, 'page' );
	}

	/** @return array<string, array{string, mixed, string}> */
	public static function singleFailures(): array {
		return array(
			'production environment' => array( 'production', true, self::LOCAL ),
			'staging environment'    => array( 'staging', true, self::LOCAL ),
			'opt-in missing'         => array( 'development', null, self::LOCAL ),
			'opt-in truthy not true' => array( 'development', 1, self::LOCAL ),
			'public host'            => array( 'development', true, 'https://ishotconcept.com' ),
			'look-alike host'        => array( 'development', true, 'https://localhost.evil.example' ),
		);
	}

	/** @dataProvider singleFailures */
	public function test_each_guard_alone_blocks_every_write( string $env, mixed $opt_in, string $home ): void {
		$before = self::snapshot();
		$result = self::exec( $env, $opt_in, $home );

		$this->assertFalse( $result['ok'] );
		$this->assertSame( DevGuard::blocked( $env, $opt_in, $home ), $result['reason'], 'the shared guard decides' );
		$this->assertNotSame( '', $result['reason'] );
		$this->assertSame( array(), $result['created'] );
		$this->assertSame( $before, self::snapshot() );
	}

	/** @dataProvider singleFailures */
	public function test_each_guard_alone_blocks_remove( string $env, mixed $opt_in, string $home ): void {
		self::exec( 'development', true, self::LOCAL );
		$before = self::snapshot();
		$result = self::execRemove( $env, $opt_in, $home );

		$this->assertFalse( $result['ok'] );
		$this->assertSame( array(), $result['removed'] );
		$this->assertSame( $before, self::snapshot() );
	}

	public function test_a_pass_creates_the_parent_and_one_page_per_component_marked_and_placeholder(): void {
		$result = self::exec( 'development', true, self::LOCAL );

		$this->assertTrue( $result['ok'], $result['reason'] );
		$this->assertSame( array_merge( array( ComponentFixtures::PARENT ), array_keys( ComponentFixtures::PAGES ) ), $result['created'] );
		$parent = self::page( ComponentFixtures::PARENT );
		$this->assertNotNull( $parent );
		foreach ( array_keys( ComponentFixtures::PAGES ) as $slug ) {
			$page = self::page( ComponentFixtures::PARENT . '/' . $slug );
			$this->assertNotNull( $page, $slug );
			$this->assertSame( $parent->ID, $page->post_parent );
		}
		foreach ( array_merge( array( $parent ), array_map( static fn( $s ) => self::page( ComponentFixtures::PARENT . '/' . $s ), array_keys( ComponentFixtures::PAGES ) ) ) as $post ) {
			$this->assertSame( 'publish', $post->post_status, $post->post_name );
			$this->assertSame( Fields::PLACEHOLDER, get_post_meta( $post->ID, 'content_status', true ), $post->post_name );
			$this->assertSame( '1', get_post_meta( $post->ID, ComponentFixtures::MARKER, true ), $post->post_name );
		}
	}

	public function test_the_strip_page_is_a_strip_gallery_of_the_five_prototype_photos_by_importer_key(): void {
		self::exec( 'development', true, self::LOCAL );
		$content = self::page( ComponentFixtures::PARENT . '/strip' )->post_content;

		$flatten = static function ( array $blocks ) use ( &$flatten ): array {
			$all = array();
			foreach ( $blocks as $b ) {
				$all = array_merge( $all, array( $b ), $flatten( $b['innerBlocks'] ) );
			}
			return $all;
		};
		$all = $flatten( parse_blocks( $content ) );
		$this->assertSame( array( 'core/group', 'core/group', 'core/gallery' ), array_slice( array_column( $all, 'blockName' ), 0, 3 ), 'section > container > gallery' );
		$gallery = array_values( array_filter( $all, static fn( $b ) => 'core/gallery' === $b['blockName'] ) );
		$this->assertCount( 1, $gallery );
		$this->assertSame( 'is-style-strip', $gallery[0]['attrs']['className'] );
		$ids = array_map( static fn( $b ) => $b['attrs']['id'], $gallery[0]['innerBlocks'] );
		$order = array( 'denimSmile', 'burgundyLounge', 'graduate', 'redFurSofa', 'gownStair' );
		$this->assertSame( array_map( fn( $k ) => $this->photos[ $k ], $order ), $ids, 'Home.jsx:17-23 order' );
		foreach ( $gallery[0]['innerBlocks'] as $image ) {
			$this->assertSame( 'core/image', $image['blockName'] );
			$this->assertStringContainsString( 'alt=""', $image['innerHTML'], 'decorative, as the prototype' );
			$this->assertStringContainsString( 'wp-image-' . $image['attrs']['id'], $image['innerHTML'] );
		}
		$this->assertStringNotContainsString( '{{', $content, 'every token resolved' );
	}

	public function test_the_block_styles_page_uses_every_theme_block_style_with_prototype_copy_and_photos(): void {
		self::exec( 'development', true, self::LOCAL );
		$content = self::page( ComponentFixtures::PARENT . '/block-styles' )->post_content;
		$this->assertStringNotContainsString( '{{', $content, 'every token resolved' );

		$styles  = array();
		$flatten = static function ( array $blocks ) use ( &$flatten, &$styles ): void {
			foreach ( $blocks as $b ) {
				if ( null !== $b['blockName'] && 1 === preg_match( '/(?:^|\s)is-style-([a-z0-9-]+)/', (string) ( $b['attrs']['className'] ?? '' ), $m ) ) {
					$styles[] = $b['blockName'] . ':' . $m[1];
				}
				$flatten( $b['innerBlocks'] );
			}
		};
		$flatten( parse_blocks( $content ) );
		// The second text button sits in the band (fix round 1, I1: the on-band colour and its contrast are gated by axe).
		$expected = array( 'core/paragraph:eyebrow', 'core/heading:statement', 'core/button:text', 'core/button:text', 'core/group:band', 'core/group:mist', 'core/image:portrait', 'core/image:landscape', 'core/image:square', 'core/image:tall', 'core/image:wide', 'core/post-terms:eyebrow' );
		$this->assertEqualsCanonicalizing( $expected, $styles );

		// Prototype copy (Home.jsx:59-68, 85-86, 123-124) and photos by importer key, each image block saved as the editor does.
		foreach ( array( 'Who we are', 'Your moments, made timeless', 'Read our story', 'What we do', 'Our services', 'Recent work', 'Selected frames', 'Back to home' ) as $copy ) {
			$this->assertStringContainsString( $copy, $content );
		}
		$band = (string) strstr( (string) strstr( $content, 'is-style-band' ), 'is-style-mist', true );
		$this->assertStringContainsString( '<div class="wp-block-button is-style-text"><a class="wp-block-button__link wp-element-button" href="/">Back to home</a></div>', $band, 'a text button inside the band (Book.jsx:175 copy)' );
		foreach ( array( 'redFurSofa' => 'portrait', 'burgundyLounge' => 'landscape', 'graduate' => 'square' ) as $key => $style ) {
			$id = $this->photos[ $key ];
			$this->assertStringContainsString( '<!-- wp:image {"id":' . $id . ',"sizeSlug":"large","linkDestination":"none","className":"is-style-' . $style . '"} -->', $content );
			$this->assertStringContainsString( '<figure class="wp-block-image size-large is-style-' . $style . '"><img src="', $content );
		}
	}

	/** @return array<string, array{0: string, 1: list<string>, 2: list<string>}> slug => [markup needles, rendered needles] */
	public static function sectionPages(): array {
		return array(
			// Home.jsx:55-78.
			'statement'        => array(
				'statement',
				array( 'Who we are', '"anchor":"statement-title","className":"fo-statement"', 'iShot Concept captures emotion, identity and legacy', '<p><a class="fo-btn fo-btn--text" href="/about/">Read our story</a></p>', 'is-style-strip', '<!-- wp:pattern {"slug":"ishot-concept/stats"} /-->' ),
				array( 'aria-labelledby="statement-title"', 'lucide-arrow-right', 'ish-strip', 'fo-stats ish-stats', '--n:2' ),
			),
			// Home.jsx:142-150.
			'why-us'           => array(
				'why-us',
				array( 'The iShot promise', 'Why clients choose us', 'Creative storytelling', 'is-style-portrait', 'ish-reveal' ),
				array( 'aria-labelledby="why-title"', 'fo-img ish-r-portrait', 'fo-features ish-plain' ),
			),
			// Services.jsx:49-56: the section-heading and feature-list patterns' own (process) copy.
			'process'          => array(
				'process',
				array( 'fo-section fo-mist', 'fo-container fo-container--content', '<!-- wp:pattern {"slug":"ishot-concept/feature-list"} /-->' ),
				array( 'aria-labelledby="process-title"', 'Our process', 'Signature editing and fast, polished final delivery.' ),
			),
			// ui.jsx:76-98 with CtaBand's defaults (Home).
			'cta-band'         => array(
				'cta-band',
				array( '<!-- wp:pattern {"slug":"ishot-concept/cta-band"} /-->' ),
				array( 'aria-labelledby="cta-title"', 'class="lead"', 'Book a session' ),
			),
			// About.jsx:56: title "Ready to tell your story?", text "".
			'cta-band-no-text' => array(
				'cta-band-no-text',
				array( 'Ready to tell your story?', '<p class="lead"></p>', 'Ready when you are' ),
				array( 'aria-labelledby="cta-title"', 'fo-cta' ),
			),
			// Home.jsx:157.
			'marquee'          => array( 'marquee', array( '<!-- wp:ishot/marquee /-->' ), array() ),
			// Contact.jsx:193-218: the list in the first ish-split column, the second column empty.
			'contact-list'     => array(
				'contact-list',
				array( 'fo-container fo-container--content ish-split ish-split--top', 'ish-stack ish-stack--lg', '<!-- wp:ishot/contact-details {"variant":"contact"} /-->' ),
				array(),
			),
		);
	}

	/** @dataProvider sectionPages */
	public function test_task_2_1c_section_pages_rebuild_the_prototype_sections( string $slug, array $markup, array $rendered ): void {
		self::exec( 'development', true, self::LOCAL );
		$page = self::page( ComponentFixtures::PARENT . '/' . $slug );
		$this->assertNotNull( $page, "{$slug} page created" );
		$this->assertStringNotContainsString( '{{', $page->post_content, 'every token resolved' );
		$this->assertStringNotContainsString( 'wp:html', $page->post_content );
		foreach ( $markup as $needle ) {
			$this->assertStringContainsString( $needle, $page->post_content );
		}
		if ( 'statement' === $slug ) {
			// Task 3.2 (Q-3 b): the stats are live counts and a count of 0 prints no stat, so the dev site's data is
			// stood in for: one portfolio category and one approved published service (both figures non-zero).
			wp_insert_term( 'Portraits', 'ishot_category', array( 'slug' => 'portraits' ) );
			$service = self::factory()->post->create(
				array(
					'post_type'   => 'ishot_service',
					'post_status' => 'publish',
					'post_title'  => 'A service',
				)
			);
			update_post_meta( $service, 'content_status', 'approved' );
		}
		$html = do_blocks( $page->post_content );
		foreach ( $rendered as $needle ) {
			$this->assertStringContainsString( $needle, $html );
		}
	}

	/** Block markup with the whitespace between tags removed and the given parts replaced by a token. */
	private static function comparable( string $markup, array $replace = array() ): string {
		foreach ( $replace as $pattern => $token ) {
			$markup = (string) preg_replace( $pattern, $token, $markup );
		}
		return trim( (string) preg_replace( '/>\s+</', '><', $markup ) );
	}

	private static function patternContent( string $slug ): string {
		$pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( 'ishot-concept/' . $slug );
		self::assertIsArray( $pattern, "the theme's {$slug} pattern is registered" );
		return $pattern['content'];
	}

	/**
	 * Fix round 1, quality M7(a): the why-us fixture repeats the pattern inline (for the prototype photo). It must stay
	 * the pattern's markup, apart from the photo and the editing lock, so a later pattern edit reaches the gate.
	 */
	public function test_the_why_us_fixture_is_the_why_us_pattern_with_the_prototype_photo(): void {
		$image = array(
			'#<!-- wp:image .*?<!-- /wp:image -->#s' => '{{PHOTO}}',
			'#\{\{image:redFurSofa\|portrait\}\}#'   => '{{PHOTO}}',
			'#"templateLock":"contentOnly",#'          => '',
		);
		$this->assertSame( self::comparable( self::patternContent( 'why-us' ), $image ), self::comparable( ComponentFixtures::PAGES['why-us'], $image ) );
	}

	/**
	 * Fix round 1, spec I1: the process section (Services.jsx:49-56) has no heading action, so its fixture holds the
	 * section-heading pattern with the shipped link deleted, as an owner would, inline (a pattern reference cannot be
	 * edited). It must stay the pattern's markup apart from that.
	 */
	public function test_the_process_fixture_holds_the_section_heading_pattern_with_its_link_deleted(): void {
		$cleared = self::comparable( (string) preg_replace( '#<p><a class="fo-btn fo-btn--text" href="/portfolio/">View all</a></p>#', '<p></p>', self::patternContent( 'section-heading' ) ) );
		$this->assertStringContainsString( 'View all', self::patternContent( 'section-heading' ), 'the pattern ships the link' );
		$this->assertStringContainsString( $cleared, self::comparable( ComponentFixtures::PAGES['process'] ) );
		self::exec( 'development', true, self::LOCAL );
		$html = do_blocks( self::page( ComponentFixtures::PARENT . '/process' )->post_content );
		$this->assertStringNotContainsString( 'ish-actions', $html, 'no action row' );
		$this->assertStringNotContainsString( 'View all', $html );
	}

	public function test_the_why_us_photo_is_the_prototype_portrait_by_importer_key(): void {
		self::exec( 'development', true, self::LOCAL );
		$content = self::page( ComponentFixtures::PARENT . '/why-us' )->post_content;
		$this->assertStringContainsString( '<!-- wp:image {"id":' . $this->photos['redFurSofa'] . ',"sizeSlug":"large","linkDestination":"none","className":"is-style-portrait"} -->', $content, 'Home.jsx:148' );
	}

	/** Task 2.2: Creative.jsx:16-42, the static hero with the Creative copy and the gownStair photo (by importer key). */
	public function test_the_hero_static_page_is_the_static_hero_with_the_creative_copy_and_photo(): void {
		$this->assertContains( 'gownStair', ComponentFixtures::photoKeys() );
		self::exec( 'development', true, self::LOCAL );
		$page = self::page( ComponentFixtures::PARENT . '/hero-static' );
		$this->assertNotNull( $page );
		$this->assertStringNotContainsString( '{{', $page->post_content, 'every token resolved' );
		$blocks = array_values( array_filter( parse_blocks( $page->post_content ), static fn( $b ) => null !== $b['blockName'] ) );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'ishot/hero-slideshow', $blocks[0]['blockName'] );
		$this->assertSame(
			array(
				'variant'    => 'static',
				'slides'     => array( $this->photos['gownStair'] ),
				'eyebrow'    => 'Creative direction',
				'titleLines' => array( 'Ideas, directed into images' ),
				'tagline'    => 'From mood and styling to set and story, we direct the whole creative so every frame is intentional.',
				'primary'    => array(
					'text' => 'Start a concept',
					'url'  => '/book/?service=s4',
				),
			),
			$blocks[0]['attrs']
		);
		$html = do_blocks( $page->post_content );
		$this->assertStringContainsString( '<h1 class="ish-display-xl">Ideas, directed into images</h1>', $html );
		$this->assertStringContainsString( 'class="ish-cover"', $html );
		$this->assertStringNotContainsString( 'aria-roledescription', $html );
	}

	/**
	 * Task 2.3a, Home.jsx:119-139: the recent-work fixture holds the section-heading pattern inline with the recent-work
	 * copy and anchor, the pattern's link edited to the prototype's "Full portfolio", and the Instagram text button bound
	 * to `ishot/studio` added beside it. Apart from that it must stay the pattern's markup, so a pattern edit reaches the gate.
	 */
	public function test_the_recent_work_fixture_holds_the_section_heading_pattern_with_the_prototype_actions(): void {
		$button   = '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button {"className":"is-style-text","linkTarget":"_blank","rel":"noreferrer noopener","metadata":{"bindings":{"url":{"source":"ishot/studio","args":{"key":"instagram_url"}}}}} --><div class="wp-block-button is-style-text"><a class="wp-block-button__link wp-element-button" target="_blank" rel="noreferrer noopener">Instagram</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
		$expected = strtr(
			self::comparable( self::patternContent( 'section-heading' ) ),
			array(
				'<p class="fo-eyebrow">How we work</p>'                                => '<p class="fo-eyebrow">Recent work</p>',
				'"anchor":"process-title"'                                             => '"anchor":"recent-title"',
				'id="process-title">Our process</h2>'                                  => 'id="recent-title">Selected frames</h2>',
				// The prototype passes recent work's two links in its own div.ish-actions (Home.jsx:124-136), so the
				// fixture wraps the pattern's action paragraph and the button in that row (Task 2.4a fix round 2).
				'<!-- wp:paragraph {"placeholder":"Link (optional)"} --><p><a class="fo-btn fo-btn--text" href="/portfolio/">View all</a></p><!-- /wp:paragraph -->' => '<!-- wp:group {"className":"ish-actions","layout":{"type":"default"}} --><div class="wp-block-group ish-actions"><!-- wp:paragraph {"placeholder":"Link (optional)"} --><p><a class="fo-btn fo-btn--text" href="/portfolio/">Full portfolio</a></p><!-- /wp:paragraph -->' . $button . '</div><!-- /wp:group -->',
			)
		);
		$this->assertStringContainsString( 'Selected frames', $expected, 'every replacement applied' );
		$this->assertStringContainsString( 'Full portfolio', $expected );
		$fixture = self::comparable( ComponentFixtures::PAGES['recent-work'] );
		$this->assertStringContainsString( $expected, $fixture );
		$this->assertStringStartsWith( '<!-- wp:group {"tagName":"section","className":"fo-section fo-mist","layout":{"type":"default"}} -->', $fixture, 'Home.jsx:121: a mist section' );
		$this->assertStringContainsString( '<!-- wp:ishot/project-gallery {"mode":"recent"} /-->', $fixture );
	}

	/** Task 2.3a: the recent-work page renders its labelled section, the heading's portfolio link and, with no studio Instagram set, no Instagram link. */
	public function test_the_recent_work_page_leaves_the_instagram_link_out_without_an_address(): void {
		delete_option( \IShot\Booking\Settings::OPTION );
		self::exec( 'development', true, self::LOCAL );
		$html = do_blocks( self::page( ComponentFixtures::PARENT . '/recent-work' )->post_content );
		$this->assertStringContainsString( 'aria-labelledby="recent-title"', $html );
		$this->assertStringContainsString( 'Full portfolio', $html );
		$this->assertStringNotContainsString( 'Instagram', $html, 'never a dead link' );
		\IShot\Booking\Settings::update( array( 'studio_instagram_url' => 'https://www.instagram.com/ishot_concept/' ) );
		$html = do_blocks( self::page( ComponentFixtures::PARENT . '/recent-work' )->post_content );
		$this->assertStringContainsString( 'href="https://www.instagram.com/ishot_concept/"', $html );
		$this->assertStringContainsString( '<span class="fo-sr"> (opens in a new tab)</span>', $html );
	}

	/** Task 2.3a, Portfolio.jsx:29-64: all work and the portraits (and, Task 2.3b, studio) category, each a section around the gallery in `portfolio` mode. */
	public function test_the_portfolio_pages_hold_the_gallery_in_portfolio_mode(): void {
		self::exec( 'development', true, self::LOCAL );
		foreach ( array(
			'portfolio'           => '{"mode":"portfolio"}',
			'portfolio-portraits' => '{"mode":"portfolio","category":"portraits"}',
			// Task 2.3b: the studio category has one photo, for the single-photo lightbox (previous and next disabled).
			'portfolio-studio'    => '{"mode":"portfolio","category":"studio"}',
		) as $slug => $attributes ) {
			$page = self::page( ComponentFixtures::PARENT . '/' . $slug );
			$this->assertNotNull( $page, $slug );
			$blocks = array_values( array_filter( parse_blocks( $page->post_content ), static fn( $b ) => null !== $b['blockName'] ) );
			$this->assertSame( 'core/group', $blocks[0]['blockName'] );
			$this->assertSame( 'section', $blocks[0]['attrs']['tagName'] );
			$this->assertSame( 'fo-container', $blocks[0]['innerBlocks'][0]['attrs']['className'] );
			$this->assertSame( 'ishot/project-gallery', $blocks[0]['innerBlocks'][0]['innerBlocks'][0]['blockName'] );
			$this->assertStringContainsString( '<!-- wp:ishot/project-gallery ' . $attributes . ' /-->', $page->post_content );
			// Each fixture page renders alone in production; here both render in one request, so the theme's per-request
			// heading ids (inc/headings.php) are forgotten first, or the second page would print gallery-title-2 (r0 I1).
			wp_cache_delete( ISHOT_THEME_HEADING_IDS_KEY, ISHOT_THEME_HEADING_IDS_GROUP );
			$html = do_blocks( $page->post_content );
			$this->assertStringContainsString( 'aria-labelledby="gallery-title"', $html, "{$slug}: the section is named by the gallery's title" );
			$this->assertStringContainsString( '<h2 id="gallery-title" class="fo-sr">', $html );
			$this->assertStringContainsString( 'aria-label="Filter by category"', $html );
		}
	}

	/** Task 2.4a: the services fixtures name the six imported services (s1–s6) by importer key. */
	public function test_the_service_keys_are_the_six_imported_services(): void {
		$this->assertSame( array( 's1', 's2', 's3', 's4', 's5', 's6' ), ComponentFixtures::serviceKeys() );
	}

	/**
	 * Task 2.4a, Home.jsx:81-95: a band section, the section-heading pattern inline with the services copy and anchor and
	 * its link edited to the prototype's primary "Book now" (/book/), then the tiles of s1–s4 by importer key.
	 */
	public function test_the_services_band_fixture_holds_the_section_heading_pattern_and_the_tiles_of_s1_to_s4(): void {
		$expected = strtr(
			self::comparable( self::patternContent( 'section-heading' ) ),
			array(
				'<p class="fo-eyebrow">How we work</p>'                    => '<p class="fo-eyebrow">What we do</p>',
				'"anchor":"process-title"'                                 => '"anchor":"services-title"',
				'id="process-title">Our process</h2>'                      => 'id="services-title">Our services</h2>',
				'<a class="fo-btn fo-btn--text" href="/portfolio/">View all</a>' => '<a class="fo-btn fo-btn--primary" href="/book/">Book now</a>',
			)
		);
		$this->assertStringContainsString( 'Book now', $expected, 'every replacement applied' );
		$fixture = self::comparable( ComponentFixtures::PAGES['services-band'] );
		$this->assertStringContainsString( $expected, $fixture );
		$this->assertStringStartsWith( '<!-- wp:group {"tagName":"section","className":"fo-section fo-band","layout":{"type":"default"}} -->', $fixture );

		self::exec( 'development', true, self::LOCAL );
		$page = self::page( ComponentFixtures::PARENT . '/services-band' );
		$this->assertNotNull( $page );
		$this->assertStringNotContainsString( '{{', $page->post_content );
		$ids = array_map( fn( $k ) => $this->services[ $k ], array( 's1', 's2', 's3', 's4' ) );
		$this->assertStringContainsString( '<!-- wp:ishot/service-tiles {"ids":[' . implode( ',', $ids ) . ']} /-->', $page->post_content );
		$html = do_blocks( $page->post_content );
		$this->assertStringContainsString( 'aria-labelledby="services-title"', $html );
		$this->assertSame( 4, substr_count( $html, 'class="fo-tile"' ) );
		$this->assertStringNotContainsString( 'ish-actions', $html, 'a single action sits in the heading row, as in the prototype' );
		$this->assertMatchesRegularExpression( '#<div class="[^"]*fo-heading__row[^"]*">.*</div>\s*<p><a class="fo-btn fo-btn--primary" href="/book/">Book now</a></p>#s', $html );
	}

	/** Task 2.4a, Services.jsx:21-47: the content container with the screen-reader title and the list of s1–s6. */
	public function test_the_service_details_fixture_holds_the_sr_title_and_the_list_of_s1_to_s6(): void {
		self::exec( 'development', true, self::LOCAL );
		$page = self::page( ComponentFixtures::PARENT . '/service-details' );
		$this->assertNotNull( $page );
		$this->assertStringContainsString( '<div class="wp-block-group fo-container fo-container--content">', $page->post_content );
		$this->assertStringContainsString( '<h2 class="wp-block-heading fo-sr" id="details-title">Service details</h2>', $page->post_content );
		$this->assertStringContainsString( '<!-- wp:ishot/service-list {"ids":[' . implode( ',', $this->services ) . ']} /-->', $page->post_content );
		$html = do_blocks( $page->post_content );
		$this->assertStringContainsString( 'aria-labelledby="details-title"', $html );
		$this->assertSame( 6, substr_count( $html, '<article ' ) );
	}

	/** Task 2.4a, Home.jsx:98-116: the section-heading pattern with the portfolio copy and its own "View all", then the four featured cards. */
	public function test_the_explore_work_fixture_holds_the_section_heading_pattern_and_the_featured_cards(): void {
		$expected = strtr(
			self::comparable( self::patternContent( 'section-heading' ) ),
			array(
				'<p class="fo-eyebrow">How we work</p>' => '<p class="fo-eyebrow">Portfolio</p>',
				'"anchor":"process-title"'              => '"anchor":"categories-title"',
				'id="process-title">Our process</h2>'   => 'id="categories-title">Explore the work</h2>',
			)
		);
		$fixture = self::comparable( ComponentFixtures::PAGES['explore-work'] );
		$this->assertStringContainsString( $expected, $fixture );
		$this->assertStringStartsWith( '<!-- wp:group {"tagName":"section","className":"fo-section","layout":{"type":"default"}} -->', $fixture );
		$this->assertStringContainsString( '<!-- wp:ishot/category-cards {"slugs":["portraits","creative","studio","outdoor"]} /-->', $fixture );
		self::exec( 'development', true, self::LOCAL );
		$html = do_blocks( self::page( ComponentFixtures::PARENT . '/explore-work' )->post_content );
		$this->assertStringContainsString( 'aria-labelledby="categories-title"', $html );
		$this->assertStringContainsString( 'View all', $html );
		$this->assertStringNotContainsString( 'ish-actions', $html, 'a single action sits in the heading row, as in the prototype' );
	}

	/** Task 2.4a: the run publishes the imported services (dev only) and remove() puts each back to the status it had. */
	public function test_the_imported_services_are_published_for_the_fixtures_and_remove_restores_their_status(): void {
		$this->assertTrue( \IShot\Booking\Content\ContentTypes::placeholderPublishAllowedOn( wp_get_environment_type() ), 'precondition: the wp-env tests site is a local site, where placeholders may be published' );
		wp_update_post( array( 'ID' => $this->services['s3'], 'post_status' => 'pending' ) );
		wp_update_post( array( 'ID' => $this->services['s5'], 'post_status' => 'publish' ) );
		$before_meta = array_map( static fn( $id ) => array( get_post_meta( $id, 'content_status', true ), get_post_meta( $id, Importer::KEY_META, true ) ), $this->services );

		$result = self::exec( 'development', true, self::LOCAL );
		$this->assertTrue( $result['ok'] );
		$this->assertSame( array( 's1', 's2', 's3', 's4', 's6' ), $result['published'], 's5 was already published' );
		foreach ( $this->services as $key => $id ) {
			$this->assertSame( 'publish', get_post_status( $id ), $key );
		}
		$this->assertSame( 'draft', get_post_meta( $this->services['s1'], ComponentFixtures::SERVICE_STATUS, true ) );
		$this->assertSame( 'pending', get_post_meta( $this->services['s3'], ComponentFixtures::SERVICE_STATUS, true ) );
		$this->assertSame( '', get_post_meta( $this->services['s5'], ComponentFixtures::SERVICE_STATUS, true ), 'nothing recorded for a service it did not change' );

		$again = self::exec( 'development', true, self::LOCAL );
		$this->assertSame( array(), $again['published'], 'a second run changes nothing' );
		$this->assertSame( 'draft', get_post_meta( $this->services['s1'], ComponentFixtures::SERVICE_STATUS, true ), 'the first status is kept' );

		$removed = self::execRemove( 'development', true, self::LOCAL );
		$this->assertTrue( $removed['ok'] );
		$this->assertSame( array( 's1', 's2', 's3', 's4', 's6' ), $removed['restored'] );
		foreach ( array( 's1' => 'draft', 's2' => 'draft', 's3' => 'pending', 's4' => 'draft', 's5' => 'publish', 's6' => 'draft' ) as $key => $status ) {
			$this->assertSame( $status, get_post_status( $this->services[ $key ] ), $key );
			$this->assertSame( '', get_post_meta( $this->services[ $key ], ComponentFixtures::SERVICE_STATUS, true ), $key );
		}
		$after_meta = array_map( static fn( $id ) => array( get_post_meta( $id, 'content_status', true ), get_post_meta( $id, Importer::KEY_META, true ) ), $this->services );
		$this->assertSame( $before_meta, $after_meta, 'the services keep their content status and import key' );
		$this->assertSame( array(), self::execRemove( 'development', true, self::LOCAL )['restored'], 'idempotent' );
	}

	/**
	 * Task 3.2 (coordinator ruling): while the fixtures are on, any other published service (an owner's or a dev
	 * booking service, e.g. "Portrait session") is set to draft so Services::published() starts with s1 to s6 as in
	 * the prototype; remove() puts each back to its exact earlier status and lists it. Unpublished ones are not touched.
	 */
	public function test_other_published_services_are_parked_for_the_fixtures_and_restored_on_remove(): void {
		$make = static function ( string $slug, string $status, int $order ): int {
			return self::factory()->post->create(
				array(
					'post_type'   => 'ishot_service',
					'post_status' => $status,
					'post_name'   => $slug,
					'post_title'  => ucfirst( $slug ),
					'menu_order'  => $order,
				)
			);
		};
		$owner   = $make( 'portrait-session', 'publish', 0 );
		update_post_meta( $owner, 'content_status', Fields::PLACEHOLDER );
		$second  = $make( 'owner-approved', 'publish', 9 );
		update_post_meta( $second, 'content_status', 'approved' );
		$draft   = $make( 'owner-draft', 'draft', 10 );
		$pending = $make( 'owner-pending', 'pending', 11 );
		$before  = array_map( static fn( $id ) => get_post_meta( $id ), array( $owner, $second, $draft, $pending ) );

		$result = self::exec( 'development', true, self::LOCAL );
		$this->assertTrue( $result['ok'] );
		$this->assertSame( array( 'portrait-session', 'owner-approved' ), $result['parked'] );
		$this->assertSame( 'draft', get_post_status( $owner ) );
		$this->assertSame( 'draft', get_post_status( $second ) );
		$this->assertSame( 'publish', get_post_meta( $owner, ComponentFixtures::PARKED_STATUS, true ) );
		$this->assertSame( 'draft', get_post_status( $draft ), 'an unpublished service is not touched' );
		$this->assertSame( '', get_post_meta( $draft, ComponentFixtures::PARKED_STATUS, true ) );
		$this->assertSame( 'pending', get_post_status( $pending ) );
		foreach ( $this->services as $key => $id ) {
			$this->assertSame( 'publish', get_post_status( $id ), "{$key}: the fixtures' own services are never parked" );
			$this->assertSame( '', get_post_meta( $id, ComponentFixtures::PARKED_STATUS, true ), $key );
		}
		$this->assertSame( array( 's1', 's2', 's3', 's4', 's5', 's6' ), array_map( static fn( $p ) => substr( (string) get_post_meta( $p['id'], Importer::KEY_META, true ), strlen( 'service:' ) ), \IShot\Blocks\Services::published( array(), 0 ) ), 'the published list is the six imported services, in order' );

		$again = self::exec( 'development', true, self::LOCAL );
		$this->assertSame( array(), $again['parked'], 'a second run parks nothing more' );
		$this->assertSame( 'publish', get_post_meta( $owner, ComponentFixtures::PARKED_STATUS, true ), 'the first status is kept' );

		$removed = self::execRemove( 'development', true, self::LOCAL );
		$this->assertTrue( $removed['ok'] );
		$this->assertSame( array( 'portrait-session', 'owner-approved' ), $removed['unparked'] );
		$this->assertSame( 'publish', get_post_status( $owner ) );
		$this->assertSame( 'publish', get_post_status( $second ) );
		$this->assertSame( 'draft', get_post_status( $draft ) );
		$this->assertSame( 'pending', get_post_status( $pending ) );
		$this->assertSame( $before, array_map( static fn( $id ) => get_post_meta( $id ), array( $owner, $second, $draft, $pending ) ), 'the owner services keep every field, and no record is left' );
		$this->assertSame( array(), self::execRemove( 'development', true, self::LOCAL )['unparked'], 'idempotent' );
	}

	/**
	 * Review 3.2 r0 I-2: when the placeholder publish guard refuses to put a parked placeholder service back to publish,
	 * remove() does not report it as restored: it lists it as refused and keeps its record, so a later remove where
	 * publishing is allowed still restores it.
	 */
	public function test_a_refused_unpark_is_reported_and_keeps_its_record(): void {
		$owner = self::factory()->post->create( array( 'post_type' => 'ishot_service', 'post_status' => 'publish', 'post_name' => 'portrait-session' ) );
		update_post_meta( $owner, 'content_status', Fields::PLACEHOLDER );
		$this->assertSame( array( 'portrait-session' ), self::exec( 'development', true, self::LOCAL )['parked'] );

		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
		$removed = self::execRemove( 'development', true, self::LOCAL );
		remove_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
		$this->assertSame( array(), $removed['unparked'] );
		$this->assertSame( array( 'portrait-session' ), $removed['unpark_refused'] );
		$this->assertSame( 'draft', get_post_status( $owner ) );
		$this->assertSame( 'publish', get_post_meta( $owner, ComponentFixtures::PARKED_STATUS, true ), 'kept for a later remove' );

		$again = self::execRemove( 'development', true, self::LOCAL );
		$this->assertSame( array( 'portrait-session' ), $again['unparked'] );
		$this->assertSame( array(), $again['unpark_refused'] );
		$this->assertSame( 'publish', get_post_status( $owner ) );
		$this->assertSame( '', get_post_meta( $owner, ComponentFixtures::PARKED_STATUS, true ) );
	}

	/** @dataProvider singleFailures */
	public function test_each_guard_alone_blocks_parking_other_services( string $env, mixed $opt_in, string $home ): void {
		$owner = self::factory()->post->create( array( 'post_type' => 'ishot_service', 'post_status' => 'publish', 'post_name' => 'owner-service' ) );
		self::exec( $env, $opt_in, $home );
		$this->assertSame( 'publish', get_post_status( $owner ) );
	}

	/**
	 * Task 2.4a: the placeholder publish guard (iShot Booking ContentTypes::enforceApproval) still has the last word. Where
	 * it refuses placeholders (a staging or production site, simulated by its filter), the services stay drafts, the run
	 * reports none published and no status record is left behind.
	 */
	public function test_the_placeholder_publish_guard_wins_over_the_fixtures(): void {
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
		$result = self::exec( 'development', true, self::LOCAL );
		remove_all_filters( 'ishot_booking_allow_placeholder_publish' );
		$this->assertTrue( $result['ok'] );
		$this->assertSame( array(), $result['published'] );
		foreach ( $this->services as $key => $id ) {
			$this->assertSame( 'draft', get_post_status( $id ), $key );
			$this->assertSame( '', get_post_meta( $id, ComponentFixtures::SERVICE_STATUS, true ), $key );
		}
	}

	/** @dataProvider singleFailures */
	public function test_each_guard_alone_blocks_publishing_the_services( string $env, mixed $opt_in, string $home ): void {
		self::exec( $env, $opt_in, $home );
		foreach ( $this->services as $key => $id ) {
			$this->assertSame( 'draft', get_post_status( $id ), $key );
		}
	}

	/** @dataProvider singleFailures */
	public function test_each_guard_alone_blocks_restoring_the_services( string $env, mixed $opt_in, string $home ): void {
		self::exec( 'development', true, self::LOCAL );
		$result = self::execRemove( $env, $opt_in, $home );
		$this->assertFalse( $result['ok'] );
		foreach ( $this->services as $key => $id ) {
			$this->assertSame( 'publish', get_post_status( $id ), $key );
		}
	}

	/** A trashed earlier import of a service never wins over the live re-import (review 2.4a r0, quality M6c). */
	public function test_a_trashed_import_is_not_used_for_a_service_fixture(): void {
		wp_trash_post( $this->services['s1'] );
		$live = self::factory()->post->create(
			array(
				'post_type'   => 'ishot_service',
				'post_status' => 'draft',
				'post_title'  => 'Service s1 again',
			)
		);
		update_post_meta( $live, Importer::KEY_META, 'service:s1' );
		update_post_meta( $live, 'content_status', Fields::PLACEHOLDER );
		self::exec( 'development', true, self::LOCAL );
		$page = self::page( ComponentFixtures::PARENT . '/services-band' );
		$this->assertNotNull( $page );
		$this->assertStringContainsString( '{"ids":[' . $live . ',', $page->post_content );
		$this->assertSame( 'trash', get_post_status( $this->services['s1'] ), 'the trashed one is left alone' );
		$this->assertSame( 'publish', get_post_status( $live ) );
	}

	public function test_a_missing_service_skips_its_pages_with_the_reason(): void {
		delete_post_meta( $this->services['s5'], Importer::KEY_META );
		$result = self::exec( 'development', true, self::LOCAL );
		$this->assertContains( 'service-details (service:s5 not imported; run npm run wp:import)', $result['skipped'] );
		$this->assertContains( 'services-band', $result['created'], 's5 is not one of its tiles' );
		$this->assertNull( self::page( ComponentFixtures::PARENT . '/service-details' ) );
	}

	public function test_a_missing_hero_photo_skips_the_hero_static_page(): void {
		delete_post_meta( $this->photos['gownStair'], Importer::KEY_META );
		$result = self::exec( 'development', true, self::LOCAL );
		$this->assertContains( 'hero-static (photo:gownStair not imported; run npm run wp:import)', $result['skipped'] );
	}

	public function test_a_second_run_creates_nothing_and_changes_nothing(): void {
		self::exec( 'development', true, self::LOCAL );
		$before = self::snapshot();
		$result = self::exec( 'development', true, self::LOCAL );

		$this->assertTrue( $result['ok'] );
		$this->assertSame( array(), $result['created'] );
		$this->assertSame( array_merge( array( ComponentFixtures::PARENT ), array_keys( ComponentFixtures::PAGES ) ), $result['skipped'] );
		$this->assertSame( $before, self::snapshot() );
	}

	public function test_owner_content_with_the_parent_slug_is_left_alone_and_nothing_is_created_under_it(): void {
		$owner = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => ComponentFixtures::PARENT,
				'post_status'  => 'draft',
				'post_content' => 'The owner\'s own page.',
			)
		);
		$before = self::snapshot();
		$result = self::exec( 'development', true, self::LOCAL );

		$this->assertTrue( $result['ok'] );
		$this->assertSame( array(), $result['created'] );
		$this->assertContains( ComponentFixtures::PARENT, $result['skipped'] );
		$this->assertSame( $before, self::snapshot() );
		$this->assertSame( '', get_post_meta( $owner, ComponentFixtures::MARKER, true ) );
	}

	public function test_owner_content_with_a_component_slug_under_the_parent_is_left_alone(): void {
		self::exec( 'development', true, self::LOCAL );
		$strip = self::page( ComponentFixtures::PARENT . '/strip' );
		wp_delete_post( $strip->ID, true );
		$owner = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'strip',
				'post_parent'  => self::page( ComponentFixtures::PARENT )->ID,
				'post_status'  => 'publish',
				'post_content' => 'Owner text.',
			)
		);
		$result = self::exec( 'development', true, self::LOCAL );

		$this->assertContains( 'strip', $result['skipped'] );
		$this->assertNotContains( 'strip', $result['created'] );
		$this->assertSame( 'Owner text.', get_post( $owner )->post_content );
		$this->assertSame( '', get_post_meta( $owner, ComponentFixtures::MARKER, true ) );
	}

	public function test_a_missing_photo_skips_that_page_with_the_reason_and_creates_the_rest(): void {
		delete_post_meta( $this->photos['graduate'], Importer::KEY_META );
		$result = self::exec( 'development', true, self::LOCAL );

		$this->assertTrue( $result['ok'] );
		$this->assertNotContains( 'strip', $result['created'] );
		$this->assertContains( 'strip (photo:graduate not imported; run npm run wp:import)', $result['skipped'] );
		$this->assertNull( self::page( ComponentFixtures::PARENT . '/strip' ) );
	}

	public function test_remove_deletes_only_marked_items(): void {
		self::exec( 'development', true, self::LOCAL );
		$parent = self::page( ComponentFixtures::PARENT );
		$elsewhere = self::factory()->post->create( array( 'post_type' => 'page', 'post_name' => 'about' ) );

		$result = self::execRemove( 'development', true, self::LOCAL );

		$this->assertTrue( $result['ok'] );
		$this->assertEqualsCanonicalizing( array_merge( array( ComponentFixtures::PARENT ), array_keys( ComponentFixtures::PAGES ) ), $result['removed'] );
		foreach ( array_keys( ComponentFixtures::PAGES ) as $slug ) {
			$this->assertNull( self::page( ComponentFixtures::PARENT . '/' . $slug ), $slug );
		}
		$this->assertNull( get_post( $parent->ID ) );
		$this->assertSame( array(), $result['kept'] );
		$this->assertNotNull( get_post( $elsewhere ) );
		$this->assertSame( array(), self::execRemove( 'development', true, self::LOCAL )['removed'], 'idempotent' );
	}

	/** @return array<string, array{0: string}> every status an owner child may have */
	public static function owner_child_statuses(): array {
		return array(
			'publish' => array( 'publish' ),
			'draft'   => array( 'draft' ),
			'private' => array( 'private' ),
			'trash'   => array( 'trash' ),
		);
	}

	/** @dataProvider owner_child_statuses */
	public function test_remove_keeps_the_parent_while_an_owner_child_exists_and_never_reparents_it( string $status ): void {
		self::exec( 'development', true, self::LOCAL );
		$parent = self::page( ComponentFixtures::PARENT );
		$owner_child = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_name'   => 'owner-notes',
				'post_parent' => $parent->ID,
				'post_status' => $status,
			)
		);
		$before = get_post( $owner_child );
		$path   = 'trash' === $status ? '' : wp_parse_url( get_permalink( $owner_child ), PHP_URL_PATH );

		$result = self::execRemove( 'development', true, self::LOCAL );

		$this->assertTrue( $result['ok'] );
		$this->assertEqualsCanonicalizing( array_keys( ComponentFixtures::PAGES ), $result['removed'] );
		$this->assertCount( 1, $result['kept'] );
		$this->assertStringContainsString( ComponentFixtures::PARENT, $result['kept'][0] );
		$this->assertStringContainsString( 'owner', $result['kept'][0] );
		$this->assertNotNull( get_post( $parent->ID ), 'the parent is kept' );
		$this->assertSame( '1', get_post_meta( $parent->ID, ComponentFixtures::MARKER, true ) );
		$after = get_post( $owner_child );
		$this->assertSame( $parent->ID, (int) $after->post_parent, 'the owner child is not reparented' );
		$this->assertSame( $before->post_name, $after->post_name );
		$this->assertSame( $status, $after->post_status );
		if ( '' !== $path ) {
			$this->assertSame( $path, wp_parse_url( get_permalink( $owner_child ), PHP_URL_PATH ), 'the owner permalink path is unchanged' );
		}

		$again = self::execRemove( 'development', true, self::LOCAL );
		$this->assertSame( array(), $again['removed'], 'idempotent' );
		$this->assertCount( 1, $again['kept'], 'still kept' );
		$this->assertSame( $parent->ID, (int) get_post( $owner_child )->post_parent );

		wp_delete_post( $owner_child, true );
		$last = self::execRemove( 'development', true, self::LOCAL );
		$this->assertSame( array( ComponentFixtures::PARENT ), $last['removed'], 'once the owner child is gone the parent goes' );
		$this->assertSame( array(), $last['kept'] );
	}

	public function test_a_child_that_cannot_be_created_is_reported_as_skipped_with_a_reason(): void {
		$block = static fn( bool $empty, array $postarr ): bool => 'strip' === ( $postarr['post_name'] ?? '' ) ? true : $empty;
		add_filter( 'wp_insert_post_empty_content', $block, 10, 2 );
		$result = self::exec( 'development', true, self::LOCAL );
		remove_filter( 'wp_insert_post_empty_content', $block, 10 );

		$this->assertNotContains( 'strip', $result['created'] );
		$this->assertContains( 'strip (could not be created)', $result['skipped'] );
		$this->assertNull( self::page( ComponentFixtures::PARENT . '/strip' ) );
	}

	public function test_a_trashed_fixture_parent_is_restored_before_children_are_created(): void {
		self::exec( 'development', true, self::LOCAL );
		$parent = self::page( ComponentFixtures::PARENT );
		wp_delete_post( self::page( ComponentFixtures::PARENT . '/strip' )->ID, true );
		wp_trash_post( $parent->ID );
		$this->assertSame( 'trash', get_post_status( $parent->ID ) );

		$result = self::exec( 'development', true, self::LOCAL );

		$this->assertSame( 'publish', get_post_status( $parent->ID ), 'our own parent is restored' );
		$this->assertContains( 'strip', $result['created'] );
		$this->assertSame( 'publish', self::page( ComponentFixtures::PARENT . '/strip' )->post_status );
	}

	public function test_a_trashed_owner_page_with_the_parent_slug_is_still_owner_content(): void {
		$owner = self::factory()->post->create( array( 'post_type' => 'page', 'post_name' => ComponentFixtures::PARENT, 'post_status' => 'publish' ) );
		wp_trash_post( $owner );
		$result = self::exec( 'development', true, self::LOCAL );

		$this->assertTrue( $result['ok'] );
		$this->assertSame( 'trash', get_post_status( $owner ), 'the owner page stays in the trash' );
		$this->assertSame( '', get_post_meta( $owner, ComponentFixtures::MARKER, true ) );
		$this->assertSame( ComponentFixtures::PARENT . '__trashed', get_post( $owner )->post_name );
	}

	/** @return array<string, array{list<string>, string, bool}> */
	public static function arguments(): array {
		return array(
			'none creates'        => array( array(), 'run', true ),
			'remove removes'      => array( array( 'remove' ), 'remove', true ),
			'--remove is refused' => array( array( '--remove' ), '', false ),
			'removed is refused'  => array( array( 'removed' ), '', false ),
			'extra is refused'    => array( array( 'remove', 'now' ), '', false ),
		);
	}

	/**
	 * @dataProvider arguments
	 * @param list<string> $args Positional arguments as wp eval-file passes them.
	 */
	public function test_only_no_argument_or_remove_is_accepted( array $args, string $command, bool $ok ): void {
		$parsed = ComponentFixtures::command( $args );
		$this->assertSame( $command, $parsed['command'] );
		$this->assertSame( $ok, '' === $parsed['error'] );
		if ( ! $ok ) {
			$this->assertStringContainsString( 'remove', $parsed['error'] );
		}
	}

	public function test_run_and_remove_read_the_guard_inputs_themselves(): void {
		// The tests site is not opted in (ISHOT_DEV_FIXTURES is defined in env.development only).
		$before = self::snapshot();
		$this->assertFalse( ComponentFixtures::run()['ok'] );
		$this->assertFalse( ComponentFixtures::remove()['ok'] );
		$this->assertSame( $before, self::snapshot() );
	}

	/** The fixture testimonials (Task 2.4b), any status, oldest first. @return list<\WP_Post> */
	private static function fixtureTestimonials(): array {
		return get_posts(
			array(
				'post_type'      => 'ishot_testimonial',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_key'       => ComponentFixtures::MARKER,
			)
		);
	}

	/**
	 * Task 2.4b (R-2-19): the testimonials page holds the block, and the run creates three marked testimonials with the
	 * prototype's own placeholder copy (sampleContent.js testimonialPlaceholders), published, with consent and approved,
	 * so the block's real path renders them. Nothing else of the prototype's placeholder state is reproduced.
	 */
	public function test_the_testimonials_fixture_holds_the_block_and_three_marked_testimonials_render_it(): void {
		$this->assertSame( '<!-- wp:ishot/testimonials /-->', ComponentFixtures::PAGES['testimonials'] );
		$result = self::exec( 'development', true, self::LOCAL );
		$this->assertTrue( $result['ok'] );
		$this->assertSame( array( 'fixture-testimonial-1', 'fixture-testimonial-2', 'fixture-testimonial-3' ), $result['testimonials'] );

		$posts = self::fixtureTestimonials();
		$this->assertCount( 3, $posts );
		foreach ( $posts as $i => $post ) {
			$this->assertSame( 'publish', $post->post_status );
			$this->assertSame( $i + 1, (int) $post->menu_order );
			$this->assertSame( "A client's own words about their session appear here, 15 to 40 words, once they agree to publication.", get_post_meta( $post->ID, 'quote', true ) );
			$this->assertSame( 'Client name', get_post_meta( $post->ID, 'client_name', true ) );
			$this->assertSame( 'Session type', get_post_meta( $post->ID, 'session_type', true ) );
			$this->assertTrue( (bool) get_post_meta( $post->ID, 'consent', true ) );
			$this->assertSame( Fields::APPROVED, get_post_meta( $post->ID, 'content_status', true ) );
			$this->assertSame( '1', get_post_meta( $post->ID, ComponentFixtures::MARKER, true ) );
		}

		$html = do_blocks( self::page( ComponentFixtures::PARENT . '/testimonials' )->post_content );
		$this->assertStringContainsString( 'aria-labelledby="testimonials-title"', $html );
		$this->assertSame( 3, substr_count( $html, '<figure class="fo-quote">' ) );
		$this->assertStringNotContainsString( 'ish-placeholder', $html );
	}

	public function test_a_second_run_creates_no_more_testimonials_and_remove_deletes_only_the_marked_ones(): void {
		$owner = self::factory()->post->create(
			array(
				'post_type'   => 'ishot_testimonial',
				'post_status' => 'draft',
				'post_title'  => 'An owner testimonial',
			)
		);
		self::exec( 'development', true, self::LOCAL );
		$this->assertSame( array(), self::exec( 'development', true, self::LOCAL )['testimonials'], 'a second run creates none' );
		$this->assertCount( 3, self::fixtureTestimonials() );

		wp_delete_post( self::fixtureTestimonials()[1]->ID, true );
		$this->assertSame( array( 'fixture-testimonial-2' ), self::exec( 'development', true, self::LOCAL )['testimonials'], 'a missing one is made again' );

		$removed = self::execRemove( 'development', true, self::LOCAL );
		$this->assertEqualsCanonicalizing( array( 'fixture-testimonial-1', 'fixture-testimonial-2', 'fixture-testimonial-3' ), $removed['testimonials'] );
		$this->assertSame( array(), self::fixtureTestimonials() );
		$this->assertNotNull( get_post( $owner ), 'an owner testimonial is never touched' );
		$this->assertSame( array(), self::execRemove( 'development', true, self::LOCAL )['testimonials'], 'idempotent' );
		$this->assertSame( '', trim( do_blocks( '<!-- wp:ishot/testimonials /-->' ) ), 'with no fixture testimonials the block shows nothing' );
	}

	/** Under an owner's page with the parent slug nothing is created at all, testimonials included. */
	public function test_no_testimonials_are_created_when_the_parent_slug_is_the_owners(): void {
		self::factory()->post->create( array( 'post_type' => 'page', 'post_name' => ComponentFixtures::PARENT, 'post_status' => 'publish' ) );
		$result = self::exec( 'development', true, self::LOCAL );
		$this->assertSame( array(), $result['testimonials'] );
		$this->assertSame( array(), self::fixtureTestimonials() );
	}

	/**
	 * Task 3.0a (D34 b): the founder page holds ishot/founder approved with the owner-supplied name, title and photo
	 * (data.js:40-45 `founder` at eafae59; the imported photo:founder) and an empty biography, so it shows the pending-biography
	 * state ("Placeholder biography."). No biography or other founder copy is written into the fixture.
	 */
	public function test_the_founder_fixture_is_the_pending_biography_state_with_the_imported_photo(): void {
		$this->assertSame( '<!-- wp:ishot/founder {"status":"approved","name":"Judah Darlington Lindah","title":"Founder","bio":"","photo":{{id:founder}}} /-->', ComponentFixtures::PAGES['founder'] );
		self::exec( 'development', true, self::LOCAL );
		$content = self::page( ComponentFixtures::PARENT . '/founder' )->post_content;
		$this->assertStringContainsString( '"photo":' . $this->photos['founder'] . '}', $content, 'photo:founder resolved to its attachment id' );
		$this->assertStringContainsString( '"bio":""', $content, 'no biography written' );
		$html = do_blocks( $content );
		$this->assertStringContainsString( '<h2 id="founder-title" class="ish-h3">Judah Darlington Lindah</h2>', $html );
		$this->assertStringContainsString( 'Placeholder biography.', $html );
		$this->assertStringNotContainsString( 'Placeholder profile.', $html );
		$this->assertStringNotContainsString( 'fo-img--ph', $html, 'the imported photo, not the placeholder frame' );
	}

	/**
	 * Task 2.5: the share page holds ishot/share-links in the Article body's container (Article.jsx:113-118:
	 * div.fo-section > div.fo-container.fo-container--text.ish-stack.ish-stack--lg), and the fixture page itself is the
	 * post it shares.
	 */
	public function test_the_share_fixture_holds_the_share_links_in_the_article_container(): void {
		$markup = ComponentFixtures::PAGES['share'];
		$this->assertStringContainsString( '<div class="wp-block-group fo-section"><!-- wp:group {"className":"fo-container fo-container--text ish-stack ish-stack--lg","layout":{"type":"default"}} -->', $markup );
		$this->assertStringContainsString( '<div class="wp-block-group fo-container fo-container--text ish-stack ish-stack--lg"><!-- wp:ishot/share-links /--></div>', $markup );
		self::exec( 'development', true, self::LOCAL );
		$page = self::page( ComponentFixtures::PARENT . '/share' );
		$this->go_to( get_permalink( $page ) ); // the block shares only on singular views (fix round 1, M-2)
		$parsed = parse_blocks( $page->post_content )[0];
		$html   = ( new \WP_Block( $parsed, array( 'postId' => $page->ID ) ) )->render();
		$this->assertStringContainsString( '<p class="fo-eyebrow">Share</p>', $html );
		$this->assertStringContainsString( rawurlencode( get_permalink( $page ) ), $html );
	}
}
