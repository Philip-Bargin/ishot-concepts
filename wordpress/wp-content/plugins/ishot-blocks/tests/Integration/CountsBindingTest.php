<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\CountsBinding;
use IShot\Blocks\Portfolio;
use IShot\Blocks\Services;
use IShot\Blocks\Tests\Support\PrototypeContent;
use WP_UnitTestCase;

/**
 * Task 3.2, owner decision Q-3 (b), 2026-12-19: the `ishot/counts` block-bindings source. The stats row's two figures
 * (the prototype's "06 Signature services" and "07 Portfolio categories", src/data.js `stats` at eafae59) are counted
 * live: `services` from Services::published() (the services band's own list, with its read-time placeholder rule) and
 * `categories` from Portfolio::categories() (the project gallery's chips). Both are two-digit numerals as the prototype
 * writes them; a count of 0 resolves to '' so the theme leaves that stat out (inc/groups.php).
 */
final class CountsBindingTest extends WP_UnitTestCase {

	use PrototypeContent;

	/** A stats value paragraph bound to the source, as the stats pattern saves it. */
	private static function bound( string $key ): string {
		return '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"ishot/counts","args":{"key":"' . $key . '"}}}}} -->' . "\n" . '<p></p>' . "\n" . '<!-- /wp:paragraph -->';
	}

	public function set_up(): void {
		parent::set_up();
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_true' );
		foreach ( get_posts( array( 'post_type' => Services::POST_TYPE, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
		foreach ( get_terms( array( 'taxonomy' => Portfolio::TAXONOMY, 'hide_empty' => false, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_term( (int) $id, Portfolio::TAXONOMY );
		}
	}

	public function test_the_source_is_registered_with_the_two_keys(): void {
		$source = get_block_bindings_source( CountsBinding::SOURCE );
		$this->assertNotNull( $source );
		$this->assertSame( 'ishot/counts', $source->name );
		$this->assertSame( array( 'services', 'categories' ), CountsBinding::KEYS );
	}

	public function test_the_prototype_content_counts_as_the_prototype_figures(): void {
		$this->seedCategories();
		$this->seedServices();
		$this->assertSame( '06', CountsBinding::value( array( 'key' => 'services' ) ) );
		$this->assertSame( '07', CountsBinding::value( array( 'key' => 'categories' ) ) );
		$this->assertSame( '06', get_block_bindings_source( CountsBinding::SOURCE )->get_value( array( 'key' => 'services' ), null, 'content' ) );
	}

	public function test_services_follow_the_published_list(): void {
		$this->seedCategories();
		$this->seedServices();
		$extra = $this->seedService( 'extra', 'Extra session', 7 );
		$this->assertSame( '07', CountsBinding::value( array( 'key' => 'services' ) ), 'a published service is counted' );
		wp_update_post( array( 'ID' => $extra, 'post_status' => 'draft' ) );
		wp_update_post( array( 'ID' => $this->service_ids['s1'], 'post_status' => 'draft' ) );
		$this->assertSame( '05', CountsBinding::value( array( 'key' => 'services' ) ), 'an unpublished service is not' );
		$this->assertSame( count( Services::published() ), (int) CountsBinding::value( array( 'key' => 'services' ) ) );
	}

	public function test_services_keep_the_read_time_placeholder_rule(): void {
		$this->seedCategories();
		$this->seedServices();
		remove_filter( 'ishot_booking_allow_placeholder_publish', '__return_true' );
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
		$this->assertSame( '', CountsBinding::value( array( 'key' => 'services' ) ), 'placeholder services are not shown, so not counted' );
		update_post_meta( $this->service_ids['s2'], 'content_status', 'approved' );
		$this->assertSame( '01', CountsBinding::value( array( 'key' => 'services' ) ) );
	}

	public function test_categories_follow_the_gallery_chips(): void {
		$this->seedCategories();
		wp_insert_term( 'Events', Portfolio::TAXONOMY, array( 'slug' => 'events' ) );
		$this->assertSame( '08', CountsBinding::value( array( 'key' => 'categories' ) ) );
		$this->assertSame( count( Portfolio::categories() ), (int) CountsBinding::value( array( 'key' => 'categories' ) ) );
		wp_delete_term( (int) get_term_by( 'slug', 'events', Portfolio::TAXONOMY )->term_id, Portfolio::TAXONOMY );
		$this->assertSame( '07', CountsBinding::value( array( 'key' => 'categories' ) ) );
	}

	public function test_zero_is_empty_never_00(): void {
		$this->assertSame( '', CountsBinding::value( array( 'key' => 'services' ) ) );
		$this->assertSame( '', CountsBinding::value( array( 'key' => 'categories' ) ) );
	}

	public function test_format_is_two_digits(): void {
		$this->assertSame( '', CountsBinding::format( 0 ) );
		$this->assertSame( '', CountsBinding::format( -3 ) );
		$this->assertSame( '01', CountsBinding::format( 1 ) );
		$this->assertSame( '06', CountsBinding::format( 6 ) );
		$this->assertSame( '12', CountsBinding::format( 12 ) );
		$this->assertSame( '120', CountsBinding::format( 120 ) );
	}

	public function test_an_unknown_key_has_no_value(): void {
		$this->assertNull( CountsBinding::value( array( 'key' => 'projects' ) ) );
		$this->assertNull( CountsBinding::value( array() ) );
		$this->assertNull( CountsBinding::value( array( 'key' => array( 'services' ) ) ) );
	}

	public function test_without_the_booking_plugin_every_value_is_empty(): void {
		$this->seedCategories();
		$this->seedServices();
		$this->assertSame(
			array(
				'services'   => '',
				'categories' => '',
			),
			CountsBinding::values( 'no_such_post_type', 'no_such_taxonomy' )
		);
	}

	public function test_a_bound_paragraph_prints_the_count(): void {
		$this->seedCategories();
		$this->seedServices();
		$this->assertSame( '<p>06</p>', trim( do_blocks( self::bound( 'services' ) ) ) );
		$this->assertSame( '<p>07</p>', trim( do_blocks( self::bound( 'categories' ) ) ) );
	}

	public function test_the_editor_gets_the_same_values(): void {
		$this->seedCategories();
		$this->seedServices();
		$handle = generate_block_asset_handle( 'ishot/project-gallery', 'editorScript', 2 );
		$this->assertTrue( wp_script_is( $handle, 'registered' ), 'counts-bindings.js is the gallery block\'s third editorScript' );
		CountsBinding::editorData();
		$before = implode( '', (array) wp_scripts()->get_data( $handle, 'before' ) );
		$this->assertStringContainsString( 'window.ishotCountsBindings = {"services":"06","categories":"07"};', $before );
		$view = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/project-gallery/counts-bindings.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$this->assertStringContainsString( "name: 'ishot/counts'", $view );
		$this->assertStringContainsString( 'getValues', $view );
	}
}
