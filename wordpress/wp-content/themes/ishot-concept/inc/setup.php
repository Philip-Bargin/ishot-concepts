<?php
/**
 * Site setup (Task 3.1, R-3-1): the menu's pages, the front and posts page and the journal permalinks.
 *
 * It runs on `after_switch_theme` and as `wp ishot-theme setup [--dry-run]`. It never overwrites: a page whose slug
 * exists (any status, trash included) is left alone, except an empty page it created itself (meta `_ishot_setup`),
 * which is filled once its pattern is registered. So the setup is re-run after each page task (3.2 to 3.3c) to fill
 * Home and the section pages. Reading settings and permalinks are set only on a fresh site; otherwise they are kept
 * and reported. A single-client theme, so creating content here is accepted (move to ishot-blocks if it is ever
 * distributed).
 *
 * @package IShot\Theme
 */

defined( 'ABSPATH' ) || exit;

/** Marks a page the setup created, so it can be told apart from the owner's pages and filled later. */
const ISHOT_THEME_SETUP_MARKER = '_ishot_setup';

/** Journal posts live at /journal/{post} (plan §1 URLs). */
const ISHOT_THEME_SETUP_PERMALINKS = '/journal/%postname%/';

/**
 * The pages, in the menu's order. Titles are the prototype's `usePageTitle` values (About.jsx:8, Portfolio.jsx:17,
 * Book.jsx:51, ManageBooking.jsx:45, ...). `template` '' is the default (front-page.html for Home, page.html for the
 * rest); `pattern` '' means the page starts empty; `placeholder` marks the three booking shells (R-3-14), which show
 * the "Sample content." notice.
 *
 * @return array<string, array{title: string, template: string, pattern: string, placeholder: bool}>
 */
function ishot_theme_setup_pages(): array {
	$page = static fn( string $title, string $template = '', string $pattern = '', bool $placeholder = false ): array => array(
		'title'       => $title,
		'template'    => $template,
		'pattern'     => $pattern,
		'placeholder' => $placeholder,
	);
	return array(
		'home'               => $page( 'Home', '', 'ishot-concept/home' ),
		'about'              => $page( 'About', 'page-sections', 'ishot-concept/about' ),
		'services'           => $page( 'Services', 'page-sections', 'ishot-concept/services' ),
		'portfolio'          => $page( 'Portfolio' ),
		'creative-direction' => $page( 'Creative direction', 'page-sections', 'ishot-concept/creative-direction' ),
		'journal'            => $page( 'Journal' ),
		'contact'            => $page( 'Contact', 'page-sections', 'ishot-concept/contact' ),
		'book'               => $page( 'Book a session', '', '', true ),
		'account'            => $page( 'My bookings', '', '', true ),
		'manage-booking'     => $page( 'Manage booking', '', '', true ),
	);
}

/**
 * Creates the missing pages, fills the empty ones it created once their pattern exists, and on a fresh site sets the
 * front page, the posts page and the journal permalinks.
 *
 * @param bool $dry_run Write nothing; return what would be done.
 * @return array{created: list<string>, filled: list<string>, skipped: list<string>, settings: list<string>}
 */
