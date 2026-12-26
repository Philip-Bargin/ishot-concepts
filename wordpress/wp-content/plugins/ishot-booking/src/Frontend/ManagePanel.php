<?php
namespace IShot\Booking\Frontend;

use IShot\Booking\Notifications\Templates;

/**
 * One booking of a client, to see, move or cancel (src/pages/ManageBooking.jsx), with the page's title. Everything is
 * printed at once and empty: blocks/shared/manage-panel.js asks for the booking and shows what applies. Nothing of a
 * booking is ever printed by the server.
 *
 * Every `state` a directive reads has its first value in state(); the script's getters of the same names take over.
 */
final class ManagePanel {

	public const STORE = 'ishot/manage-panel';

	/** Lucide icons, as in ishot-blocks (which needs this plugin, not the other way round). */
	private const ICONS = array(
		'circle'       => '<circle cx="12" cy="12" r="10"></circle>',
		'circle-check' => '<circle cx="12" cy="12" r="10"></circle><path d="m9 12 2 2 4-4"></path>',
		'circle-x'     => '<circle cx="12" cy="12" r="10"></circle><path d="m15 9-6 6"></path><path d="m9 9 6 6"></path>',
		'clock'        => '<circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline>',
	);

	/** @param bool $account On the client's account page, below its list, instead of behind an emailed link. */
	public static function markup( bool $account = false ): string {
		AccountPage::neverCache();
		wp_interactivity_state( self::STORE, self::state( $account ) );
		$no_script = FormMarkup::contact( __( 'Managing a booking online needs JavaScript. To change or cancel without it, contact us:', 'ishot-booking' ) );
		return '<div data-wp-interactive="' . self::STORE . '" data-wp-watch="callbacks.arrive">'
			. ( $account ? self::accountHead() : self::head( $no_script ) ) . self::title( $account )
			. '<section class="fo-section" aria-label="' . esc_attr__( 'Booking details', 'ishot-booking' ) . '" data-wp-bind--hidden="!state.isReady"><div class="fo-container fo-container--content ish-book">'
			. '<div class="ish-stack ish-stack--lg">' . self::notice( $account ) . self::boxes() . self::view() . self::reschedule() . self::cancel() . '</div>'
			. self::details() . '</div></section></div>';
	}

	/** In place of the booking: while it loads, and when there is none to show. */
	private static function head( string $no_script ): string {
		$link = static fn( string $path, string $css, string $label ): string => '<a class="fo-btn ' . $css . '" href="' . esc_url( home_url( $path ) ) . '">' . esc_html( $label ) . '</a>';
		return '<section class="fo-section ish-title" aria-labelledby="manage-head" data-wp-bind--hidden="state.isReady"><div class="fo-container ish-stack">'
			. '<p class="fo-eyebrow">' . esc_html__( 'Manage booking', 'ishot-booking' ) . '</p>'
			. '<h1 id="manage-head" tabindex="-1" class="fo-h1 ish-step-title" data-wp-text="state.headTitle"></h1>'
			. '<p class="lead fo-muted ish-measure" data-wp-text="state.headLead"></p></div></section>'
			// Printed twice, as in BookingFlow: a script that is blocked or broken is not seen by <noscript>.
			. '<section class="fo-section" data-wp-bind--hidden="state.isReady"><div class="fo-container"><noscript>' . $no_script . '</noscript>'
			. '<div class="ish-book__wait" data-wp-bind--hidden="state.started">' . $no_script . '</div>'
			. '<div class="ish-actions" data-wp-bind--hidden="state.isLoading">'
			. '<button type="button" class="fo-btn fo-btn--primary" aria-describedby="m-head-wait" data-wp-bind--hidden="!state.isFailed" data-wp-bind--aria-disabled="state.mustWait" data-wp-on--click="actions.reload">' . esc_html__( 'Try again', 'ishot-booking' ) . '</button>'
			. $link( '/contact/', 'fo-btn--primary', __( 'Contact us', 'ishot-booking' ) ) . $link( '/account/', 'fo-btn--outline', __( 'My bookings', 'ishot-booking' ) )
			. '</div>' . self::hint( 'm-head-wait', 'waitHint' ) . '</div></section>';
	}

