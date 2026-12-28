<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\FormShell;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use IShot\Blocks\Tests\Support\PrototypeContent;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * The `ishot/form-shell` block (R-3-9): the journal's newsletter form at rest, which sends nothing (Q-6). The Contact
 * page's enquiry form was its default variant until Phase 3e (now iShot Booking's `ishot/contact-form`).
 */
final class FormShellBlockTest extends WP_UnitTestCase {

	use PrototypeContent;

	/** @var array<string, mixed> */
	private array $saved_post = array();

	private ?string $saved_method = null;

	public function set_up(): void {
		parent::set_up();
		$this->saved_post   = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- saved and restored around each test.
		$this->saved_method = isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- saved and restored.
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

	private static function block( array $attributes = array() ): string {
		return trim( do_blocks( '<!-- wp:ishot/form-shell ' . ( array() === $attributes ? '' : wp_json_encode( $attributes ) . ' ' ) . '/-->' ) );
	}

	public function test_block_is_registered_with_the_newsletter_variant_a_view_module_and_not_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/form-shell' );
		$this->assertNotNull( $type );
		$this->assertSame( 3, $type->api_version );
		$this->assertFalse( $type->supports['inserter'] );
		$this->assertSame( array( 'newsletter' ), $type->attributes['variant']['enum'] );
		$this->assertArrayNotHasKey( 'default', $type->attributes['variant'], 'the editor leaves a default out of the markup, and the theme looks for the variant there (inc/journal.php)' );
		$this->assertNotEmpty( $type->view_script_module_ids, 'R-3-9: view.js shows the status on submit' );
		$this->assertNotEmpty( $type->editor_script_handles );
	}

	/** A page saved with the enquiry form of before Phase 3e: no second form, and none that sends nothing. */
	public function test_without_the_newsletter_variant_it_prints_nothing(): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'ishot_form_shell' => 'enquiry' );
		$this->assertSame( '', self::block() );
		$this->assertSame( '', FormShell::render( array( 'variant' => 'enquiry' ), $_POST, 'POST' ) );
		$this->assertSame( '', FormShell::render( array( 'variant' => array( 'x' ) ), array(), 'GET' ) );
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

	/** Stage 4 review, R-2: wherever staff put it, a live site never offers a form that sends nothing, nor its status. */
	public function test_a_live_site_prints_nothing(): void {
		$this->assertStringContainsString( '<form', self::block( array( 'variant' => 'newsletter' ) ), 'shown on this local test site' );
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false' ); // as on staging and production
		$this->assertSame( '', self::block( array( 'variant' => 'newsletter' ) ) );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'ishot_form_shell' => 'newsletter' );
		$this->assertSame( '', self::block( array( 'variant' => 'newsletter' ) ) );
	}

	/** Journal.jsx:18-22: the status takes the form's place. */
	public function test_a_newsletter_post_prints_the_status_in_place_of_the_form_and_echoes_nothing(): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'ishot_form_shell' => 'newsletter',
			'nl-email'         => 'jane.secret@example.com',
		);
		$this->assertSame( '<p class="body" role="status">Prototype: nothing was sent. Newsletter sign-up arrives in a later phase.</p>', self::block( array( 'variant' => 'newsletter' ) ) );
		$_POST['ishot_form_shell'] = 'enquiry';
		$this->assertStringContainsString( '<form', self::block( array( 'variant' => 'newsletter' ) ), 'another form\'s submit' );
		$_POST['ishot_form_shell'] = array( 'newsletter' );
		$this->assertStringContainsString( '<form', self::block( array( 'variant' => 'newsletter' ) ), 'a malformed marker is no submit' );
	}
}
