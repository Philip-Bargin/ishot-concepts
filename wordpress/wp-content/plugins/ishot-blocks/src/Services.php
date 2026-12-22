<?php
namespace IShot\Blocks;

/**
 * The published services (Task 2.4a), the `ishot_service` posts that iShot Booking registers and its importer writes
 * from the prototype's `services` (src/data.js at eafae59): the title, the content (the prototype's `long`), the
 * `short_title`, `tag` and `icon` meta, one `ishot_category` term and the photo as featured image.
 *
 * Only published posts are read, and a service whose content status is `placeholder` (imported prototype copy) is left
 * out unless the site may publish placeholders: local and development sites, as iShot Booking decides
 * (ContentTypes::placeholderPublishAllowedOn and its `ishot_booking_allow_placeholder_publish` filter). The booking
 * plugin's guard acts only when a post is saved, so this read-time check stops a placeholder published elsewhere (a
 * migrated dev database, for example) from being presented as a real offering (D31; R-2-14 superseded 2026-12-16).
 * Prices, deposits and inclusions are never read: the blocks print none (R-2-15).
 * Everything is empty when the post type is not registered (the booking plugin is not active).
 */
final class Services {

	public const POST_TYPE = 'ishot_service';

	/** iShot Booking's placeholder content status (Fields::PLACEHOLDER). */
	public const PLACEHOLDER = 'placeholder';

	/** iShot Booking's class holding the placeholder rule (ContentTypes::placeholderPublishAllowedOn). */
	private const RULES = 'IShot\\Booking\\Content\\ContentTypes';

	/**
	 * The published services: the given ids in their order (unpublished or unknown ones left out), else every published
	 * service by `menu_order ASC, ID ASC`; then the first $limit (0 = all). Text fields are plain text. A service whose
	 * title is empty, or that is password-protected, is left out (no copy is invented for it, and protected text stays
	 * hidden; see docs/outstanding-acceptance.md D30). Query filters are suppressed (get_posts' default), as in Portfolio.
	 *
	 * @param list<int> $ids       Service post ids, in display order; empty for every published service.
	 * @param int       $limit     How many to return at most; 0 for all.
	 * @param string    $post_type The post type to read (a test seam for "plugin not active").
	 * @return list<array{id: int, slug: string, title: string, short: string, tag: string, cat: string, icon: string, thumb: int, long: string}>
	 */
	public static function published( array $ids = array(), int $limit = 0, string $post_type = self::POST_TYPE ): array {
		if ( ! post_type_exists( $post_type ) ) {
			return array();
		}
		$ids  = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => $id > 0 ) ) );
		$args = array(
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => -1, // a handful of services; the limit applies after untitled ones are left out
			'has_password'   => false, // a password-protected service's text is meant to stay hidden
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

		$placeholders = self::placeholdersShown();
		$services     = array();
		foreach ( get_posts( $args ) as $post ) {
			$title = self::text( $post->post_title );
			if ( '' === $title ) {
				continue; // nothing honest to show: no name for the tile, the heading or the article's label
			}
			if ( ! $placeholders && self::PLACEHOLDER === get_post_meta( $post->ID, 'content_status', true ) ) {
				continue; // prototype copy is never presented as a real offering outside local and development sites
			}
			$services[] = array(
				'id'    => (int) $post->ID,
				'slug'  => (string) $post->post_name,
				'title' => $title,
				'short' => self::text( (string) get_post_meta( $post->ID, 'short_title', true ) ),
				'tag'   => self::text( (string) get_post_meta( $post->ID, 'tag', true ) ),
				'cat'   => self::firstCategory( $post->ID ),
				'icon'  => (string) get_post_meta( $post->ID, 'icon', true ),
				'thumb' => (int) get_post_thumbnail_id( $post ),
				'long'  => self::text( $post->post_content ),
			);
		}
		return $limit > 0 ? array_slice( $services, 0, $limit ) : $services;
	}

	/**
	 * Whether a site of this environment type may show placeholder content: iShot Booking's own rule (local and
	 * development only). False when that rule is not available (the booking plugin is missing or older).
	 *
	 * @param string $environment wp_get_environment_type().
	 * @param string $rules_class The class holding the rule (a test seam for "rule missing").
	 */
	public static function placeholdersAllowedOn( string $environment, string $rules_class = self::RULES ): bool {
		$rule = array( $rules_class, 'placeholderPublishAllowedOn' );
		return class_exists( $rules_class ) && is_callable( $rule ) && true === call_user_func( $rule, $environment );
	}

	/**
	 * Whether this site shows placeholder services: placeholdersAllowedOn() for its environment type, through the same
	 * filter iShot Booking's publish guard applies, so the two always agree. False, unfiltered, when the rule is missing.
	 *
	 * @param string $rules_class The class holding the rule (a test seam for "rule missing").
	 */
	public static function placeholdersShown( string $rules_class = self::RULES ): bool {
		if ( ! class_exists( $rules_class ) || ! is_callable( array( $rules_class, 'placeholderPublishAllowedOn' ) ) ) {
			return false;
		}
		return (bool) apply_filters( 'ishot_booking_allow_placeholder_publish', self::placeholdersAllowedOn( wp_get_environment_type(), $rules_class ) );
	}

	/** The slug of the service's first category (lowest term_id), or ''. */
	private static function firstCategory( int $post_id ): string {
		$terms = get_the_terms( $post_id, Portfolio::TAXONOMY );
		if ( ! is_array( $terms ) || array() === $terms ) {
			return '';
		}
		usort( $terms, static fn( \WP_Term $a, \WP_Term $b ): int => $a->term_id <=> $b->term_id );
		return $terms[0]->slug;
	}

	/**
	 * Plain text: tags and block comments removed, entities decoded, runs of white space made one space. A content of
	 * several paragraphs becomes one line of text (the prototype's `long` is one paragraph). A line break or a block
	 * element separates words even with no white space around it (review 3.4b r0, m-1).
	 */
	public static function text( string $value ): string {
		$value = (string) preg_replace( '#</?(?:br|p|div|h[1-6]|ul|ol|li|blockquote|figure|figcaption|table|tr|td|th|section|hr|pre)\b#i', ' $0', $value );
		$value = html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $value ) );
	}
}
