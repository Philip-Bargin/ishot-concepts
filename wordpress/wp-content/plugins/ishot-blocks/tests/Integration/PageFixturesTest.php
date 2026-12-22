<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Booking\Dev\DevGuard;
use IShot\Dev\PageFixtures;
use WP_UnitTestCase;

/**
 * The dev-only page fixtures (Task 3.1, R-3-20). This task adds `retire-shells`: it deletes the Task 1.4 page shells
 * (pages and posts carrying `_ishot_dev_shell`) that are still empty, so the theme's site setup can create the real
 * pages. The class lives in wordpress/dev/lib; the tests container maps wordpress/dev to wp-content/ishot-dev.
 */
final class PageFixturesTest extends WP_UnitTestCase {

	private const LOCAL = 'http://localhost:8888';

	private const SHELL = '_ishot_dev_shell';

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		$file = WP_CONTENT_DIR . '/ishot-dev/lib/PageFixtures.php';
		if ( ! is_readable( $file ) ) {
			self::fail( "{$file} not found: wp-content/ishot-dev must be mapped in .wp-env.json env.tests.mappings." );
		}
		require_once $file;
	}

	/** @return array{ok: bool, reason: string, retired: list<string>, kept: list<string>} */
	private static function retire( string $env, mixed $opt_in, string $home ): array {
		return ( new \ReflectionMethod( PageFixtures::class, 'executeRetireShells' ) )->invoke( null, $env, $opt_in, $home );
	}

	/** Every page and post with status, parent, content and meta. */
	private static function snapshot(): string {
		$posts = get_posts(
			array(
				'post_type'        => array( 'page', 'post' ),
				'post_status'      => array_keys( get_post_stati() ),
				'posts_per_page'   => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		return serialize( array_map( static fn( $p ) => array( $p->ID, $p->post_name, $p->post_parent, $p->post_status, $p->post_content, $p->post_title, $p->post_excerpt, $p->post_date, $p->post_date_gmt, $p->post_modified, $p->post_modified_gmt, get_post_meta( $p->ID ) ), $posts ) );
	}

	/** @param array<string, mixed> $meta */
	private function make( string $type, string $slug, string $content, array $meta, string $status = 'publish', int $parent = 0 ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => $type,
				'post_name'    => $slug,
				'post_title'   => ucfirst( $slug ),
				'post_content' => $content,
				'post_status'  => $status,
				'post_parent'  => $parent,
				'meta_input'   => $meta,
			)
		);
	}

	/** @return array<string, array{string, mixed, string}> */
	public static function singleFailures(): array {
		return array(
			'production environment' => array( 'production', true, self::LOCAL ),
			'staging environment'    => array( 'staging', true, self::LOCAL ),
			'opt-in missing'         => array( 'development', null, self::LOCAL ),
			'opt-in truthy not true' => array( 'development', 1, self::LOCAL ),
			'public host'            => array( 'development', true, 'https://ishotconcept.com' ),
			'look-alike host'        => array( 'development', true, 'https://localhost.evil.example' ),
		);
	}

	public function test_retire_shells_deletes_only_marked_empty_shells_and_lists_them(): void {
		$about   = $this->make( 'page', 'about', '', array( self::SHELL => 1, 'content_status' => 'placeholder' ) );
		$post    = $this->make( 'post', 'what-to-wear-for-your-portrait-session', '', array( self::SHELL => 1 ) );
		$trashed = $this->make( 'page', 'book', '', array( self::SHELL => 1 ) );
		wp_trash_post( $trashed );
		$edited  = $this->make( 'page', 'contact', '<!-- wp:paragraph --><p>The owner filled this shell.</p><!-- /wp:paragraph -->', array( self::SHELL => 1 ) );
		$owner   = $this->make( 'page', 'journal', '', array() );
		$fixture = $this->make( 'page', 'ishot-fixtures', '', array( '_ishot_dev_fixture' => 1 ) );
		$setup   = $this->make( 'page', 'services', '', array( '_ishot_setup' => 1 ) );

		$result = self::retire( 'development', true, self::LOCAL );

		$this->assertTrue( $result['ok'], $result['reason'] );
		$this->assertEqualsCanonicalizing( array( 'about', 'what-to-wear-for-your-portrait-session', 'book__trashed' ), $result['retired'] );
		foreach ( array( $about, $post, $trashed ) as $id ) {
			$this->assertNull( get_post( $id ), 'deleted for good, not trashed' );
		}
		foreach ( array( $edited, $owner, $fixture, $setup ) as $id ) {
			$this->assertNotNull( get_post( $id ) );
		}
		$this->assertSame( '1', get_post_meta( $edited, self::SHELL, true ), 'a shell with content is the owner\'s now and is left as it is' );
	}

	public function test_a_shell_with_something_under_it_is_kept_and_its_children_are_not_reparented(): void {
		$parent = $this->make( 'page', 'portfolio', '', array( self::SHELL => 1 ) );
		$child  = $this->make( 'page', 'weddings', 'Owner page', array(), 'publish', $parent );

		$result = self::retire( 'development', true, self::LOCAL );

		$this->assertSame( array(), $result['retired'] );
		$this->assertCount( 1, $result['kept'] );
		$this->assertStringContainsString( 'portfolio', $result['kept'][0] );
		$this->assertNotNull( get_post( $parent ) );
		$this->assertSame( $parent, get_post( $child )->post_parent );
	}

	public function test_a_second_run_retires_nothing(): void {
		$this->make( 'page', 'about', '', array( self::SHELL => 1 ) );
		self::retire( 'development', true, self::LOCAL );
		$before = self::snapshot();

		$result = self::retire( 'development', true, self::LOCAL );

		$this->assertTrue( $result['ok'] );
		$this->assertSame( array(), $result['retired'] );
		$this->assertSame( $before, self::snapshot() );
	}

	/** @dataProvider singleFailures */
	public function test_each_guard_alone_blocks_retire_shells( string $env, mixed $opt_in, string $home ): void {
		$this->make( 'page', 'about', '', array( self::SHELL => 1 ) );
		$before = self::snapshot();

		$result = self::retire( $env, $opt_in, $home );

		$this->assertFalse( $result['ok'] );
		$this->assertSame( DevGuard::blocked( $env, $opt_in, $home ), $result['reason'], 'the shared guard decides' );
		$this->assertNotSame( '', $result['reason'] );
		$this->assertSame( array(), $result['retired'] );
		$this->assertSame( $before, self::snapshot() );
	}

	public function test_retire_shells_refuses_on_the_tests_container(): void {
		// The tests site is not opted in (ISHOT_DEV_FIXTURES is defined in env.development only).
		$this->make( 'page', 'about', '', array( self::SHELL => 1 ) );
		$before = self::snapshot();

		$result = PageFixtures::retireShells();

		$this->assertFalse( $result['ok'] );
		$this->assertStringContainsString( 'ISHOT_DEV_FIXTURES', $result['reason'] );
		$this->assertSame( $before, self::snapshot() );
	}

	/** Task 3.3b: an imported project (the importer's `project:{slug}` key) with the given status. */
	private function importedProject( string $slug, string $status, int $menu_order ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'ishot_project',
				'post_status' => $status,
				'post_name'   => $slug,
				'post_title'  => ucfirst( $slug ),
				'menu_order'  => $menu_order,
				'meta_input'  => array(
					\IShot\Booking\Content\Importer::KEY_META => 'project:' . $slug,
					'content_status'                           => 'placeholder',
				),
			)
		);
	}

	/** @return array{ok: bool, reason: string, published: list<string>} */
	private static function runFixtures( string $env, mixed $opt_in, string $home ): array {
		return ( new \ReflectionMethod( PageFixtures::class, 'executeRun' ) )->invoke( null, $env, $opt_in, $home );
	}

	/** @return array{ok: bool, reason: string, restored: list<string>} */
	private static function removeFixtures( string $env, mixed $opt_in, string $home ): array {
		return ( new \ReflectionMethod( PageFixtures::class, 'executeRemove' ) )->invoke( null, $env, $opt_in, $home );
	}

	/** Every project with its status and meta. */
	private static function projects(): string {
		$posts = get_posts(
			array(
				'post_type'        => 'ishot_project',
				'post_status'      => array_keys( get_post_stati() ),
				'posts_per_page'   => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		return serialize( array_map( static fn( $p ) => array( $p->ID, $p->post_name, $p->post_status, get_post_meta( $p->ID ) ), $posts ) );
	}

	public function test_run_publishes_the_imported_projects_and_remove_restores_their_status(): void {
		$birthday = $this->importedProject( 'birthday-call-concept', 'draft', 1 );
		$series   = $this->importedProject( 'studio-portrait-series', 'pending', 2 );
		$live     = $this->importedProject( 'already-live', 'publish', 3 );
		$owner    = $this->make( 'ishot_project', 'owner-project', '', array(), 'draft' );
		$before   = self::projects();

		$result = self::runFixtures( 'development', true, self::LOCAL );

		$this->assertTrue( $result['ok'], $result['reason'] );
		$this->assertSame( array( 'birthday-call-concept', 'studio-portrait-series' ), $result['published'] );
		$this->assertSame( 'publish', get_post_status( $birthday ) );
		$this->assertSame( 'publish', get_post_status( $series ) );
		$this->assertSame( 'draft', get_post_status( $owner ), 'a project the importer did not write is never touched' );
		$this->assertSame( '', get_post_meta( $live, PageFixtures::PROJECT_STATUS, true ), 'already published: nothing to restore' );

		$again = self::runFixtures( 'development', true, self::LOCAL );
		$this->assertSame( array(), $again['published'], 'a second run publishes nothing' );
		$this->assertSame( 'pending', get_post_meta( $series, PageFixtures::PROJECT_STATUS, true ), 'the first record is kept' );

		$removed = self::removeFixtures( 'development', true, self::LOCAL );

		$this->assertTrue( $removed['ok'], $removed['reason'] );
		$this->assertSame( array( 'birthday-call-concept', 'studio-portrait-series' ), $removed['restored'] );
		$this->assertSame( 'draft', get_post_status( $birthday ) );
		$this->assertSame( 'pending', get_post_status( $series ) );
		$this->assertSame( 'publish', get_post_status( $live ) );
		$this->assertSame( '', get_post_meta( $birthday, PageFixtures::PROJECT_STATUS, true ), 'no record left' );
		$this->assertSame( $before, self::projects(), 'every project as it was' );
	}

	/** @dataProvider singleFailures */
	public function test_each_guard_alone_blocks_run_and_remove( string $env, mixed $opt_in, string $home ): void {
		$this->importedProject( 'birthday-call-concept', 'draft', 1 );
		$published = $this->importedProject( 'studio-portrait-series', 'publish', 2 );
		update_post_meta( $published, PageFixtures::PROJECT_STATUS, 'draft' );
		$before = self::projects();

		$run    = self::runFixtures( $env, $opt_in, $home );
		$remove = self::removeFixtures( $env, $opt_in, $home );

		foreach ( array( $run, $remove ) as $result ) {
			$this->assertFalse( $result['ok'] );
			$this->assertSame( DevGuard::blocked( $env, $opt_in, $home ), $result['reason'] );
		}
		$this->assertSame( array(), $run['published'] );
		$this->assertSame( array(), $remove['restored'] );
		$this->assertSame( $before, self::projects() );
	}

	public function test_run_and_remove_refuse_on_the_tests_container(): void {
		$this->importedProject( 'birthday-call-concept', 'draft', 1 );
		$before = self::projects();
		$this->assertFalse( PageFixtures::run()['ok'] );
		$this->assertFalse( PageFixtures::remove()['ok'] );
		$this->assertSame( $before, self::projects() );
	}

	/** @return array<string, array{list<string>, string, bool}> */
	public static function arguments(): array {
		return array(
			'retire-shells'           => array( array( 'retire-shells' ), 'retire-shells', true ),
			'run'                     => array( array( 'run' ), 'run', true ),
			'remove'                  => array( array( 'remove' ), 'remove', true ),
			'nothing is refused'      => array( array(), '', false ),
			'--retire-shells refused' => array( array( '--retire-shells' ), '', false ),
			'unknown refused'         => array( array( 'retire' ), '', false ),
			'extra refused'           => array( array( 'retire-shells', 'now' ), '', false ),
		);
	}

	/**
	 * @dataProvider arguments
	 * @param list<string> $args Positional arguments as wp eval-file passes them.
	 */
	public function test_only_the_known_positional_modes_are_accepted( array $args, string $command, bool $ok ): void {
		$parsed = PageFixtures::command( $args );
		$this->assertSame( $command, $parsed['command'] );
		$this->assertSame( $ok, '' === $parsed['error'] );
		if ( ! $ok ) {
			$this->assertStringContainsString( 'retire-shells', $parsed['error'] );
		}
	}

	public function test_the_script_guards_first_and_the_old_shell_script_says_it_is_superseded(): void {
		$script = (string) file_get_contents( WP_CONTENT_DIR . '/ishot-dev/page-fixtures-dev.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local dev file.
		$this->assertMatchesRegularExpression( "#require_once __DIR__ \\. '/lib/guard\\.php';\\s+ishot_dev_guard_or_exit\\(\\);#", $script );
		$old = (string) file_get_contents( WP_CONTENT_DIR . '/ishot-dev/page-shells-dev.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local dev file.
		$this->assertStringContainsString( 'Superseded', $old );
	}

	/** Task 3.5a: a photo the importer wrote (key `photo:{key}`). */
	private function importedPhoto( string $key ): int {
		$id = self::factory()->attachment->create_object( array( 'file' => $key . '.jpg', 'post_mime_type' => 'image/jpeg' ) );
		update_post_meta( $id, \IShot\Booking\Content\Importer::KEY_META, 'photo:' . $key );
		return $id;
	}

	/** Every category with its meta. */
	private static function categories(): string {
		$terms = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'orderby' => 'term_id' ) );
		return serialize( array_map( static fn( $t ) => array( $t->term_id, $t->slug, $t->name, get_term_meta( $t->term_id ) ), $terms ) );
	}

	public function test_run_creates_the_sample_posts_and_parks_other_posts_and_remove_undoes_both(): void {
		$photo  = $this->importedPhoto( 'burgundyLounge' );
		$hello  = $this->make( 'post', 'hello-world', 'Welcome', array() );
		$draft  = $this->make( 'post', 'owner-draft', 'Draft', array(), 'draft' );
		delete_post_meta( $hello, '_encloseme' ); // what core's publish_post hook adds: remove must not publish it anew
		delete_post_meta( $hello, '_pingme' );
		$fired = did_action( 'publish_post' );
		$before = self::snapshot();
		$cats   = self::categories();

		$result = self::runFixtures( 'development', true, self::LOCAL );

		$slugs = array( 'what-to-wear-for-your-portrait-session', 'how-to-prepare-for-a-studio-session', 'behind-the-birthday-call-concept', 'planning-your-graduation-photos' );
		$this->assertSame( $slugs, $result['posts'] );
		$this->assertSame( array( 'hello-world' ), $result['parked'] );
		$this->assertSame( 'draft', get_post_status( $hello ) );
		$live = get_posts( array( 'numberposts' => -1 ) );
		$this->assertSame( $slugs, wp_list_pluck( $live, 'post_name' ), 'only the sample posts are live, newest first' );
		$this->assertSame( array( '2026-11-02', '2026-10-21', '2026-10-08', '2026-09-27' ), array_map( static fn( $p ) => get_the_date( 'Y-m-d', $p ), $live ) );
		$this->assertSame( array( 'Guides', 'Guides', 'Behind the scenes', 'Guides' ), array_map( static fn( $p ) => implode( ',', wp_get_post_categories( $p->ID, array( 'fields' => 'names' ) ) ), $live ) );
		$this->assertSame( $photo, get_post_thumbnail_id( $live[0] ) );
		$this->assertSame( 0, get_post_thumbnail_id( $live[1] ), 'a photo that is not imported is left out' );
		$this->assertSame( 'Colours, textures and fit that photograph well, and what to leave at home.', $live[0]->post_excerpt );
		foreach ( $live as $p ) {
			$this->assertSame( 'placeholder', get_post_meta( $p->ID, 'content_status', true ) );
			$this->assertSame( '1', get_post_meta( $p->ID, '_ishot_dev_fixture', true ) );
		}
		$names = array_values( array_filter( array_column( parse_blocks( $live[0]->post_content ), 'blockName' ) ) );
		$this->assertSame( array( 'core/paragraph', 'core/heading', 'core/paragraph', 'core/quote', 'core/heading', 'core/paragraph', 'core/heading', 'core/list', 'core/paragraph' ), $names );
		$this->assertStringContainsString( "you're considering when you book, and we'll help", $live[0]->post_content );

		$again = self::runFixtures( 'development', true, self::LOCAL );
		$this->assertSame( array( array(), array() ), array( $again['posts'], $again['parked'] ), 'a second run changes nothing' );
		$this->assertCount( 4, get_posts( array( 'numberposts' => -1 ) ) );

		$published = did_action( 'publish_post' );
		$this->assertSame( $fired + 4, $published, 'only the samples were published' );
		$removed = self::removeFixtures( 'development', true, self::LOCAL );

		$this->assertSame( $published, did_action( 'publish_post' ), 'putting a post back does not publish it anew (pingbacks)' );
		$this->assertSame( array(), $removed['kept'] );
		$this->assertEqualsCanonicalizing( $slugs, $removed['deleted'] );
		$this->assertSame( array( 'hello-world' ), $removed['unparked'] );
		$this->assertSame( 'draft', get_post_status( $draft ) );
		$this->assertSame( $before, self::snapshot(), 'every post and page as it was' );
		$this->assertSame( $cats, self::categories(), 'the marked categories are gone' );
	}

	public function test_an_owner_post_or_category_with_a_sample_name_is_never_touched(): void {
		$term  = self::factory()->category->create( array( 'name' => 'Guides', 'slug' => 'guides' ) );
		$owner = $this->make( 'post', 'planning-your-graduation-photos', 'Mine', array(), 'draft' );

		$result = self::runFixtures( 'development', true, self::LOCAL );

		$this->assertNotContains( 'planning-your-graduation-photos', $result['posts'] );
		$this->assertCount( 3, $result['posts'] );
		self::removeFixtures( 'development', true, self::LOCAL );
		$this->assertSame( 'Mine', get_post( $owner )->post_content );
		$this->assertNotNull( get_term( $term, 'category' ), 'the owner\'s category stays' );
		$this->assertNull( get_term_by( 'slug', 'behind-the-scenes', 'category' ) ?: null );
	}

	/** @dataProvider ownerEdits */
	public function test_remove_keeps_a_sample_post_the_owner_changed( string $field ): void {
		self::runFixtures( 'development', true, self::LOCAL );
		$post = get_page_by_path( 'how-to-prepare-for-a-studio-session', OBJECT, 'post' );
		if ( 'photo' === $field ) {
			set_post_thumbnail( $post->ID, self::factory()->attachment->create_object( 'mine.jpg', 0, array( 'post_mime_type' => 'image/jpeg' ) ) );
		} else {
			wp_update_post( array( 'ID' => $post->ID, $field => 'Written by the owner' ) );
		}

		$removed = self::removeFixtures( 'development', true, self::LOCAL );

		$this->assertSame( array( 'how-to-prepare-for-a-studio-session' ), $removed['kept'] );
		$this->assertCount( 3, $removed['deleted'] );
		$this->assertNotNull( get_post( $post->ID ) );
		$this->assertSame( '', get_post_meta( $post->ID, '_ishot_dev_fixture', true ), 'it is the owner\'s now' );
		$this->assertSame( '', get_post_meta( $post->ID, '_ishot_dev_fixture_hash', true ) );
		$this->assertSame( 'placeholder', get_post_meta( $post->ID, 'content_status', true ), 'still labelled until the owner says otherwise' );
		$this->assertSame( array(), self::removeFixtures( 'development', true, self::LOCAL )['kept'], 'a later remove leaves it alone' );
		$this->assertNotNull( get_post( $post->ID ) );
	}

	/** @return array<string, array{string}> */
	public static function ownerEdits(): array {
		return array(
			'title'   => array( 'post_title' ),
			'excerpt' => array( 'post_excerpt' ),
			'content' => array( 'post_content' ),
			'photo'   => array( 'photo' ),
		);
	}

	public function test_remove_keeps_a_sample_category_the_owner_now_uses(): void {
		self::runFixtures( 'development', true, self::LOCAL );
		$term  = get_term_by( 'slug', 'guides', 'category' );
		$owner = $this->make( 'post', 'mine', 'Mine', array() );
		wp_set_post_categories( $owner, array( $term->term_id ) );
		self::removeFixtures( 'development', true, self::LOCAL );
		$this->assertSame( array( $term->term_id ), wp_get_post_categories( $owner ) );
		$this->assertSame( '', get_term_meta( $term->term_id, '_ishot_dev_fixture', true ), 'it is the owner\'s now' );
	}

	/** @dataProvider singleFailures */
	public function test_each_guard_alone_blocks_the_sample_posts( string $env, mixed $opt_in, string $home ): void {
		$this->make( 'post', 'hello-world', 'Welcome', array() );
		$this->make( 'post', 'fixture', 'x', array( '_ishot_dev_fixture' => 1 ) );
		$before = self::snapshot() . self::categories();
		self::runFixtures( $env, $opt_in, $home );
		self::removeFixtures( $env, $opt_in, $home );
		$this->assertSame( $before, self::snapshot() . self::categories() );
	}
}
