<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\ContactDetails;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use IShot\Booking\Settings;
use IShot\Booking\Studio;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/** The `ishot/contact-details` block, footer variant: the Visit column lines of Footer.jsx at 50e60f4. */
final class ContactDetailsBlockTest extends WP_UnitTestCase {

	private const ADDRESS = 'Monrovia, Liberia';
	private const PHONE   = '0881405259';
	private const EMAIL   = 'ishotconcept01@gmail.com';

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	/** The prototype's Visit lines with its own data (src/data.js `contact`), as React serialises them. */
	private static function prototype(): string {
		return '<span class="small">' . self::ADDRESS . '</span><a href="tel:' . self::PHONE . '">' . self::PHONE . '</a><a href="mailto:' . self::EMAIL . '">' . self::EMAIL . '</a>';
	}

	/** @return array{phone: string, phone_href: ?string, email: string, address: string} */
	private static function details( array $overrides = array() ): array {
		return array_merge(
			array(
				'phone'      => self::PHONE,
				'phone_href' => 'tel:' . self::PHONE,
				'email'      => self::EMAIL,
				'address'    => self::ADDRESS,
			),
			$overrides
		);
	}

	private static function fillStudio(): void {
		Settings::update(
			array(
				'studio_phone'        => self::PHONE,
				'studio_public_email' => self::EMAIL,
				'studio_address'      => self::ADDRESS,
			)
		);
	}

	public function test_block_is_registered_from_the_plugin_build_with_a_footer_variant(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/contact-details' );
		$this->assertNotNull( $type );
		$this->assertSame( 'footer', $type->attributes['variant']['default'] );
		$this->assertNotEmpty( $type->editor_script_handles, 'the Site Editor needs an editorScript' );
	}

	public function test_footer_variant_matches_the_prototype(): void {
		$html = ContactDetails::render( self::details(), 'footer' );
		$this->assertSame( MarkupNormaliser::normalise( self::prototype() ), MarkupNormaliser::normalise( $html ) );
		$this->assertSame( self::prototype(), $html );
	}

	public function test_block_reads_the_studio_details(): void {
		self::fillStudio();
		$this->assertSame( self::prototype(), trim( do_blocks( '<!-- wp:ishot/contact-details {"variant":"footer"} /-->' ) ) );
		$this->assertSame( self::prototype(), trim( do_blocks( '<!-- wp:ishot/contact-details /-->' ) ), 'footer is the default variant' );
	}

	/** @return array<string, array{0: string, 1: string}> */
	public static function emptyFields(): array {
		return array(
			'no address' => array( 'address', '<a href="tel:' . self::PHONE . '">' . self::PHONE . '</a><a href="mailto:' . self::EMAIL . '">' . self::EMAIL . '</a>' ),
			'no phone'   => array( 'phone', '<span class="small">' . self::ADDRESS . '</span><a href="mailto:' . self::EMAIL . '">' . self::EMAIL . '</a>' ),
			'no email'   => array( 'email', '<span class="small">' . self::ADDRESS . '</span><a href="tel:' . self::PHONE . '">' . self::PHONE . '</a>' ),
		);
	}

	/** @dataProvider emptyFields */
	public function test_an_empty_field_omits_its_line( string $field, string $expected ): void {
		$overrides = array( $field => '' );
		if ( 'phone' === $field ) {
			$overrides['phone_href'] = null;
		}
		$this->assertSame( $expected, ContactDetails::render( self::details( $overrides ), 'footer' ) );
	}

	public function test_all_fields_empty_prints_nothing(): void {
		$this->assertSame( '', ContactDetails::render( array( 'phone' => '', 'phone_href' => null, 'email' => '', 'address' => '' ), 'footer' ) );
		$this->assertSame( '', trim( do_blocks( '<!-- wp:ishot/contact-details /-->' ) ), 'empty Studio details' );
	}