	/** The same on the account page. Its list has the words for a browser without the script. */
	private static function accountHead(): string {
		$button = static fn( string $shown, string $action, string $label ): string => '<button type="button" class="fo-btn fo-btn--primary" aria-describedby="m-head-wait" data-wp-bind--hidden="!state.' . $shown . '" data-wp-bind--aria-disabled="state.mustWait" data-wp-on--click="actions.' . $action . '">' . esc_html( $label ) . '</button>';
		return '<section class="fo-section ish-title" aria-labelledby="manage-head" data-wp-bind--hidden="state.isReady"><div class="fo-container ish-stack ish-stack--lg">'
			. '<p class="fo-eyebrow">' . esc_html__( 'Your account', 'ishot-booking' ) . '</p>'
			. '<h1 id="manage-head" tabindex="-1" class="fo-h1 ish-step-title" data-wp-text="state.headTitle"></h1>'
			. '<p class="lead fo-muted ish-measure" data-wp-text="state.headLead"></p>'
			. '<div class="ish-actions">' . $button( 'isFailed', 'reload', __( 'Try again', 'ishot-booking' ) ) . $button( 'isOutdated', 'reloadPage', __( 'Reload page', 'ishot-booking' ) ) . self::back( 'fo-btn--outline' ) . '</div>'
			. self::hint( 'm-head-wait', 'waitHint' ) . '</div></section>';
	}

	/** To the list of the account page, by its address: the browser's Back works too. */
	private static function back( string $css ): string {
		return '<a class="fo-btn ' . $css . '" href="#bookings">' . esc_html__( 'Back to my bookings', 'ishot-booking' ) . '</a>';
	}

	private static function title( bool $account ): string {
		return '<section class="fo-section ish-title ish-title--compact" aria-labelledby="manage-title" data-wp-bind--hidden="!state.isReady"><div class="fo-container fo-container--content ish-stack ish-stack--lg">'
			. '<p class="fo-eyebrow" data-wp-text="state.reference"></p>'
			. '<h1 id="manage-title" tabindex="-1" class="fo-h1 ish-step-title">' . esc_html__( 'Your booking', 'ishot-booking' ) . '</h1>' . self::statusBadges()
			. ( $account ? '<div class="ish-actions">' . self::back( 'fo-btn--text' ) . '</div>' : '' ) . '</div></section>';
	}

	/** One badge per status; the `isStatus` of the store around them shows the one that applies. */
	public static function statusBadges(): string {
		$badges = '';
		foreach ( self::badges() as $status => list( $label, $icon, $css ) ) {
			$badges .= '<span class="fo-badge' . ( '' === $css ? '' : ' ' . $css ) . '" ' . self::context( 'status', $status ) . ' data-wp-bind--hidden="!state.isStatus">' . self::icon( $icon, 12 ) . esc_html( $label ) . '</span>';
		}
		return $badges;
	}

	/** @return array<string, array{string, string, string}> Status => label, icon, class (StatusBadge in src/components/ui.jsx). */
	private static function badges(): array {
		return array(
			'requested'       => array( __( 'Requested', 'ishot-booking' ), 'clock', 'fo-badge--accent' ),
			'pending_deposit' => array( __( 'Awaiting deposit', 'ishot-booking' ), 'clock', 'fo-badge--warning' ),
			'confirmed'       => array( __( 'Confirmed', 'ishot-booking' ), 'circle-check', 'fo-badge--success' ),
			'completed'       => array( __( 'Completed', 'ishot-booking' ), 'circle-check', '' ),
			'cancelled'       => array( __( 'Cancelled', 'ishot-booking' ), 'circle-x', '' ),
			'expired'         => array( __( 'Expired', 'ishot-booking' ), 'circle-x', '' ),
			'no_show'         => array( __( 'Missed', 'ishot-booking' ), 'circle-x', '' ),
		);
	}

