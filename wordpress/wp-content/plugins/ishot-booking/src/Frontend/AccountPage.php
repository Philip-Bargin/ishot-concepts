<?php
namespace IShot\Booking\Frontend;

use IShot\Booking\Accounts\ClientAccounts;
use WP_User;

/**
 * My bookings (src/pages/Account.jsx), at /account/: the page of a client who signs in with WordPress's own login. The
 * server prints the frame for this visitor (signed out, client, or anybody else); blocks/my-bookings/view.js asks the API
 * for the bookings. None is ever printed here.
 *
 * Clients have no business in wp-admin, so they are sent here from it, and after signing in.
 */
final class AccountPage {

	public const STORE = 'ishot/my-bookings';

	private const SLUG = 'account';

	public static function url(): string {
		return home_url( '/' . self::SLUG . '/' );
	}

	/**
	 * `login_redirect` filter: clients go to the page they came from, else to My bookings; never into wp-admin.
	 *
	 * Other plugins call this filter as well, not always with what WordPress promises, and staff must be able to sign in.
	 *
	 * @param mixed $to        Where WordPress would go.
	 * @param mixed $requested The `redirect_to` of the request, '' without one.
	 * @param mixed $user      Who signs in: a WP_User, or why not.
	 */
	public static function redirectAfterLogin( mixed $to, mixed $requested = '', mixed $user = null ): mixed {
		if ( ! $user instanceof WP_User || ! ClientAccounts::isOnlyClient( $user ) ) {
			return $to;
		}
		$target = ! is_string( $requested ) || '' === $requested ? self::url() : wp_validate_redirect( wp_sanitize_redirect( $requested ), self::url() );
		$path   = strtolower( rawurldecode( (string) wp_parse_url( $target, PHP_URL_PATH ) ) );
		return 1 === preg_match( '#(^|/)(wp-admin(/|$)|wp-login\.php)#', $path ) ? self::url() : $target;
	}