	public function test_a_phone_without_a_dialable_href_prints_as_text(): void {
		$html = ContactDetails::render( self::details( array( 'phone' => 'Ask in the studio', 'phone_href' => null ) ), 'footer' );
		$this->assertStringContainsString( '<span>Ask in the studio</span>', $html );
		$this->assertStringNotContainsString( 'tel:', $html );
	}

	public function test_values_are_escaped(): void {
		$html = ContactDetails::render(
			array(
				'phone'      => '<b>1</b>',
				'phone_href' => 'javascript:alert(1)',
				'email'      => 'a"@b.co',
				'address'    => '<script>x</script>',
			),
			'footer'
		);
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
		$this->assertStringNotContainsString( 'a"@', $html );
	}

	public function test_an_unknown_variant_falls_back_to_footer(): void {
		$this->assertSame( self::prototype(), ContactDetails::render( self::details(), 'nope' ) );
	}

	public function test_without_the_booking_plugin_the_footer_has_the_saved_details(): void {
		self::fillStudio();
		$this->assertStringContainsString( self::EMAIL, ContactDetails::fromStudio( 'footer', 'IShot\\Booking\\NoSuchStudio' ), 'the saved details' );
		$this->assertSame( self::prototype(), ContactDetails::fromStudio( 'footer' ) );
	}

