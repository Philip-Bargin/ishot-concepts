<?php
namespace IShot\Blocks;

/**
 * The portfolio masonry (Task 2.3a), used by the `ishot/project-gallery` block, in two modes:
 * - `recent`: the prototype's Gallery (src/components/Gallery.jsx:1-27 at eafae59) as Home's recent work prints it
 *   (Home.jsx:137): every portfolio photo (or the first `limit`), nothing at all when there is none;
 * - `portfolio`: the Portfolio page's gallery section body (src/pages/Portfolio.jsx:29-64): the screen-reader title,
 *   the category filter, the masonry (or the empty state), and the count with Load more.
 * The revision 3 "project" mode is not built (ruling R-2-12).
 *
 * Tiles are `button.ish-tile`, as in the prototype, and open the gallery's lightbox (Task 2.3b, Lightbox.jsx): one
 * `div.fo-lightbox[role=dialog][aria-modal=true]` per gallery, printed `hidden` after the masonry with the prototype's
 * markup at the first photo (its figure empty: the module adds the image on open). The masonry's Interactivity context
 * holds one lightbox item per tile (src, srcset, alt, category label) and the dialog's id; the module (view.js) uses the
 * items of the tiles currently shown. Without JavaScript the tiles open nothing, so `aria-haspopup="dialog"` is not
 * printed: a bind directive whose value only the browser store defines adds it once the module runs (owner item D12).
 * Filter chips are links to the category archives (`/portfolio/{slug}/`), so filtering works without JavaScript; the
 * active one carries `aria-current` (ruling R-2-11, owner decision D13): "page" when its address is the page being
 * viewed (the category archive, or "All" on `/portfolio/`), "true" (the current item of the set) on any other page. Paging works without JavaScript too: the server prints the
 * first `?shown=` photos (default 16, rounded up to a whole page, capped at the total) and the rest `hidden`, and Load
 * more is a link to the current address with the next `?shown=` (the page's other query arguments kept); with
 * JavaScript the block's Interactivity API module reveals the next 16 in place instead (view.js). Every portfolio
 * gallery on a page reads the same `?shown=` (one gallery per page is the design; documented in the acceptance list).
 *
 * data() reads the attributes, the request and the portfolio into plain values (photos already rendered by
 * Media::photo()); render() is pure apart from the locale.
 */
final class ProjectGallery {

	public const MODES = array( 'recent', 'portfolio' );

	/** Portfolio.jsx PAGE_SIZE: photos shown first, and revealed per Load more. */
	public const PAGE_SIZE = 16;

	/** Gallery.jsx: the tiles' `sizes`. */
	public const SIZES = '(min-width: 1280px) 25vw, (min-width: 768px) 33vw, 50vw';

	/** The request parameter holding how many photos are shown. */
	public const SHOWN_PARAM = 'shown';

