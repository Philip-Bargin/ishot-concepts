<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\Portfolio;
use IShot\Blocks\ProjectGallery;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * The `ishot/project-gallery` block (Task 2.3a): the prototype's Gallery (src/components/Gallery.jsx:1-27, as
 * Home.jsx:137 uses it) and the Portfolio page's gallery (src/pages/Portfolio.jsx:29-64) at eafae59, from the
 * category-tagged attachments in menu_order (ruling R-2-10).
 *
 * Accepted differences from the prototype's markup, by ruling or brief (the "prototype" builders below print them in
 * the WordPress form, everything else as React serialises it):
 * - R-2-11, D13: the filter chips are links with `aria-current` on the active one ("page" on the chip's own address,
 *   "true" elsewhere), not buttons with `aria-pressed`; the parity tests render at the prototype page's own address;
 * - brief 2.3a: "See all work" and Load more are links (to /portfolio/ and to `?shown=N`), so both work without
 *   JavaScript; the server prints every photo, those after the first `shown` with `hidden` (the prototype renders only
 *   the visible ones), so parity is compared at 16 photos or fewer;
 * - Interactivity directives and `hidden` are WordPress-only attributes (MarkupNormaliser drops them);
 * - Task 2.3b: the server prints the lightbox dialog (`div.fo-lightbox`) after the masonry, `hidden`, and the module
 *   shows it; the prototype mounts it only while open. The section parity tests compare the markup without it, and the
 *   dialog has its own parity test (open at the first photo, Lightbox.jsx). Its figure is empty until it opens (the
 *   module adds the image, so a closed lightbox never downloads a full-size photo); and, fix round 1 (WCAG 4.1.3), it
 *   ends with a visually hidden polite live region that announces each photo change (not in the prototype);
 * - Task 2.3b, D12: without JavaScript the tiles open nothing, so the server prints them without
 *   `aria-haspopup="dialog"` (never announced as opening a dialog that cannot open); the module adds it when it starts
 *   (a `data-wp-bind--aria-haspopup` directive whose value only the browser store defines).
 */
final class ProjectGalleryBlockTest extends WP_UnitTestCase {

	private const TAXONOMY = 'ishot_category';

	/** The prototype's `categories` (src/data.js), in order: slug => label. */
	private const CATEGORIES = array(
		'portraits' => 'Portraits',
		'weddings'  => 'Weddings',
		'corporate' => 'Corporate',
		'creative'  => 'Creative concepts',
		'studio'    => 'Studio',
		'outdoor'   => 'Outdoor',
		'reels'     => 'Reels & films',
	);

	/** The prototype's `photos` (src/assets.js): key => [alt, cat, focus]. */
	private const PHOTOS = array(
		'phoneBirthday'  => array( 'Birthday concept: a gloved hand holds up a phone showing a woman with red hair tasting the frosting on a candlelit cake slice', 'creative', '50% 45%' ),
		'burgundyLounge' => array( 'Woman in a burgundy cap and sweatshirt holding a coupe glass in a dimly lit lounge', 'portraits', '45% 22%' ),
		'graduate'       => array( 'Graduate in a black blazer dress and orange stole smiling at a phone that reads Graduated', 'studio', '60% 22%' ),
		'denimSmile'     => array( 'Woman in a red cap, printed headscarf and denim jacket smiling over her shoulder outdoors', 'outdoor', '50% 38%' ),
		'redFurSofa'     => array( 'Woman with long red hair in a red faux-fur coat and lace tights seated on a velvet sofa', 'portraits', '45% 30%' ),
		'gownStair'      => array( 'Woman with copper curls in a black strapless gown posing beside a plant under a sculptural ceiling light', 'creative', '55% 45%' ),
	);

	/** The prototype's `portfolio` order (src/assets.js). */
	private const PORTFOLIO = array( 'burgundyLounge', 'phoneBirthday', 'denimSmile', 'graduate', 'gownStair', 'redFurSofa' );

	/** @var array<string, int> photo key => attachment id */
	private array $ids = array();

	/** @var array<string, int> category slug => term id */
	private array $terms = array();

	public function set_up(): void {
		parent::set_up();
		foreach ( get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_term( (int) $id, self::TAXONOMY );
		}
		foreach ( self::CATEGORIES as $slug => $label ) {
			$term                 = wp_insert_term( $label, self::TAXONOMY, array( 'slug' => $slug ) );
			$this->terms[ $slug ] = (int) $term['term_id'];
		}
	}

	public function tear_down(): void {
		unset( $_GET[ ProjectGallery::SHOWN_PARAM ] );
		$this->ids   = array();
		$this->terms = array();
		parent::tear_down();
	}