	public function test_markup_is_the_same_for_guests_and_logged_in_users(): void {
		self::fillStudio();
		$guest = do_blocks( '<!-- wp:ishot/contact-details /-->' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( $guest, do_blocks( '<!-- wp:ishot/contact-details /-->' ) );
	}

	// ---- Contact variant (src/pages/Contact.jsx:200-218 at eafae59) ----

	/** The prototype's contact list with its own data, as React serialises it (`&` becomes `&amp;`). */
	private static function prototypeContact(): string {
		return '<div class="ish-contact-list">'
			. '<div><p class="h5 fo-display">Studio</p><p class="small fo-muted">' . self::ADDRESS . ' · studio &amp; on-location</p></div>'
			. '<div><p class="h5 fo-display">Phone</p><a class="small" href="tel:' . self::PHONE . '">' . self::PHONE . '</a><p class="small fo-muted">Call or WhatsApp</p></div>'
			. '<div><p class="h5 fo-display">Email</p><a class="small" href="mailto:' . self::EMAIL . '">' . self::EMAIL . '</a></div>'
			. '</div>';
	}

	/** @return array{addressNote: string, phoneNote: string} */
	private static function notes( array $overrides = array() ): array {
		return array_merge(
			array(
				'addressNote' => 'studio & on-location',
				'phoneNote'   => 'Call or WhatsApp',
			),
			$overrides
		);
	}

	public function test_the_block_offers_the_contact_variant_and_its_note_attributes(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/contact-details' );
		$this->assertSame( array( 'footer', 'contact' ), $type->attributes['variant']['enum'] );
		$this->assertSame( 'studio & on-location', $type->attributes['addressNote']['default'] );
		$this->assertSame( 'Call or WhatsApp', $type->attributes['phoneNote']['default'] );
		$this->assertFalse( $type->supports['inserter'], 'part of the Contact page section (Stage 3): not in the inserter' );
	}

	public function test_contact_variant_matches_the_prototype(): void {
		$html = ContactDetails::render( self::details(), 'contact', self::notes() );
		$this->assertSame( MarkupNormaliser::normalise( self::prototypeContact() ), MarkupNormaliser::normalise( $html ) );
		$this->assertSame( self::prototypeContact(), $html );
	}

	public function test_contact_block_reads_the_studio_details_and_the_default_notes(): void {
		self::fillStudio();
		$this->assertSame( self::prototypeContact(), trim( do_blocks( '<!-- wp:ishot/contact-details {"variant":"contact"} /-->' ) ) );
	}

	public function test_contact_block_takes_the_notes_from_its_attributes(): void {
		self::fillStudio();
		$html = do_blocks( '<!-- wp:ishot/contact-details {"variant":"contact","addressNote":"by appointment","phoneNote":"Calls only"} /-->' );
		$this->assertStringContainsString( '<p class="small fo-muted">' . self::ADDRESS . ' · by appointment</p>', $html );
		$this->assertStringContainsString( '<p class="small fo-muted">Calls only</p>', $html );
	}

	/** @return array<string, array{0: string, 1: string}> */
	public static function emptyContactFields(): array {
		$studio = '<div><p class="h5 fo-display">Studio</p><p class="small fo-muted">' . self::ADDRESS . ' · studio &amp; on-location</p></div>';
		$phone  = '<div><p class="h5 fo-display">Phone</p><a class="small" href="tel:' . self::PHONE . '">' . self::PHONE . '</a><p class="small fo-muted">Call or WhatsApp</p></div>';
		$email  = '<div><p class="h5 fo-display">Email</p><a class="small" href="mailto:' . self::EMAIL . '">' . self::EMAIL . '</a></div>';
		return array(
			'no address' => array( 'address', '<div class="ish-contact-list">' . $phone . $email . '</div>' ),
			'no phone'   => array( 'phone', '<div class="ish-contact-list">' . $studio . $email . '</div>' ),
			'no email'   => array( 'email', '<div class="ish-contact-list">' . $studio . $phone . '</div>' ),
		);
	}

	/** @dataProvider emptyContactFields */
	public function test_contact_an_empty_field_omits_its_group( string $field, string $expected ): void {
		$overrides = array( $field => '' );
		if ( 'phone' === $field ) {
			$overrides['phone_href'] = null;
		}
		$this->assertSame( $expected, ContactDetails::render( self::details( $overrides ), 'contact', self::notes() ) );
	}

	public function test_contact_all_fields_empty_prints_nothing(): void {
		$this->assertSame( '', ContactDetails::render( array( 'phone' => '', 'phone_href' => null, 'email' => '', 'address' => '' ), 'contact', self::notes() ) );
		$this->assertSame( '', trim( do_blocks( '<!-- wp:ishot/contact-details {"variant":"contact"} /-->' ) ), 'empty Studio details' );
	}

	public function test_contact_empty_notes_are_left_out(): void {
		$html = ContactDetails::render( self::details(), 'contact', self::notes( array( 'addressNote' => '  ', 'phoneNote' => '' ) ) );
		$this->assertStringContainsString( '<p class="small fo-muted">' . self::ADDRESS . '</p>', $html );
		$this->assertStringNotContainsString( ' · ', $html );
		$this->assertSame( 1, substr_count( $html, 'fo-muted' ), 'only the address line is muted' );
		$this->assertStringContainsString( '<a class="small" href="tel:' . self::PHONE . '">' . self::PHONE . '</a></div>', $html, 'no empty phone note' );
	}

	public function test_contact_a_phone_without_a_dialable_href_prints_as_text(): void {
		$html = ContactDetails::render( self::details( array( 'phone' => 'Ask in the studio', 'phone_href' => null ) ), 'contact', self::notes() );
		$this->assertStringContainsString( '<p class="h5 fo-display">Phone</p><span class="small">Ask in the studio</span>', $html );
		$this->assertStringNotContainsString( 'tel:', $html );
	}

	public function test_contact_values_and_notes_are_escaped(): void {
		$html = ContactDetails::render(
			array(
				'phone'      => '<b>1</b>',
				'phone_href' => 'javascript:alert(1)',
				'email'      => 'a"@b.co',
				'address'    => '<script>x</script>',
			),
			'contact',
			self::notes( array( 'addressNote' => '<i>n</i>', 'phoneNote' => '<img src=x>' ) )
		);
		foreach ( array( '<script>', '<b>', 'javascript:', 'a"@', '<i>', '<img' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $html );
		}
	}

	public function test_the_footer_variant_ignores_the_notes(): void {
		$this->assertSame( self::prototype(), ContactDetails::render( self::details(), 'footer', self::notes() ) );
		self::fillStudio();
		$this->assertSame( self::prototype(), trim( do_blocks( '<!-- wp:ishot/contact-details {"variant":"footer","addressNote":"x","phoneNote":"y"} /-->' ) ) );
	}

	/**
	 * Fix round 1, quality M2: inside a contentOnly section (the Contact page section, D6) a block with no content-role
	 * attribute cannot be selected, so the notes must be content attributes to stay editable. The variant is not.
	 */
	public function test_the_notes_are_content_attributes_and_the_variant_is_not(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/contact-details' );
		$this->assertSame( 'content', $type->attributes['addressNote']['role'] ?? null );
		$this->assertSame( 'content', $type->attributes['phoneNote']['role'] ?? null );
		$this->assertArrayNotHasKey( 'role', $type->attributes['variant'] );
	}

	/**
	 * Fix round 1, quality M7(c): the Contact page is a public surface; outside local and development the contact
	 * variant prints no value the studio has not confirmed (Studio::details() holds them back), and nothing at all when
	 * none is confirmed.
	 */
	public function test_contact_variant_hides_unconfirmed_values_outside_local_and_development(): void {
		self::fillStudio();
		Settings::update( array( 'studio_unconfirmed' => array( 'phone', 'address' ) ) );
		$production = static fn(): string => 'production';
		add_filter( Studio::ENVIRONMENT_FILTER, $production );
		try {
			$html = trim( do_blocks( '<!-- wp:ishot/contact-details {"variant":"contact"} /-->' ) );
			Settings::update( array( 'studio_unconfirmed' => array( 'phone', 'address', 'email' ) ) );
			$none = trim( do_blocks( '<!-- wp:ishot/contact-details {"variant":"contact"} /-->' ) );
		} finally {
			remove_filter( Studio::ENVIRONMENT_FILTER, $production );
		}
		$this->assertSame( '<div class="ish-contact-list"><div><p class="h5 fo-display">Email</p><a class="small" href="mailto:' . self::EMAIL . '">' . self::EMAIL . '</a></div></div>', $html );
		foreach ( array( self::PHONE, self::ADDRESS, 'Call or WhatsApp', 'studio &amp; on-location' ) as $held ) {
			$this->assertStringNotContainsString( $held, $html, 'no unconfirmed value nor its note' );
		}
		$this->assertSame( '', $none, 'nothing confirmed: nothing printed' );
		$this->assertStringContainsString( self::PHONE, trim( do_blocks( '<!-- wp:ishot/contact-details {"variant":"contact"} /-->' ) ), 'shown again on this development site' );
	}

	public function test_without_the_booking_plugin_the_saved_and_confirmed_details_are_printed(): void {
		self::fillStudio();
		$html = ContactDetails::fromStudio( 'contact', 'IShot\\Booking\\NoSuchStudio', self::notes() );
		foreach ( array( self::PHONE, self::EMAIL, self::ADDRESS ) as $value ) {
			$this->assertStringContainsString( $value, $html );
		}
		Settings::update( array( 'studio_unconfirmed' => array( 'phone', 'address' ) ) );
		$html = ContactDetails::fromStudio( 'contact', 'IShot\\Booking\\NoSuchStudio', self::notes() );
		$this->assertStringContainsString( self::EMAIL, $html );
		$this->assertStringNotContainsString( self::PHONE, $html, 'an unconfirmed value is held back, on this development site too' );
		$this->assertStringNotContainsString( self::ADDRESS, $html );
		update_option( Settings::OPTION, 'broken' );
		$this->assertSame( '', ContactDetails::fromStudio( 'contact', 'IShot\\Booking\\NoSuchStudio', self::notes() ) );
	}
}
