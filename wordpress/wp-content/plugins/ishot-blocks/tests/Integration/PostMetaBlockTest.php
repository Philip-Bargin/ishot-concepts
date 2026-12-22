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
		$this->assertSame( array( 'badges', 'lead' ), $type->attributes['variant']['enum'] );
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
		$this->assertSame( self::block( array(), $id ), self::block( array( 'variant' => 'eyebrow' ), $id ) );
	}
}
