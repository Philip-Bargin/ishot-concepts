<?php
/**
 * Journal templates (Tasks 3.5a, 3.5b): what the post lists print when there are too few posts, and which posts they hold.
 *
 * @package IShot\Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * Section classes that print only with a post list inside: home.html's "All posts" (heading, filters and grid) and
 * single-post.html's "Related posts" (Task 3.5b).
 */
const ISHOT_THEME_POST_LIST_SECTIONS = array( 'ish-posts-section', 'ish-related-section' );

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
 * Whether a parsed block holds a block of this name, at any depth.
 *
 * @param array<string, mixed> $block Parsed block.
 * @param string               $name  Block name.
 */
function ishot_theme_parsed_block_holds( array $block, string $name ): bool {
	foreach ( is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array() as $inner ) {
		if ( ( $inner['blockName'] ?? null ) === $name || ishot_theme_parsed_block_holds( $inner, $name ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a group is a post-list section whose Query Loop printed no list (a journal with one post has it in the
 * featured section alone: no heading, filters or empty grid follow). A section whose loop was replaced by another block
 * in the Site Editor prints as edited.
 *
 * @param string               $content Rendered group.
 * @param array<string, mixed> $block   Parsed block.
 */
function ishot_theme_is_empty_post_list_section( string $content, array $block ): bool {
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( ! $tags->next_tag() ) {
		return false;
	}
	foreach ( ISHOT_THEME_POST_LIST_SECTIONS as $name ) {
		if ( true === $tags->has_class( $name ) ) {
			return ishot_theme_parsed_block_holds( $block, 'core/query' ) && ! $tags->next_tag( array( 'class_name' => 'wp-block-post-template' ) );
		}
	}
	return false;
}

/**
 * Whether a parsed block holds the newsletter shell (`ishot/form-shell`, variant `newsletter`), at any depth.
 *
 * @param array<string, mixed> $block Parsed block.
 */
function ishot_theme_holds_newsletter_shell( array $block ): bool {
	foreach ( is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array() as $inner ) {
		if ( 'ishot/form-shell' === ( $inner['blockName'] ?? null ) && 'newsletter' === ( $inner['attrs']['variant'] ?? '' ) ) {
			return true;
		}
		if ( ishot_theme_holds_newsletter_shell( $inner ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a parsed block holds anything, at any depth, besides the newsletter section's own blocks: groups, columns, one
 * heading, one eyebrow (the first of each) and the shell. An empty text, a spacer and a separator say nothing without it.
 *
 * @param array<string, mixed> $block Parsed block.
 * @param array<string, true>  $own   Which of the section's own texts were met; for the recursion.
 */
function ishot_theme_holds_more_than_newsletter( array $block, array &$own = array() ): bool {
	foreach ( is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array() as $inner ) {
		$name = $inner['blockName'] ?? null;
		if ( in_array( $name, array( 'core/group', 'core/columns', 'core/column' ), true ) ) {
			if ( ishot_theme_holds_more_than_newsletter( $inner, $own ) ) {
				return true;
			}
			continue;
		}
		if ( in_array( $name, array( 'core/spacer', 'core/separator' ), true ) || ( 'ishot/form-shell' === $name && 'newsletter' === ( $inner['attrs']['variant'] ?? '' ) ) ) {
			continue;
		}
		$is_eyebrow = in_array( 'fo-eyebrow', explode( ' ', (string) ( $inner['attrs']['className'] ?? '' ) ), true );
		$html       = (string) ( $inner['innerHTML'] ?? '' );
		if ( in_array( $name, array( 'core/paragraph', 'core/heading' ), true ) && '' === trim( wp_strip_all_tags( $html ) ) && 1 !== preg_match( '/<(?:img|svg|video|audio|iframe|object|embed)\b/i', $html ) ) {
			continue;
		}
		$part = 'core/heading' === $name ? 'heading' : ( 'core/paragraph' === $name && $is_eyebrow ? 'eyebrow' : '' );
		if ( '' !== $part && ! isset( $own[ $part ] ) ) {
			$own[ $part ] = true;
			continue;
		}
		return true;
	}
	return false;
}

/**
 * Whether a section is the newsletter shell's on a live site (Q-7, owner decision 2026-12-23): the form sends and stores
 * nothing, so visitors are not offered it. "Live" is the rule for placeholder content (`Services::placeholdersShown()`:
 * local and development sites show it). A section whose shell was replaced by a real sign-up form prints everywhere, and
 * so does one to which staff added something of their own: the shell itself prints nothing on a live site.
 *
 * @param array<string, mixed> $block Parsed block.
 */
function ishot_theme_is_unready_newsletter_section( array $block ): bool {
	return ishot_theme_holds_newsletter_shell( $block )
		&& ! ishot_theme_holds_more_than_newsletter( $block )
		&& ! ( class_exists( '\IShot\Blocks\Services' ) && \IShot\Blocks\Services::placeholdersShown() );
}

/**
 * `query_loop_block_query_vars` filter: a loop of journal cards holds exactly the posts its count and offset ask for.
 * WordPress otherwise puts every sticky post on top of each such loop, so a sticky post would be a second featured post
 * and be repeated in the list. The editor's sticky settings "Exclude" and "Only" keep working; "Include" is the default
 * ('') and is what this turns off.
 *
 * @param array<string, mixed> $query Query variables.
 * @param WP_Block             $block The post-template block.
 * @return array<string, mixed>
 */
function ishot_theme_journal_query_vars( array $query, WP_Block $block ): array {
	if ( empty( $block->context['query']['sticky'] ) && ishot_theme_parsed_block_holds( $block->parsed_block, 'ishot/post-card' ) ) {
		$query['ignore_sticky_posts'] = 1;
	}
	return $query;
}
add_filter( 'query_loop_block_query_vars', 'ishot_theme_journal_query_vars', 10, 2 );

/**
 * `query_loop_block_query_vars` filter (Task 3.5b, R-3-15): a post list with the class `ish-related` leaves out the post
 * being read (Article.jsx:80). The class is on the post-template: WordPress gives this filter that block, not the query.
 *
 * @param array<string, mixed> $query Query variables.
 * @param WP_Block             $block The post-template block.
 * @return array<string, mixed>
 */
function ishot_theme_related_query_vars( array $query, WP_Block $block ): array {
	$classes = $block->parsed_block['attrs']['className'] ?? '';
	if ( is_singular() && is_string( $classes ) && in_array( 'ish-related', explode( ' ', $classes ), true ) ) {
		$query['post__not_in'] = array_merge( (array) ( $query['post__not_in'] ?? array() ), array( get_queried_object_id() ) );
	}
	return $query;
}
add_filter( 'query_loop_block_query_vars', 'ishot_theme_related_query_vars', 10, 2 );
