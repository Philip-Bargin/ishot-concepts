<?php
/**
 * Text-link markers: every rendered `a.fo-btn--text` (a paragraph link, or a `text`-style button, which
 * inc/BlockStyles.php gives that class) ends as the prototype's do:
 * - a same-tab link with Lucide arrow-right, aria-hidden (src/pages/Home.jsx:66-68, `<Icon as={ArrowRight} />`);
 * - a `target="_blank"` link with `<span aria-hidden="true">↗</span><span class="fo-sr"> (opens in a new tab)</span>`
 *   (Home.jsx:130-133).
 * A marker already in the link is never added twice. The arrow comes from IShot\Blocks\Icons: without the
 * ishot-blocks plugin no icon is added (the new-tab text needs no plugin).
 *
 * @package IShot\Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * The new-tab marker, exactly as the prototype prints it after the link text. The screen-reader text is translatable
 * (text domain ishot-concept); in English it is the prototype's " (opens in a new tab)".
 */
function ishot_theme_new_tab_marker(): string {
	return '<span aria-hidden="true">↗</span><span class="fo-sr"> ' . esc_html__( '(opens in a new tab)', 'ishot-concept' ) . '</span>';
}

/**
 * Appends the markers to every `a.fo-btn--text` in $html. Pure apart from the locale (the marker's screen-reader text
 * is translated): the arrow SVG is passed in ('' adds no arrow).
 *
 * @param string $html  Rendered block markup.
 * @param string $arrow The arrow-right SVG, or '' when the icon set is unavailable.
 */
function ishot_theme_text_link_markers( string $html, string $arrow ): string {
	if ( ! str_contains( $html, 'fo-btn--text' ) ) {
		return $html;
	}
	// Mark each text link with a temporary attribute (HTML API), then append inside the marked links only.
	$tags   = new WP_HTML_Tag_Processor( $html );
	$marked = false;
	while ( $tags->next_tag(
		array(
			'tag_name'   => 'A',
			'class_name' => 'fo-btn--text',
		)
	) ) {
		$tags->set_attribute( 'data-ishot-marker', '_blank' === $tags->get_attribute( 'target' ) ? 'new-tab' : 'arrow' );
		$marked = true;
	}
	if ( ! $marked ) {
		return $html;
	}
	$marker = ishot_theme_new_tab_marker();
	$out    = preg_replace_callback(
		'#(<a\b[^>]*?)\s+data-ishot-marker="(new-tab|arrow)"([^>]*>)(.*?)(</a>)#is',
		static function ( array $m ) use ( $arrow, $marker ): string {
			$inner = $m[4];
			if ( 'new-tab' === $m[2] ) {
				$add = str_contains( $inner, 'fo-sr' ) || str_contains( $inner, '↗' ) ? '' : ' ' . $marker;
			} else {
				$add = '' === $arrow || str_contains( $inner, '<svg' ) ? '' : ' ' . $arrow;
			}
			return $m[1] . $m[3] . ( '' === $add ? $inner : rtrim( $inner ) . $add ) . $m[5];
		},
		$tags->get_updated_html()
	);
	return is_string( $out ) && ! str_contains( $out, 'data-ishot-marker' ) ? $out : $html;
}

/**
 * `render_block_core/paragraph` and `render_block_core/button` filter (after inc/BlockStyles.php's `render_block`,
 * which gives a text button's link its fo-btn--text class).
 *
 * @param string $content Rendered block.
 */
function ishot_theme_render_text_links( string $content ): string {
	$arrow = class_exists( '\IShot\Blocks\Icons' ) ? \IShot\Blocks\Icons::svg( 'arrow-right' ) : '';
	return ishot_theme_text_link_markers( $content, $arrow );
}
add_filter( 'render_block_core/paragraph', 'ishot_theme_render_text_links' );
add_filter( 'render_block_core/button', 'ishot_theme_render_text_links' );

/**
 * `render_block_core/button` filter: a button whose link address is bound (block bindings) is not printed when that
 * address resolves empty, so a bound link is never a dead link (Task 2.3a: the recent-work heading's Instagram button,
 * bound to the ishot-blocks `ishot/studio` source, Home.jsx:130-133). It also covers a source that is not registered
 * (ishot-blocks not active): core then leaves the saved link, which carries no address. Buttons without a bound `url`,
 * and button-element buttons, are returned unchanged.
 *
 * @param string               $content Rendered button (after bindings were applied).
 * @param array<string, mixed> $block   Parsed block.
 */
function ishot_theme_drop_empty_bound_button( string $content, array $block ): string {
	$bindings = $block['attrs']['metadata']['bindings'] ?? null;
	if ( ! is_array( $bindings ) || ! isset( $bindings['url'] ) ) {
		return $content;
	}
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( ! $tags->next_tag( array( 'tag_name' => 'A' ) ) ) {
		return $content;
	}
	$href = $tags->get_attribute( 'href' );
	return is_string( $href ) && '' !== trim( $href ) ? $content : '';
}
add_filter( 'render_block_core/button', 'ishot_theme_drop_empty_bound_button', 5, 2 );

/**
 * `render_block_core/buttons` filter: a Buttons block whose every button printed nothing (above) is not printed either,
 * so no empty wrapper is left in an action row (inc/groups.php then drops an action row left with no child).
 *
 * @param string $content Rendered Buttons block.
 */
function ishot_theme_drop_empty_buttons( string $content ): string {
	// Count up to two tags: the wrapper itself and its first child (a single repeated next_tag() call reads as
	// "always true" to PHPStan, although each call advances the processor).
	$tags  = new WP_HTML_Tag_Processor( $content );
	$found = 0;
	while ( $found < 2 && $tags->next_tag() ) {
		if ( 0 === $found && ! $tags->has_class( 'wp-block-buttons' ) ) {
			return $content;
		}
		++$found;
	}
	if ( 0 === $found ) {
		return $content;
	}
	return 2 === $found || '' !== trim( wp_strip_all_tags( $content ) ) ? $content : '';
}
add_filter( 'render_block_core/buttons', 'ishot_theme_drop_empty_buttons' );