	/** What became of the last change. It takes the focus when it appears. */
	private static function notice( bool $account ): string {
		// Only there does a reload keep the booking: the emailed link would be forgotten.
		$reload = $account ? '<div class="ish-actions" data-wp-bind--hidden="!state.canReload"><button type="button" class="fo-btn fo-btn--outline fo-btn--sm" data-wp-on--click="actions.reloadPage">' . esc_html__( 'Reload page', 'ishot-booking' ) . '</button></div>' : '';
		return '<div data-wp-bind--hidden="!state.hasSuccess">' . FormMarkup::alert( 'success', '<p data-wp-text="state.successText"></p>', 'm-success' ) . '</div>'
			. '<div data-wp-bind--hidden="!state.hasProblem">' . FormMarkup::alert(
				'danger',
				'<div class="ish-stack"><strong data-wp-text="state.problemTitle"></strong><p data-wp-text="state.problemText"></p>'
				. '<div class="ish-actions" data-wp-bind--hidden="!state.hasAlternatives">'
				. '<template data-wp-each--start="state.alternatives" data-wp-each-key="context.start"><button type="button" class="fo-btn fo-btn--outline fo-btn--sm" data-wp-text="state.alternative" data-wp-on--click="actions.takeAlternative"></button></template></div>'
				. '<div class="ish-actions" data-wp-bind--hidden="!state.canRetry"><button type="button" class="fo-btn fo-btn--outline fo-btn--sm" aria-describedby="m-wait" data-wp-bind--aria-busy="state.panel.busy" data-wp-bind--aria-disabled="state.mustWait" data-wp-on--click="actions.retry">' . esc_html__( 'Try again', 'ishot-booking' ) . '</button></div>' . self::hint( 'm-wait', 'waitHint' ) . $reload . '</div>',
				'm-problem'
			) . '</div>';
	}

	/** What the client has to know or do while the time is held. */
	private static function boxes(): string {
		$line = static fn( string $value ): string => '<p data-wp-bind--hidden="!state.' . $value . '" data-wp-text="state.' . $value . '"></p>';
		return '<div data-wp-bind--hidden="!state.isRequested">' . FormMarkup::alert(
			'info',
			'<div class="ish-stack"><strong>' . esc_html__( 'Request received', 'ishot-booking' ) . '</strong>' . $line( 'heldUntil' )
			. '<p>' . esc_html__( 'We confirm by email with deposit instructions.', 'ishot-booking' ) . '</p></div>'
		) . '</div>'
			. '<div data-wp-bind--hidden="!state.needsDeposit">' . FormMarkup::alert(
				'info',
				'<div class="ish-stack"><strong>' . esc_html__( 'Deposit needed to confirm', 'ishot-booking' ) . '</strong>' . $line( 'amount' )
				// The studio's own text, line by line: never HTML.
				. '<div><template data-wp-each--line="state.instructions" data-wp-each-key="context.line.id"><div data-wp-text="context.line.text"></div></template></div>'
				. $line( 'quote' ) . $line( 'heldUntil' ) . '</div>'
			) . '</div>';
	}

