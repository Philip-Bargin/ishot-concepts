<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\Map;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use IShot\Booking\Settings;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 3.3c and Q-8 (owner decision 2026-12-21): the `ishot/map` block, placed from the `place` attribute or else the
 * Studio address. The prototype's frame (src/pages/Contact.jsx:230-237 at eafae59) holds the owner's notice (R-3,
 * 2026-12-28) and a "Show map" button; the prototype's Google embed is loaded by view.js only when it is pressed. The
 * link to Google Maps below the frame needs neither the button nor JavaScript.
 */
final class MapBlockTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	private static function parse( string $html ): \DOMDocument {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		return $doc;
	}

	private static function frame( string $html ): \DOMElement {
		$el = self::parse( $html )->getElementsByTagName( 'div' )->item( 0 );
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
			MarkupNormaliser::normalise( '<div class="fo-img ish-r-wide ish-map"><div class="ish-map__ask"><p class="h5">Google Maps</p><p class="small">This map is provided by Google. If you choose to display it, your browser connects to Google, which receives your IP address and may use cookies.</p><button class="fo-btn fo-btn--primary fo-btn--sm">Show map</button></div></div><p class="small ish-map__link"><a href="#">Open in Google Maps</a></p>' ),
			MarkupNormaliser::normalise( (string) preg_replace( '/ aria-describedby="[^"]+"/', '', $html ) )
		);
		$frame = self::frame( $html );
		$this->assertSame( 'https://www.google.com/maps?q=Monrovia%2C+Liberia&z=12&output=embed', $frame->getAttribute( 'data-ishot-map' ), 'the prototype embed, for view.js' );
		$this->assertSame( 'Map of Monrovia, Liberia', $frame->getAttribute( 'data-ishot-map-title' ) );
		$this->assertSame( 0, $frame->getElementsByTagName( 'a' )->length, 'the link stands outside the frame, so loading the map leaves it alone' );
		$this->assertSame( 'https://www.google.com/maps/search/?api=1&query=Monrovia%2C+Liberia', $frame->ownerDocument->getElementsByTagName( 'a' )->item( 0 )->getAttribute( 'href' ) );
	}

	/** The notice is read with the button, and two maps on one page keep their own. */
	public function test_the_button_is_described_by_the_notice(): void {
		$ids = array();
		foreach ( array( 'Monrovia', 'Paynesville' ) as $place ) {
			$frame  = self::frame( Map::render( $place ) );
			$button = $frame->getElementsByTagName( 'button' )->item( 0 );
			$this->assertSame( 'button', $button->getAttribute( 'type' ), 'never sends a form' );
			$notice = $frame->getElementsByTagName( 'p' )->item( 1 );
			$this->assertSame( $notice->getAttribute( 'id' ), $button->getAttribute( 'aria-describedby' ) );
			$ids[] = $notice->getAttribute( 'id' );
		}
		$this->assertNotSame( '', $ids[0] );
		$this->assertNotSame( $ids[0], $ids[1] );
	}

	/** R-3 (owner's text, 2026-12-28): offered in Settings, Privacy, Policy guide. */
	public function test_the_privacy_policy_guide_has_a_google_maps_section(): void {
		$this->assertNotFalse( has_action( 'admin_init', array( Map::class, 'policyText' ) ) );
		$html = Map::policyHtml();
		$this->assertStringStartsWith( '<h2>Google Maps</h2><p>', $html );
		$this->assertSame(
			"Google MapsOur Contact page offers an interactive map provided by Google. The map does not load until you choose to display it. When activated, your browser connects to Google's servers, which may receive your IP address, browser information and other technical data. Google may also use cookies in connection with its services. You can view our contact information without loading the map. For more information, see Google's Privacy Policy.",
			html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES )
		);
		$link = self::parse( $html )->getElementsByTagName( 'a' );
		$this->assertSame( 1, $link->length );
		$this->assertSame( 'https://policies.google.com/privacy', $link->item( 0 )->getAttribute( 'href' ) );
		$this->assertSame( "Google's Privacy Policy", $link->item( 0 )->textContent );
		$this->assertSame( $html, wp_kses_post( $html ), 'nothing WordPress would strip from a page' );
	}

	public function test_the_section_reaches_the_policy_guide(): void {
		global $wp_actions;
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		$before = $wp_actions['admin_init'] ?? null;
		set_current_screen( 'options-privacy' );
		$wp_actions['admin_init'] = 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress takes the text only then; running the action itself does much more.
		Map::policyText();
		if ( null === $before ) {
			unset( $wp_actions['admin_init'] );
		}
		set_current_screen( 'front' );
		$texts = array_column( \WP_Privacy_Policy_Content::get_suggested_policy_text(), 'policy_text', 'plugin_name' );
		$this->assertSame( Map::policyHtml(), $texts['iShot Blocks'] ?? '' );
	}

	public function test_it_loads_nothing_from_google(): void {
		$this->assertDoesNotMatchRegularExpression( '/<(iframe|img|script|link|embed|object)\b|\ssrc=/i', Map::render( 'Monrovia, Liberia' ) );
	}

	public function test_the_place_is_encoded_and_escaped(): void {
		$frame = self::frame( Map::render( '1 "Broad" St & <Ashmun>, Monrovia' ) );
		$this->assertSame( 'Map of 1 "Broad" St & <Ashmun>, Monrovia', $frame->getAttribute( 'data-ishot-map-title' ) );
		$this->assertSame( 'https://www.google.com/maps?q=1+%22Broad%22+St+%26+%3CAshmun%3E%2C+Monrovia&z=12&output=embed', $frame->getAttribute( 'data-ishot-map' ) );
		$this->assertSame( 'https://www.google.com/maps/search/?api=1&query=1+%22Broad%22+St+%26+%3CAshmun%3E%2C+Monrovia', $frame->ownerDocument->getElementsByTagName( 'a' )->item( 0 )->getAttribute( 'href' ) );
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
