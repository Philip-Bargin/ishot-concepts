<?php
namespace IShot\Booking\Frontend;

use IShot\Booking\Rest\PublicController;
use IShot\Booking\Studio;

/**
 * The booking blocks: booking-flow, my-bookings, manage-booking and contact-form. Built from blocks/ into build/blocks
 * by `npm run build:blocks`, and registered from this plugin, so they survive a theme change.
 */
final class Blocks {

	/** The Interactivity API namespace the settings are printed under (blocks/shared/settings.js). */
	public const STORE = 'ishot/booking';

	private const NAMES = array( 'booking-flow', 'my-bookings', 'manage-booking', 'contact-form' );

	/** `init` callback. WordPress loads each block's view module only on pages that contain it. */
	public static function register(): void {
		foreach ( self::NAMES as $name ) {
			if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( "ishot/{$name}" ) ) {
				register_block_type( dirname( __DIR__, 2 ) . "/build/blocks/{$name}" );
			}
		}
	}

	/**
	 * What the browser needs to know, for this request's visitor. Texts are raw: escape where printed.
	 * Studio details the studio has not confirmed are '' on a live site (Studio::details()).
	 *
	 * @return array{rest: string, nonce?: string, timezoneLabel: string, whatsapp: string, email: string, phone: string, privacyUrl: string, loginUrl: string}
	 */
	public static function settings(): array {
		$studio = Studio::details();
		$nonce  = is_user_logged_in() ? array( 'nonce' => wp_create_nonce( 'wp_rest' ) ) : array();
		return array( 'rest' => rest_url( PublicController::NAMESPACE . '/' ) ) + $nonce + array(
			/* translators: %s: the studio's timezone, such as Africa/Monrovia. */
			'timezoneLabel' => sprintf( __( 'Studio time (%s)', 'ishot-booking' ), wp_timezone_string() ),
			'whatsapp'      => (string) $studio['whatsapp_url'],
			'email'         => $studio['email'],
			'phone'         => $studio['phone'],
			'privacyUrl'    => get_privacy_policy_url(),
			'loginUrl'      => wp_login_url( self::currentPage() ),
		);
	}

	/** Prints the settings into the page (with the view module) and returns the block's empty root element. */
	public static function shell( string $block ): string {
		wp_interactivity_config( self::STORE, self::settings() );
		return '<div data-wp-interactive="' . esc_attr( $block ) . '"></div>';
	}

	/** The page's own permalink, never the requested address: that can hold a query nobody should repeat. */
	private static function currentPage(): string {
		$link = is_singular() ? get_permalink( get_queried_object_id() ) : false;
		return false === $link ? home_url( '/' ) : $link;
	}
}
