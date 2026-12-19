<?php
namespace IShot\Blocks;

/**
 * The `ishot/counts` block-bindings source (Task 3.2, owner decision Q-3 (b) of 2026-12-19): the stats row's figures,
 * the prototype's "06 Signature services" and "07 Portfolio categories" (src/data.js `stats`, src/pages/Home.jsx:76 at
 * eafae59), counted live so they are sourced by construction. The theme's stats pattern binds each value paragraph's
 * `content` with `{"source":"ishot/counts","args":{"key":"services"}}` (or `categories`). Modelled on StudioBinding.
 *
 * - `services`: how many services Services::published() returns, the same list the services band reads, with its
 *   read-time placeholder rule (D31).
 * - `categories`: how many portfolio categories the project gallery shows as filter chips (Portfolio::categories()).
 *
 * Each is a two-digit numeral as the prototype writes it ("06"). A count of 0, or any key while iShot Booking (which
 * registers the post type and the taxonomy) is not active, resolves to '': the theme then leaves that stat out, and the
 * whole row when both are empty (inc/groups.php), so the page never states "00". An unknown key resolves to null, which
 * core treats as "no value".
 *
 * The editor reads the same values from counts-bindings.js (the project-gallery block's third editorScript), given to
 * it by editorData(), so the canvas shows the live figures instead of the source's label.
 */
final class CountsBinding {

	public const SOURCE = 'ishot/counts';

	/** The keys this source answers. */
	public const KEYS = array( 'services', 'categories' );

	/** The block whose third editorScript is counts-bindings.js. */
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
				'label'              => __( 'iShot live counts', 'ishot-blocks' ),
				'get_value_callback' => array( self::class, 'value' ),
			)
		);
	}

	/**
	 * `get_value_callback`: the count of `args.key`, formatted; null for an unknown key.
	 *
	 * @param array<string, mixed> $source_args Binding args (`key`).
	 */
	public static function value( array $source_args ): ?string {
		$key = $source_args['key'] ?? '';
		if ( ! is_string( $key ) || ! in_array( $key, self::KEYS, true ) ) {
			return null;
		}
		return self::format( self::count( $key ) );
	}

	/**
	 * Every key's value.
	 *
	 * @param string $post_type The services' post type (a test seam for "plugin not active").
	 * @param string $taxonomy  The categories' taxonomy (a test seam for "plugin not active").
	 * @return array<string, string>
	 */
	public static function values( string $post_type = Services::POST_TYPE, string $taxonomy = Portfolio::TAXONOMY ): array {
		$values = array();
		foreach ( self::KEYS as $key ) {
			$values[ $key ] = self::format( self::count( $key, $post_type, $taxonomy ) );
		}
		return $values;
	}

	/** Two digits as the prototype writes its figures (pad2); '' for zero or less, so no stat reads "00". */
	public static function format( int $count ): string {
		return $count > 0 ? str_pad( (string) $count, 2, '0', STR_PAD_LEFT ) : '';
	}

	/**
	 * The live count of one key: the published services, or the gallery's categories.
	 *
	 * @param string $key       One of KEYS.
	 * @param string $post_type The services' post type.
	 * @param string $taxonomy  The categories' taxonomy.
	 */
	private static function count( string $key, string $post_type = Services::POST_TYPE, string $taxonomy = Portfolio::TAXONOMY ): int {
		return 'services' === $key ? count( Services::published( array(), 0, $post_type ) ) : count( Portfolio::categories( $taxonomy ) );
	}

	/** `enqueue_block_editor_assets` callback: the values for counts-bindings.js (`window.ishotCountsBindings`). */
	public static function editorData(): void {
		$handle = generate_block_asset_handle( self::EDITOR_BLOCK, 'editorScript', 2 );
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			return;
		}
		wp_add_inline_script( $handle, 'window.ishotCountsBindings = ' . (string) wp_json_encode( self::values() ) . ';', 'before' );
	}
}