function ishot_theme_setup_site( bool $dry_run = false ): array {
	$result = array(
		'created'  => array(),
		'filled'   => array(),
		'skipped'  => array(),
		'settings' => array(),
	);
	/** @var array<string, int> $published slug => id of a published page found or created in this run (0: would be created). */
	$published = array();
	/** @var array<string, string> $held slug => what holds the slug when it is not a page (no page created). */
	$held = array();

	foreach ( ishot_theme_setup_pages() as $slug => $spec ) {
		$content  = ishot_theme_setup_pattern_content( $spec['pattern'] );
		$existing = ishot_theme_setup_find_page( $slug );

		if ( null === $existing ) {
			$holder = ishot_theme_setup_slug_holder( $slug );
			if ( '' !== $holder ) {
				$held[ $slug ]       = $holder;
				$result['skipped'][] = sprintf( '%s (slug held by %s; no page created)', $slug, $holder );
				continue;
			}
			$id = $dry_run ? 0 : ishot_theme_setup_create_page( $slug, $spec, $content );
			if ( ! $dry_run && 0 === $id ) {
				$result['skipped'][] = $slug . ' (could not be created)';
				continue;
			}
			if ( ! $dry_run && get_post_field( 'post_name', $id ) !== $slug ) {
				// Safety net: WordPress gave the page another slug, so it would not be at /{slug}/ and the next run
				// would create another one. Take it back.
				$stored = (string) get_post_field( 'post_name', $id );
				wp_delete_post( $id, true );
				$held[ $slug ]       = sprintf( 'another post (WordPress stored the new page as "%s")', $stored );
				$result['skipped'][] = sprintf( '%s (slug held by %s; the page was removed again)', $slug, $held[ $slug ] );
				continue;
			}
			$result['created'][] = $slug;
			$published[ $slug ]  = $id;
			continue;
		}

		if ( 'publish' === $existing->post_status ) {
			$published[ $slug ] = $existing->ID;
		}
		$fillable = 'trash' !== $existing->post_status
			&& '' !== get_post_meta( $existing->ID, ISHOT_THEME_SETUP_MARKER, true )
			&& '' === $existing->post_content
			&& '' !== $content;
		if ( ! $fillable ) {
			$result['skipped'][] = $slug;
			continue;
		}
		if ( ! $dry_run ) {
			$updated = ishot_theme_setup_unfiltered(
				static fn() => wp_update_post(
					array(
						'ID'           => $existing->ID,
						'post_content' => wp_slash( $content ),
					),
					true
				)
			);
			if ( ! is_int( $updated ) || 0 === $updated ) {
				$result['skipped'][] = $slug . ' (could not be filled)';
				continue;
			}
		}
		$result['filled'][] = $slug;
	}

	$result['settings'] = array_merge(
		ishot_theme_setup_reading( $published, $held, $dry_run ),
		ishot_theme_setup_permalinks( $dry_run )
	);
	return $result;
}

/**
 * The registered block pattern's content, or '' when the pattern is not registered (yet).
 *
 * @param string $name Pattern name, '' for none.
 */
function ishot_theme_setup_pattern_content( string $name ): string {
	if ( '' === $name ) {
		return '';
	}
	$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $name );
	return is_array( $pattern ) && is_string( $pattern['content'] ?? null ) ? $pattern['content'] : '';
}

/**
 * The page holding the slug, whatever its status: by post_name, or, for a trashed page (whose slug became
 * `{slug}__trashed`), by `_wp_desired_post_slug`. The oldest wins.
 *
 * @param string $slug Page slug.
 */
function ishot_theme_setup_find_page( string $slug ): ?WP_Post {
	$query = array(
		'post_type'        => 'page',
		'post_status'      => array_keys( get_post_stati() ),
		'posts_per_page'   => 1,
		'orderby'          => 'ID',
		'order'            => 'ASC',
		'suppress_filters' => true,
	);
	$found = get_posts( $query + array( 'name' => $slug ) );
	if ( array() === $found ) {
		$found = get_posts(
			$query + array(
				'meta_key'   => '_wp_desired_post_slug', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- setup only, never on a front-end request.
				'meta_value' => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
			)
		);
	}
	return $found[0] ?? null;
}

/**
 * What holds the slug at the top level when no page does: '' when a new top-level page would get the slug, otherwise
 * "#ID post_type" of the holder (for pages, wp_unique_post_slug() also counts attachments with parent 0, such as an
 * image named about.jpg uploaded straight to the Media Library, which is served at /about/).
 *
 * @param string $slug Page slug.
 */
function ishot_theme_setup_slug_holder( string $slug ): string {
	if ( wp_unique_post_slug( $slug, 0, 'publish', 'page', 0 ) === $slug ) {
		return '';
	}
	$found = get_posts(
		array(
			'name'             => $slug,
			'post_type'        => array_values( get_post_types() ),
			'post_status'      => array_keys( get_post_stati() ),
			'post_parent'      => 0,
			'posts_per_page'   => 1,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
		)
	);
	return isset( $found[0] ) ? sprintf( '#%d %s', $found[0]->ID, $found[0]->post_type ) : 'a reserved slug';
}

/**
 * Creates the page, published and marked. Returns its id, or 0 when WordPress refused.
 *
 * @param string                                                                $slug    Page slug.
 * @param array{title: string, template: string, pattern: string, placeholder: bool} $spec    From ishot_theme_setup_pages().
 * @param string                                                                $content The pattern's content, or ''.
 */
