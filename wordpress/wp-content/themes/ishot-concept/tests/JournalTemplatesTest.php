<?php
/**
 * Task 3.5a: the journal templates `home.html` (the posts page) and `archive.html` (category, tag, date and author
 * archives), src/pages/Journal.jsx:48-108 at eafae59, and the `blog-card` pattern.
 *
 * @package IShot\Theme
 */

use IShot\Blocks\Tests\Support\PrototypeContent;
use IShot\Blocks\Tests\Support\ValidBlockMarkup;

/** The journal templates. */
final class JournalTemplatesTest extends WP_UnitTestCase {
	use PrototypeContent;
	use ValidBlockMarkup;

	/** @var array<string, int> */
	private array $cats = array();

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/journal/%postname%/' );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Home', 'post_name' => 'front' ) ) );
		update_option( 'page_for_posts', self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Journal', 'post_name' => 'journal' ) ) );
		foreach ( array( 'Guides', 'Behind the scenes' ) as $name ) {
			$this->cats[ $name ] = self::factory()->category->create( array( 'name' => $name ) );
		}
	}

	public function tear_down(): void {
		unset( $GLOBALS['_wp_current_template_id'], $GLOBALS['_wp_current_template_content'] );
		parent::tear_down();
	}

	/** Posts "Post 1" (newest) to "Post N", every third in "Behind the scenes". @return list<int> */
	private function posts( int $n ): array {
		$ids = array();
		for ( $i = 1; $i <= $n; $i++ ) {
			$ids[] = self::factory()->post->create(
				array(
					'post_title'    => "Post $i",
					'post_name'     => "post-$i",
					'post_date'     => gmdate( 'Y-m-d H:i:s', strtotime( '2026-11-02 09:00:00' ) - $i * DAY_IN_SECONDS ),
					'post_category' => array( $this->cats[ 0 === $i % 3 ? 'Behind the scenes' : 'Guides' ] ),
				)
			);
		}
		return $ids;
	}

	private function request( string $url, bool $archive = false ): DOMXPath {
		$this->go_to( $url );
		$archive ? get_archive_template() : get_home_template();
		$this->assertSame( get_stylesheet() . '//' . ( $archive ? 'archive' : 'home' ), $GLOBALS['_wp_current_template_id'] ?? '' );
		return self::xpath( (string) get_the_block_template_html() );
	}

	private function journal(): string {
		return (string) get_permalink( (int) get_option( 'page_for_posts' ) );
	}

	/** @return list<string> */
	private static function cards( DOMXPath $xpath ): array {
		return self::texts( $xpath, '//main//ul[contains(@class,"fo-grid")]/li/a[@class="fo-card"]/h3' );
	}

	/** @return list<string> The main's sections by aria-labelledby. */
	private static function sections( DOMXPath $xpath ): array {
		$out = array();
		foreach ( $xpath->query( '//main/section' ) as $s ) {
			$out[] = $s->getAttribute( 'aria-labelledby' );
		}
		return $out;
	}

	public function test_both_templates_and_the_pattern_save_as_written(): void {
		foreach ( array( 'home', 'archive' ) as $slug ) {
			$this->assertNotNull( get_block_template( get_stylesheet() . '//' . $slug ) );
			$this->assertValidBlockMarkup( (string) file_get_contents( get_theme_file_path( "templates/$slug.html" ) ), $slug ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		}
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'ishot-concept/blog-card' );
		$this->assertNotNull( $pattern );
		$this->assertNotFalse( $pattern['inserter'] ?? true );
		$this->assertContains( 'ishot-sections', $pattern['categories'] );
		$this->assertValidBlockMarkup( trim( $pattern['content'] ), 'blog-card' );
	}

	public function test_the_posts_page_is_the_prototype_journal(): void {
		$ids = $this->posts( 5 );
		update_post_meta( $ids[0], 'content_status', 'placeholder' );
		$xpath = $this->request( $this->journal() );

		$this->assertSame( array( 'Stories & guides' ), self::texts( $xpath, '//h1' ), 'one h1' );
		$this->assertSame( array( '', 'featured-title', 'posts-title', 'newsletter-title' ), self::sections( $xpath ) );
		$this->assertSame( array( 'Journal', 'Newsletter' ), self::texts( $xpath, '//main//p[contains(@class,"fo-eyebrow")]' ) );
		$this->assertSame( array( 'Planning tips, behind-the-scenes notes and the stories behind our favourite frames.' ), self::texts( $xpath, '//main//p[contains(@class,"lead")]' ) );
		$this->assertSame( array( 'Post 1' ), self::texts( $xpath, '//article[@class="ish-featured"]//h2[@id="featured-title"]' ) );
		$this->assertSame( array( 'Sample content. These posts show how the journal looks.' ), self::texts( $xpath, '//main//*[contains(@class,"fo-alert")]' ), 'R-3-11: first sentence only' );
		$this->assertSame( array( 'All posts' ), self::texts( $xpath, '//h2[@id="posts-title" and contains(@class,"fo-sr")]' ) );
		$this->assertSame( array( 'Post 2', 'Post 3', 'Post 4', 'Post 5' ), self::cards( $xpath ), 'the featured post is not repeated' );
		$this->assertSame( array( 'All' ), self::texts( $xpath, '//a[@class="fo-chip"][@aria-current="page"]' ) );
		$this->assertSame( 1, $xpath->query( '//section[@aria-labelledby="newsletter-title"]//form[@data-ishot-status]' )->length );
	}

	/** Q-7 (owner decision 2026-12-23): the newsletter form sends nothing, so a live site leaves its section out. */
	public function test_a_live_site_leaves_out_the_newsletter_shell(): void {
		$this->posts( 5 );
		$archive = (string) get_term_link( $this->cats['Guides'] );
		$this->assertContains( 'newsletter-title', self::sections( $this->request( $archive, true ) ), 'shown on this local test site' );
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' ); // as on staging and production
		foreach ( array( $this->request( $this->journal() ), $this->request( $archive, true ) ) as $xpath ) {
			$this->assertSame( array( '', 'featured-title', 'posts-title' ), self::sections( $xpath ) );
			$this->assertSame( 0, $xpath->query( '//main//form' )->length );
			$this->assertSame( array( 'Journal' ), self::texts( $xpath, '//main//p[contains(@class,"fo-eyebrow")]' ) );
		}
	}

	public function test_a_live_site_keeps_a_newsletter_section_with_a_real_form_and_the_enquiry_form(): void {
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
		$section = static fn( string $inner ): string => do_blocks( '<!-- wp:group {"tagName":"section"} --><section class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">New stories</h2><!-- /wp:heading -->' . $inner . '</section><!-- /wp:group -->' );
		$this->assertStringContainsString( 'New stories', $section( '<!-- wp:paragraph --><p>Sign up</p><!-- /wp:paragraph -->' ) );
		$this->assertStringContainsString( 'New stories', $section( '<!-- wp:ishot/form-shell /-->' ) );
		$this->assertSame( '', trim( $section( '<!-- wp:ishot/form-shell {"variant":"newsletter"} /-->' ) ) );
	}

	/** Stage 4 review, R-2: content that staff add to the newsletter's section does not disappear with the form. */
	public function test_a_live_site_keeps_what_staff_add_to_the_newsletter_section(): void {
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
		$shell   = '<!-- wp:paragraph {"className":"fo-eyebrow"} --><p class="fo-eyebrow">Newsletter</p><!-- /wp:paragraph --><!-- wp:heading --><h2 class="wp-block-heading">New stories</h2><!-- /wp:heading --><!-- wp:ishot/form-shell {"variant":"newsletter"} /-->';
		$section = static fn( string $extra ): string => trim( do_blocks( '<!-- wp:group {"tagName":"section"} --><section class="wp-block-group"><!-- wp:group --><div class="wp-block-group">' . $shell . $extra . '</div><!-- /wp:group --></section><!-- /wp:group -->' ) );
		$this->assertSame( '', $section( '' ) );
		$this->assertSame( '', $section( '<!-- wp:paragraph --><p></p><!-- /wp:paragraph --><!-- wp:spacer --><div style="height:100px" aria-hidden="true" class="wp-block-spacer"></div><!-- /wp:spacer -->' ), 'an empty paragraph and a spacer say nothing' );
		foreach ( array( '<!-- wp:paragraph --><p>Follow us on Instagram</p><!-- /wp:paragraph -->', '<!-- wp:group --><div class="wp-block-group"><!-- wp:image --><figure class="wp-block-image"><img src="/a.jpg" alt=""/></figure><!-- /wp:image --></div><!-- /wp:group -->' ) as $extra ) {
			$html = $section( $extra );
			$this->assertStringContainsString( false === strpos( $extra, 'img' ) ? 'Follow us on Instagram' : '/a.jpg', $html );
			$this->assertStringNotContainsString( '<form', $html );
		}
		$heading = '<!-- wp:heading --><h2 class="wp-block-heading">Visit the studio</h2><!-- /wp:heading -->';
		$this->assertStringContainsString( 'Visit the studio', $section( $heading ), 'only the first heading is the form\'s own' );
		$this->assertStringContainsString( '/b.jpg', $section( '<!-- wp:paragraph --><p><img src="/b.jpg" alt=""/></p><!-- /wp:paragraph -->' ), 'a picture in the text' );
		$this->assertStringContainsString( 'Studio news', $section( '<!-- wp:paragraph {"className":"fo-eyebrow"} --><p class="fo-eyebrow">Studio news</p><!-- /wp:paragraph -->' ) );
	}

	/** Columns are layout, like groups: they count for what is in them. */
	public function test_a_live_site_leaves_out_the_newsletter_shell_in_columns(): void {
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
		$columns = static fn( string $second ): string => trim( do_blocks( '<!-- wp:group {"tagName":"section"} --><section class="wp-block-group"><!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column"><!-- wp:heading --><h2 class="wp-block-heading">New stories</h2><!-- /wp:heading --></div><!-- /wp:column --><!-- wp:column --><div class="wp-block-column"><!-- wp:ishot/form-shell {"variant":"newsletter"} /-->' . $second . '</div><!-- /wp:column --></div><!-- /wp:columns --></section><!-- /wp:group -->' ) );
		$this->assertSame( '', $columns( '' ) );
		$this->assertStringContainsString( 'Call us', $columns( '<!-- wp:paragraph --><p>Call us</p><!-- /wp:paragraph -->' ) );
	}

	public function test_the_list_holds_twelve_posts_whatever_the_reading_setting(): void {
		update_option( 'posts_per_page', 2 );
		$this->posts( 15 );
		$this->assertCount( 12, self::cards( $this->request( $this->journal() ) ), 'R-3-15' );
	}

	public function test_a_category_archive_keeps_the_newest_post_featured_and_lists_the_category(): void {
		$this->posts( 6 );
		$xpath = $this->request( (string) get_term_link( $this->cats['Behind the scenes'] ), true );
		$this->assertSame( array( 'Post 1' ), self::texts( $xpath, '//article//h2' ), 'Journal.jsx:51-52' );
		$this->assertSame( array( 'Post 3', 'Post 6' ), self::cards( $xpath ) );
		$this->assertSame( array( 'Behind the scenes' ), self::texts( $xpath, '//a[@class="fo-chip"][@aria-current="page"]' ) );
		$this->assertSame( array( 'Post 1', 'Post 2', 'Post 4', 'Post 5' ), self::cards( $this->request( (string) get_term_link( $this->cats['Guides'] ), true ) ), 'the featured post is in its own category too' );
	}

	public function test_a_sticky_post_does_not_change_either_list(): void {
		$ids = $this->posts( 4 );
		stick_post( $ids[2] );
		$xpath = $this->request( $this->journal() );
		$this->assertSame( array( 'Post 1' ), self::texts( $xpath, '//article//h2' ) );
		$this->assertSame( array( 'Post 2', 'Post 3', 'Post 4' ), self::cards( $xpath ) );
	}

	public function test_one_post_shows_no_list_and_no_post_shows_neither(): void {
		$ids   = $this->posts( 1 );
		$xpath = $this->request( $this->journal() );
		$this->assertSame( array( '', 'featured-title', 'newsletter-title' ), self::sections( $xpath ) );
		$this->assertSame( 0, $xpath->query( '//main//ul[contains(@class,"fo-grid")] | //a[@class="fo-chip"]' )->length );

		wp_delete_post( $ids[0], true );
		$this->assertSame( array( '', 'newsletter-title' ), self::sections( $this->request( $this->journal() ) ) );
	}

	public function test_an_empty_category_keeps_the_filters_and_says_so(): void {
		$this->posts( 2 );
		$xpath = $this->request( (string) get_term_link( $this->cats['Behind the scenes'] ), true );
		$this->assertSame( array( 'Nothing here yet.' ), self::texts( $xpath, '//section[@aria-labelledby="posts-title"]//p' ) );
		$this->assertSame( array( 'All', 'Guides' ), self::texts( $xpath, '//a[@class="fo-chip"]' ) );
	}

	public function test_a_section_whose_loop_was_replaced_still_prints(): void {
		$this->posts( 1 );
		$group = static fn( string $inner ): string => trim( do_blocks( '<!-- wp:group {"tagName":"section","className":"ish-posts-section"} --><section class="wp-block-group ish-posts-section"><!-- wp:heading --><h2 class="wp-block-heading">All posts</h2><!-- /wp:heading -->' . $inner . '</section><!-- /wp:group -->' ) );
		$loop  = '<!-- wp:query {"query":{"perPage":1,"offset":OFF,"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:ishot/post-card /--><!-- /wp:post-template --></div><!-- /wp:query -->';
		$this->assertStringContainsString( 'Post 1', $group( str_replace( 'OFF', '0', $loop ) ) );
		$this->assertSame( '', $group( str_replace( 'OFF', '5', $loop ) ) );
		$this->assertStringContainsString( 'All posts', $group( '<!-- wp:latest-posts /-->' ) );
	}

	public function test_a_card_nested_in_the_loop_ignores_sticky_posts_too(): void {
		$ids = $this->posts( 3 );
		stick_post( $ids[2] );
		$this->go_to( $this->journal() );
		$html = do_blocks( '<!-- wp:query {"query":{"perPage":1,"offset":0,"postType":"post","sticky":"","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:group --><div class="wp-block-group"><!-- wp:ishot/post-card /--></div><!-- /wp:group --><!-- /wp:post-template --></div><!-- /wp:query -->' );
		$this->assertSame( array( 'Post 1' ), self::texts( self::xpath( $html ), '//h3' ) );
	}

	public function test_only_the_featured_loop_gives_up_its_boxes(): void {
		$this->posts( 2 );
		$xpath = $this->request( $this->journal() );
		$this->assertSame( 1, $xpath->query( '//div[contains(@class,"wp-block-query") and contains(@class,"ish-featured-loop")]' )->length );
		$css = (string) file_get_contents( get_theme_file_path( 'assets/css/theme.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertStringNotContainsString( '.ish-stack > .wp-block-query', $css, 'an owner\'s loop in a stack keeps its grid' );
	}
}
