<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\StudioBinding;
use IShot\Booking\Settings;
use WP_UnitTestCase;

/**
 * The `ishot/studio` block-bindings source (Task 2.3a): the recent-work heading's Instagram button (src/pages/Home.jsx:130-133
 * at eafae59) reads its address from Studio::details() `instagram_url`, and is not printed when that address is empty
 * (the theme's bound-button filter, inc/buttons.php; never a dead link).
 */
final class StudioBindingTest extends WP_UnitTestCase {

	private const INSTAGRAM = 'https://www.instagram.com/ishot_concept/';

	/** The fixture's bound text button, as the block editor saves it (no address of its own). */
	private const BUTTON = '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button {"className":"is-style-text","linkTarget":"_blank","rel":"noreferrer noopener","metadata":{"bindings":{"url":{"source":"ishot/studio","args":{"key":"instagram_url"}}}}} --><div class="wp-block-button is-style-text"><a class="wp-block-button__link wp-element-button" target="_blank" rel="noreferrer noopener">Instagram</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	public function test_the_source_is_registered(): void {
		$source = get_block_bindings_source( StudioBinding::SOURCE );
		$this->assertNotNull( $source );
		$this->assertSame( 'ishot/studio', $source->name );
		$this->assertSame( array( 'instagram_url' ), StudioBinding::KEYS );
	}

	public function test_instagram_url_is_the_studio_setting(): void {
		Settings::update( array( 'studio_instagram_url' => self::INSTAGRAM ) );
		$this->assertSame( self::INSTAGRAM, StudioBinding::value( array( 'key' => 'instagram_url' ) ) );
		$this->assertSame( self::INSTAGRAM, get_block_bindings_source( StudioBinding::SOURCE )->get_value( array( 'key' => 'instagram_url' ), null, 'url' ) );
	}

	public function test_an_unset_value_is_empty_never_a_guess(): void {
		$this->assertSame( '', StudioBinding::value( array( 'key' => 'instagram_url' ) ) );
	}

	public function test_an_unknown_key_has_no_value(): void {
		$this->assertNull( StudioBinding::value( array( 'key' => 'phone' ) ), 'only the listed keys' );
		$this->assertNull( StudioBinding::value( array() ) );
		$this->assertNull( StudioBinding::value( array( 'key' => array( 'instagram_url' ) ) ) );
	}

	public function test_without_the_booking_plugin_every_value_is_empty(): void {
		Settings::update( array( 'studio_instagram_url' => self::INSTAGRAM ) );
		$this->assertSame( array( 'instagram_url' => '' ), StudioBinding::values( 'IShot\\Booking\\NoSuchStudio' ) );
		$this->assertSame( array( 'instagram_url' => self::INSTAGRAM ), StudioBinding::values() );
	}

	public function test_a_bound_button_links_to_the_studio_instagram_in_a_new_tab(): void {
		Settings::update( array( 'studio_instagram_url' => self::INSTAGRAM ) );
		$tags = new \WP_HTML_Tag_Processor( do_blocks( self::BUTTON ) );
		$this->assertTrue( $tags->next_tag( array( 'tag_name' => 'A' ) ) );
		$this->assertSame( self::INSTAGRAM, $tags->get_attribute( 'href' ) );
		$this->assertSame( '_blank', $tags->get_attribute( 'target' ) );
	}

	/** Brief 2.3a: an empty URL drops the button (the theme's filter; the theme is active in this suite). */
	public function test_an_empty_url_drops_the_button_and_its_wrapper(): void {
		if ( ! function_exists( 'ishot_theme_drop_empty_bound_button' ) ) {
			$this->markTestSkipped( 'The ishot-concept theme is not active.' );
		}
		$html = do_blocks( self::BUTTON );
		$this->assertStringNotContainsString( 'Instagram', $html );
		$this->assertStringNotContainsString( '<a', $html, 'no dead link' );
		$this->assertSame( '', trim( $html ), 'no empty Buttons wrapper either' );
	}

	public function test_the_editor_gets_the_same_values(): void {
		Settings::update( array( 'studio_instagram_url' => self::INSTAGRAM ) );
		$handle = generate_block_asset_handle( 'ishot/project-gallery', 'editorScript', 1 );
		$this->assertTrue( wp_script_is( $handle, 'registered' ), 'studio-bindings.js is the gallery block\'s second editorScript' );
		StudioBinding::editorData();
		$before = implode( '', (array) wp_scripts()->get_data( $handle, 'before' ) );
		$this->assertStringContainsString( 'window.ishotStudioBindings = {"instagram_url":"https:\/\/www.instagram.com\/ishot_concept\/"};', $before );
		$view = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/project-gallery/studio-bindings.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$this->assertStringContainsString( "name: 'ishot/studio'", $view );
		$this->assertStringContainsString( 'getValues', $view );
	}
}
