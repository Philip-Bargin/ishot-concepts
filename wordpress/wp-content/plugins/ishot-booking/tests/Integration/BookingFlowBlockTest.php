<?php
namespace IShot\Booking\Tests\Integration;

use DOMDocument;
use DOMElement;
use DOMXPath;
use IShot\Booking\Catalog\ServiceCatalog;
use IShot\Booking\Frontend\BookingFlow;
use IShot\Booking\Frontend\FormMarkup;
use IShot\Booking\Settings;
use IShot\Booking\Studio;
use WP_UnitTestCase;

/** Phase 3e Task 4: what the server prints for the booking flow (src/pages/Book.jsx), before any script runs. */
final class BookingFlowBlockTest extends WP_UnitTestCase {

	use BookingFixtures;

	private mixed $interactivity;

	public function set_up(): void {
		parent::set_up();
		$this->interactivity = $GLOBALS['wp_interactivity'] ?? null;
		$this->resetBookings();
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
		unset( $_GET['service'] );
		$GLOBALS['wp_interactivity'] = $this->interactivity;
		remove_all_filters( Studio::ENVIRONMENT_FILTER );
		$this->removeStaff();
		parent::tear_down();
	}

	/** @param array<string, mixed> $meta */
	private function service( string $title, array $meta = array(), array $post = array() ): int {
		return self::factory()->post->create(
			$post + array(
				'post_type'    => ServiceCatalog::POST_TYPE,
				'post_title'   => $title,
				'post_excerpt' => '',
				'meta_input' => $meta + array(
					'bookable'     => '1',
					'duration_min' => 60,
				),
			)
		);
	}

	/** The rendered block, its directives processed as on a page. */
	private function html( ?string $service = null ): string {
		$GLOBALS['wp_interactivity'] = new \WP_Interactivity_API();
		unset( $_GET['service'] );
		if ( null !== $service ) {
			$_GET['service'] = $service;
		}
		return do_blocks( '<!-- wp:ishot/booking-flow /-->' );
	}

	private static function xpath( string $html ): DOMXPath {
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		return new DOMXPath( $dom );
	}

	/** Whether the element or anything around it is `hidden`. */
	private static function shown( DOMXPath $x, string $query ): bool {
		$found = $x->query( $query )->item( 0 );
		self::assertNotNull( $found, $query );
		return 0 === $x->query( 'ancestor-or-self::*[@hidden]', $found )->length;
	}

	private static function text( DOMXPath $x, string $query, ?DOMElement $in = null ): string {
		$found = $x->query( $query, $in )->item( 0 );
		self::assertNotNull( $found, $query );
		return trim( (string) preg_replace( '/\s+/u', ' ', $found->textContent ) );
	}

	/** @return array<string, string> dt => dd of a summary. */
	private static function rows( DOMXPath $x, string $query ): array {
		$rows = array();
		foreach ( $x->query( $query . '//dt' ) as $dt ) {
			$rows[ trim( $dt->textContent ) ] = self::text( $x, 'following-sibling::dd[1]', $dt );
		}
		return $rows;
	}

	private static function state(): array {
		return wp_interactivity()->state( BookingFlow::STORE );
	}

	private const OPTION = '//div[@class="ish-options"]/button';
	private const ASIDE  = '//section[contains(@class,"ish-book__aside")]';
	private const REVIEW = '//div[@class="fo-summary"]';

	public function test_step_1_is_readable_without_a_request(): void {
		$first  = $this->service( 'Portrait &amp; birthday', array( 'price_from' => 150, 'deposit_amount' => 50, 'short_title' => 'Portrait' ), array( 'menu_order' => 1, 'post_excerpt' => 'You, <em>beautifully</em> lit.' ) );
		$second = $this->service( 'Wedding', array( 'duration_min' => 150 ), array( 'menu_order' => 2 ) );
		$this->service( 'Not online', array( 'bookable' => '0' ) );
		$this->service( 'Draft', array(), array( 'post_status' => 'draft' ) );
		$x = self::xpath( $this->html() );

		$this->assertSame( 'ish-options', $x->query( '//*[@role="group"][@aria-label="Services"]' )->item( 0 )->getAttribute( 'class' ) );
		$this->assertTrue( self::shown( $x, self::OPTION ) );
		$options = array();
		foreach ( $x->query( self::OPTION ) as $option ) {
			$this->assertSame( array( 'button', 'ish-option', 'false' ), array( $option->getAttribute( 'type' ), $option->getAttribute( 'class' ), $option->getAttribute( 'aria-pressed' ) ) );
			$this->assertTrue( $option->hasAttribute( 'disabled' ), 'it can do nothing before the script runs' );
			$options[ self::text( $x, './span[@class="fo-card__title"]', $option ) ] = self::text( $x, './span[@class="small fo-muted"]', $option );
		}
		$this->assertSame(
			array(
				'Portrait & birthday' => 'At least 1 hr · From USD 150.00 · You, beautifully lit.',
				'Wedding'             => 'At least 2 hrs 30 min · Price to be confirmed by the studio',
			),
			$options
		);
		$this->assertSame( array( $first, $second ), array_column( self::state()['flow']['services'], 'id' ) );
		$this->assertSame( array( 'Portrait', 'Wedding' ), array_column( self::state()['flow']['services'], 'short' ) );
	}

