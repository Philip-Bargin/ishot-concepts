<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\Tests\Support\PrototypeContent;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 3.4b: the `ishot/post-meta` block, the project page's details (src/pages/Project.jsx:49-52, 56-60 at eafae59).
 *
 * - `badges`: `ul.ish-plain.ish-badges[aria-label="Project details"] > li.fo-badge` the category name, then the
 *   location; an empty item is left out, and with neither nothing is printed.
 * - `lead`: `p.lead` with the post's own excerpt as plain text; nothing when it has none (no excerpt is generated from
 *   the content, which the page prints in the rhythm).
 */
final class PostMetaBlockTest extends WP_UnitTestCase {

	use PrototypeContent;

	private const LEAD = 'A creative-direction shoot built around one idea: a birthday wish that arrives as an incoming call.';

	public function set_up(): void {
		parent::set_up();
		$this->seedCategories();
	}

	private function project( string $cat = '', string $location = '', string $excerpt = '', string $content = '', string $password = '' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'     => 'ishot_project',
				'post_status'   => 'publish',
				'post_title'    => 'Birthday call concept',
				'post_excerpt'  => $excerpt,
				'post_content'  => $content,
				'post_password' => $password,
			)
		);
		if ( '' !== $cat ) {
			wp_set_object_terms( $id, array( $cat ), 'ishot_category' );
		}
		update_post_meta( $id, 'location', $location );
		return $id;
	}

	private static function block( array $attributes, int $post_id ): string {
		$blocks = parse_blocks( '<!-- wp:ishot/post-meta ' . wp_json_encode( (object) $attributes ) . ' /-->' );
		$block  = new \WP_Block( $blocks[0], $post_id > 0 ? array( 'postId' => $post_id ) : array() );
		return trim( $block->render() );
	}

	public function test_block_is_registered_with_its_variants_not_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/post-meta' );
		$this->assertNotNull( $type );
		$this->assertSame( array( 'badges', 'lead', 'eyebrow', 'byline' ), $type->attributes['variant']['enum'] );
		$this->assertSame( 'badges', $type->attributes['variant']['default'] );
		$this->assertContains( 'postId', $type->uses_context );
		$this->assertFalse( $type->supports['inserter'] );
		$this->assertNotEmpty( $type->editor_script_handles );
	}

	public function test_badges_are_the_prototype_list_of_category_and_location(): void {
		$this->assertSame(
			'<ul class="ish-plain ish-badges" aria-label="Project details"><li class="fo-badge">Creative concepts</li><li class="fo-badge">Monrovia</li></ul>',
			self::block( array( 'variant' => 'badges' ), $this->project( 'creative', 'Monrovia' ) )
		);
	}

	public function test_an_empty_badge_is_left_out_and_none_prints_nothing(): void {
		$this->assertSame( '<ul class="ish-plain ish-badges" aria-label="Project details"><li class="fo-badge">Monrovia</li></ul>', self::block( array(), $this->project( '', 'Monrovia' ) ) );
		$this->assertSame( '<ul class="ish-plain ish-badges" aria-label="Project details"><li class="fo-badge">Reels &amp; films</li></ul>', self::block( array(), $this->project( 'reels', '  ' ) ), 'escaped; a blank location is empty' );
		$this->assertSame( '', self::block( array(), $this->project() ) );
		$this->assertSame( '', self::block( array(), 0 ) );
	}

	public function test_lead_is_the_excerpt_as_plain_text_and_nothing_without_one(): void {
		$this->assertSame( '<p class="lead">' . self::LEAD . '</p>', self::block( array( 'variant' => 'lead' ), $this->project( '', '', self::LEAD ) ) );
		$this->assertSame( '<p class="lead">Light &amp; shade</p>', self::block( array( 'variant' => 'lead' ), $this->project( '', '', 'Light & <em>shade</em>' ) ) );
		$this->assertSame( '', self::block( array( 'variant' => 'lead' ), $this->project( '', '', '', 'Content is not turned into an excerpt.' ) ) );
		$this->assertSame( '', self::block( array( 'variant' => 'lead' ), $this->project( '', '', self::LEAD, '', 'secret' ) ), 'a protected project keeps its excerpt hidden' );
	}

	public function test_an_unknown_variant_is_the_badges(): void {
		$id = $this->project( 'creative', 'Monrovia', self::LEAD );
		$this->assertSame( self::block( array(), $id ), self::block( array( 'variant' => 'nope' ), $id ) );
	}

	/** Review 3.4b r0, I-2: in a preview WordPress puts the autosave's text on the queried post object only. */
	public function test_a_preview_shows_the_unsaved_text(): void {
		$id                          = $this->project( '', '', self::LEAD );
		$GLOBALS['post']             = clone get_post( $id );
		$GLOBALS['post']->post_excerpt = 'Unsaved wording';
		$this->assertStringContainsString( '>Unsaved wording</p>', self::block( array( 'variant' => 'lead' ), $id ) );
		$other = $this->project( '', '', self::LEAD );
		$this->assertStringNotContainsString( 'Unsaved wording', self::block( array( 'variant' => 'lead' ), $other ), 'another post keeps its own text' );
	}

	/** Review 3.4b r0, I-1: the category is public, as core prints it; where the shoot took place is not. */
	public function test_a_password_protected_project_does_not_show_its_location(): void {
		$html = self::block( array(), $this->project( 'creative', 'Monrovia', '', '', 'secret' ) );
		$this->assertStringContainsString( 'Creative concepts', $html );
		$this->assertStringNotContainsString( 'Monrovia', $html );
	}

	/** Review 3.4b r0, m-7. */
	public function test_a_malformed_location_is_left_out(): void {
		$id = $this->project( '', 'x' );
		remove_all_filters( 'sanitize_post_meta_location' );
		remove_all_filters( 'sanitize_post_meta_location_for_ishot_project' );
		update_post_meta( $id, 'location', array( 'Monrovia' ) );
		$this->assertSame( '', self::block( array(), $id ) );
	}

	/** Review 3.4b r0, m-1: a line break or two blocks side by side are two words; an inline tag inside a word is not. */
	public function test_text_keeps_words_apart_at_breaks_and_blocks(): void {
		$this->assertSame( 'one two three four', \IShot\Blocks\Services::text( 'one<br>two<br />three<p>four</p>' ) );
		$this->assertSame( 'a b c', \IShot\Blocks\Services::text( '<h2>a</h2><ul><li>b</li><li>c</li></ul>' ) );
		$this->assertSame( 'iShot', \IShot\Blocks\Services::text( 'i<strong>Shot</strong>' ) );
	}

	private function article( array $args = array() ): int {
		return self::factory()->post->create( $args + array( 'post_title' => 'What to wear', 'post_date' => '2026-11-02 09:00:00', 'post_content' => str_repeat( 'word ', 201 ) ) );
	}

	public function test_eyebrow_is_the_first_category_and_the_read_time(): void {
		$cats = array( self::factory()->category->create( array( 'name' => 'Tips & guides' ) ), self::factory()->category->create( array( 'name' => 'Later' ) ) );
		$this->assertSame( '<p class="fo-eyebrow">Tips &amp; guides · 2 min read</p>', self::block( array( 'variant' => 'eyebrow' ), $this->article( array( 'post_category' => array_reverse( $cats ) ) ) ) );
		$bare = $this->article();
		wp_set_object_terms( $bare, array(), 'category' );
		$this->assertSame( '<p class="fo-eyebrow">2 min read</p>', self::block( array( 'variant' => 'eyebrow' ), $bare ), 'no category, no dot' );
		$this->assertSame( '', self::block( array( 'variant' => 'eyebrow' ), 0 ) );
	}

	public function test_byline_is_the_studio_and_the_date(): void {
		$id = $this->article();
		$this->assertSame(
			'<div class="ish-byline"><span class="ish-avatar-initials" aria-hidden="true">iS</span><span class="small"><strong>iShot Concept studio</strong><br><time datetime="2026-11-02">2 Nov 2026</time></span></div>',
			self::block( array( 'variant' => 'byline' ), $id )
		);
		$html = self::block( array( 'variant' => 'byline', 'initials' => 'A&B', 'name' => '<b>Ann</b>' ), $id );
		$this->assertStringContainsString( '>A&amp;B</span>', $html );
		$this->assertStringContainsString( '<strong>&lt;b&gt;Ann&lt;/b&gt;</strong>', $html );
		$this->assertStringNotContainsString( 'ish-avatar-initials', self::block( array( 'variant' => 'byline', 'initials' => ' ' ), $id ), 'no empty circle' );
	}
}