	private static function view(): string {
		$steps = '';
		foreach ( array( 'requested', 'deposit', 'confirmed', 'session' ) as $step ) {
			$steps .= '<li ' . self::context( 'step', $step ) . ' data-wp-class--is-done="state.stepDone">'
				. '<span data-wp-bind--hidden="!state.stepDone">' . self::icon( 'circle-check', 20 ) . '</span><span data-wp-bind--hidden="state.stepDone">' . self::icon( 'circle', 20 ) . '</span>'
				. '<span><span data-wp-text="state.stepLabel"></span><span class="fo-sr" data-wp-text="state.stepNote"></span></span></li>';
		}
		$button = static fn( string $id, string $css, string $action, string $off, string $label ): string => '<button id="' . $id . '" type="button" class="fo-btn ' . $css . '" aria-describedby="m-deadline" data-wp-bind--aria-disabled="state.' . $off . '" data-wp-on--click="actions.' . $action . '">' . esc_html( $label ) . '</button>';
		return '<div class="ish-stack ish-stack--lg" data-wp-bind--hidden="!state.hasProgress"><h2 class="h4 fo-display">' . esc_html__( 'Progress', 'ishot-booking' ) . '</h2><ol class="ish-timeline">' . $steps . '</ol></div>'
			. '<div class="ish-stack" data-wp-bind--hidden="!state.ended"><p class="body" data-wp-text="state.ended"></p>'
			. '<div class="ish-actions" data-wp-bind--hidden="!state.hasExpired"><a class="fo-btn fo-btn--primary" data-wp-bind--href="state.bookAgain">' . esc_html__( 'Book again', 'ishot-booking' ) . '</a></div></div>'
			. '<div class="ish-stack" data-wp-bind--hidden="!state.isHeld"><div class="ish-actions">'
			. $button( 'm-to-move', 'fo-btn--secondary', 'move', 'cannotMove', __( 'Reschedule', 'ishot-booking' ) )
			. $button( 'm-to-cancel', 'fo-btn--outline', 'cancel', 'cannotCancel', __( 'Cancel booking', 'ishot-booking' ) ) . '</div>'
			. '<div class="fo-help"><p id="m-deadline" data-wp-text="state.deadline"></p><div data-wp-bind--hidden="!state.cannotMove">' . FormMarkup::studioLinks() . '</div></div></div>';
	}

	private static function reschedule(): string {
		return '<div class="ish-stack ish-stack--lg" data-wp-bind--hidden="!state.isMoving">'
			. '<h2 id="m-move" tabindex="-1" class="h4 fo-display ish-step-title">' . esc_html__( 'Choose a new time', 'ishot-booking' ) . '</h2>'
			. '<p class="small fo-muted">' . esc_html__( 'Your current time stays booked until you confirm a new one.', 'ishot-booking' ) . '</p>'
			. '<div data-wp-bind--hidden="!state.lost">' . FormMarkup::alert( 'info', '<p data-wp-text="state.lost"></p>' ) . '</div>'
			. SlotPicker::markup( 'resched' )
			. self::answers( 'confirmMove', 'cannotConfirm', 'moveHint', __( 'Confirm new time', 'ishot-booking' ), __( 'Keep current time', 'ishot-booking' ) ) . '</div>';
	}

	private static function cancel(): string {
		return '<div class="ish-stack ish-stack--lg" data-wp-bind--hidden="!state.isCancelling">'
			. '<h2 id="m-cancel" tabindex="-1" class="h4 fo-display ish-step-title">' . esc_html__( 'Cancel this booking?', 'ishot-booking' ) . '</h2>'
			. '<p class="body" data-wp-text="state.question"></p>'
			. self::answers( 'confirmCancel', 'mustWait', 'waitHint', __( 'Yes, cancel booking', 'ishot-booking' ), __( 'Keep my booking', 'ishot-booking' ) ) . '</div>';
	}

	/** @param string $off What makes the first button do nothing. @param string $why Its reason, in words. */
	private static function answers( string $action, string $off, string $why, string $yes, string $no ): string {
		$hint = 'm-' . $action . '-why';
		return '<div class="ish-actions"><button type="button" class="fo-btn fo-btn--primary" aria-describedby="' . $hint . '" data-wp-bind--aria-busy="state.panel.busy" data-wp-bind--aria-disabled="state.' . $off . '" data-wp-on--click="actions.' . $action . '">' . esc_html( $yes ) . '</button>'
			. '<button type="button" class="fo-btn fo-btn--text" data-wp-bind--aria-disabled="state.locked" data-wp-on--click="actions.keep">' . esc_html( $no ) . '</button></div>' . self::hint( $hint, $why );
	}

