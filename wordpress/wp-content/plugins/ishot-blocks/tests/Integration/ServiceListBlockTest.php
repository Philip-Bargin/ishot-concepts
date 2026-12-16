<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\ServiceList;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use IShot\Blocks\Tests\Support\PrototypeContent;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 2.4a: the `ishot/service-list` block, the Services page's service details (src/pages/Services.jsx:21-47 at
 * eafae59): one `article.ish-detail.ish-split` per published service (reversed on odd places), its photo or the
 * portrait placeholder, numeral and tag, category bar, title, the content as text and "Book this". No price, deposit
 * or inclusions are printed (R-2-15); "Book this" always prints (R-2-16).
 *
 * Accepted differences from the prototype's markup: the article id is the service's slug (the prototype's data id,
 * `s1`…), and "Book this" links `/book/?service={post ID}` (the prototype: `/book?service=s1`).
 */
final class ServiceListBlockTest extends WP_UnitTestCase {

	use PrototypeContent;

	/** Photo default sizes (ui.jsx:12). */
	private const SIZES = '(min-width: 768px) 50vw, 100vw';

	public function set_up(): void {
		parent::set_up();
		// The seeded services are imported placeholders (content_status = placeholder): shown only where placeholders may
		// be published, a local preview site here (the hook is restored after each test). The D31 tests turn it off.
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_true' );
		foreach ( get_posts( array( 'post_type' => 'ishot_service', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
		$this->seedCategories();
		$this->seedPhotos();
	}

	/** Services.jsx:26-46 for these keys, as React serialises it, in the WordPress form (see the class doc). */
	private function prototypeList( array $keys ): string {
		$out = '';
		foreach ( $keys as $i => $key ) {
			list( $slug, $title, , $tag, $cat, , $photo, $long ) = self::$services[ $key ];
			$media = null === $photo
				? '<span class="fo-img fo-img--ph ish-r-portrait" data-ratio="4:5" aria-hidden="true"></span>'
				: '<span class="fo-img ish-r-portrait"><img src="x" srcset="x" sizes="' . self::SIZES . '" alt="' . esc_attr( self::$photos[ $photo ][0] ) . '" loading="lazy" decoding="async" style="object-position:' . self::$photos[ $photo ][2] . '"></span>';
			$out  .= '<article id="' . $slug . '" class="ish-detail ish-split' . ( $i % 2 ? ' ish-split--reverse' : '' ) . '" aria-labelledby="' . $slug . '-title">' . $media
				. '<div class="ish-stack ish-stack--lg"><p class="fo-eyebrow ish-detail__eyebrow"><span class="fo-numeral">' . self::pad2( $i + 1 ) . '</span> ' . esc_html( $tag ) . '</p>'
				. '<span class="fo-catbar" data-cat="' . $cat . '" aria-hidden="true"></span>'
				. '<h3 id="' . $slug . '-title" class="ish-h3">' . esc_html( $title ) . '</h3>'
				. '<p class="body-lg fo-muted">' . esc_html( $long ) . '</p>'
				. '<div class="ish-actions"><a href="x" class="fo-btn fo-btn--secondary">Book this</a></div></div></article>';
		}
		return $out;
	}

	private static function block( array $attributes = array() ): string {
		return trim( do_blocks( '<!-- wp:ishot/service-list ' . ( array() === $attributes ? '' : wp_json_encode( $attributes ) . ' ' ) . '/-->' ) );
	}

	public function test_block_is_registered_as_a_section_part_not_offered_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/service-list' );
		$this->assertNotNull( $type );
		$this->assertSame( 3, $type->api_version );
		$this->assertFalse( $type->supports['inserter'] );
		$this->assertStringContainsString( 'not offered in the inserter', (string) $type->description );
		$this->assertSame( array(), $type->attributes['ids']['default'] );
		$this->assertNotEmpty( $type->editor_script_handles );
		$this->assertEmpty( $type->view_script_module_ids, 'server-rendered only' );
	}

	public function test_the_list_matches_the_prototype_service_details(): void {
		$this->seedServices();
		$html = self::block();
		$this->assertSame( MarkupNormaliser::normalise( $this->prototypeList( array_keys( self::$services ) ) ), MarkupNormaliser::normalise( $html ) );
		$xpath = self::xpath( $html );
		$this->assertSame( array( 'birthday-portrait', 'weddings-engagements', 'corporate-executive', 'creative-direction', 'video-reels', 'studio-outdoor' ), array_map( static fn( $a ) => $a->getAttribute( 'id' ), iterator_to_array( $xpath->query( '//article' ) ) ) );
		$this->assertSame( array( 'portraits', 'weddings', 'corporate', 'creative', 'reels', 'studio' ), array_map( static fn( $s ) => $s->getAttribute( 'data-cat' ), iterator_to_array( $xpath->query( '//span[@class="fo-catbar"]' ) ) ) );
	}

	public function test_book_this_links_to_the_booking_page_with_the_service_id(): void {
		$this->seedServices();
		$hrefs = array_map( static fn( $a ) => $a->getAttribute( 'href' ), iterator_to_array( self::xpath( self::block() )->query( '//a' ) ) );
		$this->assertSame( array_map( static fn( $id ) => home_url( '/book/?service=' . $id ), array_map( fn( $k ) => $this->service_ids[ $k ], array_keys( self::$services ) ) ), $hrefs );
	}

	public function test_odd_places_reverse_the_split(): void {
		$this->seedServices();
		$classes = array_map( static fn( $a ) => $a->getAttribute( 'class' ), iterator_to_array( self::xpath( self::block() )->query( '//article' ) ) );
		$this->assertSame( array( 'ish-detail ish-split', 'ish-detail ish-split ish-split--reverse', 'ish-detail ish-split', 'ish-detail ish-split ish-split--reverse', 'ish-detail ish-split', 'ish-detail ish-split ish-split--reverse' ), $classes );
	}

	public function test_a_service_without_a_photo_shows_the_portrait_placeholder(): void {
		$this->seedServices();
		$xpath = self::xpath( self::block( array( 'ids' => array( $this->service_ids['s2'] ) ) ) );
		$this->assertSame( 1, $xpath->query( '//article/span[@class="fo-img fo-img--ph ish-r-portrait"][@data-ratio="4:5"][@aria-hidden="true"]' )->length );
		$this->assertSame( 0, $xpath->query( '//img' )->length );
	}

	public function test_explicit_ids_keep_their_order_and_drafts_are_excluded(): void {
		$this->seedServices();
		wp_update_post( array( 'ID' => $this->service_ids['s5'], 'post_status' => 'draft' ) );
		$html = self::block( array( 'ids' => array( $this->service_ids['s6'], $this->service_ids['s5'], $this->service_ids['s1'] ) ) );
		$this->assertSame( array( 'Studio & outdoor sessions', 'Birthday & portrait photography' ), self::texts( self::xpath( $html ), '//h3' ) );
		$this->assertSame( array( '01 Sessions', '02 Portraits' ), self::texts( self::xpath( $html ), '//p[contains(@class,"ish-detail__eyebrow")]' ) );
		$this->assertCount( 5, self::xpath( self::block() )->query( '//article' ) );
	}

	public function test_the_text_is_the_content_without_markup(): void {
		$id = $this->seedService( 'multi', 'Multi', 1, '', 'Tag' );
		wp_update_post( array( 'ID' => $id, 'post_content' => "<!-- wp:paragraph -->\n<p>One <em>two</em>.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Three.</p>\n<!-- /wp:paragraph -->" ) );
		$this->assertSame( array( 'One two. Three.' ), self::texts( self::xpath( self::block() ), '//p[contains(@class,"body-lg")]' ) );
		$this->assertStringNotContainsString( '<em>', self::block() );
	}

	public function test_an_empty_content_or_tag_prints_no_empty_text(): void {
		$this->seedService( 'bare', 'Bare', 1 );
		$xpath = self::xpath( self::block() );
		$this->assertSame( 0, $xpath->query( '//p[contains(@class,"body-lg")]' )->length, 'no empty paragraph' );
		$this->assertSame( array( '01' ), self::texts( $xpath, '//p[contains(@class,"ish-detail__eyebrow")]' ) );
		$this->assertSame( 0, $xpath->query( '//span[@class="fo-catbar"][@data-cat]' )->length, 'no category: no colour key' );
		$this->assertSame( 1, $xpath->query( '//span[@class="fo-catbar"]' )->length );
		$this->assertSame( array( 'Book this' ), self::texts( $xpath, '//a' ), 'Book this always prints (R-2-16)' );
	}

	public function test_no_price_deposit_or_inclusions_are_printed(): void {
		$this->seedServices();
		foreach ( $this->service_ids as $id ) {
			// The booking fields iShot Booking keeps on a service (Fields, ServiceCatalog::fromPost): none is printed.
			update_post_meta( $id, 'price_from', 424242424 );
			update_post_meta( $id, 'deposit_amount', 313131313 );
			update_post_meta( $id, 'duration_min', 1439 );
			update_post_meta( $id, 'inclusions', array( 'Forty edited photos' ) );
		}
		$html = self::block();
		foreach ( array( '424242424', '424,242,424', '313131313', 'Forty edited photos', 'price', 'deposit', 'LRD' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $html );
		}
		$this->assertStringNotContainsString( '1439', wp_strip_all_tags( $html ), 'no session length (the text only: ids in links may hold any digits)' );
	}

	public function test_nothing_is_printed_without_published_services(): void {
		$this->assertSame( '', self::block() );
		$this->seedServices( 'draft' );
		$this->assertSame( '', self::block() );
	}

	public function test_values_are_escaped(): void {
		$html = ServiceList::render(
			array(
				array(
					'id'    => 7,
					'slug'  => '"><script>',
					'title' => '<script>t</script>',
					'short' => '',
					'tag'   => '<b>tag</b>',
					'cat'   => '"><script>',
					'icon'  => '',
					'thumb' => 0,
					'long'  => '<img src=x onerror=alert(1)>',
				),
			)
		);
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringNotContainsString( '<img', $html );
	}
}
