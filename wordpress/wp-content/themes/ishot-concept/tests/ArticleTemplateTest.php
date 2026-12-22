<?php
/**
 * Task 3.5b: the journal article (`templates/single-post.html`), src/pages/Article.jsx:58-141 at eafae59.
 *
 * @package IShot\Theme
 */

use IShot\Blocks\Tests\Support\PrototypeContent;
use IShot\Blocks\Tests\Support\ValidBlockMarkup;

/** The article template. */
final class ArticleTemplateTest extends WP_UnitTestCase {
	use PrototypeContent;
	use ValidBlockMarkup;

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/journal/%postname%/' );
		$this->seedPhotos();
	}

	public function tear_down(): void {
		unset( $GLOBALS['_wp_current_template_id'], $GLOBALS['_wp_current_template_content'] );
		parent::tear_down();
	}

	/** @param array<string, mixed> $args wp_insert_post() fields. */
	private function post( int $n, array $args = array(), bool $photo = true ): int {
		$id = self::factory()->post->create(
			$args + array(
				'post_title'   => "Post $n",
				'post_name'    => "post-$n",
				'post_excerpt' => "Excerpt $n",
				'post_date'    => sprintf( '2026-11-%02d 09:00:00', 20 - $n ),
				'post_content' => '<!-- wp:paragraph --><p>Body text.</p><!-- /wp:paragraph --><!-- wp:heading --><h2 class="wp-block-heading">Part</h2><!-- /wp:heading -->',
			)
		);
		if ( $photo ) {
			set_post_thumbnail( $id, $this->photo_ids['burgundyLounge'] );
		}
		return $id;
	}

	private function request( int $id ): DOMXPath {
		$this->go_to( get_permalink( $id ) );
		get_single_template();
		$this->assertSame( get_stylesheet() . '//single-post', $GLOBALS['_wp_current_template_id'] ?? '' );
		return self::xpath( (string) get_the_block_template_html() );
	}

	/** @return list<string> Titles of the related cards. */
	private static function related( DOMXPath $xpath ): array {
		return self::texts( $xpath, '//section[@aria-labelledby="related-title"]//ul[contains(@class,"fo-grid") and contains(@class,"ish-grid-3")]/li/a[@class="fo-card"]/h3' );
	}

	public function test_the_template_saves_as_written(): void {
		$this->assertValidBlockMarkup( (string) file_get_contents( get_theme_file_path( 'templates/single-post.html' ) ), 'single-post' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
	}

	public function test_the_article_is_the_prototype_page(): void {
		$id = $this->post( 1 );
		$this->post( 2 );
		update_post_meta( $id, 'content_status', 'placeholder' );
		$xpath = $this->request( $id );

		$this->assertSame( array( 'Post 1' ), self::texts( $xpath, '//h1' ), 'one h1' );
		$main = array();
		foreach ( $xpath->query( '//main/*' ) as $el ) {
			$main[] = $el->nodeName . '#' . $el->getAttribute( 'aria-labelledby' );
		}
		$this->assertSame( array( 'article#article-title', 'section#related-title', 'section#cta-title' ), $main );
		$this->assertSame( 1, $xpath->query( '//article//h1[@id="article-title"]' )->length );

		$text = '//article/header[contains(@class,"ish-title")]/div[contains(@class,"fo-container--text") and contains(@class,"ish-stack--lg")]';
		$this->assertSame( array( 'Sample content. This post demonstrates the article template.' ), self::texts( $xpath, $text . '/*[1][contains(@class,"fo-alert")]' ) );
		$this->assertSame( 1, $xpath->query( $text . '/*[2][self::p and @class="fo-eyebrow"]' )->length );
		$this->assertSame( 1, $xpath->query( $text . '/*[3][self::h1 and contains(@class,"fo-h1")]' )->length );
		$this->assertSame( 1, $xpath->query( $text . '/*[4][@class="ish-byline"]' )->length );

		$photo = $xpath->query( '//article/div[contains(@class,"ish-media-band")]/div[contains(@class,"fo-container--content")]//*[contains(@class,"ish-r-wide")]//img' );
		$this->assertSame( 1, $photo->length );
		$this->assertSame( '(min-width: 1152px) 1152px, 100vw', $photo->item( 0 )->getAttribute( 'sizes' ) );
		$this->assertSame( 'high', $photo->item( 0 )->getAttribute( 'fetchpriority' ) );

		$body = '//article/div[last()]/div[contains(@class,"fo-container--text") and contains(@class,"ish-stack--lg")]';
		$this->assertSame( array( 'Excerpt 1' ), self::texts( $xpath, $body . '/*[1][self::p and @class="lead"]' ) );
		$this->assertSame( 1, $xpath->query( $body . '/*[2][contains(@class,"fo-prose")]/h2' )->length );
		$this->assertSame( array( 'Share' ), self::texts( $xpath, $body . '/*[3]/p[@class="fo-eyebrow"]' ) );

		$this->assertSame( array( 'Keep reading' ), self::texts( $xpath, '//section[@aria-labelledby="related-title"]//div[contains(@class,"fo-heading")]/p' ) );
		$this->assertSame( array( "Let's create that magic" ), self::texts( $xpath, '//h2[@id="cta-title"]' ) );
	}

	public function test_related_posts_are_the_three_newest_others(): void {
		$ids = array_map( fn( int $n ): int => $this->post( $n ), range( 1, 5 ) );
		stick_post( $ids[4] );
		$this->assertSame( array( 'Post 1', 'Post 3', 'Post 4' ), self::related( $this->request( $ids[1] ) ) );
		$this->assertSame( array( 'Post 2', 'Post 3', 'Post 4' ), self::related( $this->request( $ids[0] ) ) );
	}

	public function test_a_lone_post_has_no_related_section(): void {
		$xpath = $this->request( $this->post( 1 ) );
		$this->assertSame( 0, $xpath->query( '//*[@id="related-title"]' )->length );
		$this->assertSame( 2, $xpath->query( '//main/*' )->length );
	}

	public function test_a_post_without_photo_or_excerpt_prints_no_empty_band_or_lead(): void {
		$xpath = $this->request( $this->post( 1, array( 'post_excerpt' => '' ), false ) );
		$this->assertSame( 0, $xpath->query( '//*[contains(@class,"ish-media-band")] | //article//p[@class="lead"]' )->length );
	}

	public function test_a_protected_post_keeps_its_text_and_excerpt_back(): void {
		$xpath = $this->request( $this->post( 1, array( 'post_password' => 'x' ) ) );
		$this->assertSame( 1, $xpath->query( '//article//input[@type="password"]' )->length );
		$this->assertStringNotContainsString( 'Body text.', $xpath->document->textContent );
		$this->assertStringNotContainsString( 'Excerpt 1', $xpath->document->textContent );
	}

	/** Review 3.5b r0, I-1: services are public and have no template of their own, so they use the plain single. */
	public function test_a_service_page_is_not_an_article(): void {
		$this->post( 1 );
		$id = self::factory()->post->create( array( 'post_type' => 'ishot_service', 'post_title' => 'Birthday portrait', 'post_content' => '<!-- wp:paragraph --><p>Details.</p><!-- /wp:paragraph -->' ) );
		$this->go_to( get_permalink( $id ) );
		get_single_template();
		$this->assertSame( get_stylesheet() . '//single', $GLOBALS['_wp_current_template_id'] ?? '' );
		$xpath = self::xpath( (string) get_the_block_template_html() );
		$this->assertSame( array( 'Birthday portrait' ), self::texts( $xpath, '//h1' ) );
		$this->assertSame( array( 'Details.' ), self::texts( $xpath, '//main//*[contains(@class,"fo-prose")]/p' ) );
		$this->assertSame( 0, $xpath->query( '//main//article | //main//*[contains(@class,"ish-byline") or contains(@class,"ish-social") or contains(@class,"ish-related")]' )->length );
	}
}
