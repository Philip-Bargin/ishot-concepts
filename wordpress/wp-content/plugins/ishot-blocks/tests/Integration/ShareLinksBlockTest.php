<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\Icons;
use IShot\Blocks\ShareLinks;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use WP_Block;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 2.5: the `ishot/share-links` block (R-2-20), the prototype's Share (src/pages/Article.jsx:26-56 at eafae59): the
 * "Share" eyebrow, WhatsApp and email share links built from the post's title and permalink, a Copy link button
 * (Interactivity API module) and the status line that says "Link copied.". Without a post it prints nothing.
 */
final class ShareLinksBlockTest extends WP_UnitTestCase {

	/** A title with an ampersand, both quote kinds and non-ASCII letters. */
	private const TITLE = 'Wear & tear: "what" to wear — café, it\'s Ñandú';

	private static function block( int $post_id ): string {
		$parsed = parse_blocks( '<!-- wp:ishot/share-links /-->' )[0];
		return trim( ( new WP_Block( $parsed, array( 'postId' => $post_id ) ) )->render() );
	}

	/** A published post, viewed on its own page (the block shares only on singular views, fix round 1 M-2). */
	private function post( string $title = self::TITLE ): int {
		$id = self::factory()->post->create(
			array(
				'post_title'  => $title,
				'post_status' => 'publish',
			)
		);
		$this->go_to( get_permalink( $id ) );
		return $id;
	}

	/** Article.jsx Share as React serialises it, for that WhatsApp and mailto href (as printed). */
	private static function prototype( string $whatsapp, string $mailto ): string {
		return '<div class="ish-stack"><p class="fo-eyebrow">Share</p><div class="ish-social">'
			. '<a class="fo-icon-btn" href="' . $whatsapp . '" target="_blank" rel="noopener noreferrer" aria-label="Share on WhatsApp (opens in a new tab)">' . Icons::svg( 'whatsapp' ) . '</a>'
			. '<a class="fo-icon-btn" href="' . $mailto . '" aria-label="Share by email">' . Icons::svg( 'mail' ) . '</a>'
			. '<button type="button" class="fo-icon-btn" aria-label="Copy link">' . Icons::svg( 'link-2' ) . '</button>'
			. '</div><p class="small fo-muted" role="status"></p></div>';
	}

	/** The render without the Interactivity directives and the Copy link button's server-side `hidden` (its safe state). */
	private static function withoutDirectives( string $html ): string {
		$html = (string) preg_replace( '/(<button type="button" class="fo-icon-btn" aria-label="Copy link") hidden/', '$1', $html );
		return (string) preg_replace( '/\sdata-wp-[a-z-]+(?:="[^"]*"|=\'[^\']*\')?/', '', $html );
	}

	/** @return array{whatsapp: string, mailto: string} The two share hrefs as the browser reads them. */
	private static function hrefs( string $html ): array {
		$tags = new \WP_HTML_Tag_Processor( $html );
		$out  = array();
		foreach ( array( 'whatsapp', 'mailto' ) as $key ) {
			$tags->next_tag( 'a' );
			$out[ $key ] = (string) $tags->get_attribute( 'href' );
		}
		return $out;
	}

