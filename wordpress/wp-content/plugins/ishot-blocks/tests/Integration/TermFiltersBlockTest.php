<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\Tests\Support\PrototypeContent;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 3.5a: the `ishot/term-filters` block (R-3-16): the journal's category chips (src/pages/Journal.jsx:90-96 at
 * eafae59) as links to the category archives, `aria-current="page"` on the shown one.
 */
final class TermFiltersBlockTest extends WP_UnitTestCase {

	use PrototypeContent;

	private int $guides = 0;
	private int $behind = 0;

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/journal/%postname%/' );
		create_initial_taxonomies(); // the category base follows the new permalink front, as on the next page load
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Journal', 'post_name' => 'journal' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Home' ) ) );
		update_option( 'page_for_posts', $page );
		$this->guides = self::factory()->category->create( array( 'name' => 'Guides', 'slug' => 'guides' ) );
		$this->behind = self::factory()->category->create( array( 'name' => 'Behind & beyond', 'slug' => 'behind' ) );
		self::factory()->category->create( array( 'name' => 'Empty', 'slug' => 'empty' ) );
		self::factory()->post->create( array( 'post_category' => array( $this->guides ) ) );
		self::factory()->post->create( array( 'post_category' => array( $this->behind ) ) );
	}

	private static function block( string $attrs = '' ): string {
		return trim( do_blocks( '<!-- wp:ishot/term-filters ' . ( '' === $attrs ? '' : $attrs . ' ' ) . '/-->' ) );
	}

	/** @return list<array{string, string, string}> label, path, aria-current */
	private static function chips( string $html ): array {
		$out = array();
		foreach ( self::xpath( $html )->query( '//div/a[@class="fo-chip"]' ) as $a ) {
			$out[] = array( $a->textContent, (string) wp_parse_url( $a->getAttribute( 'href' ), PHP_URL_PATH ), $a->getAttribute( 'aria-current' ) );
		}
		return $out;
	}

	public function test_block_is_registered_with_the_journal_defaults_and_not_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/term-filters' );
		$this->assertNotNull( $type );
		$this->assertFalse( $type->supports['inserter'] );
		$this->assertSame( array( 'category', 'Filter posts by category', 'All' ), array( $type->attributes['taxonomy']['default'], $type->attributes['label']['default'], $type->attributes['allLabel']['default'] ) );
	}

	public function test_on_the_posts_page_all_is_current_and_only_non_empty_terms_show(): void {
		$this->go_to( get_permalink( (int) get_option( 'page_for_posts' ) ) );
		$html = self::block();
		$this->assertStringStartsWith( '<div class="fo-filters" role="group" aria-label="Filter posts by category">', $html );
		$this->assertSame(
			array(
				array( 'All', '/journal/', 'page' ),
				array( 'Guides', '/journal/category/guides/', '' ),
				array( 'Behind & beyond', '/journal/category/behind/', '' ),
			),
			self::chips( $html )
		);
	}

	public function test_on_a_category_archive_its_chip_is_current(): void {
		$this->go_to( get_term_link( $this->behind ) );
		$this->assertSame( array( '', '', 'page' ), array_column( self::chips( self::block() ), 2 ) );
	}

	public function test_elsewhere_nothing_is_current(): void {
		$this->go_to( home_url( '/' ) );
		$this->assertSame( array( '', '', '' ), array_column( self::chips( self::block() ), 2 ), 'the static front page' );
		$tag = self::factory()->tag->create_and_get( array( 'name' => 'Studio' ) );
		self::factory()->post->create( array( 'tags_input' => array( 'Studio' ), 'post_category' => array( $this->guides ) ) );
		$this->go_to( get_term_link( $tag ) );
		$this->assertSame( array( '', '', '' ), array_column( self::chips( self::block() ), 2 ), 'a tag archive' );
	}

	public function test_no_terms_or_an_unknown_taxonomy_prints_nothing(): void {
		$this->assertSame( '', self::block( '{"taxonomy":"no-such-taxonomy"}' ) );
		$this->assertSame( '', self::block( '{"taxonomy":"post_tag"}' ), 'no tag in use' );
	}

	public function test_labels_are_attributes_and_escaped(): void {
		$html = self::block( '{"label":"By \u003cb\u003e topic","allLabel":"Every \u0026 all"}' );
		$this->assertStringContainsString( 'aria-label="By &lt;b&gt; topic"', $html );
		$this->assertStringContainsString( '>Every &amp; all</a>', $html );
	}

	public function test_a_category_holding_only_placeholder_posts_has_no_chip_where_placeholders_are_hidden(): void {
		foreach ( get_posts( array( 'category' => $this->behind ) ) as $post ) {
			update_post_meta( $post->ID, 'content_status', 'placeholder' );
		}
		$this->go_to( get_permalink( (int) get_option( 'page_for_posts' ) ) );
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
		$this->assertSame( array( 'All', 'Guides' ), array_column( self::chips( self::block() ), 0 ) );
		remove_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_true' );
		$this->assertSame( array( 'All', 'Guides', 'Behind & beyond' ), array_column( self::chips( self::block() ), 0 ) );
	}
}
