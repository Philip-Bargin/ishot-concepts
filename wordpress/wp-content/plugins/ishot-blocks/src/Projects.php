<?php
namespace IShot\Blocks;

/**
 * The published projects (Task 3.3b), the `ishot_project` posts that iShot Booking registers and its importer writes
 * from the prototype's `projects` (src/prototype/sampleContent.js at eafae59): the title, one `ishot_category` term
 * and the cover as featured image.
 *
 * The same rules as Services::published(): only published posts with a title and no password, and a project whose
 * content status is `placeholder` (imported prototype copy) only where placeholders may be shown (local and
 * development sites, Services::placeholdersShown(); D31). Empty when the post type is not registered.
 */
final class Projects {

	public const POST_TYPE = 'ishot_project';

	/**
	 * The published projects: the given ids in their order (unpublished or unknown ones left out), else every published
	 * project by `menu_order ASC, ID ASC`; then the first $limit (0 = all). The title is plain text.
	 *
	 * @param list<int> $ids       Project post ids, in display order; empty for every published project.
	 * @param int       $limit     How many to return at most; 0 for all.
	 * @param string    $post_type The post type to read (a test seam for "plugin not active").
	 * @return list<array{id: int, slug: string, title: string, cat: string, cover: int, url: string}>
	 */
	public static function published( array $ids = array(), int $limit = 0, string $post_type = self::POST_TYPE ): array {
		if ( ! post_type_exists( $post_type ) ) {
			return array();
		}
		$ids  = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => $id > 0 ) ) );
		$args = array(
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => -1, // a handful of projects; the limit applies after untitled ones are left out
			'has_password'   => false,
			'no_found_rows'  => true,
		);
		if ( array() !== $ids ) {
			$args['post__in'] = $ids;
			$args['orderby']  = 'post__in';
		} else {
			$args['orderby'] = array(
				'menu_order' => 'ASC',
				'ID'         => 'ASC',
			);
		}

		$placeholders = Services::placeholdersShown();
		$projects     = array();
		foreach ( get_posts( $args ) as $post ) {
			$title = Services::text( $post->post_title );
			if ( '' === $title ) {
				continue;
			}
			if ( ! $placeholders && Services::PLACEHOLDER === get_post_meta( $post->ID, 'content_status', true ) ) {
				continue; // prototype copy is never presented as real work outside local and development sites
			}
			$projects[] = array(
				'id'    => (int) $post->ID,
				'slug'  => (string) $post->post_name,
				'title' => $title,
				'cat'   => self::firstCategory( $post->ID ),
				'cover' => (int) get_post_thumbnail_id( $post ),
				'url'   => (string) get_permalink( $post ),
			);
		}
		return $limit > 0 ? array_slice( $projects, 0, $limit ) : $projects;
	}

	/**
	 * The previous and next published project around $post_id, wrapping around by menu_order (Project.jsx:29-30: with
	 * two projects both are the other one). Null with fewer than two published projects or when $post_id is not one.
	 *
	 * @return array{prev: array{id: int, slug: string, title: string, cat: string, cover: int, url: string}, next: array{id: int, slug: string, title: string, cat: string, cover: int, url: string}}|null
	 */
	public static function adjacent( int $post_id ): ?array {
		$projects = self::published();
		$count    = count( $projects );
		$index    = array_search( $post_id, array_column( $projects, 'id' ), true );
		if ( $count < 2 || false === $index ) {
			return null;
		}
		return array(
			'prev' => $projects[ ( $index - 1 + $count ) % $count ],
			'next' => $projects[ ( $index + 1 ) % $count ],
		);
	}

	/** The slug of the project's first category (lowest term_id), or ''. */
	private static function firstCategory( int $post_id ): string {
		$terms = get_the_terms( $post_id, Portfolio::TAXONOMY );
		if ( ! is_array( $terms ) || array() === $terms ) {
			return '';
		}
		usort( $terms, static fn( \WP_Term $a, \WP_Term $b ): int => $a->term_id <=> $b->term_id );
		return $terms[0]->slug;
	}
}
