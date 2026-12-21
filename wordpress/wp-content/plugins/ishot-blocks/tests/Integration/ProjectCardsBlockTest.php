<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\ProjectCards;
use IShot\Blocks\Projects;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use IShot\Blocks\Tests\Support\PrototypeContent;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 3.3b: the `ishot/project-cards` block and its data, Projects::published().
 *
 * - `overlay`: the Creative page's featured concepts (src/pages/Creative.jsx:54-62, OverlayCard in
 *   src/components/ui.jsx:131-142 at eafae59): `div.fo-grid > a.fo-card > span.fo-img.ish-r-portrait > img +
 *   span.fo-card__overlay.ish-stack > span.fo-catbar + span.fo-card__title`.
 * - `adjacent`: the project page's previous and next (src/pages/Project.jsx:29-30, 82-97): the whole `nav.fo-section.fo-mist`
 *   with two CategoryCards (ui.jsx:119-128), wrapping around by menu_order.
 *
 * Accepted differences: a card links to the project's permalink (`/work/{slug}/`, the prototype `/work/{slug}`).
 */
final class ProjectCardsBlockTest extends WP_UnitTestCase {

	use PrototypeContent;

	private const SIZES = '(min-width: 768px) 50vw, 100vw';

	/** @var array<string, int> project slug => post id */
	private array $project_ids = array();

	public function set_up(): void {
		parent::set_up();
		$this->seedCategories();
		$this->seedPhotos();
		// The seeded projects are imported placeholders: shown only where placeholders may be published (D31).
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_true' );
	}