	private static function hint( string $id, string $value ): string {
		return '<p id="' . $id . '" class="small fo-muted" data-wp-bind--hidden="!state.' . $value . '" data-wp-text="state.' . $value . '"></p>';
	}

	private static function details(): string {
		$row  = static fn( string $label, string $value, string $after = '' ): string => '<dt>' . esc_html( $label ) . '</dt><dd><span data-wp-text="state.' . $value . '"></span>' . $after . '</dd>';
		$zone = '<br><span class="fo-muted">' . esc_html( Blocks::settings()['timezoneLabel'] ) . '</span>';
		return '<section class="fo-summary" aria-labelledby="details-title"><h2 id="details-title" class="h5 fo-display">' . esc_html__( 'Details', 'ishot-booking' ) . '</h2><dl>'
			. $row( __( 'Service', 'ishot-booking' ), 'service' ) . $row( __( 'Date', 'ishot-booking' ), 'date' ) . $row( __( 'Time', 'ishot-booking' ), 'time', $zone ) . $row( __( 'Duration', 'ishot-booking' ), 'duration' )
			. '<dt data-wp-bind--hidden="!state.location">' . esc_html__( 'Location', 'ishot-booking' ) . '</dt><dd data-wp-bind--hidden="!state.location" data-wp-text="state.location"></dd></dl></section>';
	}

	private static function icon( string $name, int $size ): string {
		return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="square" stroke-linejoin="round" class="lucide lucide-' . $name . '" aria-hidden="true" focusable="false">' . self::ICONS[ $name ] . '</svg>';
	}

	private static function context( string $key, string $value ): string {
		return wp_interactivity_data_wp_context( array( $key => $value ) );
	}

	/** @return array<string, mixed> While the booking loads. */
	private static function state( bool $account ): array {
		$texts = self::texts( $account );
		return array(
			'texts'           => $texts,
			'bookUrl'         => home_url( '/book/' ),
			'started'         => false,
			'chosen'          => '',
			'lost'            => '',
			'panel'           => array(
				'status'   => 'loading',
				'limited'  => false,
				'booking'  => null,
				'mode'     => 'view',
				'notice'   => null,
				'busy'     => false,
				'waiting'  => false,
				'timeGone' => 0,
			),
			'isReady'         => false,
			'isLoading'       => true,
			'isFailed'        => false,
			'isOutdated'      => false,
			'headTitle'       => $texts['heads']['loading'][0],
			'headLead'        => '',
			'isStatus'        => false,
			'reference'       => '',
			'inView'          => false,
			'isMoving'        => false,
			'isCancelling'    => false,
			'hasSuccess'      => false,
			'hasProblem'      => false,
			'successText'     => '',
			'problemTitle'    => '',
			'problemText'     => '',
			'alternatives'    => array(),
			'hasAlternatives' => false,
			'alternative'     => '',
			'canRetry'        => false,
			'canReload'       => false,
			'isRequested'     => false,
			'needsDeposit'    => false,
			'heldUntil'       => '',
			'amount'          => '',
			'quote'           => '',
			'instructions'    => array(),
			'ended'           => '',
			'hasExpired'      => false,
			'bookAgain'       => home_url( '/book/' ),
			'hasProgress'     => false,
			'stepDone'        => false,
			'stepLabel'       => '',
			'stepNote'        => '',
			'isHeld'          => false,
			'cannotMove'      => 'true',
			'cannotCancel'    => 'true',
			'isClosed'        => false,
			'deadline'        => '',
			'question'        => '',
			'moveHint'        => '',
			'waitHint'        => '',
			'cannotConfirm'   => 'true',
			'mustWait'        => null,
			'locked'          => null,
			'service'         => '',
			'date'            => '',
			'time'            => '',
			'duration'        => '',
			'location'        => '',
		);
	}

