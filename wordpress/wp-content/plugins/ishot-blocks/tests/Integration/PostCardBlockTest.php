<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\Icons;
use IShot\Blocks\PostCard;
use IShot\Blocks\Posts;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use IShot\Blocks\Tests\Support\PrototypeContent;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 3.5a: the `ishot/post-card` block (R-3-8): BlogCard (src/components/ui.jsx:284-304 at eafae59) and the
 * journal's featured article (src/pages/Journal.jsx:59-81), for the post of a Query Loop (block context `postId`).
 */
final class PostCardBlockTest extends WP_UnitTestCase {

	use PrototypeContent;

	private const TITLE   = 'What to wear for your portrait session';
	private const EXCERPT = 'Colours, textures and fit that photograph well, and what to leave at home.';
	private const NOTICE  = 'These posts show how the journal looks.';

	private int $photo = 0;

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/journal/%postname%/' );
		$this->photo = $this->seedAttachment( self::$photos['burgundyLounge'][0], 1, array(), '45% 22%' );
	}

	/** @param array<string, mixed> $args Overrides of the post; `cat` and `thumb` too. */
	private function post( array $args = array() ): int {
		$args = array_merge(
			array(
				'post_title'   => self::TITLE,
				'post_name'    => 'what-to-wear',
				'post_excerpt' => self::EXCERPT,
				'post_content' => '<!-- wp:paragraph --><p>' . trim( str_repeat( 'word ', 201 ) ) . '</p><!-- /wp:paragraph -->',
				'post_date'    => '2026-11-02 09:00:00',
				'post_status'  => 'publish',
				'cat'          => 'Guides',
				'thumb'        => $this->photo,
			),
			$args
		);
		$cat   = $args['cat'];
		$thumb = $args['thumb'];
		unset( $args['cat'], $args['thumb'] );
		$id = self::factory()->post->create( $args );
		wp_set_object_terms( $id, '' === $cat ? array() : array( (int) ( get_term_by( 'name', $cat, 'category' )->term_id ?? self::factory()->category->create( array( 'name' => $cat ) ) ) ), 'category' );
		if ( $thumb > 0 ) {
			set_post_thumbnail( $id, $thumb );
		}
		return $id;
	}


	private static function classes( \DOMXPath $xpath, string $query ): array {
		$out = array();
		foreach ( $xpath->query( $query ) as $node ) {
			$out[] = trim( $node->nodeName . '.' . str_replace( ' ', '.', $node->getAttribute( 'class' ) ), '.' );
		}
		return $out;
	}

	public function test_block_is_registered_for_query_loops_and_not_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/post-card' );
		$this->assertNotNull( $type );
		$this->assertContains( 'postId', $type->uses_context );
		$this->assertFalse( $type->supports['inserter'] );
		$this->assertSame( array( 'card', 'featured' ), $type->attributes['variant']['enum'] );
		$this->assertSame( 'card', $type->attributes['variant']['default'] );
		$this->assertSame( 'Read the guide', $type->attributes['linkText']['default'] );
		$this->assertSame( '', $type->attributes['notice']['default'] );
	}

	/** ui.jsx:284-304. */
	public function test_card_is_the_prototype_blog_card(): void {
		$id   = $this->post();
		$html = PostCard::render( array(), $id );
		$this->assertSame(
			MarkupNormaliser::normalise(
				'<a class="fo-card" href="' . get_permalink( $id ) . '">' . \IShot\Blocks\Media::photo( $this->photo, 'blog', PostCard::CARD_SIZES, false, '' )
				. '<span class="fo-card__meta"><span class="fo-eyebrow">Guides</span><span aria-hidden="true">·</span><span>2 min read</span></span>'
				. '<h3 class="fo-card__title">' . self::TITLE . '</h3><p class="fo-card__text ish-clamp-2">' . self::EXCERPT . '</p>'
				. '<time class="fo-card__meta" datetime="2026-11-02">2 Nov 2026</time></a>'
			),
			MarkupNormaliser::normalise( $html )
		);
		$this->assertStringContainsString( 'href="' . esc_url( (string) get_permalink( $id ) ) . '"', $html );
		$img = self::xpath( $html )->query( '//img' )->item( 0 );
		$this->assertSame( '', $img->getAttribute( 'alt' ), 'decorative: the title names the link' );
		$this->assertStringEndsWith( '(min-width: 1024px) 33vw, (min-width: 768px) 50vw, 100vw', $img->getAttribute( 'sizes' ) );
	}

	/** Journal.jsx:59-81. */
	public function test_featured_is_the_prototype_featured_article_after_its_notice(): void {
		$id = $this->post();
		update_post_meta( $id, 'content_status', 'placeholder' );
		$html = PostCard::render( array( 'variant' => 'featured', 'notice' => self::NOTICE ), $id );
		$this->assertStringStartsWith( \IShot\Blocks\Notice::forPost( $id, self::NOTICE ) . '<article class="ish-featured">', $html );
		$xpath = self::xpath( $html );
		$this->assertSame( array( 'span.fo-img.ish-r-blog', 'div.ish-stack.ish-stack--lg' ), self::classes( $xpath, '//article/*' ) );
		$this->assertSame( array( 'p.fo-card__meta', 'h2.fo-h2', 'p.body-lg.fo-muted', 'time.small.fo-muted', 'a.fo-btn.fo-btn--text' ), self::classes( $xpath, '//article/div/*' ) );
		$img = $xpath->query( '//article//img' )->item( 0 );
		$this->assertSame( self::$photos['burgundyLounge'][0], $img->getAttribute( 'alt' ), 'the photo\'s own alt' );
		$this->assertStringEndsWith( '(min-width: 1024px) 58vw, 100vw', $img->getAttribute( 'sizes' ) );
		$this->assertSame( array( 'Guides', '·', '2 min read' ), self::texts( $xpath, '//article/div/p[1]/span' ) );
		$this->assertSame( array( self::TITLE ), self::texts( $xpath, '//h2[@id="featured-title"]' ) );
		$this->assertSame( array( '2 Nov 2026' ), self::texts( $xpath, '//time[@datetime="2026-11-02"]' ) );
		$link = $xpath->query( '//article//a' )->item( 0 );
		$this->assertSame( get_permalink( $id ), $link->getAttribute( 'href' ) );
		$this->assertStringContainsString( '>Read the guide ' . Icons::svg( 'arrow-right' ) . '<span class="fo-sr">: ' . self::TITLE . '</span></a>', $html );
	}

	public function test_featured_without_a_placeholder_has_no_notice_and_the_link_text_can_change(): void {
		$html = PostCard::render( array( 'variant' => 'featured', 'notice' => self::NOTICE, 'linkText' => 'Read <b>on</b>' ), $this->post() );
		$this->assertStringStartsWith( '<article class="ish-featured">', $html );
		$this->assertStringContainsString( '>Read &lt;b&gt;on&lt;/b&gt; <svg', $html );
	}

	public function test_no_thumbnail_no_category_and_no_excerpt_leave_no_empty_markup(): void {
		$id = $this->post( array( 'cat' => '', 'thumb' => 0, 'post_excerpt' => '', 'post_content' => '' ) );
		foreach ( array( 'card', 'featured' ) as $variant ) {
			$html = PostCard::render( array( 'variant' => $variant ), $id );
			$this->assertStringContainsString( \IShot\Blocks\Media::placeholder( 'blog' ), $html, $variant );
			$this->assertStringNotContainsString( 'fo-eyebrow', $html, $variant );
			$this->assertStringNotContainsString( '·', $html, $variant );
			$this->assertStringContainsString( '<span>1 min read</span>', $html, 'at least one minute' );
			$this->assertStringNotContainsString( 'fo-card__text', $html );
			$this->assertStringNotContainsString( 'body-lg', $html );
		}
	}

	public function test_a_post_without_its_own_excerpt_shows_the_start_of_its_content_as_text(): void {
		$id = $this->post( array( 'post_excerpt' => '', 'post_content' => '<!-- wp:paragraph --><p>Bring <em>two</em> outfits.</p><!-- /wp:paragraph -->' ) );
		$this->assertSame( array( 'Bring two outfits.' ), self::texts( self::xpath( PostCard::render( array(), $id ) ), '//p' ) );
	}

	public function test_a_password_protected_post_shows_no_text_of_its_own(): void {
		$id = $this->post( array( 'post_password' => 'secret' ) );
		foreach ( array( 'card', 'featured' ) as $variant ) {
			$html = PostCard::render( array( 'variant' => $variant ), $id );
			$this->assertStringNotContainsString( 'Colours, textures', $html );
			$this->assertStringNotContainsString( 'protected post', $html );
			$this->assertStringContainsString( self::TITLE, $html );
		}
	}

	public function test_text_is_escaped_and_an_untitled_post_still_names_its_link(): void {
		$id   = $this->post( array( 'post_title' => 'Fish & "chips"', 'post_excerpt' => 'a < b & c', 'cat' => 'Q & A' ) );
		$html = PostCard::render( array(), $id );
		$this->assertStringContainsString( '<h3 class="fo-card__title">Fish &amp; &quot;chips&quot;</h3>', $html );
		$this->assertStringContainsString( '<span class="fo-eyebrow">Q &amp; A</span>', $html );
		$this->assertStringContainsString( '<h3 class="fo-card__title">(no title)</h3>', PostCard::render( array(), $this->post( array( 'post_title' => '', 'post_name' => 'x' ) ) ) );
	}

	public function test_no_post_prints_nothing_and_malformed_attributes_never_fail(): void {
		$this->assertSame( '', PostCard::render( array(), 0 ) );
		$this->assertSame( '', PostCard::render( array(), 99999999 ) );
		$id = $this->post();
		$this->assertSame( PostCard::render( array(), $id ), PostCard::render( array( 'variant' => array( 'x' ) ), $id ) );
		$this->assertStringContainsString( 'Read the guide', PostCard::render( array( 'variant' => 'featured', 'notice' => 5, 'linkText' => array() ), $id ) );
	}

	/** @return array<string, array{string, int}> */
	public static function lengths(): array {
		return array(
			'empty'                 => array( '', 1 ),
			'one word'              => array( '<p>one</p>', 1 ),
			'200 words'             => array( '<p>' . str_repeat( 'w ', 200 ) . '</p>', 1 ),
			'201 words'             => array( '<p>' . str_repeat( 'w ', 201 ) . '</p>', 2 ),
			'words split by a tag'  => array( str_repeat( '<p>w</p>', 401 ), 3 ),
			'comments do not count' => array( str_repeat( '<!-- wp:paragraph {"a":"b c d"} -->', 300 ), 1 ),
			'accented words'        => array( str_repeat( 'déjà ', 201 ), 2 ),
		);
	}

	/** @dataProvider lengths */
	public function test_read_minutes( string $content, int $minutes ): void {
		$this->assertSame( $minutes, Posts::readMinutes( $this->post( array( 'post_content' => $content ) ) ) );
	}

	public function test_inside_a_query_loop_each_card_is_its_own_post(): void {
		$old  = $this->post( array( 'post_title' => 'Older', 'post_name' => 'older', 'post_date' => '2026-09-27 09:00:00' ) );
		$new  = $this->post();
		$html = do_blocks( '<!-- wp:query {"queryId":1,"query":{"perPage":3,"offset":0,"postType":"post","order":"desc","orderBy":"date","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:ishot/post-card /--><!-- /wp:post-template --></div><!-- /wp:query -->' );
		$hrefs = array();
		foreach ( self::xpath( $html )->query( '//li/a[@class="fo-card"]' ) as $a ) {
			$hrefs[] = $a->getAttribute( 'href' );
		}
		$this->assertSame( array( get_permalink( $new ), get_permalink( $old ) ), $hrefs );
	}
}
