<?php
/**
 * Template support: the document title separator and the optional paragraphs of the page-title and section patterns.
 *
 * @package IShot\Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * The prototype's titles are "{Title} · iShot Concept" (src/lib/hooks.js usePageTitle), so the
 * separator is a middle dot (ruling R-1.4-3).
 */
function ishot_theme_document_title_separator(): string {
	return '·';
}
add_filter( 'document_title_separator', 'ishot_theme_document_title_separator' );

/**
 * `document_title_parts` filter (Task 3.4a): a portfolio category archive is titled "{category} · Portfolio · iShot
 * Concept", as the prototype's `usePageTitle(`${categoryLabel(active)} · Portfolio`)` (src/pages/Portfolio.jsx:17 at
 * eafae59). Core already gives "{category} · iShot Concept"; this adds the page's name with the same separator. Any
 * other request is left alone.
 *
 * @param array<string, string> $parts The title parts (`title`, `page`, `tagline`, `site`).
 * @return array<string, string>
 */
function ishot_theme_portfolio_category_title( array $parts ): array {
	if ( ! is_tax( 'ishot_category' ) || ! isset( $parts['title'] ) || '' === $parts['title'] ) {
		return $parts;
	}
	/** This filter is documented in wp-includes/general-template.php. */
	$separator      = apply_filters( 'document_title_separator', '-' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own hook, read as wp_get_document_title() reads it.
	$parts['title'] = sprintf( '%1$s %2$s %3$s', $parts['title'], $separator, __( 'Portfolio', 'ishot-concept' ) );
	return $parts;
}
add_filter( 'document_title_parts', 'ishot_theme_portfolio_category_title' );

/**
 * `frontpage_template_hierarchy` filter (R-3-23): front-page.html is the static home page, so it serves only when the
 * site shows a page on the front. A site showing its posts on the front gets home.html (index.html until a home
 * template exists).
 *
 * @param list<string> $templates Candidate templates.
 * @return list<string>
 */
function ishot_theme_frontpage_template_hierarchy( array $templates ): array {
	return 'page' === get_option( 'show_on_front' ) ? $templates : array();
}
add_filter( 'frontpage_template_hierarchy', 'ishot_theme_frontpage_template_hierarchy' );

/** Key under which ishot_theme_note_paragraph_parent() records a paragraph's parent classes in its parsed block. */
const ISHOT_THEME_PARENT_CLASSES = 'ishotParentClasses';

/**
 * `render_block_data` filter: records the parent block's classes on a paragraph's parsed block, so the paragraph filter
 * below can tell a CTA band's lead (`.fo-cta > p.lead`) or an action's link paragraph (`.ish-actions > p`,
 * `.fo-heading__row > p`) from
 * the same paragraph elsewhere. Only paragraphs are touched; nothing is printed.
 *
 * @param array<string, mixed> $parsed_block The block being rendered.
 * @param array<string, mixed> $source_block The unfiltered block.
 * @param WP_Block|null        $parent_block The parent block, when the paragraph is an inner block.
 * @return array<string, mixed>
 */
function ishot_theme_note_paragraph_parent( array $parsed_block, array $source_block, ?WP_Block $parent_block = null ): array {
	unset( $source_block );
	if ( 'core/paragraph' !== ( $parsed_block['blockName'] ?? null ) || null === $parent_block ) {
		return $parsed_block;
	}
	$parsed_block[ ISHOT_THEME_PARENT_CLASSES ] = (string) ( $parent_block->parsed_block['attrs']['className'] ?? '' );
	return $parsed_block;
}
add_filter( 'render_block_data', 'ishot_theme_note_paragraph_parent', 10, 3 );

/**
 * `render_block_core/paragraph` filter: an optional paragraph with no text is not printed, as the prototype prints
 * none (`{lead && …}`, `{text && …}`). Left empty, it would leave an empty grid or flex item. Optional paragraphs:
 * - a title block's eyebrow (`.fo-eyebrow`) or lead (`.lead.fo-muted.ish-measure`): the page-title pattern;
 * - a section heading's lead (`.body-lg.fo-muted.ish-measure`): the section-heading pattern;
 * - a CTA band's lead (`p.lead` directly in `.fo-cta`): the cta-band pattern (CtaBand `text=""`, the About band);
 * - a class-less link paragraph directly in `.fo-heading__row` (the section-heading pattern's optional action) or in
 *   `.ish-actions` (an action row of links, as recent work's).
 * Any other paragraph is returned unchanged.
 *
 * @param string               $content Rendered paragraph.
 * @param array<string, mixed> $block   Parsed block.
 */
function ishot_theme_render_title_paragraph( string $content, array $block ): string {
	if ( '' !== trim( wp_strip_all_tags( $content ) ) ) {
		return $content;
	}
	$classes  = static function ( mixed $value ): array {
		$list = preg_split( '/\s+/', is_string( $value ) ? $value : '', -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $list ) ? $list : array();
	};
	$class    = $classes( $block['attrs']['className'] ?? '' );
	$parent   = $classes( $block[ ISHOT_THEME_PARENT_CLASSES ] ?? '' );
	$has_all  = static fn( array $want ): bool => array() === array_diff( $want, $class );
	$optional = in_array( 'fo-eyebrow', $class, true )
		|| $has_all( array( 'lead', 'fo-muted', 'ish-measure' ) )
		|| $has_all( array( 'body-lg', 'fo-muted', 'ish-measure' ) )
		|| ( in_array( 'lead', $class, true ) && in_array( 'fo-cta', $parent, true ) )
		|| ( array() === $class && ( in_array( 'ish-actions', $parent, true ) || in_array( 'fo-heading__row', $parent, true ) ) );
	return $optional ? '' : $content;
}
add_filter( 'render_block_core/paragraph', 'ishot_theme_render_title_paragraph', 10, 2 );

/**
 * The attachments imported from the prototype under `photo:{key}` (the iShot Booking importer's key meta), in the order
 * of $keys; a key with no imported photo is left out, and a key imported twice gives its oldest attachment. One query
 * for all keys (the front page renders this on every request). Empty, with no query, when the iShot Booking plugin (which
 * owns the importer) is not active. Used by the home-hero pattern (Task 2.2).
 *
 * @param list<string> $keys     Photo keys as in src/assets.js (`phoneBirthday`, ...).
 * @param string       $importer The importer class. Only for tests ("plugin not active", "no KEY_META"); callers pass nothing.
 * @return list<int>
 */
function ishot_theme_imported_photo_ids( array $keys, string $importer = '\IShot\Booking\Content\Importer' ): array {
	$meta_key = ltrim( $importer, '\\' ) . '::KEY_META';
	if ( array() === $keys || ! class_exists( $importer ) || ! defined( $meta_key ) ) {
		return array();
	}
	global $wpdb;
	$values = array_map( static fn( string $key ): string => 'photo:' . $key, $keys );
	$rows   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one query per front-page request for the hero photos (meta_key is indexed, meta_value is not; a handful of rows); the result changes only when the importer runs, so it is not cached.
		$wpdb->prepare(
			"SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = 'attachment' AND p.post_status = 'inherit' AND pm.meta_value IN (" . implode( ', ', array_fill( 0, count( $values ), '%s' ) ) . ') ORDER BY pm.post_id ASC', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the placeholder list is built from count( $values ); table names come from $wpdb.
			array_merge( array( (string) constant( $meta_key ) ), $values )
		)
	);
	$by_key = array();
	foreach ( (array) $rows as $row ) {
		$by_key[ (string) $row->meta_value ] ??= (int) $row->post_id; // rows are in ID order: the first is the oldest
	}
	$ids = array();
	foreach ( $values as $value ) {
		if ( isset( $by_key[ $value ] ) ) {
			$ids[] = $by_key[ $value ];
		}
	}
	return $ids;
}