	public function test_block_is_registered_with_post_context_and_offered_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/share-links' );
		$this->assertNotNull( $type );
		$this->assertSame( 3, $type->api_version );
		$this->assertSame( array( 'postId' ), $type->uses_context );
		$this->assertTrue( $type->supports['inserter'] );
		$this->assertStringContainsString( 'offered in the inserter', (string) $type->description );
		$this->assertTrue( $type->supports['interactivity'] );
		$this->assertNotEmpty( $type->editor_script_handles );
		$this->assertNotEmpty( $type->view_script_module_ids, 'Copy link comes from an Interactivity API module' );
	}

	public function test_the_share_urls_encode_the_title_and_permalink(): void {
		$id    = $this->post();
		$url   = get_permalink( $id );
		$hrefs = self::hrefs( self::block( $id ) );
		$this->assertSame( 'https://wa.me/?text=' . rawurlencode( self::TITLE . ' ' . $url ), $hrefs['whatsapp'] );
		$this->assertSame( 'mailto:?subject=' . rawurlencode( self::TITLE ) . '&body=' . rawurlencode( $url ), $hrefs['mailto'] );
		$this->assertStringContainsString( '%26', $hrefs['whatsapp'], 'the ampersand is encoded, not a parameter separator' );
		$this->assertStringContainsString( '%22', $hrefs['whatsapp'] );
		$this->assertStringContainsString( '%27', $hrefs['whatsapp'] );
		$this->assertStringContainsString( '%C3%A9', $hrefs['whatsapp'], 'é as UTF-8' );
		$this->assertStringContainsString( '%E2%80%94', $hrefs['whatsapp'], 'the em dash as UTF-8' );
	}

	public function test_markup_matches_the_prototype(): void {
		$id   = $this->post( 'Plain title' );
		$url  = get_permalink( $id );
		$html = self::block( $id );
		$wa   = esc_url( 'https://wa.me/?text=' . rawurlencode( 'Plain title ' . $url ) );
		$mail = esc_url( 'mailto:?subject=' . rawurlencode( 'Plain title' ) . '&body=' . rawurlencode( $url ), array( 'mailto' ) );
		$this->assertSame( MarkupNormaliser::normalise( self::prototype( $wa, $mail ) ), MarkupNormaliser::normalise( self::withoutDirectives( $html ) ) );
		$this->assertSame( self::prototype( $wa, $mail ), self::withoutDirectives( $html ), 'exact markup once the directives are removed' );
		$this->assertStringNotContainsString( ' id=', $html, 'no ids, so two share stacks on one page never collide' );
	}

	public function test_copy_is_wired_to_the_module_with_the_permalink_and_an_empty_status(): void {
		$id   = $this->post();
		$tags = new \WP_HTML_Tag_Processor( self::block( $id ) );
		$tags->next_tag( 'div' );
		$this->assertSame( 'ishot/share-links', $tags->get_attribute( 'data-wp-interactive' ) );
		$context = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );
		$this->assertSame( get_permalink( $id ), $context['url'] );
		$this->assertSame( 'Link copied.', $context['copied'] );
		$this->assertSame( '', $context['message'] );
		$this->assertSame( 'callbacks.start', $tags->get_attribute( 'data-wp-init' ), 'the module reveals Copy link' );
		$tags->next_tag( 'button' );
		$this->assertSame( 'actions.copy', $tags->get_attribute( 'data-wp-on--click' ) );
		$this->assertTrue( $tags->get_attribute( 'hidden' ), 'fix round 1 (M-1): printed hidden; without JavaScript or the Clipboard API it could do nothing' );
		$tags->next_tag( 'p' );
		$this->assertSame( 'status', $tags->get_attribute( 'role' ) );
		$this->assertSame( 'context.message', $tags->get_attribute( 'data-wp-text' ) );
	}

	public function test_title_markup_is_dropped_from_the_shared_text(): void {
		$id = $this->post( 'Bold <b>title</b> &amp; more' );
		$this->assertSame( 'mailto:?subject=' . rawurlencode( 'Bold title & more' ) . '&body=' . rawurlencode( get_permalink( $id ) ), self::hrefs( self::block( $id ) )['mailto'] );
	}

	public function test_no_post_prints_nothing(): void {
		$this->assertSame( '', trim( do_blocks( '<!-- wp:ishot/share-links /-->' ) ), 'no postId context' );
		$this->assertSame( '', self::block( 0 ) );
		$this->assertSame( '', self::block( 999999 ), 'a post that does not exist' );
		$this->assertSame( '', ShareLinks::render( ShareLinks::data( 0 ) ) );
	}

	/**
	 * Fix round 1 (review 2.5 r0 M-2): outside a single post or page the block prints nothing, even though the global post
	 * (the main loop's) is set and render_block() passes it as postId context: it would share an unrelated post.
	 */
	public function test_outside_a_singular_view_nothing_is_printed(): void {
		$this->post( 'First' );
		$this->post( 'Second' );
		$this->go_to( home_url( '/' ) );
		$this->assertFalse( is_singular() );
		$this->assertTrue( have_posts() );
		the_post(); // the global post is a loop post now
		$this->assertGreaterThan( 0, get_the_ID() );
		$this->assertSame( '', trim( do_blocks( '<!-- wp:ishot/share-links /-->' ) ), 'no global-post fallback, no injected context' );
		$this->assertSame( '', self::block( get_the_ID() ), 'not even with postId context' );
		wp_reset_postdata();
	}

	/** On a single post the block shares that post, from context or (without context) the global post. */
	public function test_on_a_single_post_it_shares_that_post(): void {
		$id = $this->post( 'Single' );
		$this->go_to( get_permalink( $id ) );
		$this->assertTrue( is_singular() );
		the_post();
		$expected = 'mailto:?subject=' . rawurlencode( 'Single' ) . '&body=' . rawurlencode( get_permalink( $id ) );
		$this->assertSame( $expected, self::hrefs( trim( do_blocks( '<!-- wp:ishot/share-links /-->' ) ) )['mailto'] );
		$this->assertSame( $expected, self::hrefs( self::block( $id ) )['mailto'] );
		wp_reset_postdata();
	}

	/** The editor preview (REST block renderer, post_id given): the post the renderer set up is shared. */
	public function test_the_editor_preview_shares_the_post_being_edited(): void {
		$id = $this->post( 'Edited' );
		$this->assertSame( $id, ShareLinks::postIdFor( array(), false, true, $id ), 'the renderer\'s post' );
		$this->assertSame( 0, ShareLinks::postIdFor( array(), false, false, $id ), 'neither singular nor the renderer: nothing' );
		$this->assertSame( $id, ShareLinks::postIdFor( array( 'postId' => $id ), true, false, 0 ), 'context first' );
		$this->assertSame( 0, ShareLinks::postIdFor( array( 'postId' => $id ), false, false, 0 ), 'context ignored outside singular views' );
	}
}
