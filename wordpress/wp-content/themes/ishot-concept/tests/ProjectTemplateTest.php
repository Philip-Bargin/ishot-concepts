<?php
/**
 * Task 3.4b: the project single (`templates/single-ishot_project.html`), src/pages/Project.jsx:35-99 at eafae59.
 *
 * `main` holds the `article` (labelled by its h1, R-3-24: the post title's h1 gets the id `project-title`), then the
 * previous/next `nav` (ishot/project-cards adjacent) and the CTA band "Your story next" / "Let's create yours" with
 * the default lead and button. Inside the article: the media band with the cover (post-media cover, video), the
 * compact header (notice with its message, eyebrow "Project", the h1, the badges), the lead section and the photo
 * rhythm. A section whose only block prints nothing is not printed. A missing project is WordPress's 404 (R-3-25).
 *
 * @package IShot\Theme
 */

use IShot\Blocks\Tests\Support\PrototypeContent;
use IShot\Blocks\Tests\Support\ValidBlockMarkup;

/** The project single template. */
final class ProjectTemplateTest extends WP_UnitTestCase {
	use PrototypeContent;
	use ValidBlockMarkup;

	private const SLUG = 'single-ishot_project';

	private const NOTICE = 'This project shows the project-detail layout using existing portfolio photos.';

	private const LEAD = 'A creative-direction shoot built around one idea: a birthday wish that arrives as an incoming call.';

	private const TEXT = 'The concept carried through styling, set and edit.';

	private const GALLERY = array( 'gownStair', 'redFurSofa', 'burgundyLounge', 'graduate', 'denimSmile', 'phoneBirthday' );

	public function set_up(): void {
		parent::set_up();
		update_option( 'blogname', 'iShot Concept' );
		$this->set_permalink_structure( '/%postname%/' );
		$this->seedCategories();
		$this->seedPhotos();
		// The page's project is marked placeholder for the notice; previous/next shows it only where placeholders may be
		// published (D31), as on dev.
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_true' );
	}

	public function tear_down(): void {
		unset( $GLOBALS['_wp_current_template_id'], $GLOBALS['_wp_current_template_content'] );
		parent::tear_down();
	}

	/**
	 * A published project.
	 *
	 * @param array<string, mixed> $args Overrides: slug, title, excerpt, content, cover, gallery, cat, location, status, order.
	 */
	private function project( array $args = array() ): int {
		$args = array_merge(
			array(
				'slug'     => 'birthday-call-concept',
				'title'    => 'Birthday call concept',
				'excerpt'  => self::LEAD,
				'content'  => '<!-- wp:paragraph --><p>' . self::TEXT . '</p><!-- /wp:paragraph -->',
				'cover'    => 'phoneBirthday',
				'gallery'  => self::GALLERY,
				'cat'      => 'creative',
				'location' => 'Monrovia',
				'status'   => '',
				'order'    => 1,
			),
			$args
		);
		$id   = self::factory()->post->create(
			array(
				'post_type'    => 'ishot_project',
				'post_status'  => 'publish',
				'post_name'    => $args['slug'],
				'post_title'   => $args['title'],
				'post_excerpt' => $args['excerpt'],
				'post_content' => $args['content'],
				'menu_order'   => $args['order'],
			)
		);
		if ( '' !== $args['cover'] ) {
			set_post_thumbnail( $id, $this->photo_ids[ $args['cover'] ] );
		}
		update_post_meta( $id, 'gallery', array_map( fn( string $k ): int => $this->photo_ids[ $k ], $args['gallery'] ) );
		update_post_meta( $id, 'location', $args['location'] );
		if ( '' !== $args['cat'] ) {
			wp_set_object_terms( $id, array( $args['cat'] ), 'ishot_category' );
		}
		if ( '' !== $args['status'] ) {
			update_post_meta( $id, 'content_status', $args['status'] );
		}
		return $id;
	}

	/** The two other projects, so the previous/next cards have neighbours. */
	private function neighbours(): void {
		$this->project( array( 'slug' => 'studio-portrait-series', 'title' => 'Studio portrait series', 'cover' => 'burgundyLounge', 'cat' => 'portraits', 'order' => 2 ) );
		$this->project( array( 'slug' => 'graduation-day', 'title' => 'Graduation day', 'cover' => 'graduate', 'cat' => 'portraits', 'order' => 3 ) );
	}

