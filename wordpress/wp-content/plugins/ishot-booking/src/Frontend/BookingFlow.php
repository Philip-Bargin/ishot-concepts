<?php
namespace IShot\Booking\Frontend;

use IShot\Booking\Catalog\Service;
use IShot\Booking\Catalog\ServiceCatalog;
use IShot\Booking\Settings;
use IShot\Booking\Studio;

/**
 * The booking flow below the page's title (src/pages/Book.jsx), all steps at once: blocks/booking-flow/view.js shows
 * one at a time. The services are printed here, so step 1 can be read without a request.
 *
 * Every `state` a directive reads has its first value in state(); the script's getters of the same names take over.
 */
final class BookingFlow {

	public const STORE = 'ishot/booking-flow';

	/** @param string $requested The service asked for in the address, untrusted; '' for none. */
	public static function markup( string $requested = '' ): string {
		$services = array_map( array( self::class, 'service' ), ServiceCatalog::allBookable() );
		if ( array() === $services ) {
			return Blocks::shell(
				self::STORE,
				'<section class="fo-section" aria-label="' . esc_attr__( 'Booking', 'ishot-booking' ) . '"><div class="fo-container fo-container--content">'
				. self::contact( __( 'No service can be booked online right now. Contact us to book a session:', 'ishot-booking' ) ) . '</div></section>'
			);
		}

		$wanted = ctype_digit( $requested ) ? (int) $requested : 0;
		$chosen = array_values( array_filter( $services, static fn( array $service ): bool => $service['id'] === $wanted ) )[0] ?? null;
		wp_interactivity_state( self::STORE, self::state( $services, $chosen, '' !== $requested && null === $chosen ) );
		// Printed twice: a script that is blocked or broken is not seen by <noscript>. The theme shows one at a time.
		$no_script = self::contact( __( 'Online booking needs JavaScript. To book without it, contact us:', 'ishot-booking' ) );

		return Blocks::shell(
			self::STORE,
			'<section class="fo-section" aria-label="' . esc_attr__( 'Booking steps', 'ishot-booking' ) . '"><div class="fo-container fo-container--content ish-book"><div>'
			. '<noscript>' . $no_script . '</noscript>'
			. self::steps()
			. '<h2 tabindex="-1" class="h4 fo-display ish-step-title" data-wp-text="state.heading"></h2>'
			. '<div class="ish-stack ish-stack--lg">' . self::notice()
			. self::step( 'atService', self::unbookable() . self::options( $services ) )
			. self::step( 'atDate', SlotPicker::markup( 'slots' ) )
			. self::step( 'atDetails', self::details() )
			. self::step( 'atConfirm', self::review() )
			. '</div><div class="ish-book__wait" data-wp-bind--hidden="state.ready">' . $no_script . '</div>' . self::navigation() . '</div>' . self::summary() . '</div></section>' . self::bar(),
			'data-wp-init="callbacks.start" data-wp-watch="callbacks.arrive"'
		);
	}

	/**
	 * What the page shows of a service, as plain texts.
	 *
	 * @return array{id: int, title: string, short: string, about: string, minutes: int, duration: string, price: string, deposit: string}
	 */
	private static function service( Service $service ): array {
		$price   = self::amount( $service->price_from );
		$deposit = self::amount( $service->deposit_amount );
		$title   = self::plain( $service->title );
		$short   = self::plain( (string) get_post_meta( $service->id, 'short_title', true ) );
		$length  = self::duration( $service->duration_min );
		/* translators: %s: the lowest price, with its currency. */
		$from = '' === $price ? '' : sprintf( __( 'From %s', 'ishot-booking' ), $price );
		return array(
			'id'       => $service->id,
			'title'    => $title,
			'short'    => '' === $short ? $title : $short,
			'about'    => implode( ' · ', array_filter( array( $length, '' === $from ? __( 'Price to be confirmed by the studio', 'ishot-booking' ) : $from, self::plain( (string) get_post_field( 'post_excerpt', $service->id ) ) ) ) ),
			'minutes'  => $service->duration_min,
			'duration' => $length,
			'price'    => '' === $from ? __( 'To be confirmed by the studio', 'ishot-booking' ) : $from,
			'deposit'  => '' === $deposit ? __( 'To be confirmed by the studio. Instructions by email.', 'ishot-booking' ) : $deposit,
		);
	}

