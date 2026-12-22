<?php
/**
 * DEV ONLY. Page-state dev data for Stage 3 (R-3-20).
 *
 * @package ishot-dev
 */

namespace IShot\Dev;

use IShot\Booking\Content\Importer;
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
 * - `run` (Task 3.3b): publishes the imported projects (the importer's `project:{slug}` key) that are not published,
 *   recording each one's earlier status in PROJECT_STATUS first (a record already there is kept), so the Creative
 *   page's featured concepts and the project pages have projects to show. Task 3.5a: also creates the prototype's
 *   sample journal posts and their categories (sample-posts.json, written by scripts/export-sample-posts.mjs), marked
 *   `_ishot_dev_fixture` and placeholder, and sets every other published post to draft (record: POST_STATUS), so the
 *   journal shows the sample posts alone. A post or category already using a sample's slug is the owner's: it stays,
 *   and that post is not created.
 *   Each sample's text and photo are recorded as a hash (HASH).
 * - `remove` (Task 3.3b): puts every project carrying PROJECT_STATUS back to that status and drops the record; Task
 *   3.5a: the same for POST_STATUS, and deletes the marked posts and categories. A sample whose title, text or photo was changed since is the
 *   owner's: it is kept, unmarked and listed (review 3.5a r0, I-1), as is a marked category another post now uses.
 *
 * Every DevGuard guard must pass before anything is read for writing or written; then it prints the reason and changes
 * nothing.
 */
final class PageFixtures {

	/** The Task 1.4 shell marker (IShot\Booking\Dev\PageShellFixtures::MARKER). */
	public const SHELL_MARKER = '_ishot_dev_shell';

	/** The positional modes this class accepts. */
	public const MODES = array( 'retire-shells', 'run', 'remove' );

	/** Task 3.3b: a project's status before `run` published it; `remove` restores it. */
	public const PROJECT_STATUS = '_ishot_dev_page_fixture_project_status';

	/** Task 3.5a: an unrelated post's status before `run` set it to draft; `remove` restores it. */
	public const POST_STATUS = '_ishot_dev_page_fixture_post_status';

	/** The marker of every dev fixture (ComponentFixtures::MARKER), on the sample posts and their categories. */
	public const MARKER = '_ishot_dev_fixture';

	/** Hash of a sample post as `run` created it; `remove` deletes the post only while it still matches. */
	private const HASH = '_ishot_dev_fixture_hash';

	/** iShot Booking's project post type (ContentTypes::PROJECT). */
	private const PROJECT = 'ishot_project';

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
	 * The only entry point for `run`. It reads the guard inputs itself; callers cannot supply them.
	 *
	 * @return array{ok: bool, reason: string, published: list<string>, posts: list<string>, parked: list<string>}
	 */
	public static function run(): array {
		return self::executeRun( wp_get_environment_type(), defined( 'ISHOT_DEV_FIXTURES' ) ? constant( 'ISHOT_DEV_FIXTURES' ) : null, home_url() );
	}

	/**
	 * The only entry point for `remove`. It reads the guard inputs itself; callers cannot supply them.
	 *
	 * @return array{ok: bool, reason: string, restored: list<string>, deleted: list<string>, kept: list<string>, unparked: list<string>}
	 */
	public static function remove(): array {
		return self::executeRemove( wp_get_environment_type(), defined( 'ISHOT_DEV_FIXTURES' ) ? constant( 'ISHOT_DEV_FIXTURES' ) : null, home_url() );
	}

	/**
	 * Private on purpose: the guard values must come from run(). Tests reach it by reflection.
	 *
	 * @param string $environment_type wp_get_environment_type().
	 * @param mixed  $opt_in           The value of ISHOT_DEV_FIXTURES, or null when undefined.
	 * @param string $home_url         home_url().
	 * @return array{ok: bool, reason: string, published: list<string>, posts: list<string>, parked: list<string>}
	 */
	private static function executeRun( string $environment_type, mixed $opt_in, string $home_url ): array {
		$result = array(
			'ok'        => false,
			'reason'    => DevGuard::blocked( $environment_type, $opt_in, $home_url ),
			'published' => array(),
			'posts'     => array(),
			'parked'    => array(),
		);
		if ( '' !== $result['reason'] ) {
			return $result;
		}
		$result['ok'] = true;
		foreach ( self::importedProjects() as $post ) {
			if ( in_array( $post->post_status, array( 'publish', 'trash' ), true ) ) {
				continue;
			}
			if ( '' === (string) get_post_meta( $post->ID, self::PROJECT_STATUS, true ) ) {
				update_post_meta( $post->ID, self::PROJECT_STATUS, $post->post_status );
			}
			wp_update_post(
				array(
					'ID'          => $post->ID,
					'post_status' => 'publish',
				)
			);
			if ( 'publish' === get_post_status( $post->ID ) ) {
				$result['published'][] = self::keySlug( $post );
			} else {
				// The placeholder publish guard put it back (a site that refuses placeholders): nothing to restore.
				delete_post_meta( $post->ID, self::PROJECT_STATUS );
			}
		}
		$result['parked'] = self::parkOtherPosts();
		$result['posts']  = self::createSamplePosts();
		return $result;
	}

	/**
	 * Private on purpose: the guard values must come from remove(). Tests reach it by reflection.
	 *
	 * @param string $environment_type wp_get_environment_type().
	 * @param mixed  $opt_in           The value of ISHOT_DEV_FIXTURES, or null when undefined.
	 * @param string $home_url         home_url().
	 * @return array{ok: bool, reason: string, restored: list<string>, deleted: list<string>, kept: list<string>, unparked: list<string>}
	 */
	private static function executeRemove( string $environment_type, mixed $opt_in, string $home_url ): array {
		$result = array(
			'ok'       => false,
			'reason'   => DevGuard::blocked( $environment_type, $opt_in, $home_url ),
			'restored' => array(),
			'deleted'  => array(),
			'kept'     => array(),
			'unparked' => array(),
		);
		if ( '' !== $result['reason'] ) {
			return $result;
		}
		$result['ok'] = true;
		$projects     = get_posts(
			array(
				'post_type'        => self::PROJECT,
				'post_status'      => array_keys( get_post_stati() ),
				'posts_per_page'   => -1,
				'orderby'          => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'meta_key'         => self::PROJECT_STATUS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- dev-only script: the handful of projects `run` published.
				'suppress_filters' => true,
			)
		);
		foreach ( $projects as $post ) {
			$status = (string) get_post_meta( $post->ID, self::PROJECT_STATUS, true );
			if ( in_array( $status, array_keys( get_post_stati() ), true ) && $status !== $post->post_status ) {
				wp_update_post(
					array(
						'ID'          => $post->ID,
						'post_status' => $status,
					)
				);
			}
			delete_post_meta( $post->ID, self::PROJECT_STATUS );
			$result['restored'][] = self::keySlug( $post );
		}
		list( $result['deleted'], $result['kept'] ) = self::deleteSamplePosts();
		$result['unparked']                         = self::unparkPosts();
		return $result;
	}

	/**
	 * Posts (type `post`), any status, by ID, carrying a meta key when one is given.
	 *
	 * @param string $status   A status, or 'any-status' for every one (trash included).
	 * @param string $meta_key Only posts with this meta; '' for all.
	 * @return list<\WP_Post>
	 */
	private static function posts( string $status = 'any-status', string $meta_key = '' ): array {
		$args = array(
			'post_type'        => 'post',
			'post_status'      => 'any-status' === $status ? array_keys( get_post_stati() ) : $status,
			'posts_per_page'   => -1,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
		);
		if ( '' !== $meta_key ) {
			$args['meta_key'] = $meta_key; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- dev-only script: a handful of marked posts.
		}
		return array_values( get_posts( $args ) );
	}

	/**
	 * Changes only a post's status: its dates, modified time and everything else stay (wp_update_post would change them).
	 */
	private static function setStatus( \WP_Post $post, string $status ): void {
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_status' => $status ), array( 'ID' => $post->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- dev-only script; the cache is cleaned next.
		clean_post_cache( $post->ID );
		// The category counts only: wp_transition_post_status() would publish the post anew (pingbacks, publish hooks).
		_update_term_count_on_transition_post_status( $status, $post->post_status, $post );
	}

	/** @return list<string> Slugs of the published posts that are not samples, now draft with their status recorded. */
	private static function parkOtherPosts(): array {
		$parked = array();
		foreach ( self::posts( 'publish' ) as $post ) {
			if ( '' !== (string) get_post_meta( $post->ID, self::MARKER, true ) ) {
				continue;
			}
			update_post_meta( $post->ID, self::POST_STATUS, 'publish' );
			self::setStatus( $post, 'draft' );
			$parked[] = $post->post_name;
		}
		return $parked;
	}

	/** @return list<string> Slugs of the posts put back to their recorded status. */
	private static function unparkPosts(): array {
		$unparked = array();
		foreach ( self::posts( 'any-status', self::POST_STATUS ) as $post ) {
			$status = (string) get_post_meta( $post->ID, self::POST_STATUS, true );
			if ( 'draft' === $post->post_status && in_array( $status, array_keys( get_post_stati() ), true ) ) {
				self::setStatus( $post, $status );
				$unparked[] = $post->post_name;
			}
			delete_post_meta( $post->ID, self::POST_STATUS ); // last, so an interrupted remove can be run again
		}
		return $unparked;
	}

	/** @return list<string> Slugs of the sample posts created. */
	private static function createSamplePosts(): array {
		$data = json_decode( (string) file_get_contents( __DIR__ . '/sample-posts.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local data file.
		if ( ! is_array( $data ) || ! isset( $data['categories'], $data['posts'] ) ) {
			return array();
		}
		$used = array_map( static fn( \WP_Post $p ): string => $p->post_name, self::posts() );
		$new  = array_values( array_filter( $data['posts'], static fn( array $p ): bool => ! in_array( $p['slug'], $used, true ) ) );
		if ( array() === $new ) {
			return array();
		}
		$terms = array();
		foreach ( $data['categories'] as $name ) {
			$term = get_term_by( 'slug', sanitize_title( $name ), 'category' );
			if ( ! $term instanceof \WP_Term ) {
				$made = wp_insert_term( $name, 'category' );
				if ( is_wp_error( $made ) ) {
					continue;
				}
				add_term_meta( $made['term_id'], self::MARKER, 1 );
				$terms[ $name ] = (int) $made['term_id'];
			} else {
				$terms[ $name ] = $term->term_id;
			}
		}
		$created = array();
		foreach ( $new as $sample ) {
			$id = wp_insert_post(
				wp_slash(
					array(
						'post_type'     => 'post',
						'post_status'   => 'publish',
						'post_name'     => $sample['slug'],
						'post_title'    => $sample['title'],
						'post_excerpt'  => $sample['excerpt'],
						'post_content'  => self::blocks( $sample['body'] ),
						'post_date'     => $sample['date'] . ' 09:00:00',
						'post_category' => isset( $terms[ $sample['category'] ] ) ? array( $terms[ $sample['category'] ] ) : array(),
						'meta_input'    => array(
							self::MARKER     => 1,
							'content_status' => 'placeholder',
						),
					)
				)
			);
			if ( ! is_int( $id ) || $id <= 0 ) {
				continue;
			}
			$photo = self::photo( (string) $sample['photo'] );
			if ( $photo > 0 ) {
				set_post_thumbnail( $id, $photo );
			}
			update_post_meta( $id, self::HASH, self::hash( $id ) );
			$created[] = $sample['slug'];
		}
		return $created;
	}

	/** A post's title, excerpt, content and photo, as saved. */
	private static function hash( int $id ): string {
		$post = get_post( $id );
		return $post instanceof \WP_Post ? md5( (string) wp_json_encode( array( $post->post_title, $post->post_excerpt, $post->post_content, (int) get_post_thumbnail_id( $id ) ) ) ) : '';
	}

	/**
	 * Deletes the marked posts that are still as `run` created them, then the marked categories no post uses. A changed one
	 * is kept without its marker; it stays placeholder, so it is labelled and never listed on a live site.
	 *
	 * @return array{list<string>, list<string>} Slugs deleted, slugs kept.
	 */
	private static function deleteSamplePosts(): array {
		$deleted = array();
		$kept    = array();
		foreach ( self::posts( 'any-status', self::MARKER ) as $post ) {
			if ( self::hash( $post->ID ) !== get_post_meta( $post->ID, self::HASH, true ) ) {
				delete_post_meta( $post->ID, self::MARKER );
				delete_post_meta( $post->ID, self::HASH );
				$kept[] = $post->post_name;
				continue;
			}
			if ( false !== wp_delete_post( $post->ID, true ) ) {
				$deleted[] = $post->post_name;
			}
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'meta_key'   => self::MARKER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- dev-only script: two marked categories.
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$objects = get_objects_in_term( $term->term_id, 'category' );
			if ( array() === $objects ) {
				wp_delete_term( $term->term_id, 'category' );
			} else {
				delete_term_meta( $term->term_id, self::MARKER );
			}
		}
		return array( $deleted, $kept );
	}

	/**
	 * A sample body as core blocks: `p`, `h` (h2), `quote`, `list`.
	 *
	 * @param list<array<string, mixed>> $body The prototype's body parts.
	 */
	private static function blocks( array $body ): string {
		$out = array();
		foreach ( $body as $part ) {
			if ( isset( $part['h'] ) ) {
				$out[] = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . self::text( $part['h'] ) . "</h2>\n<!-- /wp:heading -->";
			} elseif ( isset( $part['quote'] ) ) {
				$out[] = "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\"><!-- wp:paragraph -->\n<p>" . self::text( $part['quote'] ) . "</p>\n<!-- /wp:paragraph --></blockquote>\n<!-- /wp:quote -->";
			} elseif ( isset( $part['list'] ) ) {
				$items = array_map( static fn( string $item ): string => "<!-- wp:list-item -->\n<li>" . self::text( $item ) . "</li>\n<!-- /wp:list-item -->", $part['list'] );
				$out[] = "<!-- wp:list -->\n<ul class=\"wp-block-list\">" . implode( "\n\n", $items ) . "</ul>\n<!-- /wp:list -->";
			} elseif ( isset( $part['p'] ) ) {
				$out[] = "<!-- wp:paragraph -->\n<p>" . self::text( $part['p'] ) . "</p>\n<!-- /wp:paragraph -->";
			}
		}
		return implode( "\n\n", $out );
	}

	/** Text as the editor saves it: only &, < and > encoded. */
	private static function text( string $text ): string {
		return htmlspecialchars( $text, ENT_NOQUOTES );
	}

	/** The attachment the importer wrote for a prototype photo key, or 0. */
	private static function photo( string $key ): int {
		$ids = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'any',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'meta_key'         => Importer::KEY_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- dev-only script.
				'meta_value'       => 'photo:' . $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- dev-only script.
				'suppress_filters' => true,
			)
		);
		return (int) ( $ids[0] ?? 0 );
	}

	/** The project's import key without `project:` (a pending post may have no post_name yet), else its id. */
	private static function keySlug( \WP_Post $post ): string {
		$key = (string) get_post_meta( $post->ID, Importer::KEY_META, true );
		return 0 === strpos( $key, 'project:' ) ? substr( $key, strlen( 'project:' ) ) : (string) $post->ID;
	}

	/**
	 * The projects the prototype importer wrote (key `project:{slug}`), any status, by menu order.
	 *
	 * @return list<\WP_Post>
	 */
	private static function importedProjects(): array {
		$posts = get_posts(
			array(
				'post_type'        => self::PROJECT,
				'post_status'      => array_keys( get_post_stati() ),
				'posts_per_page'   => -1,
				'orderby'          => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'meta_key'         => Importer::KEY_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- dev-only script: the imported projects, a handful.
				'suppress_filters' => true,
			)
		);
		return array_values( array_filter( $posts, static fn( \WP_Post $p ): bool => 0 === strpos( (string) get_post_meta( $p->ID, Importer::KEY_META, true ), 'project:' ) ) );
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