	private static function file(): string {
		return (string) file_get_contents( get_theme_file_path( 'templates/' . self::SLUG . '.html' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
	}

	/** Requests $url and returns the block template WordPress picks for it, rendered, as on the front end. */
	private function request( string $url ): string {
		$this->go_to( $url );
		if ( is_404() ) {
			get_404_template();
		} elseif ( is_singular() ) {
			get_single_template();
		} else {
			get_index_template();
		}
		return (string) get_the_block_template_html();
	}

	private static function cls( string $name ): string {
		return "contains(concat(' ', normalize-space(@class), ' '), ' {$name} ')";
	}

	/** The element's class list without core's layout classes. */
	private static function classes( DOMElement $el ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', (string) preg_replace( '/\bwp-\S+|\bis-layout-\S+/', '', $el->getAttribute( 'class' ) ) ) );
	}

	/** @return list<DOMElement> */
	private static function children( DOMXPath $xpath, DOMNode $node ): array {
		$list = array();
		foreach ( $xpath->query( './*', $node ) as $child ) {
			$list[] = $child;
		}
		return $list;
	}

	public function test_the_template_is_registered_and_saves_as_written(): void {
		$this->assertNotNull( get_block_template( get_stylesheet() . '//' . self::SLUG ) );
		$this->assertValidBlockMarkup( self::file(), 'templates/' . self::SLUG . '.html' );
	}

	public function test_the_template_is_the_frame_around_the_project(): void {
		$blocks = array_values( array_filter( parse_blocks( self::file() ), static fn( $b ) => null !== $b['blockName'] ) );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'fo-root ish-app', $blocks[0]['attrs']['className'] ?? '' );
		$inner = array_values( array_filter( $blocks[0]['innerBlocks'], static fn( $b ) => null !== $b['blockName'] ) );
		$this->assertSame( array( 'core/template-part', 'core/group', 'core/template-part' ), array_column( $inner, 'blockName' ) );
		$this->assertSame( 'main', $inner[1]['attrs']['anchor'] ?? '' );
		$main = array_values( array_filter( $inner[1]['innerBlocks'], static fn( $b ) => null !== $b['blockName'] ) );
		$this->assertSame( array( 'core/group', 'ishot/project-cards', 'core/group' ), array_column( $main, 'blockName' ), 'article, previous/next, CTA' );
		$this->assertSame( 'article', $main[0]['attrs']['tagName'] ?? '' );
		$this->assertSame( 'adjacent', $main[1]['attrs']['variant'] ?? '' );
	}

	public function test_a_project_uses_the_template_and_prints_the_prototype_page(): void {
		$this->neighbours();
		$id    = $this->project( array( 'status' => 'placeholder' ) );
		$html  = $this->request( (string) get_permalink( $id ) );
		$xpath = self::xpath( $html );
		$this->assertSame( get_stylesheet() . '//' . self::SLUG, $GLOBALS['_wp_current_template_id'] ?? '' );

		// One h1, the title, labelled for the article (R-3-24).
		$this->assertSame( 1, $xpath->query( '//h1' )->length, 'one h1' );
		$h1 = $xpath->query( '//h1' )->item( 0 );
		$this->assertSame( 'project-title', $h1->getAttribute( 'id' ) );
		$this->assertStringContainsString( 'fo-h1', $h1->getAttribute( 'class' ) );
		$this->assertSame( 'Birthday call concept', trim( $h1->textContent ) );

		// main: the article, the previous/next nav, the CTA band, in that order.
		$main = $xpath->query( '//main[@id="main"]' )->item( 0 );
		$kids = self::children( $xpath, $main );
		$this->assertSame( array( 'article', 'nav', 'section' ), array_map( static fn( $e ) => $e->nodeName, $kids ) );
		$this->assertSame( 'project-title', $kids[0]->getAttribute( 'aria-labelledby' ) );
		$this->assertSame( 'more-projects', $kids[1]->getAttribute( 'aria-labelledby' ) );

		// The article's four parts (Project.jsx:36-79).
		$parts = self::children( $xpath, $kids[0] );
		$this->assertSame( array( 'div', 'header', 'div', 'div' ), array_map( static fn( $e ) => $e->nodeName, $parts ) );
		$this->assertSame( 'fo-section ish-media-band ish-media-band--top', self::classes( $parts[0] ) );
		$this->assertSame( 'fo-section ish-title ish-title--compact', self::classes( $parts[1] ) );
		$this->assertSame( 'fo-section', self::classes( $parts[2] ) );
		$this->assertSame( 'fo-section ish-stack ish-stack--lg', self::classes( $parts[3] ) );

		// Media band: div.fo-container > the cover, 16:9, loaded first.
		$cover = $xpath->query( './div[' . self::cls( 'fo-container' ) . ']/span[@class="fo-img ish-r-video"]/img', $parts[0] );
		$this->assertSame( 1, $cover->length, 'the cover in a video frame' );
		$this->assertSame( 'high', $cover->item( 0 )->getAttribute( 'fetchpriority' ) );
		$this->assertSame( 'eager', $cover->item( 0 )->getAttribute( 'loading' ) );
		$this->assertSame( '100vw', $cover->item( 0 )->getAttribute( 'sizes' ) );

		// Header: notice with its message, eyebrow "Project", the h1, the badges.
		$stack = $xpath->query( './div', $parts[1] );
		$this->assertSame( 1, $stack->length );
		$this->assertSame( 'fo-container ish-stack ish-stack--lg', self::classes( $stack->item( 0 ) ) );
		$head = self::children( $xpath, $stack->item( 0 ) );
		$this->assertCount( 4, $head );
		$this->assertStringContainsString( 'fo-alert', $head[0]->getAttribute( 'class' ) );
		$this->assertSame( 'Sample content. ' . self::NOTICE, trim( preg_replace( '/\s+/', ' ', $head[0]->textContent ) ) );
		$this->assertSame( 'p', $head[1]->nodeName );
		$this->assertStringContainsString( 'fo-eyebrow', $head[1]->getAttribute( 'class' ) );
		$this->assertSame( 'Project', trim( $head[1]->textContent ) );
		$this->assertSame( $h1, $head[2] );
		$this->assertSame( 'ul', $head[3]->nodeName );
		$this->assertSame( 'Project details', $head[3]->getAttribute( 'aria-label' ) );
		$this->assertSame( array( 'Creative concepts', 'Monrovia' ), self::texts( $xpath, '//ul[' . self::cls( 'ish-badges' ) . ']/li' ) );

		// Lead: div.fo-container.fo-container--text > p.lead.
		$lead = $xpath->query( './div[' . self::cls( 'fo-container--text' ) . ']/p[@class="lead"]', $parts[2] );
		$this->assertSame( 1, $lead->length );
		$this->assertSame( self::LEAD, trim( $lead->item( 0 )->textContent ) );

		// Rhythm: wide, pair, text, trio.
		$rhythm = self::children( $xpath, $parts[3] );
		$this->assertSame( array( 'fo-container', 'fo-container ish-pair', 'fo-container fo-container--text', 'fo-container ish-trio' ), array_map( static fn( $e ) => $e->getAttribute( 'class' ), $rhythm ) );
		$this->assertSame( self::TEXT, trim( $rhythm[2]->textContent ) );
		$this->assertSame( 6, $xpath->query( './/img', $parts[3] )->length );

		// The previous/next cards and the CTA band (Project.jsx:82-99).
		$this->assertSame( array( 'Graduation day', 'Studio portrait series' ), self::texts( $xpath, '//nav//*[' . self::cls( 'fo-card__title' ) . ']' ) );
		$cta = $kids[2];
		$this->assertSame( 'cta-title', $cta->getAttribute( 'aria-labelledby' ) );
		$this->assertStringContainsString( 'fo-band', $cta->getAttribute( 'class' ) );
		$this->assertSame( 'Your story next', trim( $xpath->query( './/p[' . self::cls( 'fo-eyebrow' ) . ']', $cta )->item( 0 )->textContent ) );
		$this->assertSame( 'Let\'s create yours', trim( $xpath->query( './/h2[@id="cta-title"]', $cta )->item( 0 )->textContent ) );
		$this->assertSame( 'Your story is waiting to be told. Let\'s make it unforgettable.', trim( $xpath->query( './/p[' . self::cls( 'lead' ) . ']', $cta )->item( 0 )->textContent ) );
		$button = $xpath->query( './/a[' . self::cls( 'fo-btn--lg' ) . ']', $cta )->item( 0 );
		$this->assertSame( 'Book a session', trim( $button->textContent ) );
		$this->assertSame( '/book/', $button->getAttribute( 'href' ) );
	}

	public function test_sections_with_nothing_to_show_are_not_printed(): void {
		$id    = $this->project( array( 'excerpt' => '', 'content' => '', 'cover' => '', 'gallery' => array(), 'cat' => '', 'location' => '' ) );
		$xpath = self::xpath( $this->request( (string) get_permalink( $id ) ) );

		$article = $xpath->query( '//main/article' );
		$this->assertSame( 1, $article->length );
		$parts = self::children( $xpath, $article->item( 0 ) );
		$this->assertSame( array( 'header' ), array_map( static fn( $e ) => $e->nodeName, $parts ), 'no cover, lead or rhythm section' );
		$head = self::children( $xpath, $xpath->query( './div', $parts[0] )->item( 0 ) );
		$this->assertSame( array( 'p', 'h1' ), array_map( static fn( $e ) => $e->nodeName, $head ), 'approved content: no notice; no badges' );
		$this->assertSame( 'project-title', $article->item( 0 )->getAttribute( 'aria-labelledby' ) );
		$this->assertSame( 0, $xpath->query( '//nav[@aria-labelledby="more-projects"]' )->length, 'one project: no previous/next' );
		$this->assertSame( 1, $xpath->query( '//main//section[' . self::cls( 'fo-band' ) . ']' )->length, 'the CTA band stays' );
	}

	public function test_the_post_title_id_and_article_label_apply_to_projects_only(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'A page' ) );
		$this->go_to( (string) get_permalink( $page ) );
		$html = do_blocks( '<!-- wp:post-title {"level":1} /-->' );
		$this->assertStringNotContainsString( 'id="project-title"', $html, 'a page title gets no project id' );