	/** @return list<string> */
	private static function stepNames(): array {
		return array( __( 'Service', 'ishot-booking' ), __( 'Date & time', 'ishot-booking' ), __( 'Your details', 'ishot-booking' ), __( 'Confirm', 'ishot-booking' ) );
	}

	private static function plain( string $html ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/** An amount as the emails print it; '' when the studio entered none (Service::enteredAmount()), never a zero. */
	private static function amount( float $amount ): string {
		$entered = Service::enteredAmount( round( $amount, 2 ) );
		return null === $entered ? '' : trim( Settings::all()['currency'] . ' ' . number_format( $entered, 2 ) );
	}

	/** duration() of blocks/shared/format.js. */
	private static function duration( int $minutes ): string {
		$units = Blocks::settings()['units'];
		$hours = intdiv( $minutes, 60 );
		$rest  = $minutes % 60;
		$parts = array();
		if ( $hours > 0 ) {
			$parts[] = sprintf( $units[ $hours > 1 ? 'hours' : 'hour' ], $hours );
		}
		if ( $rest > 0 ) {
			$parts[] = sprintf( $units['minutes'], $rest );
		}
		return implode( ' ', $parts );
	}

	/**
	 * @param list<array<string, mixed>> $services
	 * @param array<string, mixed>|null  $chosen     The service of the address: then the flow starts at step 2.
	 * @param bool                       $unbookable The address names one that cannot be booked.
	 * @return array<string, mixed>
	 */
	private static function state( array $services, ?array $chosen, bool $unbookable ): array {
		$step  = null === $chosen ? 0 : 1;
		$texts = array(
			'steps'     => self::stepNames(),
			'hints'     => array( __( 'Choose a service to continue.', 'ishot-booking' ), __( 'Choose a date and a start time to continue.', 'ishot-booking' ), '', '' ),
			'notChosen' => __( 'Not chosen', 'ishot-booking' ),
			'noService' => __( 'No service yet', 'ishot-booking' ),
			'pickDate'  => __( 'Pick a date', 'ishot-booking' ),
			'newTime'   => __( 'Choose a new time', 'ishot-booking' ),
			'deposit'   => __( 'Instructions by email', 'ishot-booking' ),
			'lost'      => array(
				'date' => __( 'The day you chose is no longer available. Please choose another.', 'ishot-booking' ),
				'time' => __( 'The time you chose is no longer free. Please choose another.', 'ishot-booking' ),
			),
			'messages'  => FormMarkup::messages(),
		);
		$id    = $chosen['id'] ?? 0;
		return array(
			'ready'      => false,
			'unbookable' => $unbookable,
			'lost'       => '',
			'texts'      => $texts,
			'flow'       => array(
				'step'     => $step,
				'services' => $services,
				'service'  => $id,
				'date'     => '',
				'time'     => '',
				'details'  => array_fill_keys( array( 'name', 'email', 'phone', 'location', 'notes' ), '' ) + array(
					'consent' => false,
					'account' => false,
				),
			),
			'heading'    => '0' . ( $step + 1 ) . ' · ' . $texts['steps'][ $step ],
			'isCurrent'  => static fn(): ?string => wp_interactivity_get_context( self::STORE )['step'] === $step ? 'step' : null,
			'isDone'     => static fn(): bool => wp_interactivity_get_context( self::STORE )['step'] < $step,
			'isChosen'   => static fn(): bool => wp_interactivity_get_context( self::STORE )['service'] === $id,
			'atService'  => 0 === $step,
			'atDate'     => 1 === $step,
			'atDetails'  => false,
			'atConfirm'  => false,
			'barHidden'  => true,
			'hint'       => $texts['hints'][ $step ],
			'blocked'    => 'true',
			'hintId'     => 'step-hint',
			'notice'     => '',
			'service'    => $chosen['short'] ?? $texts['notChosen'],
			'date'       => $texts['notChosen'],
			'time'       => $texts['notChosen'],
			'duration'   => $chosen['duration'] ?? '–',
			'price'      => $chosen['price'] ?? $texts['notChosen'],
			'deposit'    => $chosen['deposit'] ?? $texts['deposit'],
			'hasTime'    => false,
			'barService' => $chosen['short'] ?? $texts['noService'],
			'barDate'    => $texts['pickDate'],
			'title'      => $chosen['title'] ?? '',
			'when'       => $texts['newTime'],
		);
	}

	/** A lead and the ways to reach the studio: those it has confirmed, else the contact page. */
	private static function contact( string $lead ): string {
		$studio = Studio::details();
		$links  = array();
		if ( null !== $studio['phone_href'] ) {
			$links[] = esc_html__( 'Phone:', 'ishot-booking' ) . ' <a href="' . esc_url( $studio['phone_href'], array( 'tel' ) ) . '">' . esc_html( $studio['phone'] ) . '</a>';
		}
		if ( null !== $studio['whatsapp_url'] ) {
			$links[] = '<a href="' . esc_url( $studio['whatsapp_url'] ) . '">' . esc_html__( 'WhatsApp', 'ishot-booking' ) . '</a>';
		}
		if ( '' !== $studio['email'] ) {
			$links[] = esc_html__( 'Email:', 'ishot-booking' ) . ' <a href="' . esc_url( 'mailto:' . $studio['email'] ) . '">' . esc_html( $studio['email'] ) . '</a>';
		}
		if ( array() === $links ) {
			$links[] = '<a href="' . esc_url( home_url( '/contact/' ) ) . '">' . esc_html__( 'Contact', 'ishot-booking' ) . '</a>';
		}
		return FormMarkup::alert( 'info', '<div><p>' . esc_html( $lead ) . '</p><ul><li>' . implode( '</li><li>', $links ) . '</li></ul></div>', '', false, 'ish-measure' );
	}

	/** One step's content, shown while `state.{$when}`. */
	private static function step( string $when, string $content ): string {
		return '<div class="ish-stack ish-stack--lg" data-wp-bind--hidden="!state.' . $when . '">' . $content . '</div>';
	}

	private static function steps(): string {
		$items = '';
		foreach ( self::stepNames() as $step => $name ) {
			/* translators: %d: the number of a step. Read by screen readers before its name. */
			$number = sprintf( __( 'Step %d:', 'ishot-booking' ), $step + 1 );
			$items .= '<li ' . self::context( 'step', $step ) . ' data-wp-bind--aria-current="state.isCurrent" data-wp-class--is-done="state.isDone">'
				. '<span class="fo-sr">' . esc_html( $number ) . ' </span>' . esc_html( $name )
				. '<span class="fo-sr" data-wp-bind--hidden="!state.isDone"> ' . esc_html__( '(done)', 'ishot-booking' ) . '</span></li>';
		}
		return '<ol class="fo-steps">' . $items . '</ol>';
	}

	private static function context( string $key, int $value ): string {
		return wp_interactivity_data_wp_context( array( $key => $value ), self::STORE );
	}

	private static function unbookable(): string {
		/* translators: %s: a link with the text "contact us". */
		$text = sprintf( esc_html__( 'That service can\'t be booked online. Choose another, or %s.', 'ishot-booking' ), '<a href="' . esc_url( home_url( '/contact/' ) ) . '">' . esc_html__( 'contact us', 'ishot-booking' ) . '</a>' );
		return '<div data-wp-bind--hidden="!state.unbookable">' . FormMarkup::alert( 'info', '<p>' . $text . '</p>' ) . '</div>';
	}

	/** Says what the slot picker cleared by itself. The script announces it as well: the alert has no role. */
	private static function notice(): string {
		return '<div data-wp-bind--hidden="!state.notice">' . FormMarkup::alert( 'info', '<p data-wp-text="state.notice"></p>' ) . '</div>';
	}

	/** @param list<array<string, mixed>> $services */
	private static function options( array $services ): string {
		$buttons = '';
		foreach ( $services as $service ) {
			$buttons .= '<button type="button" class="ish-option" ' . self::context( 'service', $service['id'] )
				. ' data-wp-bind--aria-pressed="state.isChosen" data-wp-bind--disabled="!state.ready" data-wp-on--click="actions.chooseService">'
				. '<span class="fo-card__title">' . esc_html( $service['title'] ) . '</span>'
				. '<span class="small fo-muted">' . esc_html( $service['about'] ) . '</span></button>';
		}
		return '<div class="ish-options" role="group" aria-label="' . esc_attr__( 'Services', 'ishot-booking' ) . '">' . $buttons . '</div>';
	}

	private static function details(): string {
		$user    = wp_get_current_user();
		$client  = current_user_can( 'read_own_ishot_bookings' );
		$account = '';
		$sign_in = '';
		if ( ! is_user_logged_in() ) {
			/* translators: %s: a link with the text "Sign in". */
			$sign_in = '<p class="small fo-muted">' . sprintf( esc_html__( 'Booked with us before? %s, or just enter your details.', 'ishot-booking' ), '<a href="' . esc_url( Blocks::settings()['loginUrl'] ) . '">' . esc_html__( 'Sign in', 'ishot-booking' ) . '</a>' ) . '</p>';
			$account = FormMarkup::check( 'b-account', __( 'Create an account to see and manage my bookings.', 'ishot-booking' ), __( 'Optional. We email you a link to set a password.', 'ishot-booking' ) );
		}
		$name  = __( 'Full name', 'ishot-booking' );
		$email = __( 'Email address', 'ishot-booking' );
		return '<div class="ish-form">'
			. FormMarkup::errorSummary(
				'b-errors',
				array(
					'b-name'    => $name,
					'b-email'   => $email,
					'b-consent' => __( 'Consent', 'ishot-booking' ),
				)
			)
			. $sign_in
			. '<div class="ish-form__row">'
			. FormMarkup::field( 'b-name', $name, self::input( 'text', 'name', 'autocomplete="name"', $client ? $user->display_name : '' ), true )
			. FormMarkup::field( 'b-email', $email, self::input( 'email', 'email', 'inputmode="email" autocomplete="email"', $client ? $user->user_email : '' ), true, __( 'We send your confirmation here.', 'ishot-booking' ) )
			. '</div><div class="ish-form__row">'
			. FormMarkup::field( 'b-phone', __( 'Phone number', 'ishot-booking' ), self::input( 'tel', 'phone', 'inputmode="tel" autocomplete="tel"' ), false, __( 'Optional. For WhatsApp updates.', 'ishot-booking' ) )
			. FormMarkup::field( 'b-location', __( 'Shoot location', 'ishot-booking' ), self::input( 'text', 'location' ), false, __( 'Optional. Studio, outdoors, or an address.', 'ishot-booking' ) )
			. '</div>'
			. FormMarkup::field( 'b-notes', __( 'Ideas & notes', 'ishot-booking' ), static fn( string $attributes ): string => '<textarea ' . $attributes . ' class="fo-textarea" maxlength="' . FormMarkup::MAX['message'] . '"></textarea>' )
			. $account . FormMarkup::consent( 'b-consent', self::consentLabel() ) . '</div>';
	}

	/**
	 * The control for FormMarkup::field(). It has no `name`: nothing is sent without the script.
	 *
	 * @param string $type  The input's type.
	 * @param string $cap   Key of FormMarkup::MAX.
	 * @param string $more  More attributes, escaped.
	 * @param string $value Plain text.
	 * @return callable( string ): string
	 */
	private static function input( string $type, string $cap, string $more = '', string $value = '' ): callable {
		return static fn( string $attributes ): string => '<input ' . $attributes . ' class="fo-input" type="' . $type . '" ' . $more . ' maxlength="' . FormMarkup::MAX[ $cap ] . '" value="' . esc_attr( $value ) . '">';
	}

	private static function consentLabel(): string {
		$label   = esc_html__( 'I agree to iShot Concept using these details to manage my booking.', 'ishot-booking' );
		$privacy = get_privacy_policy_url();
		// A new tab: this page keeps nothing that was typed.
		return '' === $privacy ? $label : $label . ' <a href="' . esc_url( $privacy ) . '" target="_blank" rel="noopener">' . esc_html__( 'Privacy notice', 'ishot-booking' )
			. '<span class="fo-sr"> ' . esc_html__( '(opens in a new tab)', 'ishot-booking' ) . '</span></a>';
	}

	/** The Confirm step. Sending is Task 5's: its button goes after the last paragraph, in an `ish-actions` row. */
	private static function review(): string {
		$zone = '<br><span class="fo-muted">' . esc_html( Blocks::settings()['timezoneLabel'] ) . '</span>';
		$rows = self::row( __( 'Service', 'ishot-booking' ), 'title' )
			. self::row( __( 'When', 'ishot-booking' ), 'when', '', $zone )
			. self::row( __( 'Name', 'ishot-booking' ), 'flow.details.name' )
			. self::row( __( 'Email', 'ishot-booking' ), 'flow.details.email' )
			. self::row( __( 'Phone', 'ishot-booking' ), 'flow.details.phone', 'flow.details.phone' )
			. self::row( __( 'Location', 'ishot-booking' ), 'flow.details.location', 'flow.details.location' )
			. self::priceRows();
		return '<div class="fo-summary"><dl>' . $rows . '</dl></div><p class="small fo-muted">'
			. esc_html__( 'Sending a request holds this time. We confirm by email with deposit instructions; your booking is confirmed once the deposit is received.', 'ishot-booking' ) . '</p>';
	}

	private static function priceRows(): string {
		return self::row( __( 'Price', 'ishot-booking' ), 'price' ) . self::row( __( 'Deposit', 'ishot-booking' ), 'deposit' );
	}

	/**
	 * A summary's `dt` and `dd` with the text of `state.{$value}`.
	 *
	 * @param string $label Plain text.
	 * @param string $value The state's name.
	 * @param string $only  Shown only when this state is not empty; '' for always.
	 * @param string $after HTML after the text, escaped.
	 */
	private static function row( string $label, string $value, string $only = '', string $after = '' ): string {
		$hidden = '' === $only ? '' : ' data-wp-bind--hidden="!state.' . $only . '"';
		$text   = ' data-wp-text="state.' . $value . '"';
		return '<dt' . $hidden . '>' . esc_html( $label ) . '</dt>'
			. ( '' === $after ? '<dd' . $hidden . $text . '></dd>' : '<dd' . $hidden . '><span' . $text . '></span>' . $after . '</dd>' );
	}

	/** Beside the steps on large screens. */
	private static function summary(): string {
		return '<section class="fo-summary ish-book__aside" aria-labelledby="summary-title"><h2 id="summary-title" class="h5 fo-display">' . esc_html__( 'Your booking', 'ishot-booking' ) . '</h2><dl>'
			. self::row( __( 'Service', 'ishot-booking' ), 'service' ) . self::row( __( 'Date', 'ishot-booking' ), 'date' )
			. self::row( __( 'Time', 'ishot-booking' ), 'time' ) . self::row( __( 'Duration', 'ishot-booking' ), 'duration' ) . self::priceRows()
			. '</dl><span class="fo-badge fo-badge--success" data-wp-bind--hidden="!state.hasTime">' . esc_html__( 'Available', 'ishot-booking' ) . '</span></section>';
	}

	private static function next( string $css = '' ): string {
		return '<button type="button" class="fo-btn fo-btn--primary' . $css . '" data-wp-bind--aria-disabled="state.blocked" data-wp-bind--aria-describedby="state.hintId" data-wp-on--click="actions.next">' . esc_html__( 'Continue', 'ishot-booking' ) . '</button>';
	}

	/** The span keeps Continue at the end of the row while there is no Back. */
	private static function navigation(): string {
		return '<div class="ish-stepnav" data-wp-bind--hidden="!state.ready"><span><button type="button" class="fo-btn fo-btn--text" data-wp-bind--hidden="state.atService" data-wp-on--click="actions.back">' . esc_html__( 'Back', 'ishot-booking' ) . '</button></span>'
			. '<div class="ish-actions" data-wp-bind--hidden="state.atConfirm"><p id="step-hint" class="fo-help" data-wp-bind--hidden="!state.hint" data-wp-text="state.hint"></p>' . self::next( ' ish-stepnav__continue' ) . '</div></div>';
	}

	/** At the bottom of small screens, in place of the summary and of the Continue beside the steps. */
	private static function bar(): string {
		return '<div class="ish-bookbar" data-wp-bind--hidden="state.barHidden"><p class="small"><strong data-wp-text="state.barService"></strong><br><span data-wp-text="state.barDate"></span></p>' . self::next() . '</div>';
	}
}
