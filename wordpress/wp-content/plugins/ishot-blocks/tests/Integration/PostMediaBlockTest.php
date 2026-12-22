<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\Media;
use IShot\Blocks\Tests\Support\PrototypeContent;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 3.4b: the `ishot/post-media` block (R-3-19), the project page's photos (src/pages/Project.jsx:36-40, 62-79 at
 * eafae59).
 *
 * - `cover`: the featured image in a `ratio` frame (`video` | `wide`), `sizes` (default 100vw) and `priority` (default
 *   true): Media::photo(); nothing without a featured image.
 * - `rhythm`: from the `gallery` meta, `gallery[0]` wide full width, `[1, 2]` the pair, the post content as one plain
 *   text paragraph, `[3..5]` the trio. A group missing a photo is left out; empty content leaves the text out.
 */
final class PostMediaBlockTest extends WP_UnitTestCase {

	use PrototypeContent;

	private const PAIR = '(min-width: 768px) 50vw, 100vw';
	private const TRIO = '(min-width: 768px) 33vw, 100vw';

	public function set_up(): void {
		parent::set_up();
		$this->seedCategories();
		$this->seedPhotos();
	}

	/** A published project with a cover, gallery photo keys and content. */
	private function project( string $cover = '', array $gallery = array(), string $content = '', string $password = '' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'     => 'ishot_project',
				'post_status'   => 'publish',
				'post_title'    => 'Birthday call concept',
				'post_content'  => $content,
				'post_password' => $password,
			)
		);
		if ( '' !== $cover ) {
			set_post_thumbnail( $id, $this->photo_ids[ $cover ] );
		}
		update_post_meta( $id, 'gallery', array_map( fn( string $k ): int => $this->photo_ids[ $k ], $gallery ) );
		return $id;
	}

	private static function block( array $attributes, int $post_id ): string {
		$blocks = parse_blocks( '<!-- wp:ishot/post-media ' . wp_json_encode( (object) $attributes ) . ' /-->' );
		$block  = new \WP_Block( $blocks[0], $post_id > 0 ? array( 'postId' => $post_id ) : array() );
		return trim( $block->render() );
	}

	/** The prototype's birthday-call-concept order: full, pair, strip (sampleContent.js). */
	private const BIRTHDAY = array( 'gownStair', 'redFurSofa', 'burgundyLounge', 'graduate', 'denimSmile', 'phoneBirthday' );

	private const TEXT = 'The concept carried through styling, set and edit: a dark, gloved frame around a bright, joyful moment on screen.';

	public function test_block_is_registered_with_both_variants_not_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/post-media' );
		$this->assertNotNull( $type );
		$this->assertSame( array( 'cover', 'rhythm' ), $type->attributes['variant']['enum'] );
		$this->assertSame( 'cover', $type->attributes['variant']['default'] );
		$this->assertSame( array( 'video', 'wide' ), $type->attributes['ratio']['enum'] );
		$this->assertSame( 'video', $type->attributes['ratio']['default'] );
		$this->assertSame( '100vw', $type->attributes['sizes']['default'] );
		$this->assertTrue( $type->attributes['priority']['default'] );
		$this->assertContains( 'postId', $type->uses_context );
		$this->assertFalse( $type->supports['inserter'] );
		$this->assertNotEmpty( $type->editor_script_handles );
	}

	public function test_cover_is_the_featured_image_in_its_frame_with_priority(): void {
		$id    = $this->project( 'phoneBirthday' );
		$photo = $this->photo_ids['phoneBirthday'];
		$this->assertSame( Media::photo( $photo, 'video', '100vw', true ), self::block( array(), $id ), 'Project.jsx:38: video, 100vw, priority' );
		$this->assertStringContainsString( 'fetchpriority="high"', self::block( array(), $id ) );
		$this->assertSame( Media::photo( $photo, 'wide', '50vw', false ), self::block( array( 'ratio' => 'wide', 'sizes' => '50vw', 'priority' => false ), $id ) );
		$this->assertSame( Media::photo( $photo, 'video', '100vw', true ), self::block( array( 'ratio' => 'square' ), $id ), 'a ratio outside the enum is the default' );
	}

	public function test_cover_prints_nothing_without_a_featured_image_or_a_post(): void {
		$this->assertSame( '', self::block( array(), $this->project() ) );
		$this->assertSame( '', self::block( array(), 0 ) );
		$this->assertSame( '', self::block( array(), 999999 ) );
	}

	public function test_rhythm_with_six_photos_is_the_prototype_order(): void {
		$id  = $this->project( 'phoneBirthday', self::BIRTHDAY, '<!-- wp:paragraph --><p>' . self::TEXT . '</p><!-- /wp:paragraph -->' );
		$ids = array_map( fn( string $k ): int => $this->photo_ids[ $k ], self::BIRTHDAY );
		$this->assertSame(
			'<div class="fo-container">' . Media::photo( $ids[0], 'wide', '100vw' ) . '</div>'
			. '<div class="fo-container ish-pair">' . Media::photo( $ids[1], 'portrait', self::PAIR ) . Media::photo( $ids[2], 'portrait', self::PAIR ) . '</div>'
			. '<div class="fo-container fo-container--text"><p class="body-lg">' . esc_html( self::TEXT ) . '</p></div>'
			. '<div class="fo-container ish-trio">' . Media::photo( $ids[3], 'portrait', self::TRIO ) . Media::photo( $ids[4], 'portrait', self::TRIO ) . Media::photo( $ids[5], 'portrait', self::TRIO ) . '</div>',
			self::block( array( 'variant' => 'rhythm' ), $id )
		);
	}

	public function test_rhythm_leaves_out_a_group_missing_a_photo(): void {
		$five = self::xpath( self::block( array( 'variant' => 'rhythm' ), $this->project( '', array_slice( self::BIRTHDAY, 0, 5 ), self::TEXT ) ) );
		$this->assertSame( 1, $five->query( '//div[@class="fo-container ish-pair"]' )->length );
		$this->assertSame( 0, $five->query( '//div[contains(@class,"ish-trio")]' )->length, '5 photos: no trio' );
		$this->assertSame( 1, $five->query( '//p[@class="body-lg"]' )->length );

		$three = self::xpath( self::block( array( 'variant' => 'rhythm' ), $this->project( '', array_slice( self::BIRTHDAY, 0, 3 ) ) ) );
		$this->assertSame( 1, $three->query( '//div[@class="fo-container"]//img' )->length, 'the wide photo' );
		$this->assertSame( 2, $three->query( '//div[@class="fo-container ish-pair"]//img' )->length );
		$this->assertSame( 0, $three->query( '//p' )->length, 'empty content: no text container' );
		$this->assertSame( 0, $three->query( '//div[contains(@class,"fo-container--text")]' )->length );

		$two = self::xpath( self::block( array( 'variant' => 'rhythm' ), $this->project( '', array_slice( self::BIRTHDAY, 0, 2 ) ) ) );
		$this->assertSame( 1, $two->query( '//img' )->length, '2 photos: the wide one only, no half pair' );

		$this->assertSame( '<div class="fo-container fo-container--text"><p class="body-lg">' . esc_html( self::TEXT ) . '</p></div>', self::block( array( 'variant' => 'rhythm' ), $this->project( '', array(), self::TEXT ) ), '0 photos: the text alone' );
		$this->assertSame( '', self::block( array( 'variant' => 'rhythm' ), $this->project() ), 'nothing at all' );
	}

	public function test_rhythm_skips_ids_that_are_not_images(): void {
		$id      = $this->project( '', array_slice( self::BIRTHDAY, 0, 3 ) );
		$gallery = get_post_meta( $id, 'gallery', true );
		array_splice( $gallery, 1, 0, array( 999999, self::factory()->post->create() ) );
		update_post_meta( $id, 'gallery', $gallery );
		$xpath = self::xpath( self::block( array( 'variant' => 'rhythm' ), $id ) );
		$this->assertSame( 3, $xpath->query( '//img' )->length, 'a deleted id and a post id are not photos' );
		$this->assertSame( 2, $xpath->query( '//div[@class="fo-container ish-pair"]//img' )->length );
	}

	public function test_rhythm_text_is_plain_and_escaped(): void {
		kses_remove_filters(); // Stored as an administrator with unfiltered_html would store it; kses would drop the tag but keep its text.
		try {
			$id = $this->project( '', array(), "<!-- wp:paragraph --><p>Light &amp; <em>shade</em></p><!-- /wp:paragraph -->\n\n<p>A <script>x</script>second  para</p>" );
		} finally {
			kses_init_filters();
		}
		$this->assertStringContainsString( '<script>x</script>', get_post_field( 'post_content', $id, 'raw' ) );
		$html = self::block( array( 'variant' => 'rhythm' ), $id );
		$this->assertSame( '<div class="fo-container fo-container--text"><p class="body-lg">Light &amp; shade A second para</p></div>', $html );
	}

	public function test_a_password_protected_project_shows_the_password_form_in_place_of_gallery_and_text(): void {
		$id = $this->project( 'phoneBirthday', self::BIRTHDAY, self::TEXT, 'secret' );
		$html = self::block( array( 'variant' => 'rhythm' ), $id );
		$this->assertSame( trim( '<div class="fo-container fo-container--text">' . get_the_password_form( $id ) . '</div>' ), $html, 'review 3.4b r0, I-1: a client can type the password' );
		$this->assertStringNotContainsString( self::TEXT, $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertNotSame( '', self::block( array(), $id ), 'the cover is shown, as core shows a featured image' );
	}

	public function test_malformed_attributes_never_fail(): void {
		$id = $this->project( 'phoneBirthday', self::BIRTHDAY, self::TEXT );
		$this->assertSame( self::block( array(), $id ), self::block( array( 'variant' => 'nope' ), $id ), 'an unknown variant is the cover' );
		$this->assertSame( Media::photo( $this->photo_ids['phoneBirthday'], 'video', '100vw', true ), self::block( array( 'sizes' => '' ), $id ), 'empty sizes: 100vw' );
		update_post_meta( $id, 'gallery', 'not an array' );
		$this->assertStringContainsString( self::TEXT, self::block( array( 'variant' => 'rhythm' ), $id ) );
	}

	/** Review 3.4b r0, I-2: in a preview WordPress puts the autosave's text on the queried post object only. */
	public function test_a_preview_shows_the_unsaved_text(): void {
		$id                          = $this->project( '', array(), self::TEXT );
		$GLOBALS['post']             = clone get_post( $id );
		$GLOBALS['post']->post_content = 'Unsaved wording';
		$this->assertStringContainsString( '>Unsaved wording</p>', self::block( array( 'variant' => 'rhythm' ), $id ) );
		$other = $this->project( '', array(), self::TEXT );
		$this->assertStringNotContainsString( 'Unsaved wording', self::block( array( 'variant' => 'rhythm' ), $other ), 'another post keeps its own text' );
	}
}