function ishot_theme_setup_create_page( string $slug, array $spec, string $content ): int {
	$meta = array( ISHOT_THEME_SETUP_MARKER => 1 );
	if ( '' !== $spec['template'] ) {
		$meta['_wp_page_template'] = $spec['template'];
	}
	if ( $spec['placeholder'] ) {
		$meta['content_status'] = 'placeholder'; // IShot\Booking\Content\Fields::PLACEHOLDER; the theme does not need the plugin to be active.
	}
	$id = ishot_theme_setup_unfiltered(
		static fn() => wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => $slug,
				'post_title'   => $spec['title'],
				'post_content' => wp_slash( $content ),
				'meta_input'   => $meta,
			),
			true
		)
	);
	return is_int( $id ) ? $id : 0;
}

/**
 * Runs $write with the kses content filters off. The content is the theme's own registered pattern, and the setup also
 * runs from WP-CLI with no user, where kses would strip markup the pattern relies on (inline SVG icons, for one). The
 * filters are put back only if they were on.
 *
 * @param callable(): mixed $write The insert or update.
 * @return mixed What $write returned.
 */
function ishot_theme_setup_unfiltered( callable $write ): mixed {
	$filtered = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
	if ( $filtered ) {
		kses_remove_filters();
	}
	try {
		return $write();
	} finally {
		if ( $filtered ) {
			kses_init_filters();
		}
	}
}

/**
 * Front and posts page, only on a fresh site (posts on the front, neither page chosen), and only to published pages
 * found or created in this run.
 *
 * @param array<string, int>    $published Published pages of this run, slug => id (0 in a dry run: would be created).
 * @param array<string, string> $held      Slugs held by another post (no page created), slug => holder.
 * @param bool                  $dry_run   Write nothing.
 * @return list<string>
 */
function ishot_theme_setup_reading( array $published, array $held, bool $dry_run ): array {
	$show  = (string) get_option( 'show_on_front' );
	$front = (int) get_option( 'page_on_front' );
	$posts = (int) get_option( 'page_for_posts' );
	if ( 'posts' !== $show || 0 !== $front || 0 !== $posts ) {
		return array( sprintf( 'Reading settings kept (show_on_front "%s", page_on_front %d, page_for_posts %d)', $show, $front, $posts ) );
	}
	foreach ( array( 'home', 'journal' ) as $slug ) {
		if ( isset( $held[ $slug ] ) ) {
			return array( sprintf( 'Reading settings kept (posts on the front): the %s slug is held by %s', $slug, $held[ $slug ] ) );
		}
	}
	if ( ! isset( $published['home'], $published['journal'] ) ) {
		return array( 'Reading settings kept (posts on the front): the home or journal page exists but is not published' );
	}
	if ( ! $dry_run ) {
		update_option( 'page_on_front', $published['home'] );
		update_option( 'page_for_posts', $published['journal'] );
		update_option( 'show_on_front', 'page' );
	}
	$id = static fn( int $value ): string => 0 === $value ? 'new' : '#' . $value;
	return array(
		'show_on_front: page',
		sprintf( 'page_on_front: home (%s)', $id( $published['home'] ) ),
		sprintf( 'page_for_posts: journal (%s)', $id( $published['journal'] ) ),
	);
}

/**
 * The journal permalinks over the plain or the `/%postname%/` structure only; any other structure is the owner's.
 * Rules are flushed only after a change.
 *
 * @param bool $dry_run Write nothing.
 * @return list<string>
 */
function ishot_theme_setup_permalinks( bool $dry_run ): array {
	global $wp_rewrite;
	$current = (string) get_option( 'permalink_structure' );
	if ( ! in_array( $current, array( '', '/%postname%/' ), true ) ) {
		return array( sprintf( 'permalink_structure kept "%s"', $current ) );
	}
	if ( ! $dry_run ) {
		$wp_rewrite->set_permalink_structure( ISHOT_THEME_SETUP_PERMALINKS );
		ishot_theme_setup_add_type_rewrites();
		flush_rewrite_rules( false );
	}
	return array( sprintf( 'permalink_structure: %s (was "%s")', ISHOT_THEME_SETUP_PERMALINKS, $current ) );
}

