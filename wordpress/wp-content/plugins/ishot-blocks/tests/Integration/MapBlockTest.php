<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\Map;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use IShot\Booking\Settings;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 3.3c and Q-8 (owner decision 2026-12-21): the `ishot/map` block, placed from the `place` attribute or else the
 * Studio address. The prototype's frame (src/pages/Contact.jsx:230-237 at eafae59) holds the place and a "Show map"
 * link; the prototype's Google embed is loaded by view.js only when the link is pressed.
 */
final class MapBlockTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	private static function frame( string $html ): \DOMElement {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		$el = $doc->getElementsByTagName( 'div' )->item( 0 );
		self::assertInstanceOf( \DOMElement::class, $el );
		return $el;
	}

	public function test_block_is_registered_with_a_place_attribute_and_not_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/map' );
		$this->assertNotNull( $type );
		$this->assertFalse( $type->supports['inserter'] );
		$this->assertSame( '', $type->attributes['place']['default'] );
		$this->assertNotEmpty( $type->editor_script_handles );
		$this->assertNotEmpty( $type->view_script_module_ids, 'Q-8: view.js loads the map on request' );
	}

	public function test_it_asks_before_loading_the_map(): void {
		$html = Map::render( 'Monrovia, Liberia' );
		$this->assertSame(
			MarkupNormaliser::normalise( '<div class="fo-img ish-r-wide ish-map"><div class="ish-map__ask"><p class="h5">Monrovia, Liberia</p><p class="small">The map comes from Google, which may set cookies.</p><a class="fo-btn fo-btn--primary fo-btn--sm" href="#">Show map</a></div></div>' ),
			MarkupNormaliser::normalise( $html )
		);
		$frame = self::frame( $html );
		$this->assertSame( 'https://www.google.com/maps?q=Monrovia%2C+Liberia&z=12&output=embed', $frame->getAttribute( 'data-ishot-map' ), 'the prototype embed, for view.js' );
		$this->assertSame( 'Map of Monrovia, Liberia', $frame->getAttribute( 'data-ishot-map-title' ) );
		$this->assertSame( 'Open in Google Maps', $frame->getAttribute( 'data-ishot-map-link' ), 'R-4: the link view.js leaves below the loaded map' );
		$this->assertSame( 'https://www.google.com/maps/search/?api=1&query=Monrovia%2C+Liberia', $frame->getElementsByTagName( 'a' )->item( 0 )->getAttribute( 'href' ), 'without JavaScript the link opens Google Maps' );
	}

	public function test_it_loads_nothing_from_google(): void {
		$this->assertDoesNotMatchRegularExpression( '/<(iframe|img|script|link|embed|object)\b|\ssrc=/i', Map::render( 'Monrovia, Liberia' ) );
	}

	public function test_the_place_is_encoded_and_escaped(): void {
		$frame = self::frame( Map::render( '1 "Broad" St & <Ashmun>, Monrovia' ) );
		$this->assertSame( 'Map of 1 "Broad" St & <Ashmun>, Monrovia', $frame->getAttribute( 'data-ishot-map-title' ) );
		$this->assertSame( 'https://www.google.com/maps?q=1+%22Broad%22+St+%26+%3CAshmun%3E%2C+Monrovia&z=12&output=embed', $frame->getAttribute( 'data-ishot-map' ) );
		$this->assertSame( '1 "Broad" St & <Ashmun>, Monrovia', $frame->getElementsByTagName( 'p' )->item( 0 )->textContent );
		$this->assertStringNotContainsString( '<Ashmun>', Map::render( '<Ashmun>' ) );
	}

	/** Review 3.3c r0, m-2: an address typed on several lines is one line in the title, the address shown and the query. */
	public function test_line_breaks_in_the_place_become_spaces(): void {
		$frame = self::frame( Map::render( "Broad Street,\r\n  Monrovia\nLiberia" ) );
		$this->assertSame( 'Map of Broad Street, Monrovia Liberia', $frame->getAttribute( 'data-ishot-map-title' ) );
		$this->assertSame( 'https://www.google.com/maps?q=Broad+Street%2C+Monrovia+Liberia&z=12&output=embed', $frame->getAttribute( 'data-ishot-map' ) );
	}

	public function test_an_empty_place_prints_nothing(): void {
		$this->assertSame( '', Map::render( '' ) );
		$this->assertSame( '', Map::render( "  \n " ) );
	}

	public function test_the_block_uses_the_attribute_else_the_studio_address(): void {
		$this->assertSame( '', trim( do_blocks( '<!-- wp:ishot/map /-->' ) ), 'no address' );
		Settings::update( array( 'studio_address' => 'Monrovia, Liberia' ) );
		$this->assertSame( 'Map of Monrovia, Liberia', self::frame( do_blocks( '<!-- wp:ishot/map /-->' ) )->getAttribute( 'data-ishot-map-title' ) );
		$this->assertSame( 'Map of Paynesville', self::frame( do_blocks( '<!-- wp:ishot/map {"place":"Paynesville"} /-->' ) )->getAttribute( 'data-ishot-map-title' ) );
		$this->assertSame( 'Map of Monrovia, Liberia', self::frame( Map::fromAttributes( array( 'place' => array( 'x' ) ) ) )->getAttribute( 'data-ishot-map-title' ), 'malformed attribute' );
		$this->assertSame( '', Map::fromAttributes( array(), 'IShot\\Booking\\NoSuchStudio' ), 'plugin not active, no place' );
	}
}