	public function test_the_steps_have_the_prototype_markup(): void {
		$this->service( 'Portrait' );
		$x = self::xpath( $this->html() );
		$this->assertSame( 1, $x->query( '//section[@class="fo-section"][@aria-label="Booking steps"]/div[@class="fo-container fo-container--content ish-book"]' )->length );
		$steps = array();
		foreach ( $x->query( '//ol[@class="fo-steps"]/li' ) as $li ) {
			$steps[] = array( self::text( $x, '.', $li ), $li->getAttribute( 'aria-current' ), $li->getAttribute( 'class' ) );
			$this->assertFalse( self::shown( $x, $li->getNodePath() . '/span[2]' ), 'none is done' );
		}
		$this->assertSame( array( array( 'Step 1: Service (done)', 'step', '' ), array( 'Step 2: Date & time (done)', '', '' ), array( 'Step 3: Your details (done)', '', '' ), array( 'Step 4: Confirm (done)', '', '' ) ), $steps );
		$heading = $x->query( '//h2[@tabindex="-1"]' )->item( 0 );
		$this->assertSame( array( '01 · Service', 'h4 fo-display ish-step-title' ), array( $heading->textContent, $heading->getAttribute( 'class' ) ) );
		foreach ( array( '//*[@id="slots"]', '//div[@class="ish-form"]', self::REVIEW ) as $later ) {
			$this->assertFalse( self::shown( $x, $later ), $later );
		}
		$this->assertSame( array( 'Service' => 'Not chosen', 'Date' => 'Not chosen', 'Time' => 'Not chosen', 'Duration' => '–', 'Price' => 'Not chosen', 'Deposit' => 'Instructions by email' ), self::rows( $x, self::ASIDE ) );
		$this->assertSame( 'summary-title', $x->query( self::ASIDE )->item( 0 )->getAttribute( 'aria-labelledby' ) );
		$this->assertSame( 'Your booking', self::text( $x, '//h2[@id="summary-title"][@class="h5 fo-display"]' ) );
		$this->assertFalse( self::shown( $x, self::ASIDE . '//span[@class="fo-badge fo-badge--success"]' ) );
	}

	public function test_continue_is_blocked_with_its_hint_and_waits_for_the_script(): void {
		$this->service( 'Portrait' );
		$x = self::xpath( $this->html() );
		$this->assertSame( 'Choose a service to continue.', self::text( $x, '//p[@id="step-hint"][@class="fo-help"]' ) );
		$buttons = $x->query( '//button[normalize-space()="Continue"]' );
		$this->assertSame( 2, $buttons->length, 'beside the steps, and in the bar on small screens' );
		foreach ( $buttons as $button ) {
			$this->assertSame( array( 'true', 'step-hint' ), array( $button->getAttribute( 'aria-disabled' ), $button->getAttribute( 'aria-describedby' ) ) );
			$this->assertFalse( self::shown( $x, $button->getNodePath() ) );
		}
		$this->assertSame( 'No service yetPick a date', self::text( $x, '//div[@class="ish-bookbar"]/p' ) );
	}

