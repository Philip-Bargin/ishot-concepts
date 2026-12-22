<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\FormShell;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use IShot\Blocks\Tests\Support\PrototypeContent;
use IShot\Booking\Settings;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 3.3c: the `ishot/form-shell` block, `enquiry` variant (R-3-9): the Contact page's form
 * (src/pages/Contact.jsx:99-183, Field in src/components/ui.jsx:207-239 at eafae59) at rest, which sends nothing.
 *
 * - With JavaScript, submit shows the prototype's "not switched on" alert (Contact.jsx:42-44, 168-173); view.js
 *   makes no request (tests/e2e/contact.spec.mjs).
 * - Without JavaScript, the form posts to the same page; the block sees its marker and prints the same alert. It
 *   reads no other field, stores nothing and echoes nothing back. The personal fields have no `name`, as in the
 *   prototype, so the browser does not even send them.
 *
 * Accepted differences: `method="post"` and the hidden marker (the no-JS path); `data-ishot-failure` holds the alert
 * for view.js (not compared by the normaliser, asserted below).
 */
final class FormShellBlockTest extends WP_UnitTestCase {

	use PrototypeContent;

	private const EMAIL = 'ishotconcept01@gmail.com';

	/** @var array<string, mixed> */
	private array $saved_post = array();

	private ?string $saved_method = null;

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		$this->saved_post   = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- saved and restored around each test.
		$this->saved_method = isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- saved and restored.
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_true' ); // seeded services are placeholders (D31)
	}

	public function tear_down(): void {
		$_POST = $this->saved_post;
		if ( null === $this->saved_method ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->saved_method;
		}
		parent::tear_down();
	}

	private static function fillStudio( string $email = self::EMAIL ): void {
		Settings::update( array( 'studio_public_email' => $email ) );
	}

	private static function failureText( string $email = self::EMAIL ): string {
		return "Online enquiries aren't switched on yet." . ( '' === $email ? '' : ' Please email us at ' . $email . '.' );
	}

	/** Contact.jsx:168-173 with Icons `circle-alert`. */
	private static function prototypeAlert( string $text ): string {
		return '<div class="fo-alert fo-alert--danger" role="alert">' . \IShot\Blocks\Icons::svg( 'circle-alert' ) . '<p>' . htmlspecialchars( $text, ENT_QUOTES ) . '</p></div>';
	}

	/**
	 * ContactForm as React renders it at rest (Contact.jsx:99-183), with `enquiryTypes` = the given titles then "General
	 * question" (data.js:130), plus the hidden marker this block adds.
	 *
	 * @param list<string> $titles Service titles.
	 */
	private static function prototype( array $titles, string $alert = '' ): string {
		$req     = '<span class="fo-req" aria-hidden="true"> *</span>';
		$options = '<option value="">Choose one</option>';
		foreach ( array_merge( $titles, array( 'General question' ) ) as $t ) {
			$options .= '<option>' . htmlspecialchars( $t, ENT_QUOTES ) . '</option>';
		}
		return '<form class="ish-form" novalidate="" aria-labelledby="form-title"><h2 id="form-title" class="fo-h2">Send an enquiry</h2>'
			. '<div class="ish-form__row">'
			. '<div class="fo-field"><label class="fo-label" for="f-name">Full name' . $req . '</label><input id="f-name" aria-required="true" class="fo-input" autocomplete="name" maxlength="100" value=""></div>'
			. '<div class="fo-field"><label class="fo-label" for="f-email">Email address' . $req . '</label><input id="f-email" aria-required="true" class="fo-input" type="email" inputmode="email" autocomplete="email" maxlength="254" value=""></div>'
			. '</div><div class="ish-form__row">'
			. '<div class="fo-field"><label class="fo-label" for="f-phone">Phone number</label><input id="f-phone" aria-describedby="f-phone-help" class="fo-input" type="tel" inputmode="tel" autocomplete="tel" maxlength="30" value=""><p id="f-phone-help" class="fo-help">Optional. We may call or WhatsApp you.</p></div>'
			. '<div class="fo-field"><label class="fo-label" for="f-enquiry">Enquiry type' . $req . '</label><select id="f-enquiry" aria-required="true" class="fo-select">' . $options . '</select></div>'
			. '</div>'
			. '<div class="fo-field"><label class="fo-label" for="f-date">Preferred date</label><input id="f-date" aria-describedby="f-date-help" class="fo-input" type="date" value=""><p id="f-date-help" class="fo-help">Optional. We&#39;ll confirm availability.</p></div>'
			. '<div class="fo-field"><label class="fo-label" for="f-message">Message</label><textarea id="f-message" class="fo-textarea" placeholder="Tell us about your moment or idea" maxlength="2000"></textarea></div>'
			. '<div class="fo-field"><label class="fo-check" for="f-consent"><input id="f-consent" type="checkbox" aria-required="true"><span>I agree to iShot Concept using these details to reply to my enquiry. <span class="fo-req" aria-hidden="true">*</span></span></label></div>'
			. '<div class="fo-sr" aria-hidden="true"><label for="f-botcheck">Leave this field empty</label><input id="f-botcheck" type="text" tabindex="-1" autocomplete="off" value=""></div>'
			. $alert
			. '<div class="ish-actions"><button type="submit" class="fo-btn fo-btn--primary">Send message</button><p class="fo-help"><span aria-hidden="true">*</span> Required. We never share your details.</p></div>'
			. '<input type="hidden" name="ishot_form_shell" value="enquiry">'
			. '</form>';
	}

	/** @return list<string> The seeded services' titles in menu order (data.js `services`). */
	private static function serviceTitles(): array {
		return array_map( static fn( array $s ): string => $s[1], array_values( self::$services ) );
	}

	private static function block( array $attributes = array() ): string {
		return trim( do_blocks( '<!-- wp:ishot/form-shell ' . ( array() === $attributes ? '' : wp_json_encode( $attributes ) . ' ' ) . '/-->' ) );
	}

	public function test_block_is_registered_with_the_enquiry_variant_a_view_module_and_not_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/form-shell' );
		$this->assertNotNull( $type );
		$this->assertSame( 3, $type->api_version );
		$this->assertFalse( $type->supports['inserter'] );
		$this->assertSame( array( 'enquiry', 'newsletter' ), $type->attributes['variant']['enum'] );
		$this->assertSame( 'enquiry', $type->attributes['variant']['default'] );
		$this->assertNotEmpty( $type->view_script_module_ids, 'R-3-9: view.js shows the alert on submit' );
		$this->assertNotEmpty( $type->editor_script_handles );
	}

	public function test_at_rest_it_is_the_prototype_form_with_the_published_services(): void {
		$this->seedServices();
		self::fillStudio();
		$html = FormShell::render( array(), array(), 'GET' );
		$this->assertSame( MarkupNormaliser::normalise( self::prototype( self::serviceTitles() ) ), MarkupNormaliser::normalise( $html ) );
		$this->assertSame( MarkupNormaliser::normalise( $html ), MarkupNormaliser::normalise( self::block() ), 'through do_blocks' );
	}

	public function test_controls_carry_the_prototype_ids_types_autocomplete_and_limits(): void {
		$xpath = self::xpath( FormShell::render( array(), array(), 'GET' ) );
		$form  = $xpath->query( '//form' )->item( 0 );
		$this->assertSame( 'post', $form->getAttribute( 'method' ) );
		$this->assertTrue( $form->hasAttribute( 'novalidate' ) );
		// Fix round 1 (review 3.3c r0, I-1): the same page, opened at the alert, so a no-JS reply shows it in view.
		$this->assertSame( '#form-alert', $form->getAttribute( 'action' ), 'posts to the same page, at the alert' );
		$expect = array(
			'f-name'     => array( 'input', '', 'name', '100', '' ),
			'f-email'    => array( 'input', 'email', 'email', '254', 'email' ),
			'f-phone'    => array( 'input', 'tel', 'tel', '30', 'tel' ),
			'f-enquiry'  => array( 'select', '', '', '', '' ),
			'f-date'     => array( 'input', 'date', '', '', '' ),
			'f-message'  => array( 'textarea', '', '', '2000', '' ),
			'f-consent'  => array( 'input', 'checkbox', '', '', '' ),
			'f-botcheck' => array( 'input', 'text', 'off', '', '' ),
		);
		foreach ( $expect as $id => list( $tag, $type, $autocomplete, $max, $mode ) ) {
			$el = $xpath->query( '//*[@id="' . $id . '"]' )->item( 0 );
			$this->assertNotNull( $el, $id );
			$this->assertSame( $tag, $el->nodeName, $id );
			$this->assertSame( $type, $el->getAttribute( 'type' ), $id . ' type' );
			$this->assertSame( $autocomplete, $el->getAttribute( 'autocomplete' ), $id . ' autocomplete' );
			$this->assertSame( $max, $el->getAttribute( 'maxlength' ), $id . ' maxlength (validation.js MAX)' );
			$this->assertSame( $mode, $el->getAttribute( 'inputmode' ), $id . ' inputmode' );
			$this->assertFalse( $el->hasAttribute( 'name' ), $id . ': no name, so a no-JS submit sends nothing personal' );
			if ( 'f-botcheck' !== $id ) {
				$this->assertSame( 1, $xpath->query( '//label[@for="' . $id . '"]' )->length, $id . ' label' );
			}
		}
		$this->assertSame( '-1', $xpath->query( '//*[@id="f-botcheck"]' )->item( 0 )->getAttribute( 'tabindex' ) );
		$this->assertSame( 'Tell us about your moment or idea', $xpath->query( '//textarea' )->item( 0 )->getAttribute( 'placeholder' ) );
		$named = $xpath->query( '//*[@name]' );
		$this->assertSame( 1, $named->length, 'the marker is the only field a submit sends' );
		$this->assertSame( array( 'input', 'hidden', 'ishot_form_shell', 'enquiry' ), array( $named->item( 0 )->nodeName, $named->item( 0 )->getAttribute( 'type' ), $named->item( 0 )->getAttribute( 'name' ), $named->item( 0 )->getAttribute( 'value' ) ) );
		$this->assertSame( 1, $xpath->query( '//button[@type="submit"]' )->length );
	}

	public function test_options_are_choose_one_then_general_question_with_no_published_services(): void {
		$this->seedServices( 'draft' );
		$xpath = self::xpath( FormShell::render( array(), array(), 'GET' ) );
		$this->assertSame( array( 'Choose one', 'General question' ), self::texts( $xpath, '//select/option' ) );
		$this->assertSame( '', $xpath->query( '//select/option' )->item( 0 )->getAttribute( 'value' ) );
	}

	public function test_a_post_with_the_marker_prints_the_alert_and_echoes_nothing_back(): void {
		$this->seedServices();
		self::fillStudio();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'ishot_form_shell' => 'enquiry',
			'name'             => 'Jane Sendersecret',
			'f-email'          => 'jane.secret@example.com',
		);
		$html = self::block();
		$this->assertSame( MarkupNormaliser::normalise( self::prototype( self::serviceTitles(), self::prototypeAlert( self::failureText() ) ) ), MarkupNormaliser::normalise( $html ), 'Contact.jsx:168-173, before the actions' );
		$this->assertStringNotContainsString( 'Sendersecret', $html );
		$this->assertStringNotContainsString( 'jane.secret', $html );
		$this->assertSame( array( self::failureText() ), self::texts( self::xpath( $html ), '//div[@role="alert"]/p' ) );
	}

	public function test_no_alert_on_a_get_another_marker_or_a_post_without_it(): void {
		self::fillStudio();
		$this->assertStringNotContainsString( 'role="alert"', FormShell::render( array(), array( 'ishot_form_shell' => 'enquiry' ), 'GET' ) );
		$this->assertStringNotContainsString( 'role="alert"', FormShell::render( array(), array( 'ishot_form_shell' => 'booking' ), 'POST' ) );
		$this->assertStringNotContainsString( 'role="alert"', FormShell::render( array(), array( 'name' => 'x' ), 'POST' ) );
		$this->assertStringNotContainsString( 'role="alert"', FormShell::render( array(), array( 'ishot_form_shell' => array( 'enquiry' ) ), 'POST' ) );
		$this->assertStringContainsString( 'role="alert"', FormShell::render( array(), array( 'ishot_form_shell' => 'enquiry' ), 'post' ) );
	}

	public function test_without_a_studio_email_the_alert_is_the_first_sentence(): void {
		$html = FormShell::render( array(), array( 'ishot_form_shell' => 'enquiry' ), 'POST' );
		$this->assertSame( array( self::failureText( '' ) ), self::texts( self::xpath( $html ), '//div[@role="alert"]/p' ) );
		$this->assertSame( array( self::failureText( '' ) ), self::texts( self::xpath( FormShell::render( array(), array( 'ishot_form_shell' => 'enquiry' ), 'POST', 'IShot\\Booking\\NoSuchStudio' ) ), '//div[@role="alert"]/p' ), 'plugin not active' );
	}

	public function test_the_form_carries_the_same_alert_for_the_view_module(): void {
		self::fillStudio();
		$form = self::xpath( FormShell::render( array(), array(), 'GET' ) )->query( '//form' )->item( 0 );
		$this->assertSame( html_entity_decode( FormShell::failure( self::EMAIL ), ENT_QUOTES ), $form->getAttribute( 'data-ishot-failure' ), 'the attribute decodes to the alert markup' );
		$this->assertSame( MarkupNormaliser::normalise( self::prototypeAlert( self::failureText() ) ), MarkupNormaliser::normalise( FormShell::failure( self::EMAIL ) ) );
		$alert = self::xpath( FormShell::failure( self::EMAIL ) )->query( '//div[@role="alert"]' )->item( 0 );
		$this->assertSame( 'form-alert', $alert->getAttribute( 'id' ), 'the form action\'s target (one id the prototype alert does not have; fix round 1)' );
	}

	public function test_titles_are_escaped_and_malformed_attributes_never_fail(): void {
		$this->seedService( 'odd', 'Fish & "chips" <b>x</b>', 1 );
		$html = FormShell::render( array( 'variant' => array( 'x' ) ), array(), 'GET' );
		$this->assertStringContainsString( '<option>Fish &amp; &quot;chips&quot; x</option>', $html, 'Services::published() strips tags; the rest is escaped' );
		$this->assertSame( $html, FormShell::render( array( 'variant' => 'nope' ), array(), 'GET' ), 'an unknown variant is the enquiry form' );
	}

	/** Task 3.5a (Journal.jsx:25-42 at eafae59): the newsletter form at rest, with the marker and no field names. */
	public function test_newsletter_at_rest_is_the_prototype_form(): void {
		$html = self::block( array( 'variant' => 'newsletter' ) );
		$this->assertSame(
			MarkupNormaliser::normalise(
				'<form class="ish-stack"><label class="fo-label" for="nl-email">Email address</label><div class="fo-newsletter">'
				. '<input id="nl-email" class="fo-input" type="email" required="" autocomplete="email" value=""><button type="submit" class="fo-btn fo-btn--primary">Subscribe</button></div>'
				. '<p class="fo-help">One email when there&#39;s something worth reading. Unsubscribe any time.</p>'
				. '<input type="hidden" name="ishot_form_shell" value="newsletter"></form>'
			),
			MarkupNormaliser::normalise( $html )
		);
		$xpath = self::xpath( $html );
		$form  = $xpath->query( '//form' )->item( 0 );
		$this->assertSame( 'post', $form->getAttribute( 'method' ) );
		$this->assertSame( '#newsletter-title', $form->getAttribute( 'action' ), 'a no-JS reply opens at the section' );
		$this->assertFalse( $form->hasAttribute( 'novalidate' ), 'the browser checks the address, as in the prototype' );
		$this->assertSame( FormShell::newsletterStatus(), $form->getAttribute( 'data-ishot-status' ) );
		$this->assertSame( 1, $xpath->query( '//*[@name]' )->length, 'the address is never sent' );
	}

	/** Journal.jsx:18-22: the status takes the form's place. */
	public function test_a_newsletter_post_prints_the_status_in_place_of_the_form_and_echoes_nothing(): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'ishot_form_shell' => 'newsletter',
			'nl-email'         => 'jane.secret@example.com',
		);
		$this->assertSame( '<p class="body" role="status">Prototype: nothing was sent. Newsletter sign-up arrives in a later phase.</p>', self::block( array( 'variant' => 'newsletter' ) ) );
		$this->assertStringNotContainsString( 'role="alert"', self::block(), 'the enquiry form does not answer the newsletter\'s submit' );
		$_POST['ishot_form_shell'] = 'enquiry';
		$this->assertStringContainsString( '<form', self::block( array( 'variant' => 'newsletter' ) ), 'nor the other way round' );
		$_POST['ishot_form_shell'] = array( 'newsletter' );
		$this->assertStringContainsString( '<form', self::block( array( 'variant' => 'newsletter' ) ), 'a malformed marker is no submit' );
	}
}
