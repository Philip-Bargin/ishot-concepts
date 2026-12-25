<?php
namespace IShot\Booking\Tests\Integration;

use DOMDocument;
use DOMElement;
use DOMXPath;
use IShot\Booking\Catalog\ServiceCatalog;
use IShot\Booking\Frontend\ContactForm;
use IShot\Booking\Frontend\FormMarkup;
use IShot\Booking\Settings;
use IShot\Booking\Studio;
use WP_UnitTestCase;

/** Phase 3e Task 8: what the server prints for the enquiry form (src/pages/Contact.jsx), before any script runs. */
final class ContactFormBlockTest extends WP_UnitTestCase {

	private mixed $interactivity;

	public function set_up(): void {
		parent::set_up();
		$this->interactivity = $GLOBALS['wp_interactivity'] ?? null;
		update_option( 'wp_page_for_privacy_policy', 0 );
		Settings::update(
			array(
				'studio_whatsapp'     => '+231 88 000 0000',
				'studio_phone'        => '0880000000',
				'studio_public_email' => 'studio@example.com',
			)
		);
	}

	public function tear_down(): void {
		$GLOBALS['wp_interactivity'] = $this->interactivity;
		remove_all_filters( 'ishot_booking_allow_placeholder_publish' );
		parent::tear_down();
	}

	private static function html(): string {
		$GLOBALS['wp_interactivity'] = new \WP_Interactivity_API();
		return do_blocks( '<!-- wp:ishot/contact-form /-->' );
	}

	private static function page(): DOMXPath {
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8"?><body>' . self::html() . '</body>' );
		libxml_clear_errors();
		return new DOMXPath( $dom );
	}

	private static function one( DOMXPath $x, string $query ): DOMElement {
		$found = $x->query( $query );
		self::assertSame( 1, $found->length, $query );
		return $found->item( 0 );
	}

	/** @return list<string> */
	private static function texts( DOMXPath $x, string $query ): array {
		return array_map( static fn( $node ): string => trim( $node->textContent ), iterator_to_array( $x->query( $query ), false ) );
	}

	/** @param array<string, mixed> $post */
	private static function service( string $title, array $post = array() ): int {
		return self::factory()->post->create(
			$post + array(
				'post_type'  => ServiceCatalog::POST_TYPE,
				'post_title' => $title,
			)
		);
	}

	public function test_the_fields_are_the_prototypes_in_its_order(): void {
		$x = self::page();
		$this->assertSame(
			array( 'f-name', 'f-email', 'f-phone', 'f-enquiry', 'f-date', 'f-message', 'f-consent', 'f-botcheck' ),
			array_map( static fn( $node ): string => $node->getAttribute( 'id' ), iterator_to_array( $x->query( '//form//*[self::input or self::select or self::textarea]' ), false ) )
		);
		$expected = array(
			'f-name'    => array( 'Full name *', true, '', array( 'autocomplete' => 'name', 'maxlength' => '100' ) ),
			'f-email'   => array( 'Email address *', true, '', array( 'type' => 'email', 'inputmode' => 'email', 'autocomplete' => 'email', 'maxlength' => '254' ) ),
			'f-phone'   => array( 'Phone number', false, 'Optional. We may call or WhatsApp you.', array( 'type' => 'tel', 'inputmode' => 'tel', 'autocomplete' => 'tel', 'maxlength' => '30' ) ),
			'f-enquiry' => array( 'Enquiry type *', true, '', array() ),
			'f-date'    => array( 'Preferred date', false, "Optional. We'll confirm availability.", array( 'type' => 'date', 'min' => wp_date( 'Y-m-d' ) ) ),
			'f-message' => array( 'Message *', true, '', array( 'placeholder' => 'Tell us about your moment or idea', 'maxlength' => '2000' ) ), // Q-3: required here.
			'f-consent' => array( 'I agree to iShot Concept using these details to reply to my enquiry. *', true, '', array( 'type' => 'checkbox' ) ),
		);
		foreach ( $expected as $id => list( $label, $required, $help, $attributes ) ) {
			$control = self::one( $x, "//*[@id='{$id}']" );
			$this->assertSame( $label, trim( self::one( $x, "//label[@for='{$id}']" )->textContent ), $id );
			$this->assertSame( $required ? 'true' : '', $control->getAttribute( 'aria-required' ), $id );
			$this->assertSame( '' === $help ? '' : "{$id}-help", $control->getAttribute( 'aria-describedby' ), $id );
			if ( '' !== $help ) {
				$this->assertSame( $help, self::one( $x, "//*[@id='{$id}-help']" )->textContent );
			}
			foreach ( $attributes as $name => $value ) {
				$this->assertSame( $value, $control->getAttribute( $name ), "{$id} {$name}" );
			}
			$this->assertFalse( $control->hasAttribute( 'name' ), "{$id}: the browser itself never sends it" );
		}
		$this->assertSame( 'Send an enquiry', self::one( $x, '//form/h2[@id="form-title"]' )->textContent );
		$this->assertSame( array( '* Required. We never share your details.' ), self::texts( $x, '//div[@class="ish-actions"]/p' ) );
	}

	public function test_every_field_that_can_be_wrong_has_an_error_line_and_a_place_in_the_summary(): void {
		$x     = self::page();
		$links = array_map( static fn( $node ): string => substr( $node->getAttribute( 'href' ), 1 ), iterator_to_array( $x->query( '//*[@id="f-errors"]//a' ), false ) );
		$this->assertSame( array( 'f-name', 'f-email', 'f-enquiry', 'f-date', 'f-message', 'f-consent' ), $links );
		foreach ( $links as $id ) {
			$this->assertTrue( self::one( $x, "//*[@id='{$id}-error']" )->hasAttribute( 'hidden' ) );
		}
	}