	/**
	 * The gallery's values. `available` is false when the categories' taxonomy is not registered (iShot Booking, which
	 * owns it, is not active): render() then prints nothing. The active category is, in order: the queried term on an
	 * `ishot_category` archive, the `category` attribute, or none (all work); an unknown slug means all work, as in the
	 * prototype. `current` is the active chip's `aria-current` value (D13): "page" on the queried archive, or when the
	 * active chip's address has the request's path; "true" otherwise.
	 *
	 * @param array<string, mixed>      $attributes Block attributes.
	 * @param array<string, mixed>|null $request    Query parameters (null: the current request's `$_GET`).
	 * @param string                    $taxonomy   The categories' taxonomy (a test seam for "plugin not active").
	 * @param string|null               $uri        The address Load more builds on (null: the current request URI); a
	 *                                              leading run of slashes or backslashes becomes one slash.
	 * @return array{available: bool, mode: string, active: array{slug: string, label: string, url: string}|null, chips: list<array{slug: string, label: string, url: string}>, all_url: string, current: string, items: list<array{img: string, label: string, lightbox: array{src: string, srcset: string, alt: string, label: string}}>, total: int, shown: int, more_url: string}
	 */
	public static function data( array $attributes, ?array $request = null, string $taxonomy = Portfolio::TAXONOMY, ?string $uri = null ): array {
		$mode = in_array( $attributes['mode'] ?? '', self::MODES, true ) ? (string) $attributes['mode'] : 'recent';
		$data = array(
			'available' => taxonomy_exists( $taxonomy ),
			'mode'      => $mode,
			'active'    => null,
			'chips'     => array(),
			'all_url'   => home_url( '/portfolio/' ),
			'items'     => array(),
			'total'     => 0,
			'shown'     => 0,
			'more_url'  => '',
			'current'   => 'true',
		);
		if ( ! $data['available'] ) {
			return $data;
		}

		$data['chips'] = Portfolio::categories( $taxonomy );
		$slug          = self::queriedSlug( $taxonomy ) ?? ( is_string( $attributes['category'] ?? null ) ? trim( $attributes['category'] ) : '' );
		foreach ( $data['chips'] as $chip ) {
			if ( '' !== $slug && $chip['slug'] === $slug ) {
				$data['active'] = $chip;
				break;
			}
		}

		$photos = Portfolio::photos( null === $data['active'] ? null : $data['active']['slug'], $taxonomy );
		if ( 'recent' === $mode ) {
			$limit  = is_numeric( $attributes['limit'] ?? null ) ? max( 0, (int) $attributes['limit'] ) : 0;
			$photos = $limit > 0 ? array_slice( $photos, 0, $limit ) : $photos;
		}
		foreach ( $photos as $i => $photo ) {
			$data['items'][] = array(
				'img'      => Media::photo( $photo['id'], self::ratio( $i ), self::SIZES ),
				'label'    => $photo['label'],
				'lightbox' => self::lightboxItem( $photo['id'], $photo['label'] ),
			);
		}
		$data['total'] = count( $data['items'] );
		if ( 'portfolio' === $mode ) {
			$request       = $request ?? $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- a read-only paging parameter; shown() accepts digits only.
			$data['shown'] = self::shown( $request[ self::SHOWN_PARAM ] ?? null, $data['total'] );
			$uri           = $uri ?? ( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
			if ( 1 === preg_match( '#^[/\\\\]#', $uri ) ) {
				// A path always stays on this site: `//host/…` or `\host/…` would be protocol-relative (r1 hardening).
				$uri = '/' . ltrim( $uri, '/\\' );
			}
			$active_url      = null === $data['active'] ? $data['all_url'] : $data['active']['url'];
			$data['current'] = ( null !== $data['active'] && null !== self::queriedSlug( $taxonomy ) ) || self::samePath( $active_url, $uri ) ? 'page' : 'true';
			if ( $data['shown'] < $data['total'] ) {
				$data['more_url'] = add_query_arg( self::SHOWN_PARAM, $data['shown'] + self::PAGE_SIZE, $uri );
			}
		} else {
			$data['shown'] = $data['total'];
		}
		return $data;
	}

	/**
	 * How many photos the server shows: the `?shown=` value (a whole number) rounded up to a whole page (a multiple of
	 * PAGE_SIZE, at least PAGE_SIZE: 17 → 32, 33 → 48), capped at the total. Anything else (missing, empty, negative,
	 * not a whole number, a trailing newline) gives PAGE_SIZE. paging.js shownFor() applies the same rule.
	 *
	 * @param mixed $value The raw `shown` parameter.
	 * @param int   $total Number of photos.
	 */
	public static function shown( mixed $value, int $total ): int {
		$n = self::PAGE_SIZE;
		if ( is_int( $value ) || ( is_string( $value ) && 1 === preg_match( '/^\d{1,9}\z/', $value ) ) ) {
			$n = max( self::PAGE_SIZE, (int) ( ceil( (int) $value / self::PAGE_SIZE ) * self::PAGE_SIZE ) );
		}
		return max( 0, min( $n, $total ) );
	}

	/**
	 * One lightbox photo (Lightbox.jsx): the full-size file (the prototype's 1600 px `srcFor`) and its srcset, shown at
	 * `sizes="100vw"`; the alt text as core prints it on the tile; the category label.
	 *
	 * @return array{src: string, srcset: string, alt: string, label: string}
	 */
	private static function lightboxItem( int $id, string $label ): array {
		return array(
			'src'    => (string) wp_get_attachment_image_url( $id, 'full' ),
			'srcset' => (string) wp_get_attachment_image_srcset( $id, 'full' ),
			'alt'    => trim( wp_strip_all_tags( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ),
			'label'  => $label,
		);
	}

	/** Gallery.jsx ratioFor: 4:5, 4:5, 1:1, repeated (never two squares adjacent). */
	public static function ratio( int $index ): string {
		return 2 === $index % 3 ? 'square' : 'portrait';
	}

	/** Portfolio.jsx pad2: at least two digits. */
	public static function pad2( int $n ): string {
		return str_pad( (string) $n, 2, '0', STR_PAD_LEFT );
	}

	/**
	 * The gallery's markup. Photos are already-escaped Media::photo() markup; every other value is escaped here.
	 *
	 * @param array{available: bool, mode: string, active: array{slug: string, label: string, url: string}|null, chips: list<array{slug: string, label: string, url: string}>, all_url: string, current: string, items: list<array{img: string, label: string, lightbox: array{src: string, srcset: string, alt: string, label: string}}>, total: int, shown: int, more_url: string} $data From data().
	 */
	public static function render( array $data ): string {
		if ( ! $data['available'] ) {
			return '';
		}
		if ( 'recent' === $data['mode'] ) {
			return array() === $data['items'] ? '' : self::masonry( $data['items'], $data['shown'], '' );
		}

		$title = null === $data['active'] ? __( 'All work', 'ishot-blocks' ) : $data['active']['label'];
		$out   = '<h2 id="gallery-title" class="fo-sr">' . esc_html( $title ) . '</h2>' . self::filters( $data );
		$out  .= array() === $data['items']
			? '<div class="ish-empty"><p class="body-lg">' . esc_html__( 'No work in this category yet.', 'ishot-blocks' ) . '</p>'
				. '<a class="fo-btn fo-btn--text" href="' . esc_url( $data['all_url'] ) . '">' . esc_html__( 'See all work', 'ishot-blocks' ) . '</a></div>'
			: self::masonry( $data['items'], $data['shown'], 'ish-masonry--page' );
		return $out . self::count( $data['shown'], $data['total'], $data['more_url'] );
	}

	/**
	 * `ul.fo-masonry.ish-plain`: one tile per photo; tiles after the first $shown are printed `hidden`. Then the gallery's
	 * lightbox (Gallery.jsx renders it after the list). The list is the module's region: its context names the dialog and
	 * holds the lightbox items and the translated counter and name templates.
	 *
	 * @param list<array{img: string, label: string, lightbox: array{src: string, srcset: string, alt: string, label: string}}> $items Rendered photos, their labels and lightbox items.
	 */
	private static function masonry( array $items, int $shown, string $modifier ): string {
		$id    = wp_unique_id( 'ish-lightbox-' );
		$tiles = '';
		$data  = array();
		foreach ( $items as $i => $item ) {
			$tiles .= '<li' . ( $i < $shown ? '' : ' hidden' ) . '><button type="button" class="ish-tile" data-wp-bind--aria-haspopup="state.tilePopup" data-wp-on--click="actions.open">'
				. $item['img'] . '<span class="ish-tile__cap fo-eyebrow">' . esc_html( $item['label'] ) . '</span></button></li>';
			$data[] = array(
				'src'    => esc_url_raw( $item['lightbox']['src'] ),
				'srcset' => $item['lightbox']['srcset'],
				'alt'    => $item['lightbox']['alt'],
				'label'  => $item['lightbox']['label'],
			);
		}
		/* translators: 1: photo number (two digits), 2: number of photos (two digits), 3: category name. */
		$counter = __( '%1$s / %2$s · %3$s', 'ishot-blocks' );
		/* translators: 1: category name, 2: photo number, 3: number of photos. */
		$name    = __( '%1$s photograph, %2$s of %3$s', 'ishot-blocks' );
		$context = wp_interactivity_data_wp_context(
			array(
				'lightbox' => $id,
				'items'    => $data,
				'counter'  => $counter,
				'name'     => $name,
			)
		);
		return '<ul class="fo-masonry ish-plain' . ( '' === $modifier ? '' : ' ' . $modifier ) . '" data-wp-interactive="ishot/project-gallery" ' . $context . '>' . $tiles . '</ul>'
			. self::lightbox( $id, $data[0], min( $shown, count( $data ) ), $counter, $name );
	}

	/**
	 * The lightbox dialog (Lightbox.jsx), printed `hidden` at the first photo of $total: the bar with the counter and
	 * Close (focused on open), the stage with previous and next (disabled below two photos) around an empty figure, and
	 * the caption; then (fix round 1, WCAG 4.1.3, not in the prototype) an empty, visually hidden polite live region the
	 * module fills when the photo changes. The module fills the rest on open. The document keydown listener is bound
	 * always and acts only while this dialog is open. A swipe starts on the stage and may end anywhere in the dialog.
	 *
	 * @param array{src: string, srcset: string, alt: string, label: string} $first The first photo's lightbox item.
	 */
	private static function lightbox( string $id, array $first, int $total, string $counter, string $name ): string {
		$disabled = $total < 2 ? ' disabled' : '';
		$label    = sprintf( $name, $first['label'], 1, $total );
		$count    = sprintf( $counter, self::pad2( 1 ), self::pad2( $total ), $first['label'] );
		return '<div id="' . esc_attr( $id ) . '" class="fo-lightbox" role="dialog" aria-modal="true" aria-label="' . esc_attr( $label ) . '" hidden'
			. ' data-wp-interactive="ishot/project-gallery" data-wp-on--click="actions.backdrop" data-wp-on--pointerup="actions.swipeEnd" data-wp-on--pointercancel="actions.swipeCancel" data-wp-on-document--keydown="actions.keydown">'
			. '<div class="fo-lightbox__bar"><span>' . esc_html( $count ) . '</span>'
			. '<button type="button" class="fo-icon-btn" aria-label="' . esc_attr__( 'Close', 'ishot-blocks' ) . '" data-autofocus="" data-wp-on--click="actions.close">' . Icons::svg( 'x' ) . '</button></div>'
			. '<div class="fo-lightbox__stage" data-wp-on--pointerdown="actions.swipeStart">'
			. '<button type="button" class="fo-icon-btn" aria-label="' . esc_attr__( 'Previous photograph', 'ishot-blocks' ) . '"' . $disabled . ' data-wp-on--click="actions.prev">' . Icons::svg( 'chevron-left' ) . '</button>'
			. '<figure class="ish-lb__figure"></figure>'
			. '<button type="button" class="fo-icon-btn" aria-label="' . esc_attr__( 'Next photograph', 'ishot-blocks' ) . '"' . $disabled . ' data-wp-on--click="actions.next">' . Icons::svg( 'chevron-right' ) . '</button>'
			. '</div><p class="ish-lb__caption small" aria-hidden="true">' . esc_html( $first['alt'] ) . '</p>'
			. '<p class="fo-sr" aria-live="polite" aria-atomic="true"></p></div>';
	}

	/**
	 * The filter row: "All", then one chip per category, each a link; the active one carries `aria-current` (data()'s
	 * `current`: "page" or "true", D13).
	 *
	 * @param array{active: array{slug: string, label: string, url: string}|null, chips: list<array{slug: string, label: string, url: string}>, all_url: string, current: string} $data From data().
	 */
	private static function filters( array $data ): string {
		$active = null === $data['active'] ? '' : $data['active']['slug'];
		$chips  = self::chip( __( 'All', 'ishot-blocks' ), $data['all_url'], '' === $active ? $data['current'] : '' );
		foreach ( $data['chips'] as $chip ) {
			$chips .= self::chip( $chip['label'], $chip['url'], $chip['slug'] === $active ? $data['current'] : '' );
		}
		return '<div class="fo-filters ish-filters" role="group" aria-label="' . esc_attr__( 'Filter by category', 'ishot-blocks' ) . '">' . $chips . '</div>';
	}

	/** One chip; `$current` is its aria-current value ("page" or "true"), or '' for none. */
	private static function chip( string $label, string $url, string $current ): string {
		return '<a class="fo-chip" href="' . esc_url( $url ) . '"' . ( '' === $current ? '' : ' aria-current="' . esc_attr( $current ) . '"' ) . '>' . esc_html( $label ) . '</a>';
	}

	/** Whether two addresses have the same path (query, fragment and a trailing slash ignored); '' never matches. */
	private static function samePath( string $a, string $b ): bool {
		$path = static fn( string $url ): string => untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		return '' !== $b && $path( $a ) === $path( $b );
	}

	/**
	 * `div.ish-count`: "Showing NN / NN" (aria-live) and, while photos are hidden, Load more: a link to the current
	 * address with the next `?shown=` (data()'s `more_url`; a bare `?shown=N` when none was given) that the module turns
	 * into an in-place reveal.
	 */
	private static function count( int $shown, int $total, string $more_url ): string {
		/* translators: 1: number of photos shown (two digits), 2: number of photos (two digits). */
		$template = __( 'Showing %1$s / %2$s', 'ishot-blocks' );
		$text     = '<p class="small fo-muted" aria-live="polite">' . esc_html( sprintf( $template, self::pad2( $shown ), self::pad2( $total ) ) ) . '</p>';
		if ( $shown >= $total ) {
			return '<div class="ish-count">' . $text . '</div>';
		}
		$context = wp_interactivity_data_wp_context(
			array(
				'step'          => self::PAGE_SIZE,
				'param'         => self::SHOWN_PARAM,
				'countTemplate' => $template,
			)
		);
		return '<div class="ish-count" data-wp-interactive="ishot/project-gallery" ' . $context . '>' . $text
			. '<a class="fo-btn fo-btn--secondary" href="' . esc_url( '' === $more_url ? '?' . self::SHOWN_PARAM . '=' . ( $shown + self::PAGE_SIZE ) : $more_url ) . '" data-wp-on--click="actions.more">' . esc_html__( 'Load more', 'ishot-blocks' ) . '</a></div>';
	}

	/** The slug of the queried `ishot_category` term on its archive, or null elsewhere. */
	private static function queriedSlug( string $taxonomy ): ?string {
		if ( ! is_tax( $taxonomy ) ) {
			return null;
		}
		$term = get_queried_object();
		return $term instanceof \WP_Term && $term->taxonomy === $taxonomy ? $term->slug : null;
	}
}
