<?php
/**
 * The one `render_block_core/group` filter: the server-side touches core Group blocks need to print
 * the prototype's markup where Group has no attribute for it. HTML API only; any other group, or
 * markup the HTML API cannot read, is returned unchanged.
 *
 * @package IShot\Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * - A group whose only content is one block that may print nothing (`ishot/notice`; Task 3.4b `ishot/post-meta` and
 *   `ishot/post-media`; Task 3.5a a Query Loop that found nothing), possibly through nested groups, is not printed when that block prints nothing, so a template
 *   has no empty padded section.
 * - Task 3.4b (R-3-24): an `article` group is labelled by its h1 (ishot_theme_label_article()).
 * - The templates' `main#main` gets `tabindex="-1"` (src/App.jsx: `<main id="main" tabIndex={-1}>`),
 *   so the skip link moves focus to it. A tabindex already set is kept.
 * - Footer columns (`.fo-footer__col`) and the social wrapper (`.ish-social`): a column whose only
 *   child is its `.fo-eyebrow`, or a social wrapper with no child, is not printed (no empty wrapper
 *   or landmark when a plugin block prints nothing); a `nav.fo-footer__col` is labelled by its
 *   eyebrow (`aria-labelledby` = the eyebrow's id). A value already set is kept.
 * - A `section` group holding only the newsletter shell is not printed on a live site (Q-7, R-2, inc/journal.php). Any other
 *   `section` group is labelled by its first heading's id (ishot_theme_label_section(), Task 2.1c), and the stats
 *   list `.ish-stats` gets `--n` = its number of stats printed (ishot_theme_stats_count()). Task 3.2 (Q-3 b): a stat
 *   (`.fo-stat`) whose value is empty (a live count of 0) is not printed (ishot_theme_drop_empty_stat()), nor a stats
 *   list left with no stat.
 * - Task 3.3a: the About media band (`.ish-media-band`) loads its photo first and full width
 *   (ishot_theme_media_band_priority()).
 * - An action row (`.ish-actions`) with no child is not printed (the section-heading pattern's optional link).
 * - A group with the hook class `ish-reveal` gets the scroll-reveal directives (ishot_theme_reveal_directives(),
 *   ruling R-2-3) when the ishot-blocks module is available; otherwise it stays static and visible. This is the
 *   last step, so a reveal group that is also a footer column or social wrapper gets that handling too.
 *
 * @param string               $content Rendered group markup.
 * @param array<string, mixed> $block   Parsed block (its inner blocks), when called as the filter.
 */
function ishot_theme_render_group( string $content, array $block = array() ): string {
	$content = ishot_theme_render_group_structure( $content, $block );
	$tags    = new WP_HTML_Tag_Processor( $content );
	if ( ! $tags->next_tag() || true !== $tags->has_class( 'ish-reveal' ) ) {
		return $content;
	}
	return ishot_theme_reveal_directives( $content, ishot_theme_reveal_module() );
}
add_filter( 'render_block_core/group', 'ishot_theme_render_group', 10, 2 );

/**
 * Everything ishot_theme_render_group() does except the reveal directives: the notice-only group, `main#main`, and
 * the footer column / social wrapper handling.
 *
 * @param string               $content Rendered group markup.
 * @param array<string, mixed> $block   Parsed block (its inner blocks).
 */