	private function project( string $slug, string $title, int $menu_order, string $cat = '', int $cover = 0, string $status = 'publish' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => Projects::POST_TYPE,
				'post_status' => $status,
				'post_name'   => $slug,
				'post_title'  => $title,
				'menu_order'  => $menu_order,
			)
		);
		update_post_meta( $id, 'content_status', 'placeholder' );
		if ( '' !== $cat ) {
			wp_set_object_terms( $id, array( $cat ), 'ishot_category' );
		}
		if ( $cover > 0 ) {
			set_post_thumbnail( $id, $cover );
		}
		$this->project_ids[ $slug ] = $id;
		return $id;
	}

	/** The prototype's two projects (src/prototype/sampleContent.js), created in reverse so only menu_order orders them. */
	private function seedProjects(): void {
		$this->project( 'studio-portrait-series', 'Studio portrait series', 2, 'portraits', $this->photo_ids['graduate'] );
		$this->project( 'birthday-call-concept', 'Birthday call concept', 1, 'creative', $this->photo_ids['phoneBirthday'] );
	}

	private static function block( array $attributes = array(), int $post_id = 0 ): string {
		$markup = '<!-- wp:ishot/project-cards ' . ( array() === $attributes ? '' : wp_json_encode( $attributes ) . ' ' ) . '/-->';
		$blocks = parse_blocks( $markup );
		$block  = new \WP_Block( $blocks[0], $post_id > 0 ? array( 'postId' => $post_id ) : array() );
		return trim( $block->render() );
	}

	/** Creative.jsx:56-61 as React serialises it. */
	private static function prototypeOverlay(): string {
		$card = static fn( string $photo, string $cat, string $title ): string => '<a class="fo-card" href="x"><span class="fo-img ish-r-portrait"><img src="x" srcset="x" sizes="' . self::SIZES . '" alt="' . esc_attr( self::$photos[ $photo ][0] ) . '" loading="lazy" decoding="async" style="object-position:' . self::$photos[ $photo ][2] . '"><span class="fo-card__overlay ish-stack"><span class="fo-catbar" data-cat="' . $cat . '" aria-hidden="true"></span><span class="fo-card__title">' . esc_html( $title ) . '</span></span></span></a>';
		return '<div class="fo-grid">' . $card( 'phoneBirthday', 'creative', 'Birthday call concept' ) . $card( 'graduate', 'portraits', 'Studio portrait series' ) . '</div>';
	}

	/** Project.jsx:82-97 on the first project: previous and next are both the other one. */
	private static function prototypeAdjacent( array $prev, array $next ): string {
		$card = static fn( array $p, string $text ): string => '<a class="fo-card" href="x"><span class="fo-img ish-r-landscape"><img src="x" srcset="x" sizes="' . self::SIZES . '" alt="' . esc_attr( self::$photos[ $p[0] ][0] ) . '" loading="lazy" decoding="async" style="object-position:' . self::$photos[ $p[0] ][2] . '"></span><span class="fo-catbar" data-cat="' . $p[1] . '" aria-hidden="true"></span><h3 class="fo-card__title">' . esc_html( $p[2] ) . '</h3><p class="fo-card__text">' . $text . '</p></a>';
		return '<nav class="fo-section fo-mist" aria-labelledby="more-projects"><div class="fo-container"><div class="fo-heading"><p class="fo-eyebrow">More work</p><h2 id="more-projects" class="fo-h2">Previous &amp; next</h2></div><div class="fo-grid">'
			. $card( $prev, 'Previous project' ) . $card( $next, 'Next project' ) . '</div></div></nav>';
	}

	public function test_block_is_registered_with_both_variants_not_offered_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/project-cards' );
		$this->assertNotNull( $type );
		$this->assertSame( 3, $type->api_version );
		$this->assertFalse( $type->supports['inserter'] );
		$this->assertSame( array( 'overlay', 'adjacent' ), $type->attributes['variant']['enum'] );
		$this->assertSame( 'overlay', $type->attributes['variant']['default'] );
		$this->assertSame( array(), $type->attributes['ids']['default'] );
		$this->assertSame( 'More work', $type->attributes['eyebrow']['default'] );
		$this->assertSame( 'Previous & next', $type->attributes['title']['default'] );
		$this->assertContains( 'postId', $type->uses_context );
		$this->assertNotEmpty( $type->editor_script_handles );
	}

	public function test_published_reads_projects_by_menu_order_with_slug_title_cat_cover_and_url(): void {
		$this->seedProjects();
		$this->assertSame(
			array(
				array(
					'id'    => $this->project_ids['birthday-call-concept'],
					'slug'  => 'birthday-call-concept',
					'title' => 'Birthday call concept',
					'cat'   => 'creative',
					'cover' => $this->photo_ids['phoneBirthday'],
					'url'   => get_permalink( $this->project_ids['birthday-call-concept'] ),
				),
				array(
					'id'    => $this->project_ids['studio-portrait-series'],
					'slug'  => 'studio-portrait-series',
					'title' => 'Studio portrait series',
					'cat'   => 'portraits',
					'cover' => $this->photo_ids['graduate'],
					'url'   => get_permalink( $this->project_ids['studio-portrait-series'] ),
				),
			),
			Projects::published()
		);
	}

	public function test_published_keeps_explicit_ids_in_their_order_and_applies_the_limit(): void {
		$this->seedProjects();
		$third = $this->project( 'third', 'Third', 3, 'studio' );
		$ids   = array( $third, $this->project_ids['birthday-call-concept'], 999999, $third );
		$this->assertSame( array( 'third', 'birthday-call-concept' ), array_column( Projects::published( $ids ), 'slug' ) );
		$this->assertSame( array( 'birthday-call-concept' ), array_column( Projects::published( array(), 1 ), 'slug' ) );
	}

	public function test_drafts_untitled_protected_and_placeholders_where_not_allowed_are_left_out(): void {
		$this->seedProjects();
		$this->project( 'draft', 'Draft', 0, '', 0, 'draft' );
		$this->project( 'untitled', '', 0 );
		$protected = $this->project( 'protected', 'Protected', 0 );
		wp_update_post( array( 'ID' => $protected, 'post_password' => 'secret' ) );
		$this->assertSame( array( 'birthday-call-concept', 'studio-portrait-series' ), array_column( Projects::published(), 'slug' ) );

		remove_filter( 'ishot_booking_allow_placeholder_publish', '__return_true' );
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
		$this->assertSame( array(), Projects::published(), 'D31: imported prototype projects are never shown on production' );
		$this->assertSame( '', self::block() );
		update_post_meta( $this->project_ids['studio-portrait-series'], 'content_status', 'real' );
		$this->assertSame( array( 'studio-portrait-series' ), array_column( Projects::published(), 'slug' ), 'a real project is shown anywhere' );
		remove_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
	}

	public function test_published_is_empty_without_the_post_type(): void {
		$this->assertSame( array(), Projects::published( array(), 0, 'ishot_no_such_type' ) );
	}

	public function test_overlay_matches_the_prototype_featured_concepts(): void {
		$this->seedProjects();
		$html = self::block( array( 'ids' => array( $this->project_ids['birthday-call-concept'], $this->project_ids['studio-portrait-series'] ) ) );
		$this->assertSame( MarkupNormaliser::normalise( self::prototypeOverlay() ), MarkupNormaliser::normalise( $html ) );
		$xpath = self::xpath( $html );
		$this->assertSame(
			array( get_permalink( $this->project_ids['birthday-call-concept'] ), get_permalink( $this->project_ids['studio-portrait-series'] ) ),
			array_map( static fn( $a ) => $a->getAttribute( 'href' ), iterator_to_array( $xpath->query( '//a' ) ) )
		);
		$this->assertSame( array( 'creative', 'portraits' ), array_map( static fn( $s ) => $s->getAttribute( 'data-cat' ), iterator_to_array( $xpath->query( '//span[@class="fo-catbar"]' ) ) ) );
		$this->set_permalink_structure( '/%postname%/' );
		\IShot\Booking\Content\ContentTypes::register(); // its permastruct, as SiteSetupTest does
		try {
			$this->assertStringContainsString( '/work/birthday-call-concept/', self::block(), 'the project permalink (prototype /work/{slug})' );
		} finally {
			// $wp_rewrite is global and outlives the test: later tests (ProjectGalleryBlockTest) expect plain permalinks.
			$this->set_permalink_structure( '' );
			\IShot\Booking\Content\ContentTypes::register();
		}
	}

	public function test_overlay_without_ids_shows_the_first_two_projects(): void {
		$this->seedProjects();
		$this->project( 'third', 'Third', 3 );
		$this->assertSame( array( 'Birthday call concept', 'Studio portrait series' ), self::texts( self::xpath( self::block() ), '//span[@class="fo-card__title"]' ) );
		$this->assertSame( array( 'Third', 'Birthday call concept' ), self::texts( self::xpath( self::block( array( 'ids' => array( $this->project_ids['third'], $this->project_ids['birthday-call-concept'] ) ) ) ), '//span[@class="fo-card__title"]' ) );
	}

	/**
	 * Fix round 1 (review 3.3b r0, I-1): the Creative direction page names the two imported projects, which are
	 * placeholders and never shown on a live site (D31). When none of the named projects can be shown, the grid falls
	 * back to the first two published projects, so the owner's own approved work appears instead of an empty section.
	 */
	public function test_overlay_falls_back_to_the_first_two_published_when_no_named_project_is_shown(): void {
		$this->seedProjects();
		$named = array( $this->project_ids['birthday-call-concept'], $this->project_ids['studio-portrait-series'] );
		foreach ( array( array( 'real-one', 'Real one', 5 ), array( 'real-two', 'Real two', 6 ), array( 'real-three', 'Real three', 7 ) ) as $real ) {
			update_post_meta( $this->project( ...$real ), 'content_status', 'approved' );
		}
		remove_filter( 'ishot_booking_allow_placeholder_publish', '__return_true' );
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
		try {
			$this->assertSame( array( 'Real one', 'Real two' ), self::texts( self::xpath( self::block( array( 'ids' => $named ) ) ), '//span[@class="fo-card__title"]' ), 'named placeholders hidden: the first two published' );
			// One named project still shown: no fallback, the named one alone.
			update_post_meta( $named[1], 'content_status', 'approved' );
			$this->assertSame( array( 'Studio portrait series' ), self::texts( self::xpath( self::block( array( 'ids' => $named ) ) ), '//span[@class="fo-card__title"]' ) );
		} finally {
			remove_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
			add_filter( 'ishot_booking_allow_placeholder_publish', '__return_true' );
		}
		// Named drafts or deleted ids: the same fallback.
		$this->assertSame( array( 'Birthday call concept', 'Studio portrait series' ), self::texts( self::xpath( self::block( array( 'ids' => array( 999999 ) ) ) ), '//span[@class="fo-card__title"]' ) );
	}

	public function test_overlay_without_a_cover_shows_the_portrait_placeholder_with_the_overlay(): void {
		$this->project( 'no-cover', 'No cover', 1 );
		$xpath = self::xpath( self::block() );
		$frame = $xpath->query( '//a/span[@class="fo-img fo-img--ph ish-r-portrait"][@data-ratio="4:5"]' );
		$this->assertSame( 1, $frame->length );
		$this->assertSame( '', $frame->item( 0 )->getAttribute( 'aria-hidden' ), 'the frame holds the title: not hidden' );
		$this->assertSame( array( 'No cover' ), self::texts( $xpath, '//span[@class="fo-img fo-img--ph ish-r-portrait"]/span[@class="fo-card__overlay ish-stack"]/span[@class="fo-card__title"]' ) );
		$this->assertSame( array( '' ), array_map( static fn( $s ) => $s->getAttribute( 'data-cat' ), iterator_to_array( $xpath->query( '//span[@class="fo-catbar"]' ) ) ), 'no category: the transparent bar (Q-1/D32)' );
	}

	public function test_adjacent_matches_the_prototype_and_wraps_around_with_two_projects(): void {
		$this->seedProjects();
		$other = array( 'graduate', 'portraits', 'Studio portrait series' );
		$html  = self::block( array( 'variant' => 'adjacent' ), $this->project_ids['birthday-call-concept'] );
		$this->assertSame( MarkupNormaliser::normalise( self::prototypeAdjacent( $other, $other ) ), MarkupNormaliser::normalise( $html ) );
		$xpath = self::xpath( $html );
		$this->assertSame( 1, $xpath->query( '//nav[@aria-labelledby="more-projects"]//h2[@id="more-projects"]' )->length );
		$this->assertSame( array( 'portraits', 'portraits' ), array_map( static fn( $s ) => $s->getAttribute( 'data-cat' ), iterator_to_array( $xpath->query( '//span[@class="fo-catbar"]' ) ) ) );
		$url = get_permalink( $this->project_ids['studio-portrait-series'] );
		$this->assertSame( array( $url, $url ), array_map( static fn( $a ) => $a->getAttribute( 'href' ), iterator_to_array( $xpath->query( '//a' ) ) ) );
	}

	public function test_adjacent_wraps_around_by_menu_order_with_three_projects(): void {
		$this->seedProjects();
		$this->project( 'third', 'Third', 3, 'studio' );
		$titles = fn( string $slug ): array => self::texts( self::xpath( self::block( array( 'variant' => 'adjacent' ), $this->project_ids[ $slug ] ) ), '//h3' );
		$this->assertSame( array( 'Third', 'Studio portrait series' ), $titles( 'birthday-call-concept' ) );
		$this->assertSame( array( 'Birthday call concept', 'Third' ), $titles( 'studio-portrait-series' ) );
		$this->assertSame( array( 'Studio portrait series', 'Birthday call concept' ), $titles( 'third' ) );
	}

	public function test_adjacent_prints_nothing_with_fewer_than_two_projects_or_no_current_project(): void {
		$only = $this->project( 'only', 'Only', 1 );
		$this->assertSame( '', self::block( array( 'variant' => 'adjacent' ), $only ) );
		$this->seedProjects();
		$this->assertSame( '', self::block( array( 'variant' => 'adjacent' ) ), 'no postId context' );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertSame( '', self::block( array( 'variant' => 'adjacent' ), $page ), 'not a project' );
		$draft = $this->project( 'draft', 'Draft', 9, '', 0, 'draft' );
		$this->assertSame( '', self::block( array( 'variant' => 'adjacent' ), $draft ), 'a project not among the published ones' );
	}

	public function test_adjacent_heading_comes_from_the_attributes(): void {
		$this->seedProjects();
		$xpath = self::xpath( self::block( array( 'variant' => 'adjacent', 'eyebrow' => 'Keep <b>going</b>', 'title' => 'Other & more' ), $this->project_ids['birthday-call-concept'] ) );
		$this->assertSame( array( 'Keep <b>going</b>' ), self::texts( $xpath, '//p[@class="fo-eyebrow"]' ), 'escaped, not markup' );
		$this->assertSame( array( 'Other & more' ), self::texts( $xpath, '//h2' ) );
	}

	public function test_adjacent_without_a_cover_shows_the_landscape_placeholder(): void {
		$this->project( 'a', 'A', 1 );
		$b     = $this->project( 'b', 'B', 2 );
		$xpath = self::xpath( self::block( array( 'variant' => 'adjacent' ), $b ) );
		$this->assertSame( 2, $xpath->query( '//a/span[@class="fo-img fo-img--ph ish-r-landscape"][@aria-hidden="true"]' )->length );
	}

	public function test_titles_are_plain_text_and_escaped(): void {
		$id = $this->project( 'x', 'Fish <script>alert(1)</script> & chips', 1 );
		$this->project( 'y', 'Y', 2 );
		$html = self::block( array( 'ids' => array( $id ) ) );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertSame( array( 'Fish alert(1) & chips' ), self::texts( self::xpath( $html ), '//span[@class="fo-card__title"]' ) );
		$this->assertStringNotContainsString( '<script>', self::block( array( 'variant' => 'adjacent' ), $this->project_ids['y'] ) );
	}

	public function test_malformed_attributes_never_fail(): void {
		$this->seedProjects();
		$this->assertSame( array( 'Birthday call concept', 'Studio portrait series' ), self::texts( self::xpath( self::block( array( 'ids' => 'nope' ) ) ), '//span[@class="fo-card__title"]' ) );
		$this->assertSame( array(), ProjectCards::ids( array( 'ids' => array( 'a', -1, 0 ) ) ) );
		$this->assertSame( array( 3, 1 ), ProjectCards::ids( array( 'ids' => array( '3', 1, 3 ) ) ) );
		$this->assertSame( self::block(), self::block( array( 'variant' => 'bogus' ) ), 'an unknown variant is the default (block.json enum)' );
	}

	public function test_nothing_is_printed_without_projects(): void {
		$this->assertSame( '', self::block() );
	}
}
