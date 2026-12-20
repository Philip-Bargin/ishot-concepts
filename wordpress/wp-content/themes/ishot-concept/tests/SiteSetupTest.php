<?php
/**
 * Task 3.1 (R-3-1): site setup. The ten menu pages, the front and posts page and the permalink structure, set once on
 * a fresh site and never over the owner's own content or settings.
 *
 * @package IShot\Theme
 */

use IShot\Booking\Catalog\ServiceCatalog;
use IShot\Booking\Content\ContentTypes;

/** ishot_theme_setup_pages() and ishot_theme_setup_site() (inc/setup.php). */
final class SiteSetupTest extends WP_UnitTestCase {

	private const SLUGS = array( 'home', 'about', 'services', 'portfolio', 'creative-direction', 'journal', 'contact', 'book', 'account', 'manage-booking' );

	private const JOURNAL = '/journal/%postname%/';

	/** @var list<string> Patterns a test registered, unregistered in tear_down(). */
	private array $patterns = array();

	public function set_up(): void {
		parent::set_up();
		// The test harness drops custom types between tests; the routes below need the plugin's.
		ServiceCatalog::register();
		ContentTypes::register();
		update_option( 'show_on_front', 'posts' );
		update_option( 'page_on_front', 0 );
		update_option( 'page_for_posts', 0 );
		$this->set_permalink_structure( '' );
	}

	/** @var array<string, array<string, mixed>> The theme's own registrations a test replaced, restored in tear_down() (Task 3.2: `home` exists). */
	private array $replaced = array();

	public function tear_down(): void {
		foreach ( $this->patterns as $name ) {
			unregister_block_pattern( $name );
		}
		foreach ( $this->replaced as $name => $pattern ) {
			register_block_pattern( $name, $pattern );
		}
		$this->patterns = array();
		$this->replaced = array();
		parent::tear_down();
	}

	private function registerPattern( string $name, string $content ): void {
		$registry = WP_Block_Patterns_Registry::get_instance();
		if ( ! in_array( $name, $this->patterns, true ) && $registry->is_registered( $name ) ) {
			$this->replaced[ $name ] = $registry->get_registered( $name );
			unregister_block_pattern( $name );
		}
		register_block_pattern(
			$name,
			array(
				'title'   => $name,
				'content' => $content,
			)
		);
		$this->patterns = array_values( array_unique( array_merge( $this->patterns, array( $name ) ) ) );
	}

	/** Takes the theme's own pattern away for this test (Task 3.3a: `about` and `services` exist; 3.3c: `contact`); restored in tear_down(). */
	private function withoutPattern( string $name ): void {
		$registry = WP_Block_Patterns_Registry::get_instance();
		if ( ! isset( $this->replaced[ $name ] ) && $registry->is_registered( $name ) ) {
			$this->replaced[ $name ] = $registry->get_registered( $name );
			unregister_block_pattern( $name );
		}
	}

