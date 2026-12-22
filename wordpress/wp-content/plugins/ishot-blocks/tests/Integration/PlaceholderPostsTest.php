<?php
namespace IShot\Blocks\Tests\Integration;

use WP_Query;
use WP_UnitTestCase;

/**
 * Review 3.5a r0, I-2: where placeholders may not be shown (a live site), a journal post still marked placeholder is in
 * no list, archive, feed or search, as placeholder services and projects (D31 (a)).
 */
final class PlaceholderPostsTest extends WP_UnitTestCase {

	private int $real   = 0;
	private int $sample = 0;
	private int $term   = 0;

	public function set_up(): void {
		parent::set_up();
		$this->term   = self::factory()->category->create();
		$this->real   = self::factory()->post->create( array( 'post_title' => 'Session real', 'post_category' => array( $this->term ) ) );
		$this->sample = self::factory()->post->create( array( 'post_title' => 'Session sample', 'post_category' => array( $this->term ) ) );
		update_post_meta( $this->sample, 'content_status', 'placeholder' );
	}

	private function allow( bool $allowed ): void {
		add_filter( 'ishot_booking_allow_placeholder_publish', $allowed ? '__return_true' : '__return_false' );
	}

	/** @return list<int> */
	private function shownAt( string $url ): array {
		$this->go_to( $url );
		$ids = array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
		sort( $ids );
		return $ids;
	}

	/** @dataProvider lists */
	public function test_lists_leave_a_placeholder_post_out_only_where_placeholders_are_hidden( string $query ): void {
		$url = home_url( str_replace( 'TERM', (string) $this->term, $query ) );
		$this->allow( true );
		$this->assertSame( array( $this->real, $this->sample ), $this->shownAt( $url ) );
		remove_all_filters( 'ishot_booking_allow_placeholder_publish' );
		$this->allow( false );
		$this->assertSame( array( $this->real ), $this->shownAt( $url ) );
	}

	/** @return array<string, array{string}> */
	public static function lists(): array {
		return array(
			'posts page' => array( '/' ),
			'category'   => array( '/?cat=TERM' ),
			'search'     => array( '/?s=session' ),
			'feed'       => array( '/?feed=rss2' ),
		);
	}

	public function test_a_query_loop_leaves_it_out_and_keeps_its_own_meta_query(): void {
		$this->allow( false );
		update_post_meta( $this->real, 'colour', 'red' );
		$other = self::factory()->post->create();
		$ids   = static fn( array $args ): array => wp_list_pluck( ( new WP_Query( $args + array( 'post_type' => 'post' ) ) )->posts, 'ID' );
		$this->assertEqualsCanonicalizing( array( $this->real, $other ), $ids( array() ) );
		$this->assertSame( array( $this->real ), $ids( array( 'meta_query' => array( array( 'key' => 'colour', 'value' => 'red' ) ) ) ) );
	}

	public function test_its_own_address_the_admin_and_other_types_are_unchanged(): void {
		$this->allow( false );
		$this->go_to( get_permalink( $this->sample ) );
		$this->assertTrue( is_single( $this->sample ) );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_post_meta( $page, 'content_status', 'placeholder' );
		$this->assertSame( array( $page ), wp_list_pluck( ( new WP_Query( array( 'post_type' => 'page' ) ) )->posts, 'ID' ) );
		set_current_screen( 'edit-post' );
		$this->assertContains( $this->sample, wp_list_pluck( ( new WP_Query( array( 'post_type' => 'post' ) ) )->posts, 'ID' ) );
	}
}
