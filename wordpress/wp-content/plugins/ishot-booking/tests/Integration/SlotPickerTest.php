<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Frontend\SlotPicker;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

/** Phase 3e Task 3: the slot picker's markup (src/components/SlotPicker.jsx), empty for blocks/shared/slot-picker.js to fill. */
final class SlotPickerTest extends WP_UnitTestCase {

	/** Attributes of the first element with this class (and tag). */
	private function element( string $html, string $css_class, string $tag = '' ): WP_HTML_Tag_Processor {
		$p     = new WP_HTML_Tag_Processor( $html );
		$query = array( 'class_name' => $css_class ) + ( '' === $tag ? array() : array( 'tag_name' => $tag ) );
		$this->assertTrue( $p->next_tag( $query ), $css_class );
		return $p;
	}

	public function test_the_calendar_has_the_prototype_markup(): void {
		$html  = SlotPicker::markup( 'slots' );
		$icons = require dirname( __DIR__, 3 ) . '/ishot-blocks/src/Icons/lucide-data.php';
		$this->assertStringContainsString(
			'<div class="ish-cal"><div class="ish-cal__head">'
			. '<button type="button" class="fo-icon-btn" disabled aria-label="Previous month">' . $icons['chevron-left'] . '</button>'
			. '<p class="h5 fo-display" aria-live="polite"></p>'
			. '<button type="button" class="fo-icon-btn" disabled aria-label="Next month">' . $icons['chevron-right'] . '</button></div>'
			. '<div class="ish-cal__grid" role="group" aria-describedby="slots-keys"><span class="ish-cal__dow fo-eyebrow" aria-hidden="true">Mon</span>',
			$html
		);
		preg_match_all( '#aria-hidden="true">(\w{3})</span>#', $html, $m );
		$this->assertSame( array( 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ), $m[1] );
	}

	public function test_the_calendar_says_how_to_move_between_days(): void {
		$this->assertStringContainsString( '</div><p class="fo-sr" id="slots-keys">Use the arrow keys to move between days.</p></div>', SlotPicker::markup( 'slots' ) );
	}

	public function test_the_times_have_the_prototype_markup_and_the_studio_zone(): void {
		update_option( 'timezone_string', 'Africa/Monrovia' );
		$html = SlotPicker::markup( 'resched' );
		$this->assertStringContainsString(
			'<div class="ish-stack" hidden><p class="fo-label" id="resched-label"></p>'
			. '<p class="fo-help" id="resched-zone">Studio time (Africa/Monrovia)</p>'
			. '<div class="fo-slots" role="group" aria-labelledby="resched-label" aria-describedby="resched-zone"></div>'
			. '<div class="ish-stack" hidden><p class="fo-label" id="resched-until"></p>'
			. '<div class="fo-slots" role="group" aria-labelledby="resched-until" aria-describedby="resched-zone"></div></div></div>',
			$html
		);
	}

	/** Without its script the picker can do nothing, so it is not shown; nor is any part with nothing to say. */
	public function test_everything_is_hidden_until_the_script_fills_it(): void {
		$html = SlotPicker::markup( 'slots' );
		$this->assertStringStartsWith( '<div id="slots" class="ish-stack ish-stack--lg"', $html );
		$this->assertTrue( $this->element( $html, 'ish-stack--lg' )->get_attribute( 'hidden' ) );
		$this->assertSame( 2, preg_match_all( '#<p class="body fo-muted" hidden></p>#', $html ), 'one line for the dates, one for the times' );
		$this->assertSame( 2, preg_match_all( '#<div class="fo-alert fo-alert--danger" role="alert" hidden><svg .*?</svg><div class="ish-stack"><p></p><div><button type="button" class="fo-btn fo-btn--outline fo-btn--sm">Try again</button></div></div></div>#', $html ) );
	}

	public function test_ids_follow_the_prefix_and_are_escaped(): void {
		preg_match_all( '/\bid="([^"]*)"/', SlotPicker::markup( 'a"b' ), $m );
		$this->assertSame( array( 'a&quot;b', 'a&quot;b-keys', 'a&quot;b-label', 'a&quot;b-zone', 'a&quot;b-until' ), $m[1] );
	}

	public function test_it_starts_in_the_studios_month_not_utc(): void {
		// wp_date() at a fixed moment: still December in UTC, already January on Kiritimati.
		$clock = static fn( string $date, string $format, int $now, \DateTimeZone $zone ): string => ( new \DateTimeImmutable( '2026-12-31T23:30:00Z' ) )->setTimezone( $zone )->format( $format );
		add_filter( 'wp_date', $clock, 10, 4 );
		$months = array();
		foreach ( array( 'Pacific/Kiritimati', 'Pacific/Pago_Pago' ) as $zone ) {
			update_option( 'timezone_string', $zone );
			$months[] = $this->element( SlotPicker::markup( 'slots' ), 'ish-stack--lg' )->get_attribute( 'data-month' );
		}
		remove_filter( 'wp_date', $clock );
		$this->assertSame( array( '2027-01', '2026-12' ), $months );
	}

	/** The script has no words of its own: each one it uses is printed, translated. */
	public function test_every_text_of_the_script_is_printed_and_can_be_translated(): void {
		$js = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/shared/slot-picker.js' );
		preg_match_all( '/\btexts\.(\w+)/', $js, $m );
		$used  = array_values( array_unique( $m[1] ) );
		$texts = fn(): array => json_decode( (string) $this->element( SlotPicker::markup( 'slots' ), 'ish-stack--lg' )->get_attribute( 'data-texts' ), true );
		$this->assertEqualsCanonicalizing( $used, array_keys( $texts() ) );
		$this->assertSame( 'Start times on %s', $texts()['times'] );
		$this->assertSame( 'No times left on this day. Try another date.', $texts()['empty'] );
		$this->assertSame( 'your time', $texts()['own'] );

		$translate = static fn(): string => 'Zeiten "am" <%s>';
		add_filter( 'gettext_ishot-booking', $translate );
		$translated = $texts();
		remove_filter( 'gettext_ishot-booking', $translate );
		$this->assertSame( array( 'Zeiten "am" <%s>' ), array_values( array_unique( $translated ) ) );
	}
}
