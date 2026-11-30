<?php
namespace IShot\Blocks;

/**
 * The `ishot/studio` block-bindings source (Task 2.3a): a block attribute bound to it reads a studio detail from
 * IShot\Booking\Studio::details(). Used by the recent-work heading's Instagram link (src/pages/Home.jsx:130-133 at
 * eafae59): a `text`-style core button whose `url` is bound with `{"source":"ishot/studio","args":{"key":"instagram_url"}}`,
 * so the link follows the studio settings instead of a typed copy.
 *
 * A known key whose value is not set, or any key while iShot Booking is not active, resolves to '' (never a guessed
 * address): the theme then leaves the bound button out (inc/buttons.php), so there is never a dead link. An unknown key
 * resolves to null, which core treats as "no value" (the attribute keeps what was saved).
 *
 * The editor reads the same values from studio-bindings.js (the project-gallery block's second editorScript), given to it
 * by editorData(), so the canvas shows the real address instead of the source's label.
 */
final class StudioBinding {

	public const SOURCE = 'ishot/studio';

	/** The keys this source answers. */
	public const KEYS = array( 'instagram_url' );

	/** The block whose second editorScript is studio-bindings.js. */
	private const EDITOR_BLOCK = 'ishot/project-gallery';

	public static function boot(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editorData' ) );
	}

	/** `init` callback. */
	public static function register(): void {
		if ( null !== get_block_bindings_source( self::SOURCE ) ) {
			return;
		}
		register_block_bindings_source(
			self::SOURCE,
			array(
				'label'              => __( 'iShot studio details', 'ishot-blocks' ),
				'get_value_callback' => array( self::class, 'value' ),
			)
		);
	}

	/**
	 * `get_value_callback`: the value of `args.key`; null for an unknown key.
	 *
	 * @param array<string, mixed> $source_args Binding args (`key`).
	 */
	public static function value( array $source_args ): ?string {
		$key = $source_args['key'] ?? '';
		if ( ! is_string( $key ) || ! in_array( $key, self::KEYS, true ) ) {
			return null;
		}
		return self::values()[ $key ];
	}

	/**
	 * Every key's value: an http(s) URL, or '' when it is not set or the booking plugin is not active.
	 *
	 * @param string $studio_class The Studio class to read (a test seam for "plugin not active").
	 * @return array<string, string>
	 */
	public static function values( string $studio_class = 'IShot\\Booking\\Studio' ): array {
		$values  = array_fill_keys( self::KEYS, '' );
		$details = array( $studio_class, 'details' );
		if ( ! class_exists( $studio_class ) || ! is_callable( $details ) ) {
			return $values;
		}
		$all = (array) $details();
		foreach ( self::KEYS as $key ) {
			$url            = $all[ $key ] ?? null;
			$values[ $key ] = is_string( $url ) ? esc_url_raw( $url, array( 'https', 'http' ) ) : '';
		}
		return $values;
	}

	/** `enqueue_block_editor_assets` callback: the values for studio-bindings.js (`window.ishotStudioBindings`). */
	public static function editorData(): void {
		$handle = generate_block_asset_handle( self::EDITOR_BLOCK, 'editorScript', 1 );
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			return;
		}
		wp_add_inline_script( $handle, 'window.ishotStudioBindings = ' . (string) wp_json_encode( self::values() ) . ';', 'before' );
	}
}