function ishot_theme_render_group_structure( string $content, array $block ): string {
	if ( ishot_theme_holds_only_optional_block( $block ) && ishot_theme_prints_nothing_inside( $content ) ) {
		return '';
	}
	if ( ishot_theme_is_empty_post_list_section( $content, $block ) ) {
		return ''; // Task 3.5a, inc/journal.php
	}
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( ! $tags->next_tag() ) {
		return $content;
	}
	if ( 'MAIN' === $tags->get_tag() ) {
		if ( 'main' !== $tags->get_attribute( 'id' ) || null !== $tags->get_attribute( 'tabindex' ) ) {
			return $content;
		}
		$tags->set_attribute( 'tabindex', '-1' );
		return $tags->get_updated_html();
	}
	if ( true === $tags->has_class( 'ish-media-band' ) ) {
		// Task 3.3a, inc/page-patterns.php. The project's and article's cover (ishot/post-media) sets its own sizes and priority.
		return ishot_theme_parsed_block_holds( $block, 'ishot/post-media' ) ? $content : ishot_theme_media_band_priority( $content );
	}
	if ( 'ARTICLE' === $tags->get_tag() ) {
		return ishot_theme_label_article( $content ); // Task 3.4b, R-3-24
	}
	if ( 'SECTION' === $tags->get_tag() ) {
		if ( ishot_theme_is_unready_newsletter_section( $block ) ) {
			return ''; // Q-7, inc/journal.php
		}
		$name = $block['attrs']['metadata']['name'] ?? '';
		return ishot_theme_label_section( $content, is_string( $name ) ? $name : '' );
	}
	if ( true === $tags->has_class( 'ish-stats' ) ) {
		return ishot_theme_stats_count( $content, $block );
	}
	if ( true === $tags->has_class( 'fo-stat' ) ) {
		return ishot_theme_drop_empty_stat( $content );
	}
	$is_column  = true === $tags->has_class( 'fo-footer__col' );
	$is_social  = true === $tags->has_class( 'ish-social' );
	$is_actions = true === $tags->has_class( 'ish-actions' );
	if ( ! $is_column && ! $is_social && ! $is_actions ) {
		return $content;
	}

	// get_current_depth() is WP 6.6+. The theme requires 6.7; never fatal on an older core.
	if ( ! method_exists( 'WP_HTML_Processor', 'get_current_depth' ) ) { // @phpstan-ignore function.alreadyNarrowedType (the stubs are 6.7; the guard is for older cores)
		return $content;
	}
	$html = WP_HTML_Processor::create_fragment( $content );
	if ( null === $html ) {
		return $content;
	}
	$depth       = null; // The group's own depth, read from its opening tag.
	$label_id    = null;
	$first       = true;
	$has_content = false;
	// Direct children only. Stops at the first child that is not the leading eyebrow.
	while ( $html->next_tag() ) {
		$current = $html->get_current_depth();
		if ( null === $depth ) {
			$depth = $current;
			continue;
		}
		if ( $current <= $depth ) {
			break;
		}
		if ( $current !== $depth + 1 ) {
			continue;
		}
		if ( $is_column && $first && 'P' === $html->get_tag() && true === $html->has_class( 'fo-eyebrow' ) ) {
			$id       = $html->get_attribute( 'id' );
			$label_id = is_string( $id ) && '' !== $id ? $id : null;
			$first    = false;
			continue;
		}
		$has_content = true;
		break;
	}
	if ( null !== $html->get_last_error() ) {
		return $content;
	}
	if ( ! $has_content ) {
		return '';
	}

	if ( null !== $label_id && 'NAV' === $tags->get_tag() && null === $tags->get_attribute( 'aria-labelledby' ) ) {
		$tags->set_attribute( 'aria-labelledby', $label_id );
		return $tags->get_updated_html();
	}
	return $content;
}

/**
 * A `section` group is labelled by its first heading when that heading has an id (anchor): the prototype's sections
 * carry `aria-labelledby` = their h2's id (src/pages/Home.jsx, ui.jsx CtaBand), which Group has no attribute for.
 * A label already set is kept; no heading, a first heading with no id, or a heading inside a nested section adds none.
 * Task 3.3a: a section with no anchored heading is then labelled by its block name (`metadata.name`, set in List View)
 * as `aria-label`, as the prototype's `aria-label="Featured services"` (Services.jsx:15); core Group has no aria-label
 * attribute in WordPress 6.7. An anchored heading always wins, and a blank name adds nothing.
 *
 * @param string $content Rendered section group (its first tag is the SECTION).
 * @param string $name    The group's block name (metadata.name), or ''.
 */
function ishot_theme_label_section( string $content, string $name = '' ): string {
	$scan = new WP_HTML_Tag_Processor( $content );
	if ( ! $scan->next_tag() || null !== $scan->get_attribute( 'aria-labelledby' ) || null !== $scan->get_attribute( 'aria-label' ) ) {
		return $content;
	}
	$label = null;
	while ( $scan->next_tag() ) {
		$tag = $scan->get_tag();
		if ( 'SECTION' === $tag ) {
			return $content; // a nested section's heading labels that section, not this one
		}
		if ( 1 === preg_match( '/^H[1-6]$/', (string) $tag ) ) {
			$id    = $scan->get_attribute( 'id' );
			$label = is_string( $id ) && '' !== trim( $id ) ? $id : null;
			break;
		}
	}
	$name = trim( $name );
	if ( null === $label && '' === $name ) {
		return $content;
	}
	$tags = new WP_HTML_Tag_Processor( $content );
	$tags->next_tag();
	$tags->set_attribute( null === $label ? 'aria-label' : 'aria-labelledby', $label ?? $name );
	return $tags->get_updated_html();
}

