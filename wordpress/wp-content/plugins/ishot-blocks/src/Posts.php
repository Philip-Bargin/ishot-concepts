<?php
namespace IShot\Blocks;

/** Reading a post for the blocks that print a post's own content (Tasks 3.4b, 3.5a). */
final class Posts {

	/** Words read in a minute (R-3-10). */
	private const WORDS_PER_MINUTE = 200;

	/**
	 * The post with this id, as the page is showing it. In a preview WordPress puts the autosave's title, content and
	 * excerpt on the queried post object only (core `_set_preview()`), so the global post is used when it is that post;
	 * get_post( $id ) would give the saved text (review 3.4b r0, I-2).
	 */
	public static function current( int $post_id ): ?\WP_Post {
		if ( $post_id <= 0 ) {
			return null;
		}
		$global = $GLOBALS['post'] ?? null;
		$post   = $global instanceof \WP_Post && $post_id === $global->ID ? $global : get_post( $post_id );
		return $post instanceof \WP_Post ? $post : null;
	}

	/**
	 * `pre_get_posts` action (review 3.5a r0, I-2; D31 (a) for journal posts): on the site itself, every list of posts
	 * (the journal, its archives, Query Loops, search, feeds, sitemaps) leaves out a post still marked placeholder, unless
	 * placeholders may be shown (Services::placeholdersShown()). iShot Booking's publish guard does not cover posts. The
	 * post's own address, other post types, the admin, the REST API, WP-CLI (the go-live checks) and cron are unchanged.
	 */
	public static function hidePlaceholders( \WP_Query $query ): void {
		if ( is_admin() || wp_doing_cron() || wp_is_serving_rest_request() || ( defined( 'WP_CLI' ) && WP_CLI ) || $query->is_singular() ) {
			return;
		}
		$types = array_filter( (array) $query->get( 'post_type' ) );
		if ( ( array() !== $types && array() === array_intersect( array( 'post', 'any' ), $types ) ) || Services::placeholdersShown() ) {
			return;
		}
		$hidden = self::placeholderIds();
		if ( array() === $hidden ) {
			return;
		}
		$chosen = array_map( 'intval', array_filter( (array) $query->get( 'post__in' ) ) );
		if ( array() !== $chosen ) { // WordPress ignores post__not_in then
			$left = array_values( array_diff( $chosen, $hidden ) );
			$query->set( 'post__in', array() === $left ? array( 0 ) : $left );
			return;
		}
		$query->set( 'post__not_in', array_merge( array_map( 'intval', array_filter( (array) $query->get( 'post__not_in' ) ) ), $hidden ) );
	}

	/**
	 * The ids of the journal posts marked placeholder (none on a finished site). One small query, cached until a post or
	 * its meta changes, instead of a join on the meta table in every list (review 3.5b r0, m-3).
	 *
	 * @return list<int>
	 */
	private static function placeholderIds(): array {
		global $wpdb;
		$key = 'ishot_placeholder_posts:' . wp_cache_get_last_changed( 'posts' );
		$ids = wp_cache_get( $key, 'ishot-blocks' );
		if ( ! is_array( $ids ) ) {
			$ids = array_map(
				'intval',
				$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- WP_Query would call this from its own pre_get_posts; cached here.
					$wpdb->prepare(
						"SELECT p.ID FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = 'content_status' AND m.meta_value = %s AND p.post_type = 'post'",
						Services::PLACEHOLDER
					)
				)
			);
			wp_cache_set( $key, $ids, 'ishot-blocks', HOUR_IN_SECONDS );
		}
		return array_values( $ids );
	}

	/** Minutes to read the content (R-3-10): its words without tags and block comments, 200 a minute, at least 1. */
	public static function readMinutes( int $post_id ): int {
		$post = self::current( $post_id );
		if ( null === $post ) {
			return 1;
		}
		$words = preg_split( '/\s+/u', Services::text( strip_shortcodes( $post->post_content ) ), -1, PREG_SPLIT_NO_EMPTY );
		return max( 1, (int) ceil( ( is_array( $words ) ? count( $words ) : 0 ) / self::WORDS_PER_MINUTE ) );
	}

	/** "{N} min read". */
	public static function readTime( int $post_id ): string {
		/* translators: %d: minutes. */
		return sprintf( __( '%d min read', 'ishot-blocks' ), self::readMinutes( $post_id ) );
	}

	/** The title as plain text; WordPress's "(no title)" for an untitled post, so a link to it always has a name. */
	public static function title( \WP_Post $post ): string {
		$title = Services::text( $post->post_title );
		return '' === $title ? __( '(no title)', 'ishot-blocks' ) : $title;
	}

	/** The post's excerpt as plain text, else the start of its content as core makes it; '' behind a password. */
	public static function excerpt( \WP_Post $post ): string {
		return post_password_required( $post ) ? '' : Services::text( get_the_excerpt( $post ) );
	}

	/** The date as the prototype's formatPostDate ("2 Nov 2026"), with a class when one is given. */
	public static function date( \WP_Post $post, string $css_class = '' ): string {
		return '<time' . ( '' === $css_class ? '' : ' class="' . esc_attr( $css_class ) . '"' ) . ' datetime="' . esc_attr( (string) get_the_date( 'Y-m-d', $post ) ) . '">' . esc_html( (string) get_the_date( 'j M Y', $post ) ) . '</time>';
	}

	/** The name of the post's first term (lowest term_id) as plain text, or ''. */
	public static function firstTermName( int $post_id, string $taxonomy ): string {
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! is_array( $terms ) || array() === $terms ) {
			return '';
		}
		usort( $terms, static fn( \WP_Term $a, \WP_Term $b ): int => $a->term_id <=> $b->term_id );
		return Services::text( $terms[0]->name );
	}
}
