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

	/** As ishot-blocks' Icons prints them (it needs this plugin, not the other way round). */
	private const CALENDAR_PLUS = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="square" stroke-linejoin="round" class="lucide lucide-calendar-plus" aria-hidden="true" focusable="false"><path d="M8 2v4"></path><path d="M16 2v4"></path><path d="M21 13V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h8"></path><path d="M3 10h18"></path><path d="M16 19h6"></path><path d="M19 16v6"></path></svg>';
	private const WHATSAPP      = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"><path d="M3.5 20.5l1.3-4.3A8.5 8.5 0 1 1 7.9 19.3z"></path><path d="M9 8.2c-.2 3.3 3.4 6.9 6.8 6.8l.9-1.7-2.1-1-1 .9a5 5 0 0 1-2.6-2.6l.9-1-1-2.1z"></path></svg>';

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
			'<section class="fo-section" aria-label="' . esc_attr__( 'Booking steps', 'ishot-booking' ) . '" data-wp-bind--hidden="state.done"><div class="fo-container fo-container--content ish-book"><div>'
			. '<noscript>' . $no_script . '</noscript>'
			. self::steps()
			. '<h2 tabindex="-1" class="h4 fo-display ish-step-title" data-wp-text="state.heading"></h2>'
			. '<div class="ish-stack ish-stack--lg">' . self::notice() . self::doubt() . self::problem()
			. self::step( 'atService', self::unbookable() . self::options( $services ) )
			. self::step( 'atDate', SlotPicker::markup( 'slots' ) )
			. self::step( 'atDetails', self::details() )
			. self::step( 'atConfirm', self::review() )
			. '</div><div class="ish-book__wait" data-wp-bind--hidden="state.ready">' . $no_script . '</div>' . self::navigation() . '</div>' . self::summary() . '</div></section>' . self::bar() . self::done(),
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
				'own'  => __( 'That time is not free any more. It may be held by your earlier request.', 'ishot-booking' ),
			),
			'doubt'     => __( 'Your earlier request may have been saved. Check your email before you change it or send another.', 'ishot-booking' ),
			'waiting'   => __( 'Please wait before you send again.', 'ishot-booking' ),
			'calendar'  => __( 'We couldn\'t get the calendar file. Please try again.', 'ishot-booking' ),
			'messages'  => FormMarkup::messages(),
			'problems'  => self::problems(),
			'sending'   => __( 'Sending your request…', 'ishot-booking' ),
			/* translators: %s: the booking's reference, such as #123. */
			'reference' => __( 'Reference %s', 'ishot-booking' ),
			/* translators: %s: the client's email address. */
			'held'      => __( 'We\'ve held this time for you. We\'ll email %s to confirm, with deposit instructions. The booking is confirmed once the deposit is received.', 'ishot-booking' ),
			/* translators: 1: a date, 2: a time. */
			'until'     => __( 'Held until %1$s, %2$s.', 'ishot-booking' ) . ' ' . Blocks::settings()['timezoneLabel'],
			'confirmed' => __( 'This booking is confirmed.', 'ishot-booking' ),
			/* translators: 1: service, 2: date, 3: time, 4: reference. A message the client can send by WhatsApp. */
			'whatsapp'  => __( 'Hi iShot Concept, I just requested %1$s on %2$s at %3$s. Reference %4$s.', 'ishot-booking' ),
		);
		$id = $chosen['id'] ?? 0;
		return array(
			'ready'         => false,
			'unbookable'    => $unbookable,
			'lost'          => '',
			'lostOwn'       => false,
			'texts'         => $texts,
			'flow'          => array(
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
			'heading'       => '0' . ( $step + 1 ) . ' · ' . $texts['steps'][ $step ],
			'isCurrent'     => static fn(): ?string => wp_interactivity_get_context( self::STORE )['step'] === $step ? 'step' : null,
			'isDone'        => static fn(): bool => wp_interactivity_get_context( self::STORE )['step'] < $step,
			'isChosen'      => static fn(): bool => wp_interactivity_get_context( self::STORE )['service'] === $id,
			'atService'     => 0 === $step,
			'atDate'        => 1 === $step,
			'atDetails'     => false,
			'atConfirm'     => false,
			'barHidden'     => true,
			'hint'          => $texts['hints'][ $step ],
			'blocked'       => 'true',
			'hintId'        => 'step-hint',
			'notice'        => '',
			'service'       => $chosen['short'] ?? $texts['notChosen'],
			'date'          => $texts['notChosen'],
			'time'          => $texts['notChosen'],
			'duration'      => $chosen['duration'] ?? '–',
			'price'         => $chosen['price'] ?? $texts['notChosen'],
			'deposit'       => $chosen['deposit'] ?? $texts['deposit'],
			'hasTime'       => false,
			'barService'    => $chosen['short'] ?? $texts['noService'],
			'barDate'       => $texts['pickDate'],
			'title'         => $chosen['title'] ?? '',
			'when'          => $texts['newTime'],
			'sending'       => false,
			'waiting'       => false,
			'cannotSend'    => 'true',
			'locked'        => null,
			'problem'       => array(
				'kind'         => '',
				'title'        => '',
				'text'         => '',
				'alternatives' => array(),
				'retry'        => false,
			),
			'clash'         => false,
			'alternative'   => '',
			'booking'       => null,
			'done'          => false,
			'canManage'     => false,
			'manageUrl'     => Settings::manageUrl(),
			'doneRef'       => '',
			'doneWhat'      => '',
			'doneText'      => '',
			'doneUntil'     => '',
			'doneAccount'   => false,
			'whatsapp'      => null,
			'fetching'      => false,
			'calendarError' => '',
			'doubt'         => '',
			'hasDoubt'      => false,
			'sendHint'      => '',
			'sendHintId'    => null,
			'doneEarlier'   => false,
		);
	}

	/**
	 * What went wrong with sending, by the `kind` of blocks/booking-flow/submit.js: a title and a text. None says more
	 * than the server's answer guarantees.
	 *
	 * @return array<string, array{string, string}>
	 */
	private static function problems(): array {
		$taken = __( 'That time was just booked by someone else.', 'ishot-booking' );
		$own   = __( 'That time is not free any more.', 'ishot-booking' );
		$kept  = __( 'Your details are kept.', 'ishot-booking' );
		return array(
			'conflict'        => array( $taken, __( 'Your details are kept. Choose one of the nearest free times:', 'ishot-booking' ) ),
			'conflictNone'    => array( $taken, __( 'Your details are kept. There is no free time near it.', 'ishot-booking' ) ),
			'conflictOwn'     => array( $own, __( 'It may be held by the request you sent before, so check your email first. Or choose one of the nearest free times:', 'ishot-booking' ) ),
			'conflictOwnNone' => array( $own, __( 'It may be held by the request you sent before, so check your email first. There is no free time near it.', 'ishot-booking' ) ),
			'refused'         => array( __( 'That time cannot be booked.', 'ishot-booking' ), $kept ),
			'invalid'         => array( __( 'Some of your details were not accepted.', 'ishot-booking' ), __( 'Go back, check them and send your request again.', 'ishot-booking' ) ),
			'limited'         => array( __( 'Too many requests. Please wait a few minutes.', 'ishot-booking' ), $kept ),
			'busy'            => array( __( 'The calendar is busy right now. Nothing was changed.', 'ishot-booking' ), __( 'Your details are kept. Please try again in a moment.', 'ishot-booking' ) ),
			'unknown'         => array( __( 'We couldn\'t confirm that your request arrived.', 'ishot-booking' ), __( 'Try again: you won\'t be booked twice.', 'ishot-booking' ) ),
			'unknownOwn'      => array( __( 'We couldn\'t confirm that your request arrived.', 'ishot-booking' ), __( 'This one and your earlier request may both have been saved. Check your email before you try again.', 'ishot-booking' ) ),
			'reload'          => array( __( 'This page has been open too long.', 'ishot-booking' ), __( 'This request was not sent. Your details are still here: copy what you need, then reload the page.', 'ishot-booking' ) ),
			'lapsed'          => array( __( 'Your earlier request no longer holds a time.', 'ishot-booking' ), __( 'Your details are kept. Choose a time and send your request again.', 'ishot-booking' ) ),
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

	/** After a lost answer, until a booking is shown: another request could be a second booking. */
	private static function doubt(): string {
		return '<div data-wp-bind--hidden="!state.hasDoubt">' . FormMarkup::alert( 'info', '<p data-wp-text="state.texts.doubt"></p>' ) . '</div>';
	}

	/** Why the request was not taken. It takes the focus when it appears. */
	private static function problem(): string {
		return '<div data-wp-bind--hidden="!state.problem.kind">' . FormMarkup::alert(
			'danger',
			'<div class="ish-stack"><strong data-wp-text="state.problem.title"></strong><p data-wp-text="state.problem.text"></p>'
			. '<div class="ish-actions" data-wp-bind--hidden="!state.clash">'
			. '<template data-wp-each--start="state.problem.alternatives" data-wp-each-key="context.start"><button type="button" class="fo-btn fo-btn--outline fo-btn--sm" data-wp-text="state.alternative" data-wp-on--click="actions.takeAlternative"></button></template>'
			. '<button type="button" class="fo-btn fo-btn--text" data-wp-on--click="actions.pickDate">' . esc_html__( 'Pick another date', 'ishot-booking' ) . '</button></div>'
			. '<div class="ish-actions" data-wp-bind--hidden="!state.problem.retry">' . self::send( 'fo-btn--outline fo-btn--sm', __( 'Try again', 'ishot-booking' ) ) . '</div></div>',
			'b-problem'
		) . '</div>';
	}

	private static function send( string $css, string $label ): string {
		return '<button type="button" class="fo-btn ' . $css . '" data-wp-bind--aria-busy="state.sending" data-wp-bind--aria-disabled="state.cannotSend" data-wp-bind--aria-describedby="state.sendHintId" data-wp-on--click="actions.send">' . esc_html( $label ) . '</button>';
	}

	/** In place of the steps, and of the page's title, once the request is saved. */
	private static function done(): string {
		$line = static fn( string $value ): string => '<p data-wp-bind--hidden="!state.' . $value . '" data-wp-text="state.' . $value . '"></p>';
		return '<section class="fo-section ish-title" aria-labelledby="done-title" data-wp-bind--hidden="!state.done"><div class="fo-container fo-container--text ish-stack ish-stack--lg">'
			. '<p class="fo-eyebrow" data-wp-text="state.doneRef"></p>'
			. '<h1 id="done-title" tabindex="-1" class="fo-h1 ish-step-title">' . esc_html__( 'Request received', 'ishot-booking' ) . '</h1>'
			. FormMarkup::alert(
				'success',
				'<div class="ish-stack"><strong data-wp-text="state.doneWhat"></strong>' . $line( 'doneText' ) . $line( 'doneUntil' )
				. '<p data-wp-bind--hidden="!state.doneEarlier">' . esc_html__( 'An earlier request of yours may have been saved too. Check your email: you can cancel the one you don\'t need.', 'ishot-booking' ) . '</p>'
				. '<p data-wp-bind--hidden="!state.doneAccount">' . esc_html__( 'If you don\'t have an account yet, check your email to set a password.', 'ishot-booking' ) . '</p>'
				. '<p data-wp-bind--hidden="state.canManage">' . esc_html__( 'Your link to change or cancel it is in the email we sent you.', 'ishot-booking' ) . '</p></div>'
			)
			. '<div class="ish-actions">'
			. '<button type="button" class="fo-btn fo-btn--secondary" data-wp-bind--hidden="!state.canManage" data-wp-bind--aria-busy="state.fetching" data-wp-on--click="actions.saveCalendar">' . self::CALENDAR_PLUS . ' ' . esc_html__( 'Add to calendar', 'ishot-booking' ) . '</button>'
			. '<a class="fo-btn fo-btn--outline" target="_blank" rel="noopener noreferrer" data-wp-bind--hidden="!state.whatsapp" data-wp-bind--href="state.whatsapp">' . self::WHATSAPP . ' ' . esc_html__( 'Message on WhatsApp', 'ishot-booking' ) . '<span class="fo-sr"> ' . esc_html__( '(opens in a new tab)', 'ishot-booking' ) . '</span></a>'
			// Not a link: its address has the token, which must not stand in the page.
			. '<button type="button" class="fo-btn fo-btn--outline" data-wp-bind--hidden="!state.canManage" data-wp-on--click="actions.manage">' . esc_html__( 'Change or cancel', 'ishot-booking' ) . '</button></div>'
			. '<div data-wp-bind--hidden="!state.calendarError">' . FormMarkup::alert( 'danger', '<p data-wp-text="state.calendarError"></p>' ) . '</div>'
			. '<a class="fo-btn fo-btn--text" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to home', 'ishot-booking' ) . '</a></div></section>';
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

	/** The Confirm step. */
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
			. esc_html__( 'Sending a request holds this time. We confirm by email with deposit instructions; your booking is confirmed once the deposit is received.', 'ishot-booking' ) . '</p>'
			. FormMarkup::honeypot( 'b-website' ) . '<div class="ish-actions">' . self::send( 'fo-btn--primary', __( 'Send request', 'ishot-booking' ) ) . '</div>'
			. '<p id="send-hint" class="small fo-muted" data-wp-bind--hidden="!state.sendHint" data-wp-text="state.sendHint"></p>';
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
		return '<div class="ish-stepnav" data-wp-bind--hidden="!state.ready"><span><button type="button" class="fo-btn fo-btn--text" data-wp-bind--hidden="state.atService" data-wp-bind--aria-disabled="state.locked" data-wp-on--click="actions.back">' . esc_html__( 'Back', 'ishot-booking' ) . '</button></span>'
			. '<div class="ish-actions" data-wp-bind--hidden="state.atConfirm"><p id="step-hint" class="fo-help" data-wp-bind--hidden="!state.hint" data-wp-text="state.hint"></p>' . self::next( ' ish-stepnav__continue' ) . '</div></div>';
	}

	/** At the bottom of small screens, in place of the summary and of the Continue beside the steps. */
	private static function bar(): string {
		return '<div class="ish-bookbar" data-wp-bind--hidden="state.barHidden"><p class="small"><strong data-wp-text="state.barService"></strong><br><span data-wp-text="state.barDate"></span></p>' . self::next() . '</div>';
	}
}
