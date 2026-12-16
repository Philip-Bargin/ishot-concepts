<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\CategoryCards;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use IShot\Blocks\Tests\Support\PrototypeContent;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 2.4a: the `ishot/category-cards` block, Home's "Explore the work" grid (src/pages/Home.jsx:24-29, 110-114 and
 * CategoryCard, src/components/ui.jsx:119-128 at eafae59): one `a.fo-card` per category, its cover the category's
 * first portfolio photo by menu_order (R-2-17: the prototype's four featured photos), the category bar keyed by slug,
 * the name and the description.
 *
 * Accepted differences from the prototype's markup: the grid is `div.fo-grid.ish-reveal` (ruling R-2-3: the server
 * never prints `fo-reveal`, the reveal module adds it in the browser; its directives are dropped by the normaliser),
 * and a card links to the category archive (`/portfolio/{slug}/`, the prototype: `/portfolio/{slug}`).
 */
final class CategoryCardsBlockTest extends WP_UnitTestCase {

	use PrototypeContent;

	private const SIZES = '(min-width: 768px) 50vw, 100vw';

	/** Home.jsx:24-29: the featured categories and their photos. */
	private const FEATURED = array(
		'portraits' => 'burgundyLounge',
		'creative'  => 'phoneBirthday',
		'studio'    => 'graduate',
		'outdoor'   => 'denimSmile',
	);

	public function set_up(): void {
		parent::set_up();
		$this->seedCategories();
	}

	/** Home.jsx:110-114 as React serialises it, in the WordPress form (see the class doc). */
	private static function prototypeGrid( array $featured ): string {
		$cards = '';
		foreach ( $featured as $slug => $photo ) {
			list( $label, $blurb ) = self::$categories[ $slug ];
			$media                 = null === $photo
				? '<span class="fo-img fo-img--ph ish-r-landscape" data-ratio="4:3" aria-hidden="true"></span>'
				: '<span class="fo-img ish-r-landscape"><img src="x" srcset="x" sizes="' . self::SIZES . '" alt="' . esc_attr( self::$photos[ $photo ][0] ) . '" loading="lazy" decoding="async" style="object-position:' . self::$photos[ $photo ][2] . '"></span>';
			$cards                .= '<a class="fo-card" href="x">' . $media . '<span class="fo-catbar" data-cat="' . $slug . '" aria-hidden="true"></span>'
				. '<h3 class="fo-card__title">' . esc_html( $label ) . '</h3><p class="fo-card__text">' . esc_html( $blurb ) . '</p></a>';
		}
		return '<div class="fo-grid ish-reveal">' . $cards . '</div>';
	}

	private static function block( array $attributes = array() ): string {
		return trim( do_blocks( '<!-- wp:ishot/category-cards ' . ( array() === $attributes ? '' : wp_json_encode( $attributes ) . ' ' ) . '/-->' ) );
	}