	/** An image attachment (no file needed: the markup is compared without src/srcset) with alt, focus, order and terms. */
	private function attachment( string $alt, int $menu_order, array $slugs, string $focus = '' ): int {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => 'gallery-' . wp_generate_password( 8, false ) . '.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_title'     => $alt,
				'menu_order'     => $menu_order,
			)
		);
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		if ( '' !== $focus ) {
			update_post_meta( $id, 'focus', $focus );
		}
		wp_set_object_terms( $id, $slugs, self::TAXONOMY );
		return $id;
	}

	/**
	 * The importer's model of the prototype's portfolio: menu_order = place in `portfolio` + 1. Created in reverse, so
	 * attachment ids run against the portfolio order and only menu_order can give it.
	 */
	private function seedPortfolio(): void {
		foreach ( array_reverse( self::PORTFOLIO, true ) as $i => $key ) {
			$this->ids[ $key ] = $this->attachment( self::PHOTOS[ $key ][0], $i + 1, array( self::PHOTOS[ $key ][1] ), self::PHOTOS[ $key ][2] );
		}
	}

	/** $n photos tagged `portraits`, menu_order 1..n. @return list<int> */
	private function seedMany( int $n ): array {
		$ids = array();
		for ( $i = 1; $i <= $n; $i++ ) {
			$ids[] = $this->attachment( 'Photo ' . $i, $i, array( 'portraits' ) );
		}
		return $ids;
	}

	/**
	 * Gallery.jsx's tiles for these photo keys, as React serialises them (Photo, ui.jsx:12-27).
	 *
	 * @param list<string> $keys Photo keys, in order.
	 */
	private static function prototypeTiles( array $keys ): string {
		$tiles = '';
		foreach ( $keys as $i => $key ) {
			list( $alt, $cat, $focus ) = self::PHOTOS[ $key ];
			$ratio                     = 2 === $i % 3 ? 'square' : 'portrait';
			// D12 (Task 2.3b): the server form has no aria-haspopup; the module adds it (see the class doc).
			$tiles                    .= '<li><button type="button" class="ish-tile">'
				. '<span class="fo-img ish-r-' . $ratio . '"><img src="x" srcset="x" sizes="' . ProjectGallery::SIZES . '" alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async" style="object-position:' . $focus . '"></span>'
				. '<span class="ish-tile__cap fo-eyebrow">' . esc_html( self::CATEGORIES[ $cat ] ) . '</span></button></li>';
		}
		return $tiles;
	}

	/** Home's recent work (Home.jsx:137): `<Gallery items={portfolio} />`. */
	private static function prototypeRecent( array $keys ): string {
		return '<ul class="fo-masonry ish-plain">' . self::prototypeTiles( $keys ) . '</ul>';
	}

	/**
	 * Portfolio.jsx:32-62 inside the container, for the active category ('' = all), in the R-2-11 form (see the class doc).
	 *
	 * @param list<string> $keys Photo keys shown, in order.
	 */
	private static function prototypePortfolio( array $keys, string $active = '' ): string {
		$chip  = static fn( string $label, bool $on ): string => '<a class="fo-chip" href="x"' . ( $on ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		$chips = $chip( 'All', '' === $active );
		foreach ( self::CATEGORIES as $slug => $label ) {
			$chips .= $chip( $label, $slug === $active );
		}
		$n = str_pad( (string) count( $keys ), 2, '0', STR_PAD_LEFT );
		return '<h2 id="gallery-title" class="fo-sr">' . esc_html( '' === $active ? 'All work' : self::CATEGORIES[ $active ] ) . '</h2>'
			. '<div class="fo-filters ish-filters" role="group" aria-label="Filter by category">' . $chips . '</div>'
			. ( array() === $keys
				? '<div class="ish-empty"><p class="body-lg">No work in this category yet.</p><a class="fo-btn fo-btn--text" href="/portfolio">See all work</a></div>'
				: '<ul class="fo-masonry ish-plain ish-masonry--page">' . self::prototypeTiles( $keys ) . '</ul>' )
			. '<div class="ish-count"><p class="small fo-muted" aria-live="polite">Showing ' . $n . ' / ' . $n . '</p></div>';
	}

	/**
	 * Rendered with no request address unless one is given, so Load more is the bare `?shown=N` (the address is tested
	 * on its own); the prototype-parity tests pass the page's own address, which is where the prototype section lives (D13).
	 */
	private static function html( array $attributes, array $request = array(), string $uri = '' ): string {
		return ProjectGallery::render( ProjectGallery::data( $attributes, $request, Portfolio::TAXONOMY, $uri ) );
	}

	private static function xpath( string $html ): \DOMXPath {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		return new \DOMXPath( $doc );
	}

	/** @return list<string> */
	private static function texts( \DOMXPath $xpath, string $query ): array {
		$out = array();
		foreach ( $xpath->query( $query ) as $node ) {
			$out[] = trim( $node->textContent );
		}
		return $out;
	}

	/** The lightbox dialog (`div.fo-lightbox`) in rendered markup, as HTML ('' when there is none). */
	private static function lightboxHtml( string $html ): string {
		$xpath = self::xpath( $html );
		$node  = $xpath->query( '//div[contains(concat(" ", @class, " "), " fo-lightbox ")]' )->item( 0 );
		return null === $node ? '' : (string) $node->ownerDocument->saveHTML( $node );
	}

	/** Rendered markup without the lightbox dialog (the prototype mounts it only while open; see the class doc). */
	private static function withoutLightbox( string $html ): string {
		$lightbox = self::lightboxHtml( $html );
		$doc      = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		$xpath = new \DOMXPath( $doc );
		foreach ( iterator_to_array( $xpath->query( '//div[contains(concat(" ", @class, " "), " fo-lightbox ")]' ) ) as $node ) {
			$node->parentNode->removeChild( $node );
		}
		$out = '';
		foreach ( $xpath->query( '//body' )->item( 0 )->childNodes as $child ) {
			$out .= $doc->saveHTML( $child );
		}
		return '' === $lightbox ? $html : $out;
	}

	/**
	 * Lightbox.jsx open at photo $index of these keys, as React serialises it, in the WordPress form: the figure is empty
	 * (the module adds the image when the dialog opens; see the class doc).
	 *
	 * @param list<string> $keys Photo keys, in order.
	 */
	private static function prototypeLightbox( array $keys, int $index ): string {
		list( $alt, $cat ) = self::PHOTOS[ $keys[ $index ] ];
		$label             = self::CATEGORIES[ $cat ];
		$total             = count( $keys );
		$pad               = static fn( int $n ): string => str_pad( (string) $n, 2, '0', STR_PAD_LEFT );
		$disabled          = $total < 2 ? ' disabled=""' : '';
		return '<div class="fo-lightbox" role="dialog" aria-modal="true" aria-label="' . esc_attr( $label . ' photograph, ' . ( $index + 1 ) . ' of ' . $total ) . '">'
			. '<div class="fo-lightbox__bar"><span>' . $pad( $index + 1 ) . ' / ' . $pad( $total ) . ' · ' . esc_html( $label ) . '</span>'
			. '<button type="button" class="fo-icon-btn" aria-label="Close" data-autofocus="">' . \IShot\Blocks\Icons::svg( 'x' ) . '</button></div>'
			. '<div class="fo-lightbox__stage">'
			. '<button type="button" class="fo-icon-btn" aria-label="Previous photograph"' . $disabled . '>' . \IShot\Blocks\Icons::svg( 'chevron-left' ) . '</button>'
			. '<figure class="ish-lb__figure"></figure>'
			. '<button type="button" class="fo-icon-btn" aria-label="Next photograph"' . $disabled . '>' . \IShot\Blocks\Icons::svg( 'chevron-right' ) . '</button>'
			. '</div><p class="ish-lb__caption small" aria-hidden="true">' . esc_html( $alt ) . '</p>'
			. '<p class="fo-sr" aria-live="polite" aria-atomic="true"></p></div>';
	}

	/** The masonry's Interactivity context (data-wp-context on `ul.fo-masonry`), decoded. */
	private static function galleryContext( string $html ): array {
		$tags = new \WP_HTML_Tag_Processor( $html );
		$tags->next_tag( array( 'class_name' => 'fo-masonry' ) );
		return (array) json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );
	}

	public function test_block_is_registered_as_a_section_part_not_offered_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/project-gallery' );
		$this->assertNotNull( $type );
		$this->assertSame( 3, $type->api_version );
		$this->assertFalse( $type->supports['inserter'], 'part of the recent-work and portfolio sections (brief 2.3a)' );
		$this->assertStringContainsString( 'not offered in the inserter', (string) $type->description, 'the reason is in the description' );
		$this->assertFalse( $type->supports['customClassName'] ?? true );
		$this->assertTrue( $type->supports['interactivity'] );
		$this->assertSame( array( 'recent', 'portfolio' ), $type->attributes['mode']['enum'] );
		$this->assertSame( 'recent', $type->attributes['mode']['default'] );
		$this->assertSame( '', $type->attributes['category']['default'] );
		$this->assertSame( 0, $type->attributes['limit']['default'] );
		$this->assertCount( 3, $type->editor_script_handles, 'the ServerSideRender editor and the ishot/studio and ishot/counts bindings editor sources' );
		$this->assertNotEmpty( $type->view_script_module_ids, 'Load more in place comes from an Interactivity API module' );
	}

	public function test_recent_mode_matches_the_prototype_gallery(): void {
		$this->seedPortfolio();
		$this->assertSame( MarkupNormaliser::normalise( self::prototypeRecent( self::PORTFOLIO ) ), MarkupNormaliser::normalise( self::withoutLightbox( self::html( array( 'mode' => 'recent' ) ) ) ) );
	}

	public function test_portfolio_mode_matches_the_prototype_portfolio_section(): void {
		$this->seedPortfolio();
		$here = (string) wp_parse_url( home_url( '/portfolio/' ), PHP_URL_PATH ); // The prototype's Portfolio page (D13: "page" on its own address).
		$this->assertSame( MarkupNormaliser::normalise( self::prototypePortfolio( self::PORTFOLIO ) ), MarkupNormaliser::normalise( self::withoutLightbox( self::html( array( 'mode' => 'portfolio' ), array(), $here ) ) ) );
	}

	public function test_portfolio_mode_for_a_category_matches_the_prototype_category_page(): void {
		$this->seedPortfolio();
		$html = self::html(
			array(
				'mode'     => 'portfolio',
				'category' => 'portraits',
			),
			array(),
			(string) wp_parse_url( get_term_link( $this->terms['portraits'], self::TAXONOMY ), PHP_URL_PATH ) // The category page's own address (D13).
		);
		$this->assertSame( MarkupNormaliser::normalise( self::prototypePortfolio( array( 'burgundyLounge', 'redFurSofa' ), 'portraits' ) ), MarkupNormaliser::normalise( self::withoutLightbox( $html ) ) );
	}

	/**
	 * Fix round 1 (spec M7): MarkupNormaliser drops `type`, so the tiles' `type="button"` (Gallery.jsx:17) is asserted here.
	 * Task 2.3b, D12: each tile opens the lightbox (`actions.open`), and `aria-haspopup="dialog"` comes from the module
	 * (a bind directive), never from the server, so a page without JavaScript does not announce a dialog it cannot open.
	 */
	public function test_tiles_are_type_button_dialog_buttons(): void {
		$this->seedPortfolio();
		foreach ( array( 'recent', 'portfolio' ) as $mode ) {
			$xpath = self::xpath( self::html( array( 'mode' => $mode ) ) );
			$this->assertSame( 6, $xpath->query( '//li/button[@type="button"][@class="ish-tile"][@data-wp-bind--aria-haspopup="state.tilePopup"][@data-wp-on--click="actions.open"]' )->length, $mode );
			$this->assertSame( 0, $xpath->query( '//li/button[@aria-haspopup]' )->length, "{$mode}: no static aria-haspopup (D12)" );
			$this->assertSame( 0, $xpath->query( '//button[not(@type="button")]' )->length, $mode );
		}
	}

	public function test_tiles_cycle_portrait_portrait_square(): void {
		$this->seedMany( 7 );
		$xpath = self::xpath( self::html( array( 'mode' => 'recent' ) ) );
		$ratio = array();
		foreach ( $xpath->query( '//button[@class="ish-tile"]/span[contains(@class,"fo-img")]' ) as $span ) {
			$ratio[] = trim( str_replace( 'fo-img', '', $span->getAttribute( 'class' ) ) );
		}
		$this->assertSame( array( 'ish-r-portrait', 'ish-r-portrait', 'ish-r-square', 'ish-r-portrait', 'ish-r-portrait', 'ish-r-square', 'ish-r-portrait' ), $ratio );
		$this->assertSame( 'square', ProjectGallery::ratio( 5 ) );
		$this->assertSame( 'portrait', ProjectGallery::ratio( 6 ) );
	}

	public function test_tiles_use_the_prototype_sizes_lazy_loading_and_the_focus_point(): void {
		$this->seedPortfolio();
		$tags = new \WP_HTML_Tag_Processor( self::html( array( 'mode' => 'recent' ) ) );
		$tags->next_tag( 'img' );
		$this->assertStringEndsWith( ProjectGallery::SIZES, (string) $tags->get_attribute( 'sizes' ), 'WordPress may prefix "auto, " on lazy images (Media::photo)' );
		$this->assertSame( 'lazy', $tags->get_attribute( 'loading' ) );
		$this->assertSame( 'object-position:45% 22%', $tags->get_attribute( 'style' ), 'burgundyLounge first' );
	}

	public function test_captions_are_the_first_term_label_as_plain_text(): void {
		$this->attachment( 'Reel', 1, array( 'reels' ) );
		// Two terms: the first by term_id (portraits was inserted before studio).
		$this->attachment( 'Two', 2, array( 'studio', 'portraits' ) );
		$photos = Portfolio::photos();
		$this->assertSame( array( 'reels', 'portraits' ), array_column( $photos, 'cat' ) );
		$this->assertSame( array( 'Reels & films', 'Portraits' ), array_column( $photos, 'label' ) );
		$this->assertSame( array( 'Reels & films', 'Portraits' ), self::texts( self::xpath( self::html( array( 'mode' => 'recent' ) ) ), '//span[@class="ish-tile__cap fo-eyebrow"]' ) );
		$this->assertStringContainsString( '<span class="ish-tile__cap fo-eyebrow">Reels &amp; films</span>', self::html( array( 'mode' => 'recent' ) ) );
	}

	public function test_photos_are_ordered_by_menu_order_then_id(): void {
		$this->seedPortfolio();
		$this->assertSame( array_map( fn( string $k ): int => $this->ids[ $k ], self::PORTFOLIO ), array_column( Portfolio::photos(), 'id' ) );
		$a = $this->attachment( 'Tie A', 9, array( 'studio' ) );
		$b = $this->attachment( 'Tie B', 9, array( 'studio' ) );
		$this->assertSame( array( $a, $b ), array_slice( array_column( Portfolio::photos(), 'id' ), -2 ), 'same menu_order: ID order' );
	}

	public function test_only_category_tagged_images_are_the_portfolio(): void {
		$this->seedPortfolio();
		$untagged = $this->attachment( 'Founder', 0, array() );
		$document = self::factory()->attachment->create_object(
			array(
				'file'           => 'menu.pdf',
				'post_mime_type' => 'application/pdf',
			)
		);
		wp_set_object_terms( $document, array( 'studio' ), self::TAXONOMY );
		$ids = array_column( Portfolio::photos(), 'id' );
		$this->assertNotContains( $untagged, $ids, 'no category: not portfolio (the founder photo)' );
		$this->assertNotContains( $document, $ids, 'images only' );
		$this->assertCount( 6, $ids );
	}

	public function test_the_category_attribute_filters_and_an_unknown_slug_shows_all_work(): void {
		$this->seedPortfolio();
		$creative = self::xpath(
			self::html(
				array(
					'mode'     => 'portfolio',
					'category' => 'creative',
				)
			)
		);
		$this->assertSame( array( 'Creative concepts', 'Creative concepts' ), self::texts( $creative, '//span[@class="ish-tile__cap fo-eyebrow"]' ) );
		$this->assertSame( array( 'Creative concepts' ), self::texts( $creative, '//h2[@id="gallery-title"]' ) );

		$unknown = self::xpath(
			self::html(
				array(
					'mode'     => 'portfolio',
					'category' => 'no-such-category',
				)
			)
		);
		$this->assertCount( 6, $unknown->query( '//li' ) );
		$this->assertSame( array( 'All work' ), self::texts( $unknown, '//h2[@id="gallery-title"]' ) );
		$this->assertSame( array( 'All' ), self::texts( $unknown, '//a[@aria-current="true"]' ), 'D13: not /portfolio/ itself, so the current item of the set' );

		$this->assertCount( 2, self::xpath( self::html( array( 'mode' => 'recent', 'category' => 'portraits' ) ) )->query( '//li' ), 'recent mode filters too' );
	}

	public function test_on_a_category_archive_the_queried_term_wins_over_the_attribute(): void {
		$this->seedPortfolio();
		$this->go_to( add_query_arg( self::TAXONOMY, 'portraits', home_url( '/' ) ) );
		$this->assertTrue( is_tax( self::TAXONOMY ) );
		$data = ProjectGallery::data(
			array(
				'mode'     => 'portfolio',
				'category' => 'creative',
			),
			array()
		);
		$this->assertSame( 'portraits', $data['active']['slug'] ?? null );
		$xpath = self::xpath( ProjectGallery::render( $data ) );
		$this->assertSame( array( 'Portraits' ), self::texts( $xpath, '//a[@aria-current="page"]' ) );
		$this->assertSame( array( 'Portraits', 'Portraits' ), self::texts( $xpath, '//span[@class="ish-tile__cap fo-eyebrow"]' ) );
	}

	/**
	 * Owner decision D13: the chips are navigation links, so the active one is aria-current="page" only when its address is
	 * the page being viewed (path compared; query, fragment and a trailing slash ignored), and "true" on any other page.
	 */
	public function test_d13_aria_current_is_page_only_on_the_chips_own_address(): void {
		$this->seedPortfolio();
		$current = static function ( array $attributes, string $uri ): array {
			$xpath = self::xpath( ProjectGallery::render( ProjectGallery::data( $attributes, array(), Portfolio::TAXONOMY, $uri ) ) );
			$out   = array();
			foreach ( $xpath->query( '//a[@class="fo-chip"][@aria-current]' ) as $chip ) {
				$out[] = trim( $chip->textContent ) . '=' . $chip->getAttribute( 'aria-current' );
			}
			return $out;
		};
		$portfolio = (string) wp_parse_url( home_url( '/portfolio/' ), PHP_URL_PATH );
		$outdoor   = (string) wp_parse_url( get_term_link( $this->terms['outdoor'], self::TAXONOMY ), PHP_URL_PATH );
		$all       = array( 'mode' => 'portfolio' );
		$cat       = array(
			'mode'     => 'portfolio',
			'category' => 'outdoor',
		);

		$this->assertSame( array( 'All=page' ), $current( $all, $portfolio ), '"All" on /portfolio/' );
		$this->assertSame( array( 'All=page' ), $current( $all, untrailingslashit( $portfolio ) . '?shown=32#x' ), 'query, fragment and trailing slash ignored' );
		$this->assertSame( array( 'All=true' ), $current( $all, '/about/' ), '"All" on another page' );
		$this->assertSame( array( 'All=true' ), $current( $all, $portfolio . 'outdoor/extra/' ), 'a longer path is another page' );
		$this->assertSame( array( 'All=true' ), $current( $all, '' ), 'no request address' );
		$this->assertSame( array( 'Outdoor=page' ), $current( $cat, $outdoor ), 'the category chip on its own archive address' );
		$this->assertSame( array( 'Outdoor=true' ), $current( $cat, $portfolio ), 'the category attribute on /portfolio/' );
		$this->assertSame( array( 'Outdoor=true' ), $current( $cat, '//evil.example' . $outdoor ), 'a protocol-relative address is normalised to a path first' );
	}

	public function test_chips_are_real_term_links_every_term_listed_and_exactly_one_current(): void {
		$this->seedPortfolio();
		$xpath = self::xpath(
			self::html(
				array(
					'mode'     => 'portfolio',
					'category' => 'outdoor',
				)
			)
		);
		$group = $xpath->query( '//div[@class="fo-filters ish-filters"][@role="group"][@aria-label="Filter by category"]' );
		$this->assertSame( 1, $group->length );
		$chips = $xpath->query( './a[@class="fo-chip"]', $group->item( 0 ) );
		$this->assertSame( 8, $chips->length, 'All + seven categories, the empty ones (weddings, corporate, reels) included' );
		$this->assertSame( 0, $xpath->query( '//*[@aria-pressed]' )->length, 'aria-pressed is invalid on a link (R-2-11)' );
		$this->assertSame( array( 'Outdoor' ), self::texts( $xpath, '//a[@class="fo-chip"][@aria-current]' ) );
		$this->assertSame( array( 'Outdoor' ), self::texts( $xpath, '//a[@class="fo-chip"][@aria-current="true"]' ), 'D13: the attribute on another page is "true", not "page"' );

		$this->assertSame( 'All', trim( $chips->item( 0 )->textContent ) );
		$this->assertSame( home_url( '/portfolio/' ), $chips->item( 0 )->getAttribute( 'href' ) );
		$i = 1;
		foreach ( self::CATEGORIES as $slug => $label ) {
			$this->assertSame( $label, trim( $chips->item( $i )->textContent ) );
			$this->assertSame( get_term_link( $this->terms[ $slug ], self::TAXONOMY ), $chips->item( $i )->getAttribute( 'href' ), "{$slug} links to its archive" );
			++$i;
		}

		$all = self::xpath( self::html( array( 'mode' => 'portfolio' ) ) );
		$this->assertSame( array( 'All' ), self::texts( $all, '//a[@aria-current]' ), 'no category: "All" is current' );
		$this->assertSame( array( 'All' ), self::texts( $all, '//a[@aria-current="true"]' ), 'D13: off /portfolio/ it is "true"' );
	}

	public function test_a_category_with_no_photo_shows_the_empty_state(): void {
		$this->seedPortfolio();
		$html  = self::html(
			array(
				'mode'     => 'portfolio',
				'category' => 'weddings',
			)
		);
		$xpath = self::xpath( $html );
		$this->assertSame( 0, $xpath->query( '//ul' )->length, 'no masonry' );
		$this->assertStringContainsString( '<div class="ish-empty"><p class="body-lg">No work in this category yet.</p><a class="fo-btn fo-btn--text" href="' . home_url( '/portfolio/' ) . '">See all work</a></div>', $html );
		$this->assertSame( array( 'Showing 00 / 00' ), self::texts( $xpath, '//div[@class="ish-count"]/p' ) );
		$this->assertSame( 0, $xpath->query( '//a[contains(@class,"fo-btn--secondary")]' )->length, 'no Load more' );
		$this->assertSame( array( 'Weddings' ), self::texts( $xpath, '//h2' ) );
	}

	public function test_the_count_is_two_digit_and_aria_live(): void {
		$this->seedPortfolio();
		$xpath = self::xpath( self::html( array( 'mode' => 'portfolio' ) ) );
		$count = $xpath->query( '//div[@class="ish-count"]/p[@class="small fo-muted"][@aria-live="polite"]' );
		$this->assertSame( 1, $count->length );
		$this->assertSame( 'Showing 06 / 06', trim( $count->item( 0 )->textContent ) );
		// Fix round 1 (quality M9): at 6 photos there is nothing to load and nothing for the module to do.
		$this->assertSame( 0, $xpath->query( '//a[contains(@class,"fo-btn--secondary")]' )->length, 'no Load more' );
		$this->assertSame( 0, $xpath->query( '//ul/li[@hidden]' )->length );
		$this->assertSame( 0, $xpath->query( '//div[contains(concat(" ", normalize-space(@class), " "), " ish-count ")][@data-wp-interactive]' )->length, 'no Load more context (the masonry is interactive for the lightbox, Task 2.3b)' );
		$this->assertSame( '06', ProjectGallery::pad2( 6 ) );
		$this->assertSame( '120', ProjectGallery::pad2( 120 ) );
	}

	public function test_twenty_photos_show_sixteen_hide_four_and_load_more_links_to_shown_32(): void {
		$this->seedMany( 20 );
		$html  = self::html( array( 'mode' => 'portfolio' ) );
		$xpath = self::xpath( $html );
		$this->assertSame( 20, $xpath->query( '//ul/li' )->length, 'every photo is printed' );
		$this->assertSame( 4, $xpath->query( '//ul/li[@hidden]' )->length );
		$this->assertSame( 16, $xpath->query( '//ul/li[not(@hidden)]' )->length );
		$this->assertSame( 0, $xpath->query( '//ul/li[position() <= 16][@hidden]' )->length, 'the first 16 are the visible ones' );
		$this->assertSame( array( 'Showing 16 / 20' ), self::texts( $xpath, '//div[@class="ish-count"]/p' ) );
		$more = $xpath->query( '//div[@class="ish-count"]/a[@class="fo-btn fo-btn--secondary"]' );
		$this->assertSame( 1, $more->length );
		$this->assertSame( '?shown=32', $more->item( 0 )->getAttribute( 'href' ), 'works without JavaScript' );
		$this->assertSame( 'Load more', trim( $more->item( 0 )->textContent ) );
		$this->assertSame( 'actions.more', $more->item( 0 )->getAttribute( 'data-wp-on--click' ) );

		$tags = new \WP_HTML_Tag_Processor( $html );
		$tags->next_tag( array( 'class_name' => 'ish-count' ) );
		$this->assertSame( 'ishot/project-gallery', $tags->get_attribute( 'data-wp-interactive' ) );
		$context = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );
		$this->assertSame( 16, $context['step'] );
		$this->assertSame( 'shown', $context['param'] );
		$this->assertSame( 'Showing %1$s / %2$s', $context['countTemplate'] );
	}

	public function test_shown_999_is_capped_at_the_total(): void {
		$this->seedMany( 20 );
		$xpath = self::xpath( self::html( array( 'mode' => 'portfolio' ), array( 'shown' => '999' ) ) );
		$this->assertSame( 0, $xpath->query( '//ul/li[@hidden]' )->length );
		$this->assertSame( array( 'Showing 20 / 20' ), self::texts( $xpath, '//div[@class="ish-count"]/p' ) );
		$this->assertSame( 0, $xpath->query( '//a[contains(@class,"fo-btn--secondary")]' )->length, 'nothing left to load' );
		$this->assertSame( 20, ProjectGallery::shown( '999', 20 ) );
	}

	/** Fix round 1 (quality M4): `?shown=` is rounded up to a whole page of 16, then capped at the total. */
	public function test_shown_rounds_up_to_a_whole_page_and_is_capped(): void {
		$this->assertSame( 20, ProjectGallery::shown( '20', 20 ), '20 → 32, capped at 20' );
		$this->assertSame( 32, ProjectGallery::shown( '20', 40 ) );
		$this->assertSame( 32, ProjectGallery::shown( '17', 100 ) );
		$this->assertSame( 48, ProjectGallery::shown( '33', 100 ) );
		$this->assertSame( 32, ProjectGallery::shown( '32', 100 ), 'a whole page stays' );
		$this->assertSame( 32, ProjectGallery::shown( 17, 100 ) );

		$this->seedMany( 40 );
		$xpath = self::xpath( self::html( array( 'mode' => 'portfolio' ), array( 'shown' => '20' ) ) );
		$this->assertSame( 32, $xpath->query( '//ul/li[not(@hidden)]' )->length );
		$this->assertSame( array( 'Showing 32 / 40' ), self::texts( $xpath, '//div[@class="ish-count"]/p' ) );
		$this->assertSame( '?shown=48', $xpath->query( '//a[contains(@class,"fo-btn--secondary")]' )->item( 0 )->getAttribute( 'href' ), 'the next whole page' );
	}

	/** Fix round 1 (quality M1 / spec M2): Load more keeps the page's other query arguments. */
	public function test_load_more_keeps_the_other_query_arguments(): void {
		$this->seedMany( 20 );
		foreach ( array(
			'/portfolio/?foo=bar&shown=16'   => '/portfolio/?foo=bar&shown=32',
			'/?ishot_category=portraits'     => '/?ishot_category=portraits&shown=32',
			'/?page_id=7&preview=true#top'   => '/?page_id=7&preview=true&shown=32#top',
		) as $uri => $expected ) {
			$data = ProjectGallery::data( array( 'mode' => 'portfolio' ), array(), Portfolio::TAXONOMY, $uri );
			$this->assertSame( $expected, $data['more_url'], $uri );
			$more = self::xpath( ProjectGallery::render( $data ) )->query( '//a[contains(@class,"fo-btn--secondary")]' );
			$this->assertSame( $expected, $more->item( 0 )->getAttribute( 'href' ), "{$uri}: printed escaped, read back the same" );
		}
		$this->assertStringContainsString( 'href="/portfolio/?foo=bar&#038;shown=32"', ProjectGallery::render( ProjectGallery::data( array( 'mode' => 'portfolio' ), array(), Portfolio::TAXONOMY, '/portfolio/?foo=bar' ) ) );
	}

	/** Fix round 2 (spec M3, quality m1): a protocol-relative request URI never makes Load more leave the site. */
	public function test_load_more_stays_on_this_site_for_a_protocol_relative_request_uri(): void {
		$this->seedMany( 20 );
		foreach ( array(
			'//evil.example/portfolio/'      => '/evil.example/portfolio/?shown=32',
			'///evil.example/portfolio/?a=1' => '/evil.example/portfolio/?a=1&shown=32',
			'\\evil.example/portfolio/'    => '/evil.example/portfolio/?shown=32',
			'/\\evil.example/'             => '/evil.example/?shown=32',
		) as $uri => $expected ) {
			$data = ProjectGallery::data( array( 'mode' => 'portfolio' ), array(), Portfolio::TAXONOMY, $uri );
			$this->assertSame( $expected, $data['more_url'], $uri );
			$this->assertStringStartsNotWith( '//', $data['more_url'] );
		}
	}

	/** Fix round 2 (spec M7): the production path, `$_SERVER['REQUEST_URI']` through wp_unslash and esc_url_raw, via do_blocks. */
	public function test_load_more_reads_the_real_request_uri_through_do_blocks(): void {
		$this->seedMany( 20 );
		$saved = $_SERVER['REQUEST_URI'] ?? null;
		try {
			$_SERVER['REQUEST_URI'] = '/portfolio/?foo=bar';
			$html                   = do_blocks( '<!-- wp:ishot/project-gallery {"mode":"portfolio"} /-->' );
			$_SERVER['REQUEST_URI'] = '//evil.example/portfolio/';
			$evil                   = do_blocks( '<!-- wp:ishot/project-gallery {"mode":"portfolio"} /-->' );
		} finally {
			if ( null === $saved ) {
				unset( $_SERVER['REQUEST_URI'] );
			} else {
				$_SERVER['REQUEST_URI'] = $saved;
			}
		}
		$this->assertStringContainsString( 'href="/portfolio/?foo=bar&#038;shown=32"', $html );
		$this->assertStringContainsString( 'Showing 16 / 20', $html );
		$this->assertStringContainsString( 'href="/evil.example/portfolio/?shown=32"', $evil );
	}

	/** @return array<string, array{mixed}> */
	public static function invalidShown(): array {
		return array(
			'missing'          => array( null ),
			'empty'            => array( '' ),
			'word'             => array( 'abc' ),
			'negative'         => array( '-5' ),
			'zero'             => array( '0' ),
			'decimal'          => array( '16.5' ),
			'exponent'         => array( '1e3' ),
			'spaces'           => array( ' 32' ),
			'trailing newline' => array( "32\n" ),
			'array'            => array( array( '32' ) ),
			'below a page'     => array( '5' ),
			'too many digits'  => array( '99999999999999999999' ),
		);
	}

	/** @dataProvider invalidShown */
	public function test_invalid_shown_values_give_sixteen( mixed $value ): void {
		$this->seedMany( 20 );
		$this->assertSame( 16, ProjectGallery::shown( $value, 20 ) );
		$xpath = self::xpath( self::html( array( 'mode' => 'portfolio' ), array( 'shown' => $value ) ) );
		$this->assertSame( 4, $xpath->query( '//ul/li[@hidden]' )->length );
		$this->assertSame( array( 'Showing 16 / 20' ), self::texts( $xpath, '//div[@class="ish-count"]/p' ) );
	}

	public function test_shown_is_read_from_the_request_by_default(): void {
		$this->seedMany( 20 );
		$_GET['shown'] = '32';
		$html          = do_blocks( '<!-- wp:ishot/project-gallery {"mode":"portfolio"} /-->' );
		$this->assertStringNotContainsString( '<li hidden>', $html );
		$this->assertStringContainsString( 'Showing 20 / 20', $html );
	}

	public function test_no_load_more_at_or_below_sixteen_photos(): void {
		$this->seedMany( 16 );
		$html  = self::html( array( 'mode' => 'portfolio' ) );
		$xpath = self::xpath( $html );
		$this->assertSame( 0, $xpath->query( '//ul/li[@hidden]' )->length );
		$this->assertSame( 0, $xpath->query( '//a[contains(@class,"fo-btn--secondary")]' )->length );
		$this->assertSame( array( 'Showing 16 / 16' ), self::texts( $xpath, '//div[@class="ish-count"]/p' ) );
		$this->assertSame( 0, $xpath->query( '//div[contains(concat(" ", normalize-space(@class), " "), " ish-count ")][@data-wp-interactive]' )->length, 'no Load more for the module (the masonry is interactive for the lightbox, Task 2.3b)' );
	}

	public function test_recent_mode_shows_every_photo_or_the_first_limit(): void {
		$this->seedMany( 20 );
		$this->assertSame( 20, self::xpath( self::html( array( 'mode' => 'recent' ) ) )->query( '//li[not(@hidden)]' )->length, 'no paging in recent work' );
		$limited = self::xpath(
			self::html(
				array(
					'mode'  => 'recent',
					'limit' => 3,
				)
			)
		);
		$this->assertSame( array( 'Photo 1', 'Photo 2', 'Photo 3' ), array_map( static fn( $img ) => $img->getAttribute( 'alt' ), iterator_to_array( $limited->query( '//img' ) ) ) );
		$this->assertSame( 0, $limited->query( '//h2|//div[@class="ish-count"]|//div[contains(@class,"fo-filters")]' )->length, 'recent work is the masonry only' );
	}

	public function test_recent_mode_prints_nothing_without_photos(): void {
		$this->assertSame( '', self::html( array( 'mode' => 'recent' ) ) );
		$this->assertSame( '', trim( do_blocks( '<!-- wp:ishot/project-gallery /-->' ) ) );
	}

	public function test_without_the_category_taxonomy_the_block_prints_nothing(): void {
		$this->seedPortfolio();
		foreach ( array( 'recent', 'portfolio' ) as $mode ) {
			$data = ProjectGallery::data( array( 'mode' => $mode ), array(), 'ishot_no_such_taxonomy' );
			$this->assertFalse( $data['available'] );
			$this->assertSame( '', ProjectGallery::render( $data ), $mode );
		}
		$this->assertSame( array(), Portfolio::photos( null, 'ishot_no_such_taxonomy' ) );
		$this->assertSame( array(), Portfolio::categories( 'ishot_no_such_taxonomy' ) );
	}

	public function test_an_unknown_mode_falls_back_to_recent_and_malformed_attributes_never_fail(): void {
		$this->seedPortfolio();
		$this->assertSame( 'recent', ProjectGallery::data( array( 'mode' => 'project' ), array() )['mode'], 'the project mode is not built (R-2-12)' );
		$data = ProjectGallery::data(
			array(
				'mode'     => array( 'x' ),
				'category' => array( 'portraits' ),
				'limit'    => 'lots',
			),
			array()
		);
		$this->assertSame( 'recent', $data['mode'] );
		$this->assertNull( $data['active'] );
		$this->assertSame( 6, $data['total'] );
	}

	public function test_the_block_renders_through_do_blocks(): void {
		$this->seedPortfolio();
		$html = do_blocks( '<!-- wp:ishot/project-gallery {"mode":"portfolio","category":"portraits"} /-->' );
		$this->assertSame( MarkupNormaliser::normalise( self::prototypePortfolio( array( 'burgundyLounge', 'redFurSofa' ), 'portraits' ) ), MarkupNormaliser::normalise( self::withoutLightbox( trim( $html ) ) ) );
	}

	public function test_values_are_escaped(): void {
		$html = ProjectGallery::render(
			array(
				'available' => true,
				'mode'      => 'portfolio',
				'active'    => array(
					'slug'  => 'x',
					'label' => '<script>t</script>',
					'url'   => 'javascript:alert(1)',
				),
				'chips'     => array(
					array(
						'slug'  => 'x',
						'label' => '<b>chip</b>',
						'url'   => 'javascript:alert(1)',
					),
				),
				'all_url'   => '/portfolio/',
				'items'     => array(
					array(
						'img'      => '<span class="fo-img ish-r-portrait"></span>',
						'label'    => '"><script>',
						'lightbox' => array(
							'src'    => 'javascript:alert(1)',
							'srcset' => '"><script>',
							'alt'    => '<script>alt</script>',
							'label'  => '"><script>',
						),
					),
				),
				'total'     => 1,
				'shown'     => 1,
				'more_url'  => '',
				'current'   => '"><script>',
			)
		);
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
	}

	/** Task 2.3b (Lightbox.jsx, brief): the hidden dialog shell is the prototype's lightbox open at the first photo. */
	public function test_the_lightbox_shell_matches_the_prototype_lightbox_at_the_first_photo(): void {
		$this->seedPortfolio();
		$html     = self::html( array( 'mode' => 'recent' ) );
		$lightbox = self::lightboxHtml( $html );
		$this->assertNotSame( '', $lightbox );
		$this->assertSame( MarkupNormaliser::normalise( self::prototypeLightbox( self::PORTFOLIO, 0 ) ), MarkupNormaliser::normalise( $lightbox ) );

		$xpath  = self::xpath( $html );
		$dialog = $xpath->query( '//div[@class="fo-lightbox"]' );
		$this->assertSame( 1, $dialog->length, 'one dialog per gallery' );
		$dialog = $dialog->item( 0 );
		$this->assertTrue( $dialog->hasAttribute( 'hidden' ), 'server-rendered hidden' );
		$this->assertSame( 'ishot/project-gallery', $dialog->getAttribute( 'data-wp-interactive' ) );
		$this->assertSame( 'actions.backdrop', $dialog->getAttribute( 'data-wp-on--click' ) );
		$this->assertSame( 'actions.keydown', $dialog->getAttribute( 'data-wp-on-document--keydown' ) );
		$this->assertSame( self::galleryContext( $html )['lightbox'], $dialog->getAttribute( 'id' ), 'the masonry names its dialog' );
		$this->assertSame( 'ul', $dialog->previousSibling->nodeName, 'after the masonry, as the prototype (Gallery.jsx)' );
		$this->assertSame( 3, $xpath->query( '//div[@class="fo-lightbox"]//button[@type="button"][@class="fo-icon-btn"]' )->length );
		$this->assertSame( 0, $xpath->query( '//div[@class="fo-lightbox"]//button[@disabled]' )->length, 'six photos: previous and next work' );
		$close = $xpath->query( '//div[@class="fo-lightbox__bar"]/button' )->item( 0 );
		$this->assertTrue( $close->hasAttribute( 'data-autofocus' ), 'focus goes to Close' );
		$this->assertSame( 'actions.close', $close->getAttribute( 'data-wp-on--click' ) );
		$this->assertSame( array( 'actions.prev', 'actions.next' ), array_map( static fn( $b ) => $b->getAttribute( 'data-wp-on--click' ), iterator_to_array( $xpath->query( '//div[@class="fo-lightbox__stage"]/button' ) ) ) );
		$stage = $xpath->query( '//div[@class="fo-lightbox__stage"]' )->item( 0 );
		$this->assertSame( 'actions.swipeStart', $stage->getAttribute( 'data-wp-on--pointerdown' ) );
		// Fix round 1: a swipe that starts on the stage may end anywhere in the dialog (the bar, the caption).
		$this->assertSame( 'actions.swipeEnd', $dialog->getAttribute( 'data-wp-on--pointerup' ) );
		$this->assertFalse( $stage->hasAttribute( 'data-wp-on--pointerup' ) );
		$this->assertSame( 'actions.swipeCancel', $dialog->getAttribute( 'data-wp-on--pointercancel' ), 'a cancelled pointer drops the swipe' );
		// Fix round 1 (WCAG 4.1.3): an empty, visually hidden polite live region, last in the dialog.
		$live = $xpath->query( '//div[@class="fo-lightbox"]/p[@class="fo-sr"][@aria-live="polite"][@aria-atomic="true"]' );
		$this->assertSame( 1, $live->length );
		$this->assertSame( '', $live->item( 0 )->textContent );
		$this->assertSame( $live->item( 0 ), $dialog->lastChild );
		$this->assertSame( 0, $xpath->query( '//figure[@class="ish-lb__figure"]/*' )->length, 'no image until it opens' );
	}

	/** Task 2.3b: the masonry's context holds one lightbox item per tile, in tile order, with the tile's alt and caption. */
	public function test_the_context_items_match_the_tiles(): void {
		$this->seedPortfolio();
		foreach ( array( 'recent', 'portfolio' ) as $mode ) {
			$html    = self::html( array( 'mode' => $mode ) );
			$context = self::galleryContext( $html );
			$xpath   = self::xpath( $html );
			$this->assertSame( 'ishot/project-gallery', $xpath->query( '//ul[contains(@class,"fo-masonry")]' )->item( 0 )->getAttribute( 'data-wp-interactive' ), $mode );
			$tiles = $xpath->query( '//button[@class="ish-tile"]' );
			$this->assertCount( $tiles->length, $context['items'], $mode );
			foreach ( self::PORTFOLIO as $i => $key ) {
				$item = $context['items'][ $i ];
				$this->assertSame( array( 'src', 'srcset', 'alt', 'label' ), array_keys( $item ) );
				$this->assertSame( $tiles->item( $i )->getElementsByTagName( 'img' )->item( 0 )->getAttribute( 'alt' ), $item['alt'], "{$mode} {$key}" );
				$this->assertSame( self::PHOTOS[ $key ][0], $item['alt'] );
				$this->assertSame( trim( $tiles->item( $i )->getElementsByTagName( 'span' )->item( 1 )->textContent ), $item['label'] );
				$this->assertSame( (string) wp_get_attachment_image_url( $this->ids[ $key ], 'full' ), $item['src'], 'the full-size image (Lightbox.jsx srcFor 1600)' );
				$this->assertNotSame( '', $item['src'] );
				$this->assertSame( (string) wp_get_attachment_image_srcset( $this->ids[ $key ], 'full' ), $item['srcset'] );
			}
			$this->assertSame( '%1$s / %2$s · %3$s', $context['counter'] );
			$this->assertSame( '%1$s photograph, %2$s of %3$s', $context['name'] );
		}
	}

	/** Task 2.3b (Lightbox.jsx `disabled={total < 2}`): one photo, the studio category of the portfolio-studio fixture. */
	public function test_a_single_photo_lightbox_disables_previous_and_next(): void {
		$this->seedPortfolio();
		$html  = self::html(
			array(
				'mode'     => 'portfolio',
				'category' => 'studio',
			)
		);
		$xpath = self::xpath( $html );
		$this->assertSame( MarkupNormaliser::normalise( self::prototypeLightbox( array( 'graduate' ), 0 ) ), MarkupNormaliser::normalise( self::lightboxHtml( $html ) ) );
		$this->assertSame( 2, $xpath->query( '//div[@class="fo-lightbox__stage"]/button[@disabled]' )->length );
		$this->assertSame( array( '01 / 01 · Studio' ), self::texts( $xpath, '//div[@class="fo-lightbox__bar"]/span' ) );
		$this->assertCount( 1, self::galleryContext( $html )['items'] );
	}

	/** Task 2.3b: the shell counts the photos shown (Load more adds to them); the context still holds every tile's item. */
	public function test_the_portfolio_lightbox_counts_the_shown_photos_and_sits_before_the_count(): void {
		$this->seedMany( 20 );
		$html  = self::html( array( 'mode' => 'portfolio' ) );
		$xpath = self::xpath( $html );
		$this->assertSame( array( '01 / 16 · Portraits' ), self::texts( $xpath, '//div[@class="fo-lightbox__bar"]/span' ) );
		$this->assertSame( 'Portraits photograph, 1 of 16', $xpath->query( '//div[@class="fo-lightbox"]' )->item( 0 )->getAttribute( 'aria-label' ) );
		$this->assertCount( 20, self::galleryContext( $html )['items'], 'one item per tile, hidden ones too: the module uses the shown ones' );
		$dialog = $xpath->query( '//div[@class="fo-lightbox"]' )->item( 0 );
		$this->assertSame( 'ul', $dialog->previousSibling->nodeName );
		$this->assertSame( 'ish-count', $dialog->nextSibling->getAttribute( 'class' ), 'Gallery.jsx renders it before the count (Portfolio.jsx)' );
	}

	public function test_no_lightbox_without_photos(): void {
		$this->seedPortfolio();
		$this->assertSame( '', self::lightboxHtml( self::html( array( 'mode' => 'portfolio', 'category' => 'weddings' ) ) ), 'the empty state has nothing to open' );
		$this->assertSame( '', self::html( array( 'mode' => 'recent', 'category' => 'weddings' ) ) );
	}

	/**
	 * Task 2.3b, D12 (no JavaScript): through do_blocks (the server's directive processing) the tiles carry no
	 * aria-haspopup, because only the browser store defines `state.tilePopup`; the dialog stays hidden.
	 */
	public function test_d12_without_javascript_tiles_do_not_announce_a_dialog(): void {
		$this->seedPortfolio();
		$html  = do_blocks( '<!-- wp:ishot/project-gallery {"mode":"recent"} /-->' );
		$xpath = self::xpath( $html );
		$this->assertSame( 6, $xpath->query( '//button[@class="ish-tile"]' )->length );
		$this->assertSame( 0, $xpath->query( '//*[@aria-haspopup]' )->length );
		$this->assertSame( 1, $xpath->query( '//div[@class="fo-lightbox"][@hidden]' )->length );
		$view = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/project-gallery/view.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$this->assertMatchesRegularExpression( "/tilePopup: 'dialog'/", $view, 'the module announces the dialog once it can open it' );
	}

	/** Two galleries on one page each name their own dialog. */
	public function test_each_gallery_has_its_own_dialog(): void {
		$this->seedPortfolio();
		$a = self::galleryContext( self::html( array( 'mode' => 'recent' ) ) )['lightbox'];
		$b = self::galleryContext( self::html( array( 'mode' => 'recent' ) ) )['lightbox'];
		$this->assertMatchesRegularExpression( '/^ish-lightbox-\d+$/', $a );
		$this->assertNotSame( $a, $b );
	}

	/** The module (view.js) does what the brief asks of Load more with JavaScript; its pure rules are node-tested (tests/blocks/gallery-paging.test.mjs). */
	public function test_the_module_reveals_in_place_moves_focus_and_replaces_the_address(): void {
		$view = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/project-gallery/view.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$this->assertMatchesRegularExpression( '/preventDefault\(\)/', $view );
		// D15: from WordPress 6.8 an action that calls preventDefault() synchronously is wrapped in withSyncEvent(); the
		// namespace import keeps the module loading on 6.7, which has no such export (a named import would not link).
		$this->assertMatchesRegularExpression( "/import \* as \w+ from '@wordpress\/interactivity'/", $view );
		$this->assertMatchesRegularExpression( '/more: syncEvent\(/', $view );
		$this->assertMatchesRegularExpression( "/removeAttribute\(\s*'hidden'\s*\)/", $view );
		// D11: focus without the browser's own scroll, then scrolled clear of the sticky bars (WCAG 2.4.11).
		$this->assertMatchesRegularExpression( '/\.focus\(\s*\{\s*preventScroll: true\s*\}\s*\)/', $view );
		$this->assertMatchesRegularExpression( '/clearOfStickyBars\(\s*tile\s*\)/', $view );
		$this->assertMatchesRegularExpression( '/history\.replaceState/', $view );
		$this->assertStringContainsString( "store( 'ishot/project-gallery'", $view );
		// Task 2.3b, D15: the lightbox's keyboard handler (Escape, Tab wrap) and backdrop click are synchronous too.
		$this->assertMatchesRegularExpression( '/keydown: syncEvent\(/', $view );
		$this->assertMatchesRegularExpression( '/document\.body\.style\.overflow = .hidden./', $view, 'body scroll lock' );
	}
}