/**
 * The stats list (`.ish-stats`) gets `--n` = its number of stats printed, as the prototype's Stats sets
 * `style={{ "--n": items.length }}` (ui.jsx:161; app.css `.ish-stats` columns). A stat left out by
 * ishot_theme_drop_empty_stat() is not counted, and a list with child blocks but no stat printed is not printed (no
 * empty row; Task 3.2, Q-3 b). An `--n` already in the style is kept; any other style is kept and `--n` appended.
 *
 * @param string               $content Rendered stats group.
 * @param array<string, mixed> $block   Parsed block (its inner blocks).
 */
function ishot_theme_stats_count( string $content, array $block ): string {
	$inner = is_array( $block['innerBlocks'] ?? null ) ? count( $block['innerBlocks'] ) : 0;
	if ( 0 === $inner ) {
		return $content;
	}
	$printed = ishot_theme_child_element_count( $content );
	if ( null === $printed ) {
		return $content;
	}
	if ( 0 === $printed ) {
		return '';
	}
	$tags = new WP_HTML_Tag_Processor( $content );
	$tags->next_tag();
	$style = trim( (string) $tags->get_attribute( 'style' ) );
	if ( 1 === preg_match( '/(^|;)\s*--n\s*:/', $style ) ) {
		return $content;
	}
	$tags->set_attribute( 'style', ( '' === $style ? '' : rtrim( $style, '; ' ) . ';' ) . '--n:' . $printed );
	return $tags->get_updated_html();
}

/**
 * The number of direct child elements of $content's first element, or null when the HTML API cannot read it.
 *
 * @param string $content Rendered markup whose first tag is the parent.
 */
function ishot_theme_child_element_count( string $content ): ?int {
	// get_current_depth() is WP 6.6+. The theme requires 6.7; never fatal on an older core.
	if ( ! method_exists( 'WP_HTML_Processor', 'get_current_depth' ) ) { // @phpstan-ignore function.alreadyNarrowedType (the stubs are 6.7; the guard is for older cores)
		return null;
	}
	$html = WP_HTML_Processor::create_fragment( $content );
	if ( null === $html ) {
		return null;
	}
	$depth = null;
	$count = 0;
	while ( $html->next_tag() ) {
		$current = $html->get_current_depth();
		if ( null === $depth ) {
			$depth = $current;
			continue;
		}
		if ( $current <= $depth ) {
			break;
		}
		if ( $current === $depth + 1 ) {
			++$count;
		}
	}
	return null === $html->get_last_error() ? $count : null;
}

/**
 * A stat (`.fo-stat`) whose value (`.fo-stat__value`) holds no text is not printed (Task 3.2, owner decision Q-3 (b)):
 * the stats pattern's values are live counts (ishot-blocks `ishot/counts`), which resolve to '' for a count of 0, and
 * the page never states "00" or a label without its figure. A stat with no value element, or markup the HTML API cannot
 * read, is returned unchanged.
 *
 * @param string $content Rendered stat group.
 */
function ishot_theme_drop_empty_stat( string $content ): string {
	if ( ! method_exists( 'WP_HTML_Processor', 'get_current_depth' ) ) { // @phpstan-ignore function.alreadyNarrowedType (the stubs are 6.7; the guard is for older cores)
		return $content;
	}
	$html = WP_HTML_Processor::create_fragment( $content );
	if ( null === $html ) {
		return $content;
	}
	$depth = null;
	$text  = '';
	while ( $html->next_token() ) {
		if ( null === $depth ) {
			if ( '#tag' === $html->get_token_type() && ! $html->is_tag_closer() && true === $html->has_class( 'fo-stat__value' ) ) {
				$depth = $html->get_current_depth();
			}
			continue;
		}
		if ( $html->get_current_depth() < $depth ) {
			break;
		}
		if ( '#text' === $html->get_token_type() ) {
			$text .= $html->get_modifiable_text();
		}
	}
	if ( null !== $html->get_last_error() || null === $depth ) {
		return $content;
	}
	return '' === trim( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), " \t\n\r\0\x0B\u{00A0}" ) ? '' : $content;
}