	/** Ruling Q-4: shown only when the studio entered them, in its currency; never zero. */
	public function test_prices_that_are_not_entered_are_never_a_zero(): void {
		$settings             = Settings::all();
		$settings['currency'] = 'LRD';
		update_option( Settings::OPTION, $settings );
		$entered = $this->service( 'Entered', array( 'price_from' => '1250.5', 'deposit_amount' => '100' ) );
		$ids     = array( $this->service( 'Zero', array( 'price_from' => '0', 'deposit_amount' => '0' ) ), $this->service( 'Empty', array( 'price_from' => '', 'deposit_amount' => '' ) ), $this->service( 'Missing' ), $this->service( 'Rounds to zero', array( 'price_from' => '0.004', 'deposit_amount' => '0.004' ) ) );

		$x = self::xpath( $this->html( (string) $entered ) );
		foreach ( array( self::ASIDE, self::REVIEW ) as $summary ) {
			$rows = self::rows( $x, $summary );
			$this->assertSame( array( 'From LRD 1,250.50', 'LRD 100.00' ), array( $rows['Price'], $rows['Deposit'] ) );
		}
		foreach ( $ids as $id ) {
			$html = $this->html( (string) $id );
			$rows = self::rows( self::xpath( $html ), self::ASIDE );
			$this->assertSame( array( 'To be confirmed by the studio', 'To be confirmed by the studio. Instructions by email.' ), array( $rows['Price'], $rows['Deposit'] ) );
			$this->assertStringNotContainsString( '0.00 ', $html );
			$this->assertStringNotContainsString( 'LRD 0', $html . wp_json_encode( self::state() ) );
		}
	}

	public function test_only_the_price_or_only_the_deposit_is_entered(): void {
		$price   = $this->service( 'Price', array( 'price_from' => '150' ) );
		$deposit = $this->service( 'Deposit', array( 'deposit_amount' => '50' ) );
		foreach ( array( $price => array( 'From USD 150.00', 'To be confirmed by the studio. Instructions by email.' ), $deposit => array( 'To be confirmed by the studio', 'USD 50.00' ) ) as $id => $expected ) {
			$x = self::xpath( $this->html( (string) $id ) );
			foreach ( array( self::ASIDE, self::REVIEW ) as $summary ) {
				$rows = self::rows( $x, $summary );
				$this->assertSame( $expected, array( $rows['Price'], $rows['Deposit'] ) );
			}
		}
	}

	public function test_a_service_in_the_address_starts_at_step_2(): void {
		$this->service( 'Portrait' );
		$id = $this->service( 'Wedding', array( 'duration_min' => 480 ) );
		$x  = self::xpath( $this->html( (string) $id ) );
		$this->assertSame( '02 · Date & time', self::text( $x, '//h2[@tabindex="-1"]' ) );
		$this->assertSame( array( 1, $id ), array( self::state()['flow']['step'], self::state()['flow']['service'] ) );
		$this->assertFalse( self::shown( $x, self::OPTION ) );
		$this->assertSame( 'true', $x->query( self::OPTION . '[span="Wedding"]' )->item( 0 )->getAttribute( 'aria-pressed' ) );
		$this->assertSame( 'step', $x->query( '//ol/li[2]' )->item( 0 )->getAttribute( 'aria-current' ) );
		$this->assertSame( 'is-done', $x->query( '//ol/li[1]' )->item( 0 )->getAttribute( 'class' ) );
		$this->assertSame( array( 'Wedding', '–' ), array( self::rows( $x, self::ASIDE )['Service'], self::rows( $x, self::ASIDE )['Duration'] ) );
		$this->assertFalse( self::shown( $x, '//div[contains(@class,"fo-alert")][contains(., "booked online")]' ) );
		$this->assertSame( 'Choose a date, a start time and a finish time to continue.', self::text( $x, '//p[@id="step-hint"]' ) );
	}

	/** R-2-16. */
	public function test_unbookable_service_id(): void {
		$open = $this->service( 'Portrait' );
		$ids  = array(
			$this->service( 'Not online', array( 'bookable' => '0' ) ),
			$this->service( 'Draft', array(), array( 'post_status' => 'draft' ) ),
			self::factory()->post->create(),
			999999,
			'nonsense',
			"{$open}abc",
			'-' . $open,
		);
		foreach ( $ids as $id ) {
			$x    = self::xpath( $this->html( (string) $id ) );
			$note = '//div[@class="fo-alert ish-alert--info"][contains(., "booked online")]';
			$this->assertSame( "That service can't be booked online. Choose another, or contact us.", self::text( $x, $note ), (string) $id );
			$this->assertTrue( self::shown( $x, $note ) );
			$this->assertSame( home_url( '/contact/' ), $x->query( $note . '//a[.="contact us"]' )->item( 0 )->getAttribute( 'href' ) );
			$this->assertTrue( self::shown( $x, self::OPTION ) );
			$this->assertSame( 0, self::state()['flow']['step'] );
		}
		$this->assertStringNotContainsString( 'nonsense', $this->html( 'nonsense"><b>' ) );
		foreach ( array( null, '' ) as $none ) {
			$this->assertFalse( self::shown( self::xpath( $this->html( $none ) ), '//*[contains(@class,"ish-alert--info")][contains(., "booked online")]' ) );
		}
		$_GET['service'] = array( (string) $open );
		$this->assertStringContainsString( '01 · Service', do_blocks( '<!-- wp:ishot/booking-flow /-->' ) );
	}

