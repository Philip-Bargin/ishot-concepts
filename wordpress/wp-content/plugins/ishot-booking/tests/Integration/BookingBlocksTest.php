<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Frontend\Blocks;
use IShot\Booking\Frontend\FormMarkup;
use IShot\Booking\Settings;
use IShot\Booking\Studio;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/** Phase 3e Task 2: the four booking blocks, the settings they hand to the browser, and the shared field markup. */
final class BookingBlocksTest extends WP_UnitTestCase {

	private const NAMES = array( 'ishot/booking-flow', 'ishot/contact-form', 'ishot/manage-booking', 'ishot/my-bookings' );

	private mixed $modules;
	private mixed $interactivity;

	public function set_up(): void {
		parent::set_up();
		// Both collect what a page used: each test starts from an empty page.
		$this->modules       = $GLOBALS['wp_script_modules'] ?? null;
		$this->interactivity = $GLOBALS['wp_interactivity'] ?? null;
	}

	public function tear_down(): void {
		$GLOBALS['wp_script_modules'] = $this->modules;
		$GLOBALS['wp_interactivity']  = $this->interactivity;
		remove_all_filters( Studio::ENVIRONMENT_FILTER );
		parent::tear_down();
	}

	/** @return array<string, array{string}> */
	public static function names(): array {
		return array_combine( self::NAMES, array_map( static fn( string $name ) => array( $name ), self::NAMES ) );
	}

	/** Renders post content on a fresh page and returns [ html, printed module tags, printed module data ]. */
	private function page( string $content ): array {
		$GLOBALS['wp_interactivity']  = new \WP_Interactivity_API();
		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		remove_all_filters( 'script_module_data_@wordpress/interactivity' );
		wp_interactivity()->add_hooks();
		wp_default_script_modules();
		foreach ( self::NAMES as $name ) {
			foreach ( WP_Block_Type_Registry::get_instance()->get_registered( $name )->view_script_module_ids as $id ) {
				wp_register_script_module( $id, "https://example.org/{$id}.js", array( '@wordpress/interactivity' ) );
			}
		}
		$html = do_blocks( $content );
		ob_start();
		wp_script_modules()->print_enqueued_script_modules();
		$tags = (string) ob_get_clean();
		ob_start();
		wp_script_modules()->print_script_module_data();
		return array( $html, $tags, (string) ob_get_clean() );
	}