	/** @return array<string, mixed> Plain texts for the script. */
	private static function texts( bool $account ): array {
		return array(
			'heads'     => self::heads( $account ),
			'notices'   => self::notices(),
			/* translators: %s: the booking's reference, such as #123. */
			'reference' => __( 'Reference %s', 'ishot-booking' ),
			/* translators: %s: a date and time. */
			'until'     => __( 'We\'re holding this time for you until %s.', 'ishot-booking' ),
			/* translators: %s: an amount with its currency. */
			'amount'    => __( 'Deposit: %s', 'ishot-booking' ),
			'noAmount'  => __( 'The studio will confirm the amount with you.', 'ishot-booking' ),
			/* translators: %s: the booking's reference, such as #123. */
			'quote'     => __( 'Please quote reference %s.', 'ishot-booking' ),
			'ended'     => array(
				'cancelled' => __( 'This booking is cancelled. Its time is no longer held.', 'ishot-booking' ),
				'expired'   => __( 'This request was not confirmed in time, so its time is no longer held.', 'ishot-booking' ),
				'no_show'   => __( 'This session has passed. Contact us if you would like to talk about it.', 'ishot-booking' ),
			),
			'steps'     => array(
				'requested' => __( 'Request received', 'ishot-booking' ),
				'deposit'   => __( 'Deposit received', 'ishot-booking' ),
				'noDeposit' => __( 'No deposit needed', 'ishot-booking' ),
				'confirmed' => __( 'Booking confirmed', 'ishot-booking' ),
				'session'   => __( 'Session day', 'ishot-booking' ),
			),
			'done'      => ' ' . __( '(done)', 'ishot-booking' ),
			'toCome'    => ' ' . __( '(to come)', 'ishot-booking' ),
			/* translators: %s: a date and time. */
			'open'      => __( 'You can change or cancel online until %s.', 'ishot-booking' ),
			/* translators: %s: a date and time. */
			'closed'    => __( 'Online changes closed on %s. To change or cancel this booking, contact the studio:', 'ishot-booking' ),
			/* translators: %s: a date and time. */
			'moved'     => __( 'This request has been moved several times already. You can still cancel it online until %s. To move it, contact the studio:', 'ishot-booking' ),
			/* translators: 1: service, 2: date, 3: time. */
			'question'  => __( '%1$s on %2$s at %3$s will be released for other clients. How any deposit is handled follows the studio\'s cancellation policy.', 'ishot-booking' ),
			'lost'      => array(
				'date' => __( 'The day you chose is no longer available. Please choose another.', 'ishot-booking' ),
				'time' => __( 'The time you chose is no longer free. Please choose another.', 'ishot-booking' ),
			),
			'session'   => __( 'Photo session', 'ishot-booking' ),
			'loaded'    => __( 'Your booking is shown.', 'ishot-booking' ),
			'choose'    => __( 'Choose a new time first.', 'ishot-booking' ),
			'wait'      => __( 'Please wait a moment, then try again.', 'ishot-booking' ),
			'saving'    => __( 'Please wait.', 'ishot-booking' ),
		);
	}

	/**
	 * The page's title and lead by PanelState.status in manage-panel.js; `limited` is a `failed` with its reason. An unknown
	 * and an expired link say the same.
	 *
	 * @return array<string, array{string, string}>
	 */
	private static function heads( bool $account ): array {
		$failed = __( 'We couldn\'t load your booking', 'ishot-booking' );
		$heads  = $account ? array(
			'loading' => array( __( 'Loading your booking', 'ishot-booking' ), '' ),
			'gone'    => array( __( 'We couldn\'t find that booking', 'ishot-booking' ), __( 'It may be booked under another email address. Your list has every booking of this account.', 'ishot-booking' ) ),
		) : array();
		return $heads + array(
			'loading' => array( __( 'Manage booking', 'ishot-booking' ), __( 'Loading your booking', 'ishot-booking' ) ),
			'gone'    => array( __( 'This link isn\'t valid', 'ishot-booking' ), __( 'It may have expired, or the booking was changed. Use the newest email from us, or get in touch.', 'ishot-booking' ) ),
			'none'    => array( __( 'Open the link in your email again', 'ishot-booking' ), __( 'To keep your booking private, this page forgets your link when you reload or leave it.', 'ishot-booking' ) ),
			'failed'  => array( $failed, __( 'Check your connection and try again.', 'ishot-booking' ) ),
			'limited' => array( $failed, __( 'Too many requests. Please wait a few minutes, then try again.', 'ishot-booking' ) ),
			'reload'  => array( __( 'This page has been open too long', 'ishot-booking' ), __( 'Please reload the page. You may have to sign in again.', 'ishot-booking' ) ),
		);
	}