	public function test_no_services(): void {
		$this->service( 'Not online', array( 'bookable' => '0' ) );
		foreach ( array( null, '5' ) as $asked ) {
			$x = self::xpath( $this->html( $asked ) );
			$this->assertSame( 0, $x->query( '//ol | //button | //input | //h2' )->length, 'no steps' );
			$this->assertStringContainsString( 'No service can be booked online right now.', self::text( $x, '//section' ) );
			$this->assertContactLinks( $x, '//section//div[contains(@class,"fo-alert")]' );
			$this->assertSame( 0, $x->query( '//*[@data-wp-init]' )->length );
		}
	}

	public function test_without_javascript_the_studio_can_be_reached(): void {
		$this->service( 'Portrait' );
		$x = self::xpath( $this->html() );
		$this->assertStringContainsString( 'Online booking needs JavaScript.', self::text( $x, '//noscript' ) );
		$this->assertContactLinks( $x, '//noscript' );
	}

	/** Blocked or broken, the script never says so itself: the message is there until it has started. */
	public function test_the_studio_can_be_reached_until_the_script_has_started(): void {
		$id = $this->service( 'Portrait' );
		foreach ( array( null, (string) $id ) as $asked ) {
			$x    = self::xpath( $this->html( $asked ) );
			$wait = '//div[@data-wp-bind--hidden="state.ready"]';
			$this->assertTrue( self::shown( $x, $wait ) );
			$this->assertSame( 0, $x->query( $wait . '/ancestor::noscript' )->length );
			$this->assertStringContainsString( 'Online booking needs JavaScript.', self::text( $x, $wait ) );
			$this->assertContactLinks( $x, $wait );
		}
	}

	/** wp_interactivity_get_context() and closures in the state; the version the theme and ishot-blocks need too. */
	public function test_the_plugin_names_the_wordpress_version_it_needs(): void {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$this->assertSame( '6.7', get_plugin_data( dirname( __DIR__, 2 ) . '/ishot-booking.php', false, false )['RequiresWP'] );
	}

	private function assertContactLinks( DOMXPath $x, string $in ): void {
		$links = array();
		foreach ( $x->query( $in . '//a' ) as $a ) {
			$links[ $a->textContent ] = $a->getAttribute( 'href' );
		}
		$this->assertSame( array( '0880000000' => 'tel:0880000000', 'WhatsApp' => 'https://wa.me/231880000000', 'studio@example.com' => 'mailto:studio@example.com' ), $links );
	}

	/** On a live site a detail the studio has not confirmed is not printed; the contact page is always there. */
	public function test_unconfirmed_contact_details_are_not_printed(): void {
		$settings                       = Settings::all();
		$settings['studio_unconfirmed'] = array( 'phone', 'whatsapp', 'email' );
		update_option( Settings::OPTION, $settings );
		add_filter( Studio::ENVIRONMENT_FILTER, static fn() => 'production' );
		$html = $this->html();
		$this->assertDoesNotMatchRegularExpression( '/0880000000|wa\.me|studio@example/', $html );
		$this->assertSame( home_url( '/contact/' ), self::xpath( $html )->query( '//section//a' )->item( 0 )->getAttribute( 'href' ) );
	}

