<?php
namespace IShot\Booking\Frontend;

/**
 * The markup of the month calendar and start times (src/components/SlotPicker.jsx), for the blocks that have a date to
 * choose. Printed empty and hidden: attachSlotPicker() in blocks/shared/slot-picker.js fills and shows it. The
 * prototype's structure and classes, plus what it had no need for: the studio's time zone, loading, errors.
 */
final class SlotPicker {

	/** Lucide icons, as in ishot-blocks (which needs this plugin, not the other way round). */
	private const CHEVRON_LEFT  = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="square" stroke-linejoin="round" class="lucide lucide-chevron-left" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"></path></svg>';
	private const CHEVRON_RIGHT = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="square" stroke-linejoin="round" class="lucide lucide-chevron-right" aria-hidden="true" focusable="false"><path d="m9 18 6-6-6-6"></path></svg>';

	/**
	 * @param string $id_prefix The picker's own id; `{prefix}-keys`, `{prefix}-label`, `{prefix}-until` and `{prefix}-zone` are inside. One per picker on a page.
	 */
	public static function markup( string $id_prefix ): string {
		$id   = esc_attr( $id_prefix );
		$line = '<p class="body fo-muted" hidden></p>';
		return '<div id="' . $id . '" class="ish-stack ish-stack--lg" data-month="' . esc_attr( (string) wp_date( 'Y-m' ) ) . '" data-texts="' . esc_attr( (string) wp_json_encode( self::texts() ) ) . '" hidden>'
			. '<div class="ish-cal"><div class="ish-cal__head">'
			. '<button type="button" class="fo-icon-btn" disabled aria-label="' . esc_attr__( 'Previous month', 'ishot-booking' ) . '">' . self::CHEVRON_LEFT . '</button>'
			. '<p class="h5 fo-display" aria-live="polite"></p>'
			. '<button type="button" class="fo-icon-btn" disabled aria-label="' . esc_attr__( 'Next month', 'ishot-booking' ) . '">' . self::CHEVRON_RIGHT . '</button></div>'
			. '<div class="ish-cal__grid" role="group" aria-describedby="' . $id . '-keys">' . self::weekdays() . '</div>'
			. '<p class="fo-sr" id="' . $id . '-keys">' . esc_html__( 'Use the arrow keys to move between days.', 'ishot-booking' ) . '</p></div>'
			. $line . self::failure()
			. '<div class="ish-stack" hidden><p class="fo-label" id="' . $id . '-label"></p>'
			. '<p class="fo-help" id="' . $id . '-zone">' . esc_html( Blocks::settings()['timezoneLabel'] ) . '</p>'
			. '<div class="fo-slots" role="group" aria-labelledby="' . $id . '-label" aria-describedby="' . $id . '-zone"></div>'
			. '<div class="ish-stack" hidden><p class="fo-label" id="' . $id . '-until"></p>'
			. '<div class="fo-slots" role="group" aria-labelledby="' . $id . '-until" aria-describedby="' . $id . '-zone"></div></div></div>'
			. $line . self::failure() . '</div>';
	}

	/** Monday first, in the site's language: WordPress's own abbreviations. */
	private static function weekdays(): string {
		global $wp_locale;
		$html = '';
		foreach ( array( 1, 2, 3, 4, 5, 6, 0 ) as $day ) {
			$html .= '<span class="ish-cal__dow fo-eyebrow" aria-hidden="true">' . esc_html( $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $day ) ) ) . '</span>';
		}
		return $html;
	}

	/** The script puts the reason in the empty <p>. */
	private static function failure(): string {
		return FormMarkup::alert(
			'danger',
			'<div class="ish-stack"><p></p><div><button type="button" class="fo-btn fo-btn--outline fo-btn--sm">' . esc_html__( 'Try again', 'ishot-booking' ) . '</button></div></div>',
			'',
			true
		);
	}

	/** @return array<string, string> The texts the script fills in, plain. */
	private static function texts(): array {
		return array(
			/* translators: %s: a month, such as December 2026. */
			'dates'        => __( 'Dates in %s', 'ishot-booking' ),
			'monthLoading' => __( 'Loading dates', 'ishot-booking' ),
			'monthEmpty'   => __( 'No open days in this month. Try another month.', 'ishot-booking' ),
			'monthError'   => __( 'We could not load the dates. Please try again.', 'ishot-booking' ),
			/* translators: %s: a short date, such as Mon 14 Dec. */
			'times'        => __( 'Start times on %s', 'ishot-booking' ),
			/* translators: %s: the start time the client chose, such as 09:00. */
			'until'        => __( 'Finish time, starting at %s', 'ishot-booking' ),
			'loading'      => __( 'Loading times', 'ishot-booking' ),
			'empty'        => __( 'No times left on this day. Try another date.', 'ishot-booking' ),
			'error'        => __( 'We could not load the times. Please try again.', 'ishot-booking' ),
			/* translators: Beside a start time: the one the client has booked now. */
			'own'          => __( 'your time', 'ishot-booking' ),
		);
	}
}
