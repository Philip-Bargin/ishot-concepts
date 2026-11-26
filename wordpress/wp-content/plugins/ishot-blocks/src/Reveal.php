<?php
namespace IShot\Blocks;

/**
 * The design system's scroll reveal (src/components/Reveal.jsx at 50e60f4; ruling R-2-3) as a progressive
 * enhancement: the Interactivity API module `@ishot/reveal` (assets/reveal.js, unbuilt).
 *
 * Markup with the hook class `ish-reveal` gets DIRECTIVES (the theme's group filter, and blocks the prototype wraps
 * in Reveal). The server never prints `fo-reveal`, whose design-system CSS is `opacity: 0`: without JavaScript or
 * this module the content stays visible. In the browser an element below the fold gets `fo-reveal`, then `is-in`
 * at 15 % visibility; under reduced motion it gets both at once.
 */
final class Reveal {

	public const MODULE = '@ishot/reveal';

	/** Attributes that hand an element to the module. */
	public const DIRECTIVES = array(
		'data-wp-interactive' => 'ishot/reveal',
		'data-wp-init'        => 'callbacks.observe',
	);

	private static bool $registered = false;

	public static function boot(): void {
		add_action( 'init', array( self::class, 'register' ) );
	}

	/** `init` callback: registers the module (enqueued only by markup that uses it). */
	public static function register(): void {
		if ( ! function_exists( 'wp_register_script_module' ) ) {
			return;
		}
		wp_register_script_module(
			self::MODULE,
			plugins_url( 'assets/reveal.js', ISHOT_BLOCKS_FILE ),
			array( array( 'id' => '@wordpress/interactivity' ) ),
			ISHOT_BLOCKS_VERSION
		);
		self::$registered = true;
	}

	public static function isRegistered(): bool {
		return self::$registered;
	}

	/**
	 * Enqueues the module for this page. Returns false (and does nothing) when it is not registered, so a caller
	 * adds DIRECTIVES only when the module will actually load.
	 */
	public static function enqueue(): bool {
		if ( ! self::$registered ) {
			return false;
		}
		wp_enqueue_script_module( self::MODULE );
		return true;
	}
}