	public function test_block_is_registered_as_a_section_part_not_offered_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/category-cards' );
		$this->assertNotNull( $type );
		$this->assertSame( 3, $type->api_version );
		$this->assertFalse( $type->supports['inserter'] );
		$this->assertStringContainsString( 'not offered in the inserter', (string) $type->description );
		$this->assertSame( array(), $type->attributes['slugs']['default'] );
		$this->assertNotEmpty( $type->editor_script_handles );
		$this->assertEmpty( $type->view_script_module_ids, 'the reveal is the shared @ishot/reveal module' );
	}

	public function test_the_featured_cards_match_the_prototype_explore_the_work_grid(): void {
		$this->seedPhotos();
		$html = self::block( array( 'slugs' => array_keys( self::FEATURED ) ) );
		$this->assertSame( MarkupNormaliser::normalise( self::prototypeGrid( self::FEATURED ) ), MarkupNormaliser::normalise( $html ) );
		$xpath = self::xpath( $html );
		$this->assertSame(
			array_map( static fn( $slug ) => get_term_link( $slug, 'ishot_category' ), array_keys( self::FEATURED ) ),
			array_map( static fn( $a ) => $a->getAttribute( 'href' ), iterator_to_array( $xpath->query( '//a' ) ) )
		);
		$this->assertSame( array_keys( self::FEATURED ), array_map( static fn( $s ) => $s->getAttribute( 'data-cat' ), iterator_to_array( $xpath->query( '//span[@class="fo-catbar"]' ) ) ) );
	}

	public function test_the_cover_is_the_categorys_first_photo_by_menu_order(): void {
		$this->seedPhotos();
		$this->assertSame( $this->photo_ids['burgundyLounge'], CategoryCards::cover( 'portraits' ), 'menu_order 1 before redFurSofa (6)' );
		$this->assertSame( $this->photo_ids['phoneBirthday'], CategoryCards::cover( 'creative' ) );
		wp_update_post( array( 'ID' => $this->photo_ids['redFurSofa'], 'menu_order' => 0 ) );
		$this->assertSame( $this->photo_ids['redFurSofa'], CategoryCards::cover( 'portraits' ), 'the owner reorders the media library' );
		$this->assertSame( 0, CategoryCards::cover( 'weddings' ) );
		foreach ( array( 'portraits', 'creative', 'studio', 'outdoor' ) as $slug ) {
			$this->assertSame( \IShot\Blocks\Portfolio::photos( $slug )[0]['id'], CategoryCards::cover( $slug ), "{$slug}: the first photo of its gallery" );
		}
		$this->assertSame( 0, CategoryCards::cover( 'portraits', 'ishot_no_such_taxonomy' ) );
	}

	public function test_a_category_without_a_photo_shows_the_landscape_placeholder(): void {
		$this->seedPhotos();
		$xpath = self::xpath( self::block( array( 'slugs' => array( 'weddings' ) ) ) );
		$this->assertSame( 1, $xpath->query( '//a/span[@class="fo-img fo-img--ph ish-r-landscape"][@data-ratio="4:3"][@aria-hidden="true"]' )->length );
		$this->assertSame( array( 'Weddings' ), self::texts( $xpath, '//h3' ) );
	}

	public function test_without_slugs_every_category_with_photos_is_listed_by_term_id(): void {
		$this->seedPhotos();
		$this->assertSame( array( 'Portraits', 'Creative concepts', 'Studio', 'Outdoor' ), self::texts( self::xpath( self::block() ), '//h3' ) );
	}

	public function test_slugs_keep_their_order_and_unknown_slugs_are_left_out(): void {
		$this->seedPhotos();
		$this->assertSame( array( 'Outdoor', 'Reels & films', 'Portraits' ), self::texts( self::xpath( self::block( array( 'slugs' => array( 'outdoor', 'nope', 'reels', 'portraits', 'outdoor' ) ) ) ), '//h3' ) );
	}

	public function test_an_empty_description_leaves_the_text_out(): void {
		wp_update_term( $this->term_ids['studio'], 'ishot_category', array( 'description' => '' ) );
		$xpath = self::xpath( self::block( array( 'slugs' => array( 'studio' ) ) ) );
		$this->assertSame( 0, $xpath->query( '//p' )->length );
		$this->assertSame( 1, $xpath->query( '//h3[@class="fo-card__title"]' )->length );
	}

	public function test_names_and_descriptions_are_plain_text(): void {
		wp_update_term( $this->term_ids['reels'], 'ishot_category', array( 'description' => 'Short <em>films</em> & reels' ) );
		$xpath = self::xpath( self::block( array( 'slugs' => array( 'reels' ) ) ) );
		$this->assertSame( array( 'Reels & films' ), self::texts( $xpath, '//h3' ) );
		$this->assertSame( array( 'Short films & reels' ), self::texts( $xpath, '//p' ) );
	}

	public function test_the_grid_is_handed_to_the_reveal_module_and_never_hidden_by_the_server(): void {
		$this->seedPhotos();
		$html = self::block();
		$this->assertStringContainsString( 'data-wp-interactive="ishot/reveal"', $html );
		$this->assertStringContainsString( 'data-wp-init="callbacks.observe"', $html );
		$this->assertStringNotContainsString( 'fo-reveal', $html );
	}

	public function test_nothing_is_printed_without_categories(): void {
		$this->assertSame( '', self::block(), 'no category has a photo' );
		$this->assertSame( '', self::block( array( 'slugs' => array( 'nope' ) ) ) );
		$this->assertSame( '', CategoryCards::render( array( 'available' => false, 'cards' => array() ) ) );
		$this->assertFalse( CategoryCards::data( array(), 'ishot_no_such_taxonomy' )['available'] );
	}

	public function test_malformed_attributes_never_fail(): void {
		$this->seedPhotos();
		$this->assertCount( 4, self::xpath( self::block( array( 'slugs' => 'portraits' ) ) )->query( '//a' ) );
		$this->assertSame( array( 'portraits' ), CategoryCards::slugs( array( 'slugs' => array( 'portraits', 3, array( 'x' ), '' ) ) ) );
	}

	public function test_values_are_escaped(): void {
		$html = CategoryCards::render(
			array(
				'available' => true,
				'cards'     => array(
					array(
						'slug'  => '"><script>',
						'label' => '<script>t</script>',
						'text'  => '<b>x</b>',
						'url'   => 'javascript:alert(1)',
						'cover' => 0,
					),
				),
			)
		);
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
	}
}
