<?php
namespace IShot\Booking\Tests\Integration;

use DOMDocument;
use DOMXPath;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Frontend\ManagePanel;
use IShot\Booking\Settings;
use WP_UnitTestCase;

/** Phase 3e Task 6: what the server prints for the manage page (src/pages/ManageBooking.jsx), before any script runs. */
final class ManageBookingBlockTest extends WP_UnitTestCase {

	private mixed $interactivity;

	public function set_up(): void {
		parent::set_up();
		$this->interactivity = $GLOBALS['wp_interactivity'] ?? null;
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
		parent::tear_down();
	}

	private function html(): string {
		$GLOBALS['wp_interactivity'] = new \WP_Interactivity_API();
		return do_blocks( '<!-- wp:ishot/manage-booking /-->' );
	}

	private static function xpath( string $html ): DOMXPath {
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		return new DOMXPath( $dom );
	}

	/** @return list<string> Texts of what matches and is not inside something `hidden`. */
	private static function visible( DOMXPath $x, string $query ): array {
		$found = array();
		foreach ( $x->query( $query ) as $element ) {
			if ( 0 === $x->query( 'ancestor-or-self::*[@hidden]', $element )->length ) {
				$found[] = trim( (string) preg_replace( '/\s+/u', ' ', $element->textContent ) );
			}
		}
		return $found;
	}

	public function test_before_the_script_there_is_a_title_and_the_way_to_the_studio(): void {
		$x = self::xpath( $this->html() );
		$this->assertSame( array( 'Manage booking' ), self::visible( $x, '//h1' ) );
		$this->assertSame( array(), self::visible( $x, '//button' ) );
		$this->assertSame( array(), self::visible( $x, '//h2' ), 'nothing of a booking' );
		$box = self::visible( $x, '//div[@class="ish-book__wait"]' );
		$this->assertStringContainsString( 'Managing a booking online needs JavaScript.', $box[0] );
		$this->assertStringContainsString( '0880000000', $box[0] );
		$this->assertSame( 1, $x->query( '//noscript//a[@href="tel:0880000000"]' )->length );
	}

	public function test_the_booking_has_the_prototype_markup(): void {
		$x = self::xpath( $this->html() );
		$this->assertSame( 1, $x->query( '//section[@aria-labelledby="manage-title" and @class="fo-section ish-title ish-title--compact"]/div[@class="fo-container fo-container--content ish-stack ish-stack--lg"]/h1[@id="manage-title" and contains(@class,"fo-h1")]' )->length );
		$this->assertSame( 1, $x->query( '//section[@aria-label="Booking details"]/div[@class="fo-container fo-container--content ish-book"]/section[@class="fo-summary" and @aria-labelledby="details-title"]' )->length );
		$this->assertSame( 4, $x->query( '//ol[@class="ish-timeline"]/li' )->length );
		$labels = array();
		foreach ( $x->query( '//section[@aria-label="Booking details"]//button[contains(@class,"fo-btn") and not(ancestor::*[@id="resched"])]' ) as $button ) {
			$labels[] = trim( $button->textContent ) . '|' . trim( str_replace( 'fo-btn ', '', $button->getAttribute( 'class' ) ) );
		}
		$this->assertSame(
			array(
				'|fo-btn--outline fo-btn--sm', // One of the nearest free times, filled in by the script.
				'Try again|fo-btn--outline fo-btn--sm',
				'Reschedule|fo-btn--secondary',
				'Cancel booking|fo-btn--outline',
				'Confirm new time|fo-btn--primary',
				'Keep current time|fo-btn--text',
				'Yes, cancel booking|fo-btn--primary',
				'Keep my booking|fo-btn--text',
			),
			$labels
		);
	}

	public function test_every_status_has_a_badge_with_an_icon_and_a_word(): void {
		$x     = self::xpath( $this->html() );
		$found = array();
		foreach ( $x->query( '//span[contains(@class,"fo-badge")]' ) as $badge ) {
			$this->assertSame( 1, $x->query( './svg[@aria-hidden="true" and @width="12"]', $badge )->length );
			$this->assertNotSame( '', trim( $badge->textContent ) );
			$found[] = json_decode( $badge->getAttribute( 'data-wp-context' ), true )['status'];
		}
		$this->assertSame( array_column( BookingStatus::cases(), 'value' ), $found );
	}

	public function test_every_id_once_no_prototype_notice_and_no_link_with_a_token(): void {
		$html = $this->html();
		preg_match_all( '/\sid="([^"]+)"/', $html, $m );
		$this->assertSame( array_unique( $m[1] ), $m[1] );
		$this->assertStringNotContainsStringIgnoringCase( 'prototype', $html );
		$this->assertStringNotContainsString( 'token', $html );
	}

	/** A directive whose state has no first value would be processed as empty, or shown until the script runs. */
	public function test_every_directive_has_a_value_on_the_server(): void {
		$html  = $this->html();
		$state = wp_interactivity_state( ManagePanel::STORE );
		preg_match_all( '/data-wp-[a-z-]+="!?state\.(\w+)/', $html, $m );
		$this->assertGreaterThan( 30, count( array_unique( $m[1] ) ) );
		$this->assertSame( array(), array_diff( array_unique( $m[1] ), array_keys( $state ) ) );
	}

	public function test_an_email_is_announced_only_when_the_studio_sends_it(): void {
		$text = function ( string $kind ): string {
			$this->html();
			return wp_interactivity_state( ManagePanel::STORE )['texts']['notices'][ $kind ][0];
		};
		foreach ( array( 'cancelled', 'rescheduled' ) as $kind ) {
			$this->assertStringContainsString( 'email', $text( $kind ) );
			Settings::update( array( 'templates' => array( $kind => array( 'enabled' => false ) ) ) );
			$this->assertStringNotContainsString( 'email', $text( $kind ) );
			$this->assertNotSame( '', $text( $kind ) );
			Settings::update( array( 'templates' => array() ) );
		}
	}

	public function test_a_button_that_is_off_has_a_reason(): void {
		$x = self::xpath( $this->html() );
		foreach ( $x->query( '//button[@data-wp-bind--aria-disabled and not(ancestor::*[@id="resched"]) and not(contains(@class,"fo-btn--text"))]' ) as $button ) {
			$this->assertSame( 1, $x->query( '//*[@id="' . $button->getAttribute( 'aria-describedby' ) . '"]' )->length, $button->textContent );
		}
	}

	public function test_it_never_says_that_money_arrived_or_how_to_pay(): void {
		$html = $this->html();
		$this->assertSame( array(), self::visible( self::xpath( $html ), '//*[contains(text(),"received")]' ) );
		$this->assertDoesNotMatchRegularExpression( '/bank transfer|mobile money|orange money/i', $html . wp_json_encode( wp_interactivity_state( ManagePanel::STORE ) ) );
	}
}