		$id = $this->project();
		$this->go_to( (string) get_permalink( $id ) );
		$this->assertStringNotContainsString( 'project-title', do_blocks( '<!-- wp:post-title {"level":2} /-->' ), 'an h2 title gets no id' );
	}

	/** Review 3.4b r0, m-4 (D31): on a live site a published sample project keeps its page and notice, and is never offered as a neighbour. */
	public function test_on_a_live_site_a_sample_project_keeps_its_page_and_prints_no_sample_neighbours(): void {
		$this->neighbours();
		$url = (string) get_permalink( $this->project( array( 'status' => 'placeholder' ) ) );
		foreach ( get_posts( array( 'post_type' => 'ishot_project', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
			update_post_meta( $id, 'content_status', 'placeholder' );
		}
		$this->assertStringContainsString( 'aria-labelledby="more-projects"', $this->request( $url ), 'where samples may be shown' );
		remove_filter( 'ishot_booking_allow_placeholder_publish', '__return_true' );
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
		$html = $this->request( $url );
		$this->assertStringContainsString( 'Sample content.', $html );
		$this->assertStringNotContainsString( 'aria-labelledby="more-projects"', $html );
	}

	public function test_a_missing_project_is_a_404(): void {
		$html = $this->request( '/work/no-such-project/' );
		$this->assertTrue( is_404(), 'R-3-25' );
		$this->assertSame( get_stylesheet() . '//404', $GLOBALS['_wp_current_template_id'] ?? '' );
		$this->assertStringContainsString( 'Page not found', $html );
	}

	/** Review 3.4b r0, I-1: the page of a protected project offers the password form and keeps its text back. */
	public function test_a_protected_project_offers_the_password_form(): void {
		$id = $this->project();
		wp_update_post( array( 'ID' => $id, 'post_password' => 'secret' ) );
		$html = $this->request( (string) get_permalink( $id ) );
		$this->assertSame( 1, self::xpath( $html )->query( '//main/article//form[@class="post-password-form"]//input[@name="post_password"]' )->length );
		foreach ( array( self::LEAD, self::TEXT, 'Monrovia' ) as $hidden ) {
			$this->assertStringNotContainsString( $hidden, $html );
		}
	}

	/** Review 3.4b r0, m-5: the article filter's guards. */
	public function test_an_article_keeps_its_own_label_and_an_h1_without_an_id_adds_none(): void {
		$article = static fn( string $attr, string $id ): string => '<article class="wp-block-group"' . $attr . '><h1' . $id . '>T</h1></article>';
		$this->assertStringContainsString( 'aria-labelledby="t"', ishot_theme_label_article( $article( '', ' id="t"' ) ) );
		foreach ( array( $article( ' aria-label="Mine"', ' id="t"' ), $article( ' aria-labelledby="mine"', ' id="t"' ), $article( '', '' ), $article( '', ' id=" "' ) ) as $html ) {
			$this->assertSame( $html, ishot_theme_label_article( $html ) );
		}
	}

	public function test_level_1_project_titles_in_a_loop_get_distinct_ids(): void {
		$this->project();
		$this->neighbours();
		$html = do_blocks( '<!-- wp:query {"queryId":9,"query":{"perPage":2,"postType":"ishot_project","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title {"level":1} /--><!-- /wp:post-template --></div><!-- /wp:query -->' );
		$ids  = array();
		foreach ( self::xpath( $html )->query( '//h1' ) as $h1 ) {
			$ids[] = $h1->getAttribute( 'id' );
		}
		$this->assertSame( array( 'project-title', 'project-title-2' ), $ids );
	}

	/** Review 3.4b r0, m-6: a group around an empty optional block stays when it holds anything else. */
	public function test_a_group_with_more_than_the_empty_optional_block_is_printed(): void {
		$wrap = static fn( string $inner ): string => '<!-- wp:group {"layout":{"type":"default"}} --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
		$this->assertSame( '', trim( do_blocks( $wrap( '<!-- wp:ishot/post-media /-->' ) ) ) );
		$this->assertStringContainsString( 'Beside', do_blocks( $wrap( '<!-- wp:ishot/post-media /--><!-- wp:paragraph --><p>Beside</p><!-- /wp:paragraph -->' ) ) );
		$this->assertStringContainsString( '<hr>', do_blocks( $wrap( '<!-- wp:ishot/post-media /--><hr>' ) ) );
	}
}
