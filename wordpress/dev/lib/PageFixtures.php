<?php
/**
 * DEV ONLY. Page-state dev data for Stage 3 (R-3-20).
 *
 * @package ishot-dev
 */

namespace IShot\Dev;

use IShot\Booking\Dev\DevGuard;

/**
 * DEV ONLY. Dev data for the Stage 3 page states, used by wordpress/dev/page-fixtures-dev.php and the ishot-blocks
 * PageFixturesTest, nothing else. It lives in wordpress/dev/lib, outside every plugin's autoloaded src (R-2-1, R-3-20):
 * no production code can load it.
 *
 * Modes (positional, as `wp eval-file` passes them):
 * - `retire-shells` (Task 3.1): deletes the Task 1.4 page shells (page-shells-dev.php, marker `_ishot_dev_shell`) that
 *   are still empty, pages and posts of any status, and lists them, so the theme's site setup (`wp ishot-theme setup`)
 *   can create the real pages. A shell holding content is the owner's and stays; so does a shell with anything under
 *   it (deleting it would reparent that content and change its URL).
 * - `run` and `remove` follow in Tasks 3.3b and 3.5a.
 *
 * Every DevGuard guard must pass before anything is read for writing or written; then it prints the reason and changes
 * nothing.
 */
final class PageFixtures {

	/** The Task 1.4 shell marker (IShot\Booking\Dev\PageShellFixtures::MARKER). */
	public const SHELL_MARKER = '_ishot_dev_shell';

	/** The positional modes this class accepts. */
	public const MODES = array( 'retire-shells' );

	/**
	 * Which mode the script's positional arguments ask for: exactly one known mode, anything else is an error.
	 *
	 * @param list<string> $args Positional arguments as `wp eval-file` passes them.
	 * @return array{command: string, error: string}
	 */
	public static function command( array $args ): array {
		if ( 1 === count( $args ) && in_array( $args[0], self::MODES, true ) ) {
			return array(
				'command' => $args[0],
				'error'   => '',
			);
		}
		return array(
			'command' => '',
			'error'   => sprintf(
				'Unknown or missing argument "%s": pass exactly one of %s (positional, not --flags).',
				implode( ' ', $args ),
				implode( ', ', self::MODES )
			),
		);
	}

	/**
	 * The only entry point for `retire-shells`. It reads the guard inputs itself; callers cannot supply them.
	 *
	 * @return array{ok: bool, reason: string, retired: list<string>, kept: list<string>}
	 */
	public static function retireShells(): array {
		return self::executeRetireShells(
			wp_get_environment_type(),
			defined( 'ISHOT_DEV_FIXTURES' ) ? constant( 'ISHOT_DEV_FIXTURES' ) : null,
			home_url()
		);
	}

	/**
	 * Private on purpose: the guard values must come from retireShells(). Tests reach it by reflection.
	 *
	 * @param string $environment_type wp_get_environment_type().
	 * @param mixed  $opt_in           The value of ISHOT_DEV_FIXTURES, or null when undefined.
	 * @param string $home_url         home_url().
	 * @return array{ok: bool, reason: string, retired: list<string>, kept: list<string>}
	 */
	private static function executeRetireShells( string $environment_type, mixed $opt_in, string $home_url ): array {
		$result = array(
			'ok'      => false,
			'reason'  => DevGuard::blocked( $environment_type, $opt_in, $home_url ),
			'retired' => array(),
			'kept'    => array(),
		);
		if ( '' !== $result['reason'] ) {
			return $result;
		}
		$result['ok'] = true;

		$shells = get_posts(
			array(
				'post_type'        => array( 'page', 'post' ),
				'post_status'      => array_keys( get_post_stati() ),
				'posts_per_page'   => -1,
				'meta_key'         => self::SHELL_MARKER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- dev-only script: finds our own marked shells, a handful at most.
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		foreach ( $shells as $post ) {
			if ( '' === (string) get_post_meta( $post->ID, self::SHELL_MARKER, true ) || '' !== $post->post_content ) {
				continue; // not a shell, or the owner filled it
			}
			$children = self::children( $post->ID );
			if ( array() !== $children ) {
				$result['kept'][] = sprintf( '%s (kept: content still under it: %s)', $post->post_name, implode( ', ', $children ) );
				continue;
			}
			if ( false !== wp_delete_post( $post->ID, true ) ) {
				$result['retired'][] = $post->post_name;
			}
		}
		return $result;
	}

	/**
	 * Slugs (with type and status) of everything parented to the post, of any type and status (trash included).
	 *
	 * @return list<string>
	 */
	private static function children( int $parent_id ): array {
		$types    = array_values( array_diff( get_post_types(), array( 'revision' ) ) );
		$children = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => array_keys( get_post_stati() ),
				'post_parent'      => $parent_id,
				'posts_per_page'   => -1,
				'suppress_filters' => true,
			)
		);
		return array_map(
			static fn( \WP_Post $child ): string => sprintf( '%s [%s %s]', $child->post_name, $child->post_type, $child->post_status ),
			$children
		);
	}
}