	/** `admin_init`: a client who opens wp-admin. That hook also runs for the two addresses front-end requests may use. */
	public static function leaveAdmin(): void {
		if ( self::mustLeaveAdmin( wp_get_current_user(), (string) ( $GLOBALS['pagenow'] ?? '' ) ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	public static function mustLeaveAdmin( WP_User $user, string $page ): bool {
		return ClientAccounts::isOnlyClient( $user ) && ! in_array( $page, array( 'admin-ajax.php', 'admin-post.php' ), true );
	}

	/** `show_admin_bar` filter. */
	public static function showAdminBar( mixed $show ): bool {
		return (bool) $show && ! ClientAccounts::isOnlyClient( wp_get_current_user() );
	}

	/**
	 * `template_redirect`: the page is one visitor's, and has their nonce: no cache and no Back may show it to another. Nor may
	 * another site put it in a frame, under buttons of its own.
	 */
	public static function noStore(): void {
		if ( ! self::isPage() ) {
			return;
		}
		self::neverCache();
		self::noFrame();
	}

	/** No other site may put the page in a frame, under buttons of its own. */
	public static function noFrame(): void {
		if ( ! headers_sent() ) {
			header( 'X-Frame-Options: SAMEORIGIN' );
			header( "Content-Security-Policy: frame-ancestors 'self'", false ); // Beside a policy of the site's own.
		}
	}

	public static function neverCache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the name page-cache plugins agree on.
		}
		if ( ! headers_sent() ) {
			header( 'Cache-Control: no-store, private' );
		}
	}

	/** By its address, or wherever the studio has put the block. */
	public static function isPage(): bool {
		return is_page( self::SLUG ) || ( is_singular() && has_block( self::STORE, get_queried_object_id() ) );
	}

	public static function markup(): string {
		if ( ! is_user_logged_in() ) {
			return self::signedOut();
		}
		self::neverCache(); // Also where isPage() cannot see the block: in a template or a pattern.
		return current_user_can( 'read_own_ishot_bookings' ) ? self::signedIn( wp_get_current_user() ) : self::noClient( wp_get_current_user() );
	}

	private static function button( string $url, string $css, string $label ): string {
		return '<a class="fo-btn ' . $css . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}

	private static function title( string $lead, string $after = '' ): string {
		return '<section class="fo-section ish-title ish-title--compact" aria-labelledby="account-title"><div class="fo-container ish-stack">'
			. '<p class="fo-eyebrow">' . esc_html__( 'Your account', 'ishot-booking' ) . '</p>'
			. '<h1 id="account-title" tabindex="-1" class="fo-h1 ish-step-title">' . esc_html__( 'My bookings', 'ishot-booking' ) . '</h1>'
			. '<p class="lead fo-muted ish-measure">' . esc_html( $lead ) . '</p>' . $after . '</div></section>';
	}

	private static function signedInAs( WP_User $user ): string {
		/* translators: 1: a person's name, 2: their email address. */
		return sprintf( __( 'Signed in as %1$s (%2$s).', 'ishot-booking' ), $user->display_name, $user->user_email );
	}

	private static function signOut(): string {
		return '<div class="ish-actions">' . self::button( wp_logout_url( self::url() ), 'fo-btn--text', __( 'Sign out', 'ishot-booking' ) ) . '</div>';
	}

	/** How bookings made without signing in get here, and what to do until then. */
	private static function guestRule(): string {
		return '<p class="small fo-muted">' . esc_html__( 'Booked as a guest? Every confirmation email has a private link to manage that booking, no password needed. Guest bookings under your email address also appear here once you have set your password from the link we email you.', 'ishot-booking' ) . '</p>';
	}

	private static function signedOut(): string {
		$gives = '';
		foreach ( array(
			__( 'See your upcoming and past sessions in one place', 'ishot-booking' ),
			__( 'Reschedule or cancel without looking for the email', 'ishot-booking' ),
		) as $text ) {
			$gives .= '<li>' . esc_html( $text ) . '</li>';
		}
		$new = (bool) apply_filters( 'ishot_booking_client_accounts', true )
			? '<p class="body">' . esc_html__( 'No account yet? You can ask for one when you book a session.', 'ishot-booking' ) . '</p>' : '';
		return self::title( __( 'Sign in to see and change your bookings.', 'ishot-booking' ) )
			. '<section class="fo-section" aria-labelledby="account-gives"><div class="fo-container fo-container--content ish-stack ish-stack--lg">'
			. '<h2 id="account-gives" class="fo-h2">' . esc_html__( 'With an account', 'ishot-booking' ) . '</h2><ul class="body">' . $gives . '</ul>' . $new
			. '<div class="ish-actions">' . self::button( wp_login_url( self::url() ), 'fo-btn--primary', __( 'Sign in', 'ishot-booking' ) )
			. self::button( wp_lostpassword_url(), 'fo-btn--outline', __( 'Set or reset your password', 'ishot-booking' ) )
			. self::button( home_url( '/book/' ), 'fo-btn--text', __( 'Book a session', 'ishot-booking' ) ) . '</div>' . self::guestRule() . '</div></section>';
	}

	/** Staff, or any other account without bookings of its own. */
	private static function noClient( WP_User $user ): string {
		return self::title( self::signedInAs( $user ), self::signOut() )
			. '<section class="fo-section"><div class="fo-container fo-container--content ish-stack ish-stack--lg">'
			. '<p class="body">' . esc_html__( 'This is where clients see their bookings. Your account isn\'t a client account.', 'ishot-booking' ) . '</p>'
			. '<div class="ish-actions">' . self::button( admin_url(), 'fo-btn--primary', __( 'Go to the dashboard', 'ishot-booking' ) ) . '</div></div></section>';
	}

	private static function signedIn( WP_User $user ): string {
		wp_interactivity_state( self::STORE, self::state() );
		$no_script = FormMarkup::contact( __( 'Seeing your bookings online needs JavaScript. The links in your emails, and the studio, can help without it:', 'ishot-booking' ) );
		$verify    = null === ClientAccounts::verifiedEmail( $user->ID )
			? '<div class="ish-actions">' . self::button( wp_lostpassword_url(), 'fo-btn--outline fo-btn--sm', __( 'Set your password by email', 'ishot-booking' ) ) . '</div>' : '';
		$outdated  = FormMarkup::alert(
			'danger',
			'<div class="ish-stack"><strong>' . esc_html__( 'This page has been open too long.', 'ishot-booking' ) . '</strong><p>' . esc_html__( 'Please reload the page. You may have to sign in again.', 'ishot-booking' ) . '</p>'
			. '<div class="ish-actions"><button type="button" class="fo-btn fo-btn--outline fo-btn--sm" data-wp-on--click="actions.reloadPage">' . esc_html__( 'Reload page', 'ishot-booking' ) . '</button></div></div>',
			'account-outdated'
		);
		$box       = static fn( string $content ): string => '<div class="fo-section"><div class="fo-container fo-container--content">' . $content . '</div></div>';
		$news      = '<p data-wp-text="state.outcome.text"></p>';
		// Without the role: a status that appears together with its text is often not read, so the script announces it, once.
		$saved = str_replace( ' role="status"', '', FormMarkup::alert( 'success', $news, 'account-saved' ) );
		return '<div id="bookings" data-wp-bind--hidden="state.isOpen">' . self::title( self::signedInAs( $user ), self::signOut() )
			. '<noscript>' . $box( $no_script ) . '</noscript><div class="ish-book__wait" data-wp-bind--hidden="state.started">' . $box( $no_script ) . '</div>'
			. '<div data-wp-bind--hidden="!state.isSaved">' . $box( $saved ) . '</div>'
			. '<div data-wp-bind--hidden="!state.isUnsaved">' . $box( FormMarkup::alert( 'danger', $news, 'account-unsaved' ) ) . '</div>'
			. '<div data-wp-bind--hidden="!state.isOutdated">' . $box( $outdated ) . '</div>'
			. '<div data-wp-bind--hidden="!state.hasLists">'
			. self::listOf( 'upcoming', '', __( 'Upcoming', 'ishot-booking' ), __( 'No upcoming sessions yet.', 'ishot-booking' ), __( 'Manage', 'ishot-booking' ), self::button( home_url( '/book/' ), 'fo-btn--primary', __( 'Book a session', 'ishot-booking' ) ) )
			. self::listOf( 'past', ' fo-mist', __( 'Past & cancelled', 'ishot-booking' ), __( 'No past or cancelled bookings.', 'ishot-booking' ), __( 'View', 'ishot-booking' ), '', self::guestRule() . $verify )
			. '</div></div>'
			. '<div data-wp-bind--hidden="!state.isOpen">' . ManagePanel::markup( true ) . '</div>';
	}

	private static function listOf( string $name, string $css, string $title, string $none, string $open, string $beside, string $after = '' ): string {
		$id = "{$name}-title";
		return '<section class="fo-section' . $css . '" aria-labelledby="' . $id . '" ' . wp_interactivity_data_wp_context( array( 'list' => $name ) ) . '><div class="fo-container fo-container--content ish-stack ish-stack--lg">'
			. ( '' === $beside ? '' : '<div class="fo-heading__row">' ) . '<h2 id="' . $id . '" tabindex="-1" class="fo-h2 ish-step-title">' . esc_html( $title ) . '</h2>' . $beside . ( '' === $beside ? '' : '</div>' )
			. '<p class="body fo-muted" data-wp-bind--hidden="!state.isLoading">' . esc_html__( 'Loading your bookings', 'ishot-booking' ) . '</p>'
			. '<p class="body fo-muted" data-wp-bind--hidden="!state.isEmpty">' . esc_html( $none ) . '</p>'
			. '<p class="small fo-muted" data-wp-bind--hidden="!state.hasItems">' . esc_html( Blocks::settings()['timezoneLabel'] ) . '</p>'
			. '<ul class="ish-plain" data-wp-bind--hidden="!state.hasItems"><template data-wp-each--item="state.items" data-wp-each-key="context.item.id"><li class="ish-booking"><div class="ish-stack">' . ManagePanel::statusBadges()
			. '<h3 class="h5 fo-display" data-wp-text="state.service"></h3><p class="small fo-muted" data-wp-text="state.when"></p></div>'
			. '<a class="fo-btn fo-btn--outline fo-btn--sm" data-wp-bind--href="state.href">' . esc_html( $open ) . '<span class="fo-sr" data-wp-text="state.which"></span></a></li></template></ul>'
			. '<div data-wp-bind--hidden="!state.hasFailed">' . FormMarkup::alert(
				'danger',
				'<div class="ish-stack"><p data-wp-text="state.failure"></p><div class="ish-actions"><button type="button" class="fo-btn fo-btn--outline fo-btn--sm" aria-describedby="' . $id . '" data-wp-bind--aria-busy="state.isBusy" data-wp-on--click="actions.retry">' . esc_html__( 'Try again', 'ishot-booking' ) . '</button></div></div>',
				"{$name}-failed"
			) . '</div>'
			. '<div class="ish-actions" data-wp-bind--hidden="!state.canLoadMore"><button type="button" class="fo-btn fo-btn--outline" aria-describedby="' . $id . '" data-wp-bind--aria-busy="state.isBusy" data-wp-on--click="actions.more">' . esc_html__( 'Load more', 'ishot-booking' ) . '</button></div>'
			. $after . '</div></section>';
	}

	/** @return array<string, mixed> Before the script runs. Its getters of the same names take over. */
	private static function state(): array {
		$list = array(
			'status'     => 'loading',
			'items'      => array(),
			'hasMore'    => false,
			'busy'       => false,
			'limited'    => false,
			'isOutdated' => false,
		);
		return array(
			'started'     => false,
			'id'          => 0,
			'lists'       => array(
				'upcoming' => $list,
				'past'     => $list,
			),
			'outcome'     => array(
				'id'   => 0,
				'kind' => '',
				'text' => '',
			),
			'isSaved'     => false,
			'isUnsaved'   => false,
			'isOpen'      => false,
			'isOutdated'  => false,
			'hasLists'    => true,
			'isLoading'   => false, // Only once a script asks: without one it would never end.
			'isEmpty'     => false,
			'hasItems'    => false,
			'items'       => array(),
			'hasFailed'   => false,
			'failure'     => '',
			'canLoadMore' => false,
			'isBusy'      => false,
			'isStatus'    => false,
			'service'     => '',
			'when'        => '',
			'href'        => '',
			'which'       => '',
			'texts'       => array(
				'session'  => __( 'Photo session', 'ishot-booking' ),
				/* translators: 1: a date, 2: a start and end time, 3: the booking's reference, such as #123. */
				'when'     => __( '%1$s, %2$s · Ref %3$s', 'ishot-booking' ),
				/* translators: Read after "Manage" or "View". 1: a service, 2: a date. */
				'which'    => ' ' . __( '%1$s on %2$s', 'ishot-booking' ),
				'failed'   => __( 'We couldn\'t load your bookings. Check your connection and try again.', 'ishot-booking' ),
				'limited'  => __( 'Too many requests. Please wait a few minutes, then try again.', 'ishot-booking' ),
				/* translators: What became of a change after the client had left the booking. 1: a service, 2: a date. */
				'saved'    => __( '%1$s on %2$s: your change was saved.', 'ishot-booking' ),
				/* translators: 1: a service, 2: a date. */
				'notSaved' => __( '%1$s on %2$s: your change was not saved. Open the booking to try again.', 'ishot-booking' ),
				/* translators: 1: a service, 2: a date. */
				'notKnown' => __( '%1$s on %2$s: we couldn\'t confirm that your change was saved. Open the booking to check.', 'ishot-booking' ),
				'loaded'   => __( 'Your bookings are shown.', 'ishot-booking' ),
				'noMore'   => __( 'There are no more bookings.', 'ishot-booking' ),
			),
		);
	}
}