	/** @dataProvider names */
	public function test_the_block_is_registered_for_the_editor_and_the_page( string $name ): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		$this->assertNotNull( $type );
		$this->assertSame( 3, $type->api_version );
		$this->assertTrue( $type->is_dynamic() );
		$this->assertNotEmpty( $type->editor_script_handles );
		$this->assertCount( 1, $type->view_script_module_ids );
		$this->assertNotSame( false, $type->supports['inserter'] ?? true, 'offered in the inserter' );
		$this->assertFalse( $type->supports['multiple'], 'fixed element ids: one per page' );
		$this->assertFalse( $type->supports['html'] );
	}

	public function test_exactly_these_blocks_and_a_second_registration_is_quiet(): void {
		$this->assertNotFalse( has_action( 'init', array( Blocks::class, 'register' ) ) );
		Blocks::register(); // a second call would be reported by WordPress as doing it wrong
		// This suite loads no other iShot plugin.
		$found = array_values( preg_grep( '#^ishot/#', array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) ) );
		sort( $found );
		$this->assertSame( self::NAMES, $found );
	}

	/** @dataProvider names */
	public function test_the_view_module_and_settings_are_only_on_pages_with_the_block( string $name ): void {
		$module                = WP_Block_Type_Registry::get_instance()->get_registered( $name )->view_script_module_ids[0];
		list( , $tags, $data ) = $this->page( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' );
		$this->assertStringNotContainsString( 'ishot-', $tags );
		$this->assertStringNotContainsString( Blocks::STORE, $data );

		list( $html, $tags, $data ) = $this->page( "<!-- wp:{$name} /-->" );
		$this->assertSame( 1, substr_count( $tags, '<script type="module"' ), 'its own module and no other' );
		$this->assertStringContainsString( "/{$module}.js", $tags );
		$this->assertStringContainsString( Blocks::STORE, $data );
		$this->assertStringContainsString( 'data-wp-interactive="' . $name . '"', $html );
		if ( ! in_array( $name, array( 'ishot/booking-flow', 'ishot/manage-booking', 'ishot/my-bookings' ), true ) ) { // Tasks 4, 6 and 7 have their own tests.
			$this->assertSame( '', trim( wp_strip_all_tags( $html ) ), 'an empty shell says nothing yet' );
		}
	}

	/** @dataProvider names */
	public function test_no_nonce_is_printed_for_guests( string $name ): void {
		wp_set_current_user( 0 );
		$this->assertArrayNotHasKey( 'nonce', Blocks::settings() );
		$this->assertStringNotContainsStringIgnoringCase( 'nonce', implode( '', $this->page( "<!-- wp:{$name} /-->" ) ) );
	}

	public function test_a_signed_in_client_gets_a_rest_nonce(): void {
		wp_set_current_user( self::factory()->user->create() );
		$this->assertSame( 1, wp_verify_nonce( Blocks::settings()['nonce'], 'wp_rest' ) );
		$this->assertStringContainsString( Blocks::settings()['nonce'], $this->page( '<!-- wp:ishot/my-bookings /-->' )[2] );
	}

	public function test_settings_without_studio_details_are_empty_texts(): void {
		delete_option( Settings::OPTION );
		update_option( 'wp_page_for_privacy_policy', 0 );
		update_option( 'timezone_string', 'Africa/Monrovia' );
		$settings = Blocks::settings();
		$this->assertSame( rest_url( 'ishot/v1/' ), $settings['rest'] );
		$this->assertSame( 'Studio time (Africa/Monrovia)', $settings['timezoneLabel'] );
		$this->assertSame( array( '', '', '', '' ), array( $settings['whatsapp'], $settings['email'], $settings['phone'], $settings['privacyUrl'] ) );
		$this->assertSame( array( 'rest', 'timezoneLabel', 'whatsapp', 'email', 'phone', 'privacyUrl', 'loginUrl', 'locale', 'units' ), array_keys( $settings ) );
	}

	public function test_settings_carry_the_studio_details_and_the_privacy_page(): void {
		Settings::update(
			array(
				'studio_whatsapp'     => '+231 88 000 0000',
				'studio_phone'        => '0880000000',
				'studio_public_email' => 'studio@example.com',
			)
		);
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'wp_page_for_privacy_policy', $page );
		$settings = Blocks::settings();
		$this->assertSame( array( 'https://wa.me/231880000000', 'studio@example.com', '0880000000', get_permalink( $page ) ), array( $settings['whatsapp'], $settings['email'], $settings['phone'], $settings['privacyUrl'] ) );
	}

	public function test_unconfirmed_studio_details_stay_held_back_on_a_live_site(): void {
		Settings::update(
			array(
				'studio_public_email' => 'studio@example.com',
				'studio_unconfirmed'  => array( 'email' ),
			)
		);
		add_filter( Studio::ENVIRONMENT_FILTER, static fn() => 'production' );
		$this->assertSame( '', Blocks::settings()['email'] );
	}

	public function test_the_login_link_returns_to_the_page_and_repeats_nothing_from_the_address(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( add_query_arg( 'token', 'secret', get_permalink( $page ) ) );
		$this->assertSame( wp_login_url( get_permalink( $page ) ), Blocks::settings()['loginUrl'] );
		$this->go_to( home_url( '/?s=secret' ) );
		$this->assertSame( wp_login_url( home_url( '/' ) ), Blocks::settings()['loginUrl'] );
	}

	/** The script's English fallback units (blocks/shared/format.js) and PHP's are the same. */
	public function test_the_duration_units_match_the_script_and_can_be_translated(): void {
		$js = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/shared/format.js' );
		preg_match( '/UNITS = \{(.*?)\};/', $js, $block );
		preg_match_all( "/(\w+): '([^']+)'/", $block[1], $m );
		$this->assertSame( array_combine( $m[1], $m[2] ), Blocks::settings()['units'] );
		$german = static fn( string $text, string $source ): string => '%s min' === $source ? '%s Min.' : $text;
		add_filter( 'gettext_ishot-booking', $german, 10, 2 );
		add_filter( 'gettext_with_context_ishot-booking', $german, 10, 2 );
		$units = Blocks::settings()['units'];
		remove_filter( 'gettext_ishot-booking', $german );
		remove_filter( 'gettext_with_context_ishot-booking', $german );
		$this->assertSame( '%s Min.', $units['minutes'] );
	}

	public function test_the_locale_is_the_pages_own_language(): void {
		$this->assertSame( 'en-US', Blocks::settings()['locale'] );
		add_filter( 'locale', static fn() => 'de_DE' );
		$this->assertSame( 'de-DE', Blocks::settings()['locale'] );
		remove_all_filters( 'locale' );
	}

	public function test_a_block_without_a_build_is_reported_and_the_others_still_register(): void {
		$skipped = array();
		$note    = static function ( string $folder ) use ( &$skipped ): void {
			$skipped[] = basename( $folder );
		};
		add_action( 'ishot_booking_block_skipped', $note );
		$log = ini_set( 'error_log', '/dev/null' ); // phpcs:ignore
		unregister_block_type( 'ishot/contact-form' );
		Blocks::register( '/nowhere' );
		$this->assertSame( array( 'contact-form' ), $skipped );
		Blocks::register();
		ini_set( 'error_log', (string) $log ); // phpcs:ignore
		remove_action( 'ishot_booking_block_skipped', $note );
		$this->assertSame( array( 'contact-form' ), $skipped );
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'ishot/contact-form' ) );
	}

	/** src/components/ui.jsx Field, with the error line always there for the script to fill. */
	public function test_a_field_has_the_prototype_markup(): void {
		$html = FormMarkup::field( 'b-email', 'Email address', static fn( string $attributes ) => "<input {$attributes} class=\"fo-input\">", true, 'We send your confirmation here.' );
		$this->assertStringStartsWith( '<div class="fo-field"><label class="fo-label" for="b-email">Email address<span class="fo-req" aria-hidden="true"> *</span></label><input id="b-email" aria-describedby="b-email-help" aria-required="true" class="fo-input">', $html );
		$this->assertStringContainsString( '<p id="b-email-help" class="fo-help">We send your confirmation here.</p>', $html );
		$this->assertMatchesRegularExpression( '#<p id="b-email-error" class="fo-error" hidden><svg .*</svg><span></span></p></div>$#', $html );

		$plain = FormMarkup::field( 'b-notes', 'Ideas & <notes>', static fn( string $attributes ) => "<textarea {$attributes}></textarea>" );
		$this->assertStringContainsString( '<textarea id="b-notes"></textarea>', $plain );
		$this->assertStringContainsString( 'Ideas &amp; &lt;notes&gt;', $plain );
		$this->assertStringNotContainsString( 'fo-req', $plain );
		$this->assertStringNotContainsString( 'fo-help', $plain );
	}

	public function test_the_consent_check_has_the_prototype_markup_and_keeps_a_link(): void {
		$html = FormMarkup::consent( 'b-consent', 'I agree. <a href="https://example.org/privacy/">Privacy</a>' );
		$this->assertStringStartsWith( '<div class="fo-field"><label class="fo-check" for="b-consent"><input id="b-consent" type="checkbox" aria-required="true"><span>I agree. <a href="https://example.org/privacy/">Privacy</a> <span class="fo-req" aria-hidden="true">*</span></span></label>', $html );
		$this->assertStringContainsString( '<p id="b-consent-error" class="fo-error" hidden>', $html );
	}

	/** src/components/ui.jsx ErrorSummary: printed hidden, one item per field, for the script to fill and show. */
	public function test_the_error_summary_has_the_prototype_markup(): void {
		$html = FormMarkup::errorSummary(
			'b-errors',
			array(
				'b-name'  => 'Full name',
				'b-email' => 'Email & more',
			)
		);
		$this->assertMatchesRegularExpression( '#^<div id="b-errors" tabindex="-1" class="fo-alert fo-alert--danger" role="alert" data-titles="[^"]+" hidden><svg [^>]*lucide-circle-alert.*?</svg><div><strong></strong><ul>#', $html );
		$this->assertStringContainsString( '<ul><li hidden><a href="#b-name">Full name: <span></span></a></li><li hidden><a href="#b-email">Email &amp; more: <span></span></a></li></ul></div></div>', $html );
		preg_match( '/data-titles="([^"]+)"/', $html, $m );
		$this->assertSame( array( 'There is 1 problem to fix.', 'There are 2 problems to fix.' ), json_decode( html_entity_decode( $m[1], ENT_QUOTES ), true ) );
	}

	/** @return array<string, array{string, string, string, string}> */
	public static function alerts(): array {
		return array(
			'danger'  => array( 'danger', 'fo-alert fo-alert--danger', ' role="alert"', 'circle-alert' ),
			'success' => array( 'success', 'fo-alert fo-alert--success', ' role="status"', 'circle-check' ),
			'info'    => array( 'info', 'fo-alert ish-alert--info', '', 'info' ),
		);
	}

	/**
	 * Book.jsx, Contact.jsx and ManageBooking.jsx, with the icons of ishot-blocks.
	 *
	 * @dataProvider alerts
	 */
	public function test_an_alert_has_the_prototype_markup( string $type, string $classes, string $role, string $icon ): void {
		$icons = require dirname( __DIR__, 3 ) . '/ishot-blocks/src/Icons/lucide-data.php';
		$this->assertSame( "<div class=\"{$classes}\"{$role}>{$icons[ $icon ]}<p>Text</p></div>", FormMarkup::alert( $type, '<p>Text</p>' ) );
		$this->assertStringStartsWith( "<div id=\"b-failure\" class=\"{$classes}\"{$role} hidden>", FormMarkup::alert( $type, '<p></p>', 'b-failure', true ) );
	}

	public function test_an_alert_can_have_a_class_of_its_own(): void {
		$this->assertStringStartsWith( '<div class="fo-alert ish-alert--info ish-measure"><svg', FormMarkup::alert( 'info', '<p></p>', '', false, 'ish-measure' ) );
		$this->assertStringStartsWith( '<div class="fo-alert ish-alert--info &quot;&gt;">', FormMarkup::alert( 'info', '<p></p>', '', false, '">' ) );
	}

	/** A choice, not a condition: no marker, no error line. */
	public function test_an_optional_check_has_a_help_line_and_no_marker(): void {
		$this->assertSame(
			'<div class="fo-field"><label class="fo-check" for="b-account"><input id="b-account" type="checkbox" aria-describedby="b-account-help"><span>A &amp; b</span></label><p id="b-account-help" class="fo-help">Help &amp; more</p></div>',
			FormMarkup::check( 'b-account', 'A & b', 'Help & more' )
		);
	}

	public function test_the_honeypot_is_the_field_the_api_checks_hidden_from_people(): void {
		$html = FormMarkup::honeypot( 'b-website' );
		$this->assertStringStartsWith( '<div class="fo-sr" aria-hidden="true">', $html );
		$this->assertStringContainsString( '<input id="b-website" name="website" type="text" tabindex="-1" autocomplete="off">', $html );
	}

	/** The browser's fallback texts and caps (blocks/shared/validation.js) and PHP's are the same. */
	public function test_messages_and_caps_match_the_script(): void {
		$js = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/shared/validation.js' );
		preg_match( '/MESSAGES = \{(.*?)\};/s', $js, $block );
		preg_match_all( "/^\s*(\w+): '([^']+)',$/m", $block[1], $m );
		$this->assertSame( array_combine( $m[1], $m[2] ), FormMarkup::messages() );
		preg_match( '/MAX = \{(.*?)\};/', $js, $max );
		preg_match_all( '/(\w+): (\d+)/', $max[1], $m );
		$this->assertSame( array_combine( $m[1], array_map( 'intval', $m[2] ) ), FormMarkup::MAX );
	}
}
