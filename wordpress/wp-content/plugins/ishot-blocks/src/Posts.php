<?php
namespace IShot\Blocks;

/** Reading the current post for the blocks that print a post's own content. */
final class Posts {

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
}
