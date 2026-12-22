<?php
/**
 * Unique heading ids (Task 2.1c fix round 1, quality I1 / spec M2).
 *
 * The section patterns carry the prototype's heading ids (`process-title`, `why-title`, `cta-title`), and the group
 * filter labels each `section` by its first heading's id (inc/groups.php ishot_theme_label_section()). A pattern used
 * twice on one page would print the same id twice, and both sections would then be named by the first heading. In
 * contentOnly mode, and through a `wp:pattern` reference, the owner cannot change the anchor.
 *
 * So each rendered `core/heading` id is unique within the request: the first use keeps its id (the prototype's, so the
 * component gate is unchanged), a repeat gets `-2`, `-3`, … (skipping any id already used). Inner blocks render before
 * their parent group, so the section label reads the de-duplicated id and stays consistent.
 *
 * Scope: ids of `core/heading` blocks (and the portfolio gallery's title, below) only, per request. The used ids
 * live in a non-persistent object-cache group, so they never outlive the request (and the test framework's cache
 * flush resets them per test). A heading rendered while core trims an excerpt (`get_the_excerpt`, whose tags are
 * stripped) reserves nothing, so a meta description built before or after the page body cannot shift the page's ids.
 *
 * @package IShot\Theme
 */

defined( 'ABSPATH' ) || exit;

/** Object-cache group and key holding the heading ids used so far in this request. */
const ISHOT_THEME_HEADING_IDS_GROUP = 'ishot-theme';
const ISHOT_THEME_HEADING_IDS_KEY   = 'heading-ids';

/**
 * `render_block_core/heading` filter: the heading's id, made unique within the request.
 *
 * @param string $content Rendered heading block.
 */
function ishot_theme_unique_heading_id( string $content ): string {
	if ( doing_filter( 'get_the_excerpt' ) ) {
		return $content;
	}
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( ! $tags->next_tag() || 1 !== preg_match( '/^H[1-6]$/', (string) $tags->get_tag() ) ) {
		return $content;
	}
	$id = $tags->get_attribute( 'id' );
	if ( ! is_string( $id ) || '' === trim( $id ) ) {
		return $content;
	}

	wp_cache_add_non_persistent_groups( array( ISHOT_THEME_HEADING_IDS_GROUP ) );
	$used = wp_cache_get( ISHOT_THEME_HEADING_IDS_KEY, ISHOT_THEME_HEADING_IDS_GROUP );
	$used = is_array( $used ) ? $used : array();

	$unique = $id;
	for ( $n = 2; isset( $used[ $unique ] ); ++$n ) {
		$unique = $id . '-' . $n;
	}
	$used[ $unique ] = true;
	wp_cache_set( ISHOT_THEME_HEADING_IDS_KEY, $used, ISHOT_THEME_HEADING_IDS_GROUP );

	if ( $unique === $id ) {
		return $content;
	}
	$tags->set_attribute( 'id', $unique );
	return $tags->get_updated_html();
}
add_filter( 'render_block_core/heading', 'ishot_theme_unique_heading_id' );

// The portfolio gallery's screen-reader title (`h2#gallery-title`, ishot-blocks ishot/project-gallery, Task 2.3a) is
// the first element of its output, so the same filter keeps it unique when the block is used twice on a page.
add_filter( 'render_block_ishot/project-gallery', 'ishot_theme_unique_heading_id' );

/** Post type => the id its post-title h1 carries, as the prototype's pages (Task 3.4b, R-3-24: Project.jsx:46). */
const ISHOT_THEME_TITLE_IDS = array(
	'ishot_project' => 'project-title',
	'post'          => 'article-title', // Task 3.5b: Article.jsx:89
);

/** Page slug => the id its post-title h1 carries (Task 3.6: ManageBooking.jsx:111). */
const ISHOT_THEME_PAGE_TITLE_IDS = array( 'manage-booking' => 'manage-title' );

/**
 * `render_block_core/post-title` filter (Task 3.4b, R-3-24): a level-1 post title of a post type in
 * ISHOT_THEME_TITLE_IDS, or of a page in ISHOT_THEME_PAGE_TITLE_IDS, gets that id (unique within the request, as any heading), so the group filter can label the
 * single template's `article` by it (ishot_theme_label_article()). Core's post-title block has no anchor in WordPress
 * 6.7, and an id set by the template would not survive the Site Editor. A title that already has an id, another level,
 * or another post type is unchanged.
 *
 * @param string               $content  Rendered post title.
 * @param array<string, mixed> $block    Parsed block.
 * @param WP_Block|null        $instance The block instance, for its `postId` context.
 */
function ishot_theme_post_title_id( string $content, array $block = array(), $instance = null ): string {
	$post_id = $instance instanceof WP_Block ? (int) ( $instance->context['postId'] ?? 0 ) : 0;
	$type    = (string) get_post_type( $post_id );
	$id      = 'page' === $type
		? ( ISHOT_THEME_PAGE_TITLE_IDS[ (string) get_post_field( 'post_name', $post_id ) ] ?? '' )
		: ( ISHOT_THEME_TITLE_IDS[ $type ] ?? '' );
	if ( $post_id <= 0 || '' === $id ) {
		return $content;
	}
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( ! $tags->next_tag() || 'H1' !== $tags->get_tag() || null !== $tags->get_attribute( 'id' ) ) {
		return $content;
	}
	$tags->set_attribute( 'id', $id );
	return ishot_theme_unique_heading_id( $tags->get_updated_html() );
}
add_filter( 'render_block_core/post-title', 'ishot_theme_post_title_id', 10, 3 );