	/**
	 * What became of a change, by NOTICES in manage-panel.js: a title and a text. None says more than the server's answer
	 * guarantees.
	 *
	 * @return array<string, array{string, string}>
	 */
	private static function notices(): array {
		$kept    = __( 'Your booking is unchanged.', 'ishot-booking' );
		$emailed = static fn( string $template ): bool => Templates::get( $template )['enabled'];
		return array(
			'cancelled'    => array( $emailed( 'cancelled' ) ? __( 'Your booking is cancelled. We\'ll email you a confirmation.', 'ishot-booking' ) : __( 'Your booking is cancelled.', 'ishot-booking' ), '' ),
			'rescheduled'  => array(
				$emailed( 'rescheduled' )
					/* translators: %s: a date and time. */
					? __( 'Rescheduled to %s. We\'ll email you the new details.', 'ishot-booking' )
					/* translators: %s: a date and time. */
					: __( 'Rescheduled to %s.', 'ishot-booking' ),
				'',
			),
			'conflict'     => array( __( 'That time was just booked by someone else.', 'ishot-booking' ), __( 'Your original booking is unchanged; choose another time. The nearest free times:', 'ishot-booking' ) ),
			'conflictNone' => array( __( 'That time was just booked by someone else.', 'ishot-booking' ), __( 'Your original booking is unchanged; choose another time.', 'ishot-booking' ) ),
			'refused'      => array( __( 'That time cannot be booked.', 'ishot-booking' ), __( 'Your original booking is unchanged; choose another time.', 'ishot-booking' ) ),
			'closed'       => array( __( 'This booking can no longer be changed.', 'ishot-booking' ), __( 'This page now shows your booking as it stands.', 'ishot-booking' ) ),
			'updated'      => array( __( 'This booking was just updated.', 'ishot-booking' ), __( 'Your last change was not made. This page now shows your booking as it stands.', 'ishot-booking' ) ),
			'check'        => array( __( 'Please check your booking.', 'ishot-booking' ), __( 'This page now shows it as it stands.', 'ishot-booking' ) ),
			'limited'      => array( __( 'Too many requests. Please wait a few minutes.', 'ishot-booking' ), $kept ),
			'busy'         => array( __( 'The calendar is busy right now. Nothing was changed.', 'ishot-booking' ), __( 'Please try again in a moment.', 'ishot-booking' ) ),
			'unknown'      => array( __( 'We couldn\'t confirm that your change was saved.', 'ishot-booking' ), __( 'It may not have been saved. Try again: we check your booking first.', 'ishot-booking' ) ),
			'unconfirmed'  => array( __( 'We couldn\'t check your booking just now.', 'ishot-booking' ), __( 'Your change may already be saved. Try again to see your booking as it stands.', 'ishot-booking' ) ),
			'forbidden'    => array( __( 'Your change could not be made online.', 'ishot-booking' ), __( 'Your booking is unchanged. Please contact the studio.', 'ishot-booking' ) ),
			'reload'       => array( __( 'This page has been open too long.', 'ishot-booking' ), __( 'Your booking is unchanged. Please reload the page.', 'ishot-booking' ) ),
			'lostReload'   => array( __( 'We couldn\'t confirm that your change was saved.', 'ishot-booking' ), __( 'Please reload the page to see your booking. You may have to sign in again.', 'ishot-booking' ) ),
		);
	}
}