	public function test_the_honeypot_is_out_of_reach_of_people(): void {
		$x    = self::page();
		$trap = self::one( $x, '//input[@name="website"]' );
		$this->assertSame( array( '-1', 'off' ), array( $trap->getAttribute( 'tabindex' ), $trap->getAttribute( 'autocomplete' ) ) );
		$this->assertSame( 'true', $trap->parentNode->getAttribute( 'aria-hidden' ) );
	}

	public function test_until_the_script_runs_nothing_can_be_sent_and_the_studio_can_be_reached(): void {
		$x      = self::page();
		$button = self::one( $x, '//button[@type="submit"]' );
		$this->assertTrue( $button->hasAttribute( 'disabled' ), 'also stops Enter in a field' );
		$this->assertTrue( $button->parentNode->hasAttribute( 'hidden' ) );
		$form = self::one( $x, '//form' );
		$this->assertFalse( $form->hasAttribute( 'action' ) || $form->hasAttribute( 'method' ), 'no POST handler' );
		foreach ( array( '//noscript', '//div[@class="ish-enquiry__wait"]' ) as $place ) {
			$this->assertFalse( self::one( $x, $place )->hasAttribute( 'hidden' ) );
			$this->assertSame( array( 'tel:0880000000', 'https://wa.me/231880000000', 'mailto:studio@example.com' ), array_map( static fn( $node ): string => $node->getAttribute( 'href' ), iterator_to_array( $x->query( $place . '//a' ), false ) ) );
		}
		$this->assertTrue( self::one( $x, '//*[@id="f-sent"]' )->hasAttribute( 'hidden' ), '"Message sent." is not shown' );
		$this->assertTrue( self::one( $x, '//*[@id="f-problem"]' )->hasAttribute( 'hidden' ) );
	}

	public function test_with_no_way_to_reach_the_studio_it_does_not_link_to_the_page_itself(): void {
		Settings::update(
			array(
				'studio_whatsapp'     => '',
				'studio_phone'        => '',
				'studio_public_email' => '',
			)
		);
		$x = self::page();
		$this->assertSame( 'This form needs JavaScript.', trim( self::one( $x, '//noscript' )->textContent ) );
		$this->assertSame( 0, $x->query( '//noscript//a | //div[@class="ish-enquiry__wait"]//a' )->length );
	}

	public function test_the_enquiry_types_are_the_published_services_then_general_question(): void {
		self::service( 'Second', array( 'menu_order' => 2 ) );
		self::service( 'Fish & <b>"chips"</b>', array( 'menu_order' => 1 ) );
		self::service( 'Draft', array( 'post_status' => 'draft' ) );
		self::service( 'Secret', array( 'post_password' => 'x' ) );
		$sample = self::service( 'Sample', array( 'menu_order' => 3 ) );
		update_post_meta( $sample, 'content_status', 'placeholder' );
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_true' );
		$this->assertSame( array( 'Choose one', 'Fish & "chips"', 'Second', 'Sample', 'General question' ), self::texts( self::page(), '//select/option' ) );
		remove_all_filters( 'ishot_booking_allow_placeholder_publish' );
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' );
		$x = self::page();
		$this->assertSame( array( 'Choose one', 'Fish & "chips"', 'Second', 'General question' ), self::texts( $x, '//select/option' ) );
		$this->assertSame( '', self::one( $x, '//select/option[1]' )->getAttribute( 'value' ) );
	}

	/** The API takes 100 characters: a service with a longer name must not make every enquiry about it fail. */
	public function test_a_long_service_name_is_sent_within_the_apis_cap(): void {
		self::service( str_repeat( 'é', 120 ) );
		$option = self::one( self::page(), '//select/option[2]' );
		$this->assertSame( str_repeat( 'é', 120 ), $option->textContent );
		$this->assertSame( str_repeat( 'é', 100 ), $option->getAttribute( 'value' ) );
	}

	public function test_the_consent_links_to_the_privacy_page_when_there_is_one(): void {
		$this->assertSame( 0, self::page()->query( '//label[@for="f-consent"]//a' )->length );
		update_option( 'wp_page_for_privacy_policy', self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		$this->assertSame( '_blank', self::one( self::page(), '//label[@for="f-consent"]//a' )->getAttribute( 'target' ) );
	}

	/** @return array<string, mixed> */
	private static function texts_of_the_script(): array {
		self::html();
		return wp_interactivity_state( ContactForm::STORE )['texts'];
	}

	public function test_each_problem_has_a_text_with_the_studios_email_if_it_has_one(): void {
		$texts = self::texts_of_the_script();
		$this->assertSame( FormMarkup::messages(), $texts['messages'] );
		$js = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/contact-form/send.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		preg_match( '/PROBLEMS = \[(.*?)\]/', $js, $list );
		preg_match_all( "/'(\w+)'/", $list[1], $kinds );
		$this->assertSame( $kinds[1], array_keys( $texts['problems'] ) );
		foreach ( $texts['problems'] as $text ) {
			$this->assertStringEndsWith( ' Or email us at studio@example.com.', $text );
		}
		Settings::update( array( 'studio_public_email' => '' ) );
		$this->assertSame( '', Studio::details()['email'] );
		foreach ( self::texts_of_the_script()['problems'] as $text ) {
			$this->assertStringNotContainsString( 'mail us', $text );
		}
	}
}
