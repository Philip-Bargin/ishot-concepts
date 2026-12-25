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

	/**
	 * `init` callback. WordPress loads each block's view module only on pages that contain it.
	 *
	 * @param string $build The folder with the built blocks; '' (what `init` passes) is this plugin's own.
	 */
	public static function register( string $build = '' ): void {
		$build = '' === $build ? dirname( __DIR__, 2 ) . '/build/blocks' : $build;
		foreach ( self::NAMES as $name ) {
			if ( \WP_Block_Type_Registry::get_instance()->is_registered( "ishot/{$name}" ) ) {
				continue;
			}
			$folder = "{$build}/{$name}";
			if ( ! file_exists( "{$folder}/block.json" ) || false === register_block_type( $folder ) ) {
				/**
				 * Fires when a booking block could not be registered, so pages using it miss it.
				 *
				 * @param string $folder Absolute path of its build folder.
				 */
				do_action( 'ishot_booking_block_skipped', $folder );
				error_log( "iShot Booking: the block in {$folder} could not be registered. Rebuild the plugin (npm run build:blocks) and redeploy build/." ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- operational: visitors only see that the form is missing.
			}
		}
	}

	/**
	 * What the browser needs to know, for this request's visitor. Texts are raw: escape where printed.
	 * Studio details the studio has not confirmed are '' on a live site (Studio::details()).
	 *
	 * @return array{rest: string, nonce?: string, timezoneLabel: string, whatsapp: string, email: string, phone: string, privacyUrl: string, loginUrl: string, locale: string, units: array{hour: string, hours: string, minutes: string}}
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
			// For blocks/shared/format.js: the page's language and the words of a duration.
			'locale'        => get_bloginfo( 'language' ),
			'units'         => array(
				/* translators: %s: 1. One hour, abbreviated. */
				'hour'    => __( '%s hr', 'ishot-booking' ),
				/* translators: %s: number of hours, 2 or more. Abbreviated. */
				'hours'   => __( '%s hrs', 'ishot-booking' ),
				/* translators: %s: number of minutes. Abbreviated. */
				'minutes' => __( '%s min', 'ishot-booking' ),
			),
		);
	}

	/**
	 * Prints the settings into the page (with the view module) and returns the block's root element.
	 *
	 * @param string $block      Its name, which is also its Interactivity API namespace.
	 * @param string $content    HTML, already escaped.
	 * @param string $directives More attributes of the root, escaped.
	 */
	public static function shell( string $block, string $content = '', string $directives = '' ): string {
		wp_interactivity_config( self::STORE, self::settings() );
		return '<div data-wp-interactive="' . esc_attr( $block ) . '"' . ( '' === $directives ? '' : ' ' . $directives ) . '>' . $content . '</div>';
	}

	/** The page's own permalink, never the requested address: that can hold a query nobody should repeat. */
	private static function currentPage(): string {
		$link = is_singular() ? get_permalink( get_queried_object_id() ) : false;
		return false === $link ? home_url( '/' ) : $link;
	}
}