/**
 * The post imported from the prototype under $key (the iShot Booking importer's key meta: `service:s4`,
 * `project:birthday-call-concept`), of any status but trash, so a link fixed when site setup fills a page still points
 * at a service the owner publishes later. Attachments are ishot_theme_imported_photo_ids(). The oldest when imported
 * twice; 0 when there is none, or with no query when the iShot Booking plugin is not active. Task 3.3b (R-3-13, D28).
 *
 * @param string $key      Import key.
 * @param string $importer The importer class. Only for tests ("plugin not active"); callers pass nothing.
 */
function ishot_theme_imported_post_id( string $key, string $importer = '\IShot\Booking\Content\Importer' ): int {
	$meta_key = ltrim( $importer, '\\' ) . '::KEY_META';
	if ( '' === $key || ! class_exists( $importer ) || ! defined( $meta_key ) ) {
		return 0;
	}
	global $wpdb;
	return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read when a page pattern is built (site setup, the patterns screen), not per front-end request.
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value = %s AND p.post_type <> 'attachment' AND p.post_status NOT IN ('trash', 'auto-draft') ORDER BY p.ID ASC LIMIT 1",
			(string) constant( $meta_key ),
			$key
		)
	);
}

/**
 * `template_redirect` action (Task 3.6): the Manage booking page prints no emoji script. The booking's secret token is in
 * that page's address fragment, so iShot Booking serves it with a policy that allows this site's own scripts only; core's
 * emoji script starts a `blob:` worker (blocked, with a console error) and in older browsers loads images and a script
 * from s.w.org. Emoji still show, drawn by the visitor's own system. Staff can give the page another address (iShot
 * Booking's email settings), so the plugin's own test for the page is asked too (review 3.6 r0, m-2).
 */
function ishot_theme_manage_page_without_emoji_script(): void {
	$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
	if ( is_page( 'manage-booking' ) || ( class_exists( '\IShot\Booking\Frontend\ManageUrl' ) && \IShot\Booking\Frontend\ManageUrl::isManagePath( $path ) ) ) {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	}
}
add_action( 'template_redirect', 'ishot_theme_manage_page_without_emoji_script' );