	public function test_the_details_have_the_prototype_fields(): void {
		$this->service( 'Portrait' );
		$x        = self::xpath( $this->html() );
		$expected = array(
			// id => label, type, inputmode, autocomplete, maxlength, required, help.
			'b-name'     => array( 'Full name *', 'text', '', 'name', '100', true, '' ),
			'b-email'    => array( 'Email address *', 'email', 'email', 'email', '254', true, 'We send your confirmation here.' ),
			'b-phone'    => array( 'Phone number', 'tel', 'tel', 'tel', '30', false, 'Optional. For WhatsApp updates.' ),
			'b-location' => array( 'Shoot location', 'text', '', '', '120', false, 'Optional. Studio, outdoors, or an address.' ),
			'b-notes'    => array( 'Ideas & notes', '', '', '', '2000', false, '' ),
		);
		$found    = array();
		foreach ( array_keys( $expected ) as $id ) {
			$el    = $x->query( "//div[@class='ish-form']//*[@id='{$id}']" )->item( 0 );
			$this->assertNotNull( $el, $id );
			$found[ $id ] = array( self::text( $x, "//label[@for='{$id}']" ), $el->getAttribute( 'type' ), $el->getAttribute( 'inputmode' ), $el->getAttribute( 'autocomplete' ), $el->getAttribute( 'maxlength' ), 'true' === $el->getAttribute( 'aria-required' ), $x->evaluate( "string(//p[@id='{$id}-help'])" ) );
			$this->assertFalse( $el->hasAttribute( 'name' ), 'nothing to send without the script' );
			$this->assertSame( 'b-notes' === $id ? 'fo-textarea' : 'fo-input', $el->getAttribute( 'class' ) );
		}
		$this->assertSame( $expected, $found );
		$this->assertSame( 2, $x->query( '//div[@class="ish-form"]/div[@class="ish-form__row"][count(div[@class="fo-field"])=2]' )->length );
		$items = array();
		foreach ( $x->query( '//div[@id="b-errors"]//li/a' ) as $a ) {
			$items[ $a->getAttribute( 'href' ) ] = trim( $a->textContent );
		}
		$this->assertSame( array( '#b-name' => 'Full name:', '#b-email' => 'Email address:', '#b-consent' => 'Consent:' ), $items );
		$this->assertSame( FormMarkup::messages(), self::state()['texts']['messages'] );
	}

	public function test_a_guest_is_offered_an_account_and_a_sign_in_link(): void {
		$this->service( 'Portrait' );
		wp_set_current_user( 0 );
		$x     = self::xpath( $this->html() );
		$check = $x->query( '//input[@id="b-account"][@type="checkbox"]' )->item( 0 );
		$this->assertNotNull( $check );
		$this->assertFalse( $check->hasAttribute( 'checked' ) );
		$this->assertFalse( $check->hasAttribute( 'aria-required' ) );
		$this->assertStringStartsWith( 'Create an account', self::text( $x, '//label[@for="b-account"]' ) );
		$this->assertStringContainsString( 'wp-login.php', $x->query( '//div[@class="ish-form"]/p[@class="small fo-muted"]/a' )->item( 0 )->getAttribute( 'href' ) );
		$this->assertSame( array( '', '' ), array( $x->query( '//input[@id="b-name"]' )->item( 0 )->getAttribute( 'value' ), $x->query( '//input[@id="b-email"]' )->item( 0 )->getAttribute( 'value' ) ) );
	}

	public function test_a_signed_in_client_finds_name_and_email_filled_in(): void {
		$this->service( 'Portrait' );
		$this->makeStaff();
		wp_update_user( array( 'ID' => $this->users['ishot_client'], 'display_name' => 'Ada "A" O\'Neil' ) );
		$this->actAs( 'ishot_client' );
		$html = $this->html();
		$x    = self::xpath( $html );
		$name = $x->query( '//input[@id="b-name"]' )->item( 0 );
		$this->assertSame( array( 'Ada "A" O\'Neil', wp_get_current_user()->user_email ), array( $name->getAttribute( 'value' ), $x->query( '//input[@id="b-email"]' )->item( 0 )->getAttribute( 'value' ) ) );
		$this->assertFalse( $name->hasAttribute( 'readonly' ) || $name->hasAttribute( 'disabled' ) );
		$this->assertSame( 0, $x->query( '//*[@id="b-account"] | //div[@class="ish-form"]/p/a' )->length );
	}

	/** Staff book for somebody else: their own name would be the wrong one. */
	public function test_staff_get_empty_fields_and_no_account_offer(): void {
		$this->service( 'Portrait' );
		$this->makeStaff();
		$this->actAs( 'ishot_manager' );
		$x = self::xpath( $this->html() );
		$this->assertSame( '', $x->query( '//input[@id="b-name"]' )->item( 0 )->getAttribute( 'value' ) );
		$this->assertSame( 0, $x->query( '//*[@id="b-account"]' )->length );
	}

