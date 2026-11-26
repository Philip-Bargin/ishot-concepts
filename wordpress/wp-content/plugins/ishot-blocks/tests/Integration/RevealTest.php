<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\Reveal;
use WP_UnitTestCase;

/**
 * The scroll-reveal script module (src/components/Reveal.jsx at 50e60f4; ruling R-2-3): a progressive enhancement.
 * The server never prints fo-reveal; the module adds it (and is-in) in the browser.
 */
final class RevealTest extends WP_UnitTestCase {

	private static function printed(): string {
		ob_start();
		wp_script_modules()->print_import_map();
		wp_script_modules()->print_enqueued_script_modules();
		return (string) ob_get_clean();
	}

	public function test_the_module_is_registered_on_init_from_the_plugins_unbuilt_assets(): void {
		$this->assertSame( '@ishot/reveal', Reveal::MODULE );
		$this->assertFileExists( dirname( ISHOT_BLOCKS_FILE ) . '/assets/reveal.js' );
		$this->assertTrue( Reveal::isRegistered() );
		$this->assertTrue( Reveal::enqueue() );
		$printed = self::printed();
		$this->assertMatchesRegularExpression( '#<script type="module" src="[^"]*/ishot-blocks/assets/reveal\.js\?ver=[^"]+" id="@ishot/reveal-js-module"#', $printed );
		$this->assertStringContainsString( '"@wordpress\/interactivity"', $printed, 'the import map carries its dependency' );
		wp_dequeue_script_module( Reveal::MODULE );
	}

	public function test_the_directives_name_the_store_and_its_init_callback(): void {
		$this->assertSame(
			array(
				'data-wp-interactive' => 'ishot/reveal',
				'data-wp-init'        => 'callbacks.observe',
			),
			Reveal::DIRECTIVES
		);
	}

	public function test_the_module_uses_the_interactivity_store_and_never_hides_without_javascript(): void {
		$js = (string) file_get_contents( dirname( ISHOT_BLOCKS_FILE ) . '/assets/reveal.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$this->assertStringContainsString( "from '@wordpress/interactivity'", $js );
		$this->assertStringContainsString( "store( 'ishot/reveal'", $js );
		$this->assertStringContainsString( 'prefers-reduced-motion: reduce', $js );
		$this->assertStringContainsString( 'threshold: 0.15', $js );
	}
}
