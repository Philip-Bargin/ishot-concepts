<?php
/**
 * Journal templates (Task 3.5a): what the post lists print when there are too few posts, and which posts they hold.
 *
 * @package IShot\Theme
 */

defined( 'ABSPATH' ) || exit;

/** Section classes that print only with a post list inside: home.html's "All posts" (heading, filters and grid). */
const ISHOT_THEME_POST_LIST_SECTIONS = array( 'ish-posts-section' );

/**
 * `render_block_core/query` filter: a Query Loop that found no post and prints nothing else is not printed, so the
 * section around it (ishot_theme_holds_only_optional_block()) is not either.
 *
 * @param string $content Rendered query block.
 */
function ishot_theme_drop_empty_query( string $content ): string {
	return ishot_theme_prints_nothing_inside( $content ) ? '' : $content;
}
add_filter( 'render_block_core/query', 'ishot_theme_drop_empty_query' );

/**
 * Whether a rendered group is a post-list section without a post list (a journal with one post has it in the featured
 * section alone: no heading, filters or empty grid follow).
 *
 * @param string $content Rendered group.
 */
function ishot_theme_is_empty_post_list_section( string $content ): bool {
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( ! $tags->next_tag() ) {
		return false;
	}
	foreach ( ISHOT_THEME_POST_LIST_SECTIONS as $name ) {
		if ( true === $tags->has_class( $name ) ) {
			return ! $tags->next_tag( array( 'class_name' => 'wp-block-post-template' ) );
		}
	}
	return false;
}

/**
 * `query_loop_block_query_vars` filter: a loop of journal cards holds exactly the posts its count and offset ask for.
 * WordPress otherwise puts every sticky post on top of each such loop, so a sticky post would be a second featured post
 * and be repeated in the list. A loop whose sticky setting is chosen in the editor keeps it.
 *
 * @param array<string, mixed> $query Query variables.
 * @param WP_Block             $block The post-template block.
 * @return array<string, mixed>
 */
function ishot_theme_journal_query_vars( array $query, WP_Block $block ): array {
	$cards = in_array( 'ishot/post-card', array_column( $block->parsed_block['innerBlocks'] ?? array(), 'blockName' ), true );
	if ( $cards && empty( $block->context['query']['sticky'] ) ) {
		$query['ignore_sticky_posts'] = 1;
	}
	return $query;
}
add_filter( 'query_loop_block_query_vars', 'ishot_theme_journal_query_vars', 10, 2 );