/**
 * Types and taxonomies registered on this request under plain permalinks added no permastructs (core adds them only
 * when a structure is set, or in wp-admin), so a flush right after setting the structure would drop /work/,
 * /portfolio/{category} and /services/{slug} until the next flush. This adds them as the next request would: the
 * rewrite arguments are completed with core's defaults (WP_Post_Type::set_props(), WP_Taxonomy::set_props()), then
 * each object adds its rules. Rules that exist already are replaced by identical ones; the types with front-relative
 * permastructs (core's categories and tags) move under the new front, as on the next request.
 */
function ishot_theme_setup_add_type_rewrites(): void {
	foreach ( get_post_types( array(), 'objects' ) as $type ) {
		if ( false === $type->rewrite ) {
			continue;
		}
		$rewrite = is_array( $type->rewrite ) ? $type->rewrite : array();
		if ( empty( $rewrite['slug'] ) ) {
			$rewrite['slug'] = $type->name;
		}
		$rewrite += array(
			'with_front' => true,
			'pages'      => true,
			'ep_mask'    => EP_PERMALINK,
		);
		if ( ! isset( $rewrite['feeds'] ) || ! $type->has_archive ) {
			$rewrite['feeds'] = (bool) $type->has_archive;
		}
		$type->rewrite = $rewrite;
		$type->add_rewrite_rules();
	}
	foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
		if ( false === $taxonomy->rewrite ) {
			continue;
		}
		$rewrite = wp_parse_args(
			is_array( $taxonomy->rewrite ) ? $taxonomy->rewrite : array(),
			array(
				'with_front'   => true,
				'hierarchical' => false,
				'ep_mask'      => EP_NONE,
			)
		);
		if ( empty( $rewrite['slug'] ) ) {
			$rewrite['slug'] = sanitize_title_with_dashes( $taxonomy->name );
		}
		$taxonomy->rewrite = $rewrite;
		$taxonomy->add_rewrite_rules();
	}
}

/**
 * The four lists, one line each, as the CLI command prints them.
 *
 * @param array{created: list<string>, filled: list<string>, skipped: list<string>, settings: list<string>} $result  From ishot_theme_setup_site().
 * @param bool                                                                                              $dry_run Whether it was a dry run.
 * @return list<string>
 */
function ishot_theme_setup_report( array $result, bool $dry_run ): array {
	$list  = static fn( array $items, string $glue = ', ' ): string => array() === $items ? 'none' : implode( $glue, $items );
	$lines = array(
		'Created: ' . $list( $result['created'] ),
		'Filled: ' . $list( $result['filled'] ),
		'Skipped: ' . $list( $result['skipped'] ),
		'Settings: ' . $list( $result['settings'], '; ' ),
	);
	if ( $dry_run ) {
		$lines[0] = 'Dry run, nothing written. ' . $lines[0];
	}
	return $lines;
}

/** `after_switch_theme`: set the site up when the theme is activated. */
function ishot_theme_setup_on_switch(): void {
	ishot_theme_setup_site();
}
add_action( 'after_switch_theme', 'ishot_theme_setup_on_switch' );

/**
 * `wp ishot-theme setup [--dry-run]`: prints the four lists of ishot_theme_setup_site(); exit 0.
 *
 * @param list<string>          $args       Positional arguments (none).
 * @param array<string, string> $assoc_args `dry-run`.
 */
function ishot_theme_setup_cli( array $args, array $assoc_args ): void {
	unset( $args );
	$dry_run = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
	foreach ( ishot_theme_setup_report( ishot_theme_setup_site( $dry_run ), $dry_run ) as $line ) {
		WP_CLI::log( $line );
	}
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'ishot-theme setup',
		'ishot_theme_setup_cli',
		array(
			'shortdesc' => 'Creates the menu pages, fills the empty setup pages once their patterns exist, and on a fresh site sets the front page, the posts page and /journal/%postname%/. Never overwrites.',
			'synopsis'  => array(
				array(
					'type'        => 'flag',
					'name'        => 'dry-run',
					'optional'    => true,
					'description' => 'Write nothing; print what would be done.',
				),
			),
		)
	);
}