/** Blocks that print nothing when they have nothing to show, so a group around one of them alone may go. */
const ISHOT_THEME_OPTIONAL_BLOCKS = array( 'ishot/notice', 'ishot/post-meta', 'ishot/post-media', 'core/query' );

/**
 * Whether a parsed Group block holds nothing but one of ISHOT_THEME_OPTIONAL_BLOCKS, directly or through nested
 * single-child Groups (the page template's notice section; the project template's cover, lead and rhythm sections).
 *
 * @param array<string, mixed> $block Parsed block.
 */
function ishot_theme_holds_only_optional_block( array $block ): bool {
	$inner = is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array();
	if ( 1 !== count( $inner ) || ! is_array( $inner[0] ) ) {
		return false;
	}
	$child = $inner[0];
	if ( in_array( $child['blockName'] ?? null, ISHOT_THEME_OPTIONAL_BLOCKS, true ) ) {
		return true;
	}
	return 'core/group' === ( $child['blockName'] ?? null ) && ishot_theme_holds_only_optional_block( $child );
}

/**
 * Whether a rendered group holds no element and no text inside its own tag (a photo has no text, so text alone is not
 * the test). Markup the HTML API cannot read counts as holding something.
 *
 * @param string $content Rendered group markup.
 */
function ishot_theme_prints_nothing_inside( string $content ): bool {
	return 0 === ishot_theme_child_element_count( $content ) && '' === trim( wp_strip_all_tags( $content ) );
}

/**
 * An `article` group is labelled by its first h1 when that h1 has an id (Task 3.4b, R-3-24): the prototype's
 * `<article aria-labelledby="project-title">` (Project.jsx:35), the h1 id coming from ishot_theme_post_title_id(). A
 * label already set is kept; no h1, or one without an id, adds none.
 *
 * @param string $content Rendered article group (its first tag is the ARTICLE).
 */
function ishot_theme_label_article( string $content ): string {
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( ! $tags->next_tag() || null !== $tags->get_attribute( 'aria-labelledby' ) || null !== $tags->get_attribute( 'aria-label' ) ) {
		return $content;
	}
	$scan = new WP_HTML_Tag_Processor( $content );
	if ( ! $scan->next_tag( array( 'tag_name' => 'H1' ) ) ) {
		return $content;
	}
	$id = $scan->get_attribute( 'id' );
	if ( ! is_string( $id ) || '' === trim( $id ) ) {
		return $content;
	}
	$tags->set_attribute( 'aria-labelledby', $id );
	return $tags->get_updated_html();
}

/**
 * Whether the scroll-reveal module (ishot-blocks `@ishot/reveal`) is registered; if so it is enqueued for this page.
 * The theme never calls a plugin class it has not checked for.
 */
function ishot_theme_reveal_module(): bool {
	return class_exists( '\IShot\Blocks\Reveal' ) && \IShot\Blocks\Reveal::enqueue();
}

/**
 * Hands an `ish-reveal` element to the reveal module (src/components/Reveal.jsx; ruling R-2-3): the outer element of
 * $content gets `data-wp-interactive="ishot/reveal"` and `data-wp-init="callbacks.observe"`. Without the module
 * nothing is added. Never prints `fo-reveal` (opacity 0 in the design system): the module adds it in the browser, so
 * without JavaScript the content stays visible. Values already set are kept.
 *
 * @param string $content Rendered markup whose first element may carry `ish-reveal`.
 * @param bool   $module  Whether the module is registered and enqueued.
 */
function ishot_theme_reveal_directives( string $content, bool $module ): string {
	if ( ! $module ) {
		return $content;
	}
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( ! $tags->next_tag() || true !== $tags->has_class( 'ish-reveal' ) || null !== $tags->get_attribute( 'data-wp-interactive' ) ) {
		return $content;
	}
	$tags->set_attribute( 'data-wp-interactive', 'ishot/reveal' );
	$tags->set_attribute( 'data-wp-init', 'callbacks.observe' );
	return $tags->get_updated_html();
}