	/** The page with that slug (any status, trash included, found by its desired slug), or null. */
	private static function page( string $slug ): ?WP_Post {
		$found = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => array_keys( get_post_stati() ),
				'posts_per_page'   => -1,
				'suppress_filters' => true,
				'orderby'          => 'ID',
				'order'            => 'ASC',
			)
		);
		foreach ( $found as $post ) {
			if ( $slug === $post->post_name || $slug === get_post_meta( $post->ID, '_wp_desired_post_slug', true ) ) {
				return $post;
			}
		}
		return null;
	}

	/** Pages (all statuses) with content, template and meta, plus the four settings setup may write. */
	private static function snapshot(): string {
		$posts = get_posts(
			array(
				'post_type'        => array( 'page', 'post' ),
				'post_status'      => array_keys( get_post_stati() ),
				'posts_per_page'   => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		return serialize(
			array(
				array_map( static fn( WP_Post $p ) => array( $p->ID, $p->post_name, $p->post_status, $p->post_title, $p->post_content, $p->post_modified_gmt, get_post_meta( $p->ID ) ), $posts ),
				get_option( 'show_on_front' ),
				(int) get_option( 'page_on_front' ),
				(int) get_option( 'page_for_posts' ),
				get_option( 'permalink_structure' ),
				get_option( 'rewrite_rules' ),
			)
		);
	}

	private static function patternContent( string $name ): string {
		if ( '' === $name ) {
			return '';
		}
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $name );
		return is_array( $pattern ) ? (string) $pattern['content'] : '';
	}

	public function test_the_pages_are_the_ten_menu_pages_in_menu_order_with_the_prototype_titles(): void {
		$pages = ishot_theme_setup_pages();
		$this->assertSame( self::SLUGS, array_keys( $pages ) );
		$this->assertSame(
			array( 'Home', 'About', 'Services', 'Portfolio', 'Creative direction', 'Journal', 'Contact', 'Book a session', 'My bookings', 'Manage booking' ),
			array_column( $pages, 'title' )
		);
		$this->assertSame(
			array( '', 'page-sections', 'page-sections', '', 'page-sections', '', 'page-sections', '', '', '' ),
			array_column( $pages, 'template' )
		);
		$this->assertSame(
			array( 'ishot-concept/home', 'ishot-concept/about', 'ishot-concept/services', '', 'ishot-concept/creative-direction', '', 'ishot-concept/contact', '', '', '' ),
			array_column( $pages, 'pattern' )
		);
		$this->assertSame(
			array( false, false, false, false, false, false, false, true, true, true ),
			array_column( $pages, 'placeholder' )
		);
	}

	public function test_a_fresh_site_gets_the_ten_pages_published_with_titles_templates_marker_and_pattern_content(): void {
		$result = ishot_theme_setup_site();

		$this->assertSame( self::SLUGS, $result['created'] );
		$this->assertSame( array(), $result['filled'] );
		$this->assertSame( array(), $result['skipped'] );
		foreach ( ishot_theme_setup_pages() as $slug => $spec ) {
			$page = self::page( $slug );
			$this->assertInstanceOf( WP_Post::class, $page, $slug );
			$this->assertSame( $slug, $page->post_name );
			$this->assertSame( 'publish', $page->post_status, $slug );
			$this->assertSame( 0, $page->post_parent, $slug );
			$this->assertSame( $spec['title'], $page->post_title, $slug );
			$this->assertSame( $spec['template'], get_page_template_slug( $page ), $slug );
			$this->assertSame( '1', get_post_meta( $page->ID, '_ishot_setup', true ), $slug );
			$this->assertSame( self::patternContent( $spec['pattern'] ), $page->post_content, $slug );
		}
	}

	public function test_only_the_three_booking_shells_are_placeholder(): void {
		ishot_theme_setup_site();
		foreach ( self::SLUGS as $slug ) {
			$expected = in_array( $slug, array( 'book', 'account', 'manage-booking' ), true ) ? 'placeholder' : '';
			$this->assertSame( $expected, get_post_meta( self::page( $slug )->ID, 'content_status', true ), $slug );
		}
	}

	public function test_a_second_run_creates_nothing_and_changes_nothing(): void {
		ishot_theme_setup_site();
		$before = self::snapshot();
		$result = ishot_theme_setup_site();

		$this->assertSame( array(), $result['created'] );
		$this->assertSame( array(), $result['filled'] );
		$this->assertSame( self::SLUGS, $result['skipped'] );
		$this->assertSame( $before, self::snapshot() );
	}

	public function test_an_owner_page_with_content_is_untouched(): void {
		$owner  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'about',
				'post_title'   => 'Our story',
				'post_content' => '<!-- wp:paragraph --><p>The owner wrote this.</p><!-- /wp:paragraph -->',
			)
		);
		$this->registerPattern( 'ishot-concept/about', '<!-- wp:paragraph --><p>Pattern</p><!-- /wp:paragraph -->' );
		$before = get_post( $owner );
		$result = ishot_theme_setup_site();

		$this->assertContains( 'about', $result['skipped'] );
		$this->assertNotContains( 'about', $result['created'] );
		$this->assertNotContains( 'about', $result['filled'] );
		$after = get_post( $owner );
		$this->assertSame( $before->post_content, $after->post_content );
		$this->assertSame( $before->post_title, $after->post_title );
		$this->assertSame( $before->post_modified_gmt, $after->post_modified_gmt );
		$this->assertSame( '', get_page_template_slug( $owner ) );
		$this->assertSame( '', get_post_meta( $owner, '_ishot_setup', true ) );
		$this->assertCount( 1, get_posts( array( 'post_type' => 'page', 'name' => 'about', 'post_status' => 'any' ) ), 'no duplicate' );
	}

	public function test_a_trashed_owner_page_keeps_its_slug_and_no_duplicate_is_created(): void {
		$owner = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'contact',
			)
		);
		wp_trash_post( $owner );
		$this->assertSame( 'contact__trashed', get_post( $owner )->post_name );

		$result = ishot_theme_setup_site();

		$this->assertContains( 'contact', $result['skipped'] );
		$this->assertNotContains( 'contact', $result['created'] );
		$this->assertSame( 'trash', get_post_status( $owner ) );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'page', 'name' => 'contact', 'post_status' => 'any' ) ), 'no page created at /contact/' );
	}

	/** An image uploaded straight to the Media Library (parent 0) holding the slug. */
	private function unattachedAttachment( string $slug ): int {
		return self::factory()->post->create(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_name'      => $slug,
				'post_parent'    => 0,
				'post_mime_type' => 'image/jpeg',
			)
		);
	}

	/** Every page whose slug starts with $slug (about, about-2, ...), any status. */
	private static function pagesLike( string $slug ): array {
		return array_values(
			array_filter(
				get_posts(
					array(
						'post_type'        => 'page',
						'post_status'      => array_keys( get_post_stati() ),
						'posts_per_page'   => -1,
						'suppress_filters' => true,
					)
				),
				static fn( WP_Post $p ): bool => str_starts_with( $p->post_name, $slug )
			)
		);
	}

	public function test_a_slug_held_by_an_unattached_attachment_is_skipped_with_the_holder_and_never_duplicated(): void {
		$image = $this->unattachedAttachment( 'about' );

		$dry = ishot_theme_setup_site( true );
		$this->assertNotContains( 'about', $dry['created'] );
		$this->assertSame( array(), self::pagesLike( 'about' ), 'a dry run writes nothing' );

		$result = ishot_theme_setup_site();
		$this->assertNotContains( 'about', $result['created'] );
		$this->assertSame( array(), self::pagesLike( 'about' ), 'no about-2' );
		$held = array_values( array_filter( $result['skipped'], static fn( string $s ): bool => str_starts_with( $s, 'about ' ) ) );
		$this->assertCount( 1, $held );
		$this->assertStringContainsString( '#' . $image, $held[0] );
		$this->assertStringContainsString( 'attachment', $held[0] );
		$this->assertSame( $held, array_values( array_filter( $dry['skipped'], static fn( string $s ): bool => str_starts_with( $s, 'about ' ) ) ), 'the dry run reports the same' );

		$again = ishot_theme_setup_site();
		$this->assertSame( array(), $again['created'] );
		$this->assertSame( array(), self::pagesLike( 'about' ) );
		$this->assertSame( 'about', get_post( $image )->post_name, 'the attachment is untouched' );
	}

	public function test_a_page_stored_under_another_slug_is_removed_again_and_reported(): void {
		$rename = static function ( array $data ): array {
			if ( 'page' === $data['post_type'] && 'home' === $data['post_name'] ) {
				$data['post_name'] = 'home-2';
			}
			return $data;
		};
		add_filter( 'wp_insert_post_data', $rename );
		try {
			$result = ishot_theme_setup_site();
		} finally {
			remove_filter( 'wp_insert_post_data', $rename );
		}

		$this->assertNotContains( 'home', $result['created'] );
		$this->assertSame( array(), self::pagesLike( 'home' ), 'the misnamed page is deleted' );
		$this->assertMatchesRegularExpression( '/^home \(.*home-2/', implode( "\n", $result['skipped'] ) );
		$this->assertSame( 'posts', get_option( 'show_on_front' ), 'never the front page' );
		$this->assertSame( 0, (int) get_option( 'page_on_front' ) );
	}

	public function test_a_held_journal_slug_is_never_the_posts_page(): void {
		$image = $this->unattachedAttachment( 'journal' );

		$result = ishot_theme_setup_site();

		$this->assertSame( array(), self::pagesLike( 'journal' ) );
		$this->assertSame( 'posts', get_option( 'show_on_front' ) );
		$this->assertSame( 0, (int) get_option( 'page_on_front' ) );
		$this->assertSame( 0, (int) get_option( 'page_for_posts' ) );
		$settings = implode( "\n", $result['settings'] );
		$this->assertMatchesRegularExpression( '/kept/i', $settings );
		$this->assertStringContainsString( '#' . $image, $settings );
	}

	public function test_an_empty_setup_page_is_filled_once_its_pattern_is_registered_and_only_once(): void {
		$this->withoutPattern( 'ishot-concept/about' );
		$this->withoutPattern( 'ishot-concept/services' );
		ishot_theme_setup_site();
		$about   = self::page( 'about' );
		$content = '<!-- wp:paragraph --><p>About, from the pattern.</p><!-- /wp:paragraph -->';
		$this->assertSame( '', $about->post_content );

		$this->registerPattern( 'ishot-concept/about', $content );
		$result = ishot_theme_setup_site();

		$this->assertSame( array( 'about' ), $result['filled'] );
		$this->assertSame( array(), $result['created'] );
		$this->assertSame( $content, get_post( $about->ID )->post_content );
		$this->assertSame( 'page-sections', get_page_template_slug( $about->ID ), 'template kept' );

		$this->registerPattern( 'ishot-concept/services', '' );
		$again = ishot_theme_setup_site();
		$this->assertSame( array(), $again['filled'], 'a filled page is the owner\'s from then on; an empty pattern fills nothing' );
		$this->assertSame( $content, get_post( $about->ID )->post_content );
	}

	public function test_pattern_markup_is_stored_unfiltered_even_without_a_user_and_kses_stays_on(): void {
		wp_set_current_user( 0 );
		kses_init();
		$this->assertNotFalse( has_filter( 'content_save_pre', 'wp_filter_post_kses' ), 'kses is on for a request with no user (as WP-CLI)' );
		$markup = '<!-- wp:html --><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M0 0h24"/></svg><!-- /wp:html -->';
		$this->registerPattern( 'ishot-concept/home', $markup );
		$this->registerPattern( 'ishot-concept/about', '' );

		ishot_theme_setup_site();
		$this->assertSame( $markup, self::page( 'home' )->post_content, 'created with the pattern as written' );

		$this->registerPattern( 'ishot-concept/about', $markup );
		ishot_theme_setup_site();
		$this->assertSame( $markup, self::page( 'about' )->post_content, 'filled with the pattern as written' );
		$this->assertNotFalse( has_filter( 'content_save_pre', 'wp_filter_post_kses' ), 'kses filters put back' );
	}

	public function test_an_empty_page_without_the_marker_is_never_filled(): void {
		$owner = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'services',
				'post_content' => '',
			)
		);
		$this->registerPattern( 'ishot-concept/services', '<!-- wp:paragraph --><p>Services</p><!-- /wp:paragraph -->' );
		$result = ishot_theme_setup_site();

		$this->assertContains( 'services', $result['skipped'] );
		$this->assertNotContains( 'services', $result['filled'] );
		$this->assertSame( '', get_post( $owner )->post_content );
	}

	public function test_a_trashed_setup_page_is_not_filled(): void {
		$this->withoutPattern( 'ishot-concept/about' );
		ishot_theme_setup_site();
		$about = self::page( 'about' );
		wp_trash_post( $about->ID );
		$this->registerPattern( 'ishot-concept/about', '<!-- wp:paragraph --><p>About</p><!-- /wp:paragraph -->' );
		$result = ishot_theme_setup_site();

		$this->assertSame( array(), $result['filled'] );
		$this->assertSame( array(), $result['created'], 'the trashed page still holds the slug' );
		$this->assertSame( '', get_post( $about->ID )->post_content );
	}

	public function test_front_and_posts_page_are_set_on_a_fresh_site(): void {
		$result = ishot_theme_setup_site();

		$this->assertSame( 'page', get_option( 'show_on_front' ) );
		$this->assertSame( self::page( 'home' )->ID, (int) get_option( 'page_on_front' ) );
		$this->assertSame( self::page( 'journal' )->ID, (int) get_option( 'page_for_posts' ) );
		$this->assertNotEmpty( $result['settings'] );
	}

	/** @return array<string, array{string, string, string}> show_on_front, which owner page goes where */
	public static function ownerReading(): array {
		return array(
			'owner front page'           => array( 'page', 'page_on_front', '' ),
			'owner posts page only'      => array( 'page', '', 'page_for_posts' ),
			'posts on front, posts page' => array( 'posts', '', 'page_for_posts' ),
		);
	}

	/** @dataProvider ownerReading */
	public function test_front_and_posts_page_are_kept_when_the_owner_set_them( string $show, string $front_key, string $posts_key ): void {
		$owner = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', $show );
		if ( '' !== $front_key ) {
			update_option( $front_key, $owner );
		}
		if ( '' !== $posts_key ) {
			update_option( $posts_key, $owner );
		}
		$before = array( get_option( 'show_on_front' ), (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) );

		$result = ishot_theme_setup_site();

		$this->assertSame( $before, array( get_option( 'show_on_front' ), (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ) );
		$this->assertMatchesRegularExpression( '/kept/i', implode( "\n", $result['settings'] ) );
	}

	public function test_the_front_page_is_never_a_trashed_or_draft_home_page(): void {
		$home = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_name'   => 'home',
				'post_status' => 'draft',
			)
		);
		$result = ishot_theme_setup_site();

		$this->assertContains( 'home', $result['skipped'] );
		$this->assertSame( 'posts', get_option( 'show_on_front' ) );
		$this->assertSame( 0, (int) get_option( 'page_on_front' ) );
		$this->assertSame( 0, (int) get_option( 'page_for_posts' ) );
		$this->assertSame( 'draft', get_post_status( $home ) );
		$this->assertMatchesRegularExpression( '/kept/i', implode( "\n", $result['settings'] ) );
	}

	/** @return array<string, array{string}> */
	public static function replaceableStructures(): array {
		return array(
			'plain'    => array( '' ),
			'postname' => array( '/%postname%/' ),
		);
	}

	/** @dataProvider replaceableStructures */
	public function test_permalinks_become_journal_postname_from_plain_or_postname( string $structure ): void {
		$this->permalinks( $structure );
		$flushes = did_action( 'generate_rewrite_rules' );

		$result = ishot_theme_setup_site();

		$this->assertSame( self::JOURNAL, get_option( 'permalink_structure' ) );
		$this->assertGreaterThan( $flushes, did_action( 'generate_rewrite_rules' ), 'rules flushed after the change' );
		$rules  = array_keys( (array) get_option( 'rewrite_rules' ) );
		$starts = static fn( string $prefix ): array => array_values( array_filter( $rules, static fn( string $key ): bool => str_starts_with( $key, $prefix ) ) );
		$this->assertNotEmpty( $starts( 'journal/([^/]+)' ), 'journal posts' );
		// From plain permalinks the types registered on this request added no permastructs: the flushed rules must
		// still hold the plugin's routes, or /work/, /portfolio/{category} and /services/{slug} break until a later flush.
		$this->assertNotEmpty( $starts( 'work/([^/]+)' ), '/work/{project}' );
		$this->assertNotEmpty( $starts( 'portfolio/([^/]+)' ), '/portfolio/{category}' );
		$this->assertNotEmpty( $starts( 'services/([^/]+)' ), '/services/{service}, without the journal front' );
		$this->assertSame( array(), $starts( 'journal/services/' ) );
		$this->assertSame( array(), $starts( 'journal/work/' ) );
		$this->assertStringContainsString( self::JOURNAL, implode( "\n", $result['settings'] ) );
	}

	/** @return array<string, array{string}> */
	public static function ownerStructures(): array {
		return array(
			'date'    => array( '/%year%/%monthnum%/%postname%/' ),
			'blog'    => array( '/blog/%postname%/' ),
			'journal' => array( self::JOURNAL ),
		);
	}

	/** @dataProvider ownerStructures */
	public function test_any_other_permalink_structure_is_kept_and_not_flushed( string $structure ): void {
		$this->permalinks( $structure );
		// The owner's reading settings, so nothing else changes either (core flushes when page_on_front changes in wp-admin).
		$owner = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $owner );
		$rules   = get_option( 'rewrite_rules' );
		$flushes = did_action( 'generate_rewrite_rules' );

		$result = ishot_theme_setup_site();

		$this->assertSame( $structure, get_option( 'permalink_structure' ) );
		$this->assertSame( $flushes, did_action( 'generate_rewrite_rules' ), 'no flush without a change' );
		$this->assertSame( $rules, get_option( 'rewrite_rules' ) );
		$this->assertMatchesRegularExpression( '/kept/i', implode( "\n", $result['settings'] ) );
	}

	public function test_a_dry_run_writes_nothing_and_reports_what_it_would_do(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$before = self::snapshot();

		$result = ishot_theme_setup_site( true );

		$this->assertSame( $before, self::snapshot() );
		$this->assertSame( self::SLUGS, $result['created'] );
		$this->assertSame( array(), $result['skipped'] );
		$settings = implode( "\n", $result['settings'] );
		$this->assertStringContainsString( 'show_on_front', $settings );
		$this->assertStringContainsString( self::JOURNAL, $settings );
	}

	public function test_a_dry_run_reports_a_fill_without_filling(): void {
		$this->withoutPattern( 'ishot-concept/contact' ); // Task 3.3c: the theme's own pattern would fill the page at once
		ishot_theme_setup_site();
		$this->registerPattern( 'ishot-concept/contact', '<!-- wp:paragraph --><p>Contact</p><!-- /wp:paragraph -->' );
		$before = self::snapshot();

		$result = ishot_theme_setup_site( true );

		$this->assertSame( array( 'contact' ), $result['filled'] );
		$this->assertSame( $before, self::snapshot() );
		$this->assertSame( '', self::page( 'contact' )->post_content );
	}

	public function test_setup_runs_on_after_switch_theme(): void {
		$this->assertNotFalse( has_action( 'after_switch_theme', 'ishot_theme_setup_on_switch' ) );
		do_action( 'after_switch_theme', 'twentytwentyfive', wp_get_theme( 'twentytwentyfive' ) );

		foreach ( self::SLUGS as $slug ) {
			$this->assertInstanceOf( WP_Post::class, self::page( $slug ), $slug );
		}
		$this->assertSame( 'page', get_option( 'show_on_front' ) );
	}

	public function test_the_cli_report_prints_the_four_lists(): void {
		$lines = ishot_theme_setup_report(
			array(
				'created'  => array( 'home', 'about' ),
				'filled'   => array(),
				'skipped'  => array( 'contact' ),
				'settings' => array( 'show_on_front: page', 'permalink_structure: kept "/blog/%postname%/"' ),
			),
			false
		);
		$this->assertSame(
			array(
				'Created: home, about',
				'Filled: none',
				'Skipped: contact',
				'Settings: show_on_front: page; permalink_structure: kept "/blog/%postname%/"',
			),
			$lines
		);
		$this->assertStringStartsWith( 'Dry run, nothing written. ', ishot_theme_setup_report( array( 'created' => array(), 'filled' => array(), 'skipped' => array(), 'settings' => array() ), true )[0] );
	}

	/** Rewrite rules owned by the plugin: /work/ and /portfolio/{category}. */
	private static function pluginRules(): array {
		return array_filter(
			(array) get_option( 'rewrite_rules' ),
			static fn( string $key ): bool => 1 === preg_match( '#^work/#', $key ) || str_starts_with( $key, 'portfolio/([^/]+)' ),
			ARRAY_FILTER_USE_KEY
		);
	}

	/** As on a request: the types register (and add their permastructs) with the structure already set. */
	private function permalinks( string $structure ): void {
		$this->set_permalink_structure( $structure );
		ServiceCatalog::register();
		ContentTypes::register();
		flush_rewrite_rules( false );
	}

	public function test_plugin_rewrites_are_untouched_and_every_route_resolves_after_setup(): void {
		$this->permalinks( '/%postname%/' );
		$before = self::pluginRules();
		$this->assertNotEmpty( $before );

		ishot_theme_setup_site();

		$this->assertSame( self::JOURNAL, get_option( 'permalink_structure' ) );
		$this->assertSame( $before, self::pluginRules(), 'the /work/ and /portfolio/{category} rules are identical' );

		self::factory()->term->create(
			array(
				'taxonomy' => ContentTypes::CATEGORY,
				'slug'     => 'portraits',
				'name'     => 'Portraits',
			)
		);
		$post = self::factory()->post->create(
			array(
				'post_name'   => 'a-post',
				'post_status' => 'publish',
			)
		);

		$this->assertSame( self::page( 'portfolio' )->ID, url_to_postid( home_url( '/portfolio/' ) ) );
		$this->assertSame( self::page( 'services' )->ID, url_to_postid( home_url( '/services/' ) ) );
		$this->assertSame( $post, url_to_postid( home_url( '/journal/a-post/' ) ) );
		$this->assertSame( home_url( '/journal/a-post/' ), get_permalink( $post ) );

		$this->go_to( home_url( '/portfolio/portraits/' ) );
		$this->assertTrue( is_tax( ContentTypes::CATEGORY, 'portraits' ) );

		$this->go_to( home_url( '/journal/' ) );
		$this->assertTrue( is_home(), '/journal/ is the posts page' );
		$this->assertSame( self::page( 'journal' )->ID, get_queried_object_id() );

		$this->go_to( home_url( '/' ) );
		$this->assertTrue( is_front_page() );
		$this->assertSame( self::page( 'home' )->ID, get_queried_object_id() );
	}
}