	public function test_consent_links_to_the_privacy_page_when_there_is_one(): void {
		$this->service( 'Portrait' );
		$label = '//label[@for="b-consent"]';
		$x     = self::xpath( $this->html() );
		$this->assertSame( 'I agree to iShot Concept using these details to manage my booking. *', self::text( $x, $label ) );
		$this->assertFalse( $x->query( '//input[@id="b-consent"]' )->item( 0 )->hasAttribute( 'checked' ) );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'wp_page_for_privacy_policy', $page );
		$link = self::xpath( $this->html() )->query( $label . '//a' )->item( 0 );
		// In a new tab: this page keeps nothing that was typed.
		$this->assertSame( array( get_permalink( $page ), '_blank', 'Privacy notice (opens in a new tab)' ), array( $link->getAttribute( 'href' ), $link->getAttribute( 'target' ), $link->textContent ) );
	}

	public function test_confirm_shows_the_request_with_the_studios_time_zone(): void {
		$this->service( 'Portrait' );
		$x = self::xpath( $this->html() );
		$this->assertSame( array( 'Service', 'When', 'Name', 'Email', 'Phone', 'Location', 'Price', 'Deposit' ), array_keys( self::rows( $x, self::REVIEW ) ) );
		$this->assertStringContainsString( 'Studio time (Africa/Monrovia)', self::rows( $x, self::REVIEW )['When'] );
		$this->assertSame( 1, $x->query( '//p[@class="small fo-muted"][starts-with(normalize-space(), "Sending a request holds this time.")]' )->length );
	}

	public function test_confirm_sends_the_request_and_has_the_honeypot_once(): void {
		$this->service( 'Portrait' );
		$x    = self::xpath( $this->html() );
		$send = $x->query( '//button[contains(@class, "fo-btn--primary")][@data-wp-on--click="actions.send"]' );
		$this->assertSame( array( 1, 'Send request' ), array( $send->length, trim( $send->item( 0 )->textContent ) ) );
		$this->assertSame( 'true', $send->item( 0 )->getAttribute( 'aria-disabled' ), 'nothing can be sent yet' );
		$this->assertSame( 1, $x->query( '//input[@name="website"]' )->length );
	}

	/** Until the script has an answer, no page may read as if there were one. */
	public function test_the_answers_are_hidden_on_the_server(): void {
		$this->service( 'Portrait' );
		$x = self::xpath( $this->html() );
		$this->assertSame( 1, $x->query( '//section[@aria-labelledby="done-title"][@hidden]//h1[@id="done-title"][@tabindex="-1"]' )->length );
		$this->assertSame( 1, $x->query( '//div[@hidden]/div[@id="b-problem"][@role="alert"]' )->length );
		$this->assertSame( 0, $x->query( '//section[@aria-label="Booking steps"][@hidden]' )->length );
	}

	/** Every kind of answer blocks/booking-flow/submit.js can name has its two sentences. */
	public function test_every_problem_of_the_script_has_a_text(): void {
		$this->service( 'Portrait' );
		$this->html();
		$problems = self::state()['texts']['problems'];
		$js       = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/booking-flow/submit.js' );
		preg_match( '/PROBLEMS = \[ (.*?) \];/s', $js, $m );
		preg_match_all( "/'(\w+)'/", $m[1], $kinds );
		$this->assertSame( $kinds[1], array_keys( $problems ) );
		foreach ( $problems as $kind => $texts ) {
			$this->assertCount( 2, array_filter( $texts ), $kind );
		}
	}

	public function test_no_prototype_notice_and_every_id_once(): void {
		$this->service( 'Portrait' );
		$html = $this->html();
		$this->assertStringNotContainsStringIgnoringCase( 'prototype', $html );
		preg_match_all( '/\sid="([^"]+)"/', $html, $m );
		$this->assertSame( array_unique( $m[1] ), $m[1] );
	}

	/** The English fallbacks of blocks/booking-flow/state.js and PHP's texts are the same. */
	public function test_steps_and_hints_match_the_script(): void {
		$this->service( 'Portrait' );
		$this->html();
		$js = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/booking-flow/state.js' );
		foreach ( array( 'STEPS' => 'steps', 'HINTS' => 'hints' ) as $constant => $key ) {
			preg_match( "/{$constant} = \[ (.*?) \];/s", $js, $m );
			preg_match_all( "/'([^']*)'/", $m[1], $texts );
			$this->assertSame( $texts[1], self::state()['texts'][ $key ] );
		}
	}

	/** Every state the directives read has a first value, or the server would print the wrong thing. */
	public function test_every_directive_has_a_value_on_the_server(): void {
		$this->service( 'Portrait' );
		preg_match_all( '/data-wp-[\w-]+="!?state\.(\w+)"/', $this->html(), $m );
		$this->assertNotEmpty( $m[1] );
		$this->assertSame( array(), array_values( array_diff( array_unique( $m[1] ), array_keys( self::state() ) ) ) );
	}
}
