<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\Map;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use IShot\Booking\Settings;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 3.3c: the `ishot/map` block (src/pages/Contact.jsx:230-237 at eafae59; R-3-22): the prototype's Google Maps
 * embed, placed from the `place` attribute or else the Studio address. Visitor privacy on production is Q-8.
 */
final class MapBlockTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	private static function iframe( string $html ): \DOMElement {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		$el = $doc->getElementsByTagName( 'iframe' )->item( 0 );
		self::assertInstanceOf( \DOMElement::class, $el );
		return $el;
	}

	public function test_block_is_registered_with_a_place_attribute_and_not_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/map' );
		$this->assertNotNull( $type );
		$this->assertFalse( $type->supports['inserter'] );
		$this->assertSame( '', $type->attributes['place']['default'] );
		$this->assertNotEmpty( $type->editor_script_handles );
	}

	public function test_it_is_the_prototype_embed(): void {
		$html = Map::render( 'Monrovia, Liberia' );
		$this->assertSame(
			MarkupNormaliser::normalise( '<div class="fo-img ish-r-wide"><iframe title="Map of Monrovia, Liberia" src="https://www.google.com/maps?q=Monrovia,+Liberia&amp;z=12&amp;output=embed" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe></div>' ),
			MarkupNormaliser::normalise( $html )
		);
		$iframe = self::iframe( $html );
		$this->assertSame( 'Map of Monrovia, Liberia', $iframe->getAttribute( 'title' ) );
		$this->assertSame( 'https://www.google.com/maps?q=Monrovia%2C+Liberia&z=12&output=embed', $iframe->getAttribute( 'src' ) );
		$this->assertSame( 'strict-origin-when-cross-origin', $iframe->getAttribute( 'referrerpolicy' ) );
		$this->assertSame( 'lazy', $iframe->getAttribute( 'loading' ) );
	}

	public function test_the_place_is_encoded_and_escaped(): void {
		$iframe = self::iframe( Map::render( '1 "Broad" St & <Ashmun>, Monrovia' ) );
		$this->assertSame( 'Map of 1 "Broad" St & <Ashmun>, Monrovia', $iframe->getAttribute( 'title' ) );
		$this->assertSame( 'https://www.google.com/maps?q=1+%22Broad%22+St+%26+%3CAshmun%3E%2C+Monrovia&z=12&output=embed', $iframe->getAttribute( 'src' ) );
		$this->assertStringNotContainsString( '<Ashmun>', Map::render( '<Ashmun>' ) );
	}

	public function test_an_empty_place_prints_nothing(): void {
		$this->assertSame( '', Map::render( '' ) );
		$this->assertSame( '', Map::render( "  \n " ) );
	}

	public function test_the_block_uses_the_attribute_else_the_studio_address(): void {
		$this->assertSame( '', trim( do_blocks( '<!-- wp:ishot/map /-->' ) ), 'no address' );
		Settings::update( array( 'studio_address' => 'Monrovia, Liberia' ) );
		$this->assertSame( 'Map of Monrovia, Liberia', self::iframe( do_blocks( '<!-- wp:ishot/map /-->' ) )->getAttribute( 'title' ) );
		$this->assertSame( 'Map of Paynesville', self::iframe( do_blocks( '<!-- wp:ishot/map {"place":"Paynesville"} /-->' ) )->getAttribute( 'title' ) );
		$this->assertSame( 'Map of Monrovia, Liberia', self::iframe( Map::fromAttributes( array( 'place' => array( 'x' ) ) ) )->getAttribute( 'title' ), 'malformed attribute' );
		$this->assertSame( '', Map::fromAttributes( array(), 'IShot\\Booking\\NoSuchStudio' ), 'plugin not active, no place' );
	}
}
