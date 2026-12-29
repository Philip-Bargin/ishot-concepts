<?php
namespace IShot\Booking\Admin;

/**
 * Says that erasing personal data does not delete the person's WordPress account: to staff on
 * Tools → Erase Personal Data, and to the person in WordPress's completion email. The eraser itself
 * reports an account that is still there (see PersonalData::erase()). Nothing here deletes accounts.
 */
final class AccountNotice {

	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'show' ) );
		add_filter( 'user_erasure_fulfillment_email_content', array( self::class, 'addToEmail' ) );
	}

	public static function show(): void {
		if ( 'erase-personal-data' !== get_current_screen()?->id || ! current_user_can( 'erase_others_personal_data' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p><strong>%s</strong></p><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Erasing personal data does not delete the person’s WordPress account.', 'ishot-booking' ),
			esc_html__( 'An account keeps its name, email address and other details until somebody deletes it. That is a separate step: erase the personal data here first, then look for the person’s email address under Users and decide whether the account can be deleted. A finished erasure says when an account with that address is still there.', 'ishot-booking' ),
			esc_url( admin_url( 'users.php' ) ),
			esc_html__( 'Open Users', 'ishot-booking' )
		);
	}

	/** WordPress tells the person that the request "has been completed". True for everybody, so no account is looked up. */
	public static function addToEmail( string $content ): string {
		return rtrim( $content ) . "\n\n" . self::emailText() . "\n";
	}

	public static function emailText(): string {
		return __( 'Please note: erasing your personal data does not delete an account on our website, and a booking that is still ahead is kept. If either applies to you, we decide about it separately and will tell you the outcome.', 'ishot-booking' );
	}
}
