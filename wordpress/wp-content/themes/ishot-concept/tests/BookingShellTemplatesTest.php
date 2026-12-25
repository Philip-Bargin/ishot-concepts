<?php
/**
 * Task 3.6 (R-3-14): the booking pages' shells `page-book.html`, `page-account.html` and `page-manage-booking.html`:
 * the prototype's title block (src/pages/Book.jsx:197-211, Account.jsx:38, ManageBooking.jsx:107-113 at eafae59) with
 * the sample notice, and no booking UI, block, script or mount point (Phase 3e). Phase 3e Task 4 put the booking flow on
 * `page-book.html` in place of the notice; the other two are still shells.
 *
 * @package IShot\Theme
 */

use IShot\Blocks\Tests\Support\PrototypeContent;
use IShot\Blocks\Tests\Support\ValidBlockMarkup;

/** The booking shells. */
final class BookingShellTemplatesTest extends WP_UnitTestCase {
	use PrototypeContent;
	use ValidBlockMarkup;

	private const NOTICE = 'Sample content.';
	private const BOOK   = array( 'book', 'Book a session', 'fo-container ish-stack', array( 'p|Booking', 'h1|Book a session', 'p|Choose a service, a date and a time. No account needed.' ) );

	/** @var array<string, mixed> The script registries as the test found them; WP_UnitTestCase does not restore them. */
	private array $registries = array();

	public function set_up(): void {
		parent::set_up();
		foreach ( array( 'wp_scripts', 'wp_script_modules' ) as $name ) {
			$this->registries[ $name ] = $GLOBALS[ $name ] ?? null;
		}
		$this->set_permalink_structure( '/journal/%postname%/' );
	}

	public function tear_down(): void {
		foreach ( $this->registries as $name => $registry ) {
			$GLOBALS[ $name ] = $registry; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- put back as found.
		}
		unset( $GLOBALS['_wp_current_template_id'], $GLOBALS['_wp_current_template_content'] );
		parent::tear_down();
	}

	/** @return array<string, array{string, string, string, list<string>}> slug, page title, container classes, stack (tag|text) */
	public static function shells(): array {
		return array(
			'account'        => array( 'account', 'My bookings', 'fo-container ish-stack', array( 'p|Your account', 'h1|My bookings', 'div|' . self::NOTICE ) ),
		);
	}

	private function request( string $slug, string $title, string $status = 'placeholder' ): DOMXPath {
		$id = self::factory()->post->create( array( 'post_type' => 'page', 'post_name' => $slug, 'post_title' => $title, 'post_content' => '' ) );
		update_post_meta( $id, 'content_status', $status );
		$this->go_to( get_permalink( $id ) );
		get_page_template();
		$this->assertSame( get_stylesheet() . '//page-' . $slug, $GLOBALS['_wp_current_template_id'] ?? '' );
		return self::xpath( (string) get_the_block_template_html() );
	}

	/**
	 * @dataProvider shells
	 * @param list<string> $stack Title block children.
	 */
	public function test_the_shell_is_the_title_block_alone( string $slug, string $title, string $container, array $stack ): void {
		$xpath = $this->request( $slug, $title );
		$this->assertSame( 1, $xpath->query( '//main/*' )->length, 'nothing but the title section' );
		$this->assertTitleBlock( $xpath, $container, $stack );
		$this->assertSame( 0, $xpath->query( '//main//*[self::form or self::input or self::button or self::script or self::iframe]' )->length, 'no booking UI' );
	}

	/** @param list<string> $stack Title block children. */
	private function assertTitleBlock( DOMXPath $xpath, string $container, array $stack ): void {
		$this->assertSame( 1, $xpath->query( '//h1' )->length );
		$this->assertSame( 1, $xpath->query( '//main/section[contains(@class,"fo-section") and contains(@class,"ish-title--compact")]' )->length );
		$box = $xpath->query( '//main/section/div' )->item( 0 );
		$this->assertSame( $container, trim( (string) preg_replace( '/\s*\b(wp-\S+|is-layout-\S+)/', '', $box->getAttribute( 'class' ) ) ) );
		$found = array();
		foreach ( $xpath->query( './*', $box ) as $el ) {
			$found[] = $el->nodeName . '|' . trim( (string) preg_replace( '/\s+/', ' ', $el->textContent ) );
		}
		$this->assertSame( $stack, $found );
	}

	/** Phase 3e Task 4: the flow comes right after the title block, with no notice, whatever the page's status. */
	public function test_the_book_page_is_its_title_block_and_the_booking_flow(): void {
		foreach ( array( 'placeholder', 'approved' ) as $status ) {
			$xpath = $this->request( self::BOOK[0], self::BOOK[1], $status );
			$this->assertTitleBlock( $xpath, self::BOOK[2], self::BOOK[3] );
			$this->assertSame( 2, $xpath->query( '//main/*' )->length );
			$this->assertSame( 1, $xpath->query( '//main/section[1]/following-sibling::*[1][@data-wp-interactive="ishot/booking-flow"]' )->length );
			$this->assertSame( 0, $xpath->query( '//main//*[contains(., "' . self::NOTICE . '")]' )->length );
			wp_delete_post( get_queried_object_id(), true );
		}
		$content = (string) file_get_contents( get_theme_file_path( 'templates/page-book.html' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertValidBlockMarkup( $content, 'book' );
		$this->assertStringNotContainsString( 'ishot/notice', $content );
	}

	/** Phase 3e Task 6: the block prints the page's title too, which depends on the link. */
	public function test_the_manage_page_is_its_block_alone(): void {
		foreach ( array( 'placeholder', 'approved' ) as $status ) {
			$xpath = $this->request( 'manage-booking', 'Manage booking', $status );
			$this->assertSame( 1, $xpath->query( '//main/*' )->length );
			$this->assertSame( 1, $xpath->query( '//main/*[@data-wp-interactive="ishot/manage-booking"]' )->length );
			$this->assertSame( 0, $xpath->query( '//main//*[contains(., "' . self::NOTICE . '")]' )->length );
			$this->assertSame( 1, $xpath->query( '//main//section[@aria-labelledby="manage-title"]//h1[@id="manage-title"]' )->length );
			$this->assertSame( 1, $xpath->query( '//h1[not(ancestor::*[@hidden])]' )->length );
			wp_delete_post( get_queried_object_id(), true );
		}
		$content = (string) file_get_contents( get_theme_file_path( 'templates/page-manage-booking.html' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertValidBlockMarkup( $content, 'manage-booking' );
	}

	public function test_the_book_page_is_labelled_by_its_title(): void {
		$this->assertSame( 1, $this->request( 'book', 'Any' )->query( '//main/section[@aria-labelledby="book-title"]//h1[@id="book-title" and contains(@class,"fo-h1")]' )->length );
	}

	/** @dataProvider shells */
	public function test_an_approved_page_has_no_notice( string $slug, string $title ): void {
		$this->assertSame( 0, $this->request( $slug, $title, 'approved' )->query( '//main//*[contains(@class,"fo-alert")]' )->length );
	}

	/** @dataProvider shells */
	public function test_the_file_saves_as_written_and_holds_no_booking_block( string $slug ): void {
		$content = (string) file_get_contents( get_theme_file_path( "templates/page-$slug.html" ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertValidBlockMarkup( $content, $slug );
		$this->assertDoesNotMatchRegularExpression( '#wp:(ishot-booking|html|shortcode)|<script|data-wp-|wp-json#', $content );
	}

	/**
	 * Review 3.6 r0, m-1: both pages are rendered as on the front end, and classic scripts and script modules compared.
	 *
	 * @dataProvider shells
	 */
	public function test_the_shell_adds_no_script_of_its_own( string $slug, string $title ): void {
		$loaded  = static function (): array {
			ob_start();
			wp_script_modules()->print_enqueued_script_modules();
			preg_match_all( '/\bid="([^"]+)"/', (string) ob_get_clean(), $modules );
			$scripts = wp_scripts()->queue;
			sort( $scripts );
			sort( $modules[1] );
			return array( $scripts, $modules[1] );
		};
		$reset   = static function (): void {
			$GLOBALS['wp_scripts']        = null;
			$GLOBALS['wp_script_modules'] = null;
			foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $type ) {
				foreach ( $type->view_script_module_ids as $id ) {
					$file = 'ishot/' === substr( $type->name, 0, 6 ) ? 'https://example.org/' . md5( $id ) . '.js' : '';
					if ( '' !== $file ) {
						wp_register_script_module( $id, $file );
					}
				}
			}
		};
		$reset();
		$plain = self::factory()->post->create( array( 'post_type' => 'page', 'post_name' => 'plain', 'post_title' => 'Plain' ) );
		$this->go_to( get_permalink( $plain ) );
		get_page_template();
		get_the_block_template_html();
		$expected = $loaded();
		$this->assertNotSame( array(), $expected[1], 'the header\'s own modules are seen' );
		$reset();
		$this->request( $slug, $title );
		$this->assertSame( $expected, $loaded() );
	}

	/** Review 3.6 r0, m-4: text the owner typed into one of these pages is not dropped; an empty page adds nothing. */
	public function test_the_shell_prints_the_page_text_when_there_is_any(): void {
		foreach ( array( 'book' => self::BOOK, 'manage-booking' => array( 'manage-booking', 'Manage booking' ) ) + self::shells() as $slug => $shell ) {
			$id = self::factory()->post->create( array( 'post_type' => 'page', 'post_name' => $slug, 'post_title' => $shell[1], 'post_content' => '<!-- wp:paragraph --><p>Owner text.</p><!-- /wp:paragraph -->' ) );
			$this->go_to( get_permalink( $id ) );
			get_page_template();
			$this->assertSame( array( 'Owner text.' ), self::texts( self::xpath( (string) get_the_block_template_html() ), '//main/*[not(@data-wp-interactive) and not(contains(@class,"ish-title"))]//p' ), $slug );
			wp_delete_post( $id, true );
		}
	}

	/** Core's emoji script starts a blob worker, which that page's Content-Security-Policy blocks, and may load from s.w.org. */
	public function test_only_the_manage_page_prints_no_emoji_script(): void {
		$hooked = function ( string $url ): bool {
			add_action( 'wp_head', 'print_emoji_detection_script', 7 );
			$this->go_to( $url );
			do_action( 'template_redirect' );
			return false !== has_action( 'wp_head', 'print_emoji_detection_script' );
		};
		remove_action( 'template_redirect', 'redirect_canonical' );
		$urls = array();
		foreach ( array( 'manage-booking', 'book' ) as $slug ) {
			$urls[ $slug ] = get_permalink( self::factory()->post->create( array( 'post_type' => 'page', 'post_name' => $slug, 'post_title' => $slug ) ) );
		}
		$this->assertTrue( $hooked( $urls['book'] ) );
		$this->assertFalse( $hooked( $urls['manage-booking'] ) );
	}

	/** Review 3.6 r0, m-2: staff can give the page another address; the rule follows iShot Booking's setting. */
	public function test_the_emoji_rule_follows_the_manage_page_setting(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'page', 'post_name' => 'my-visit', 'post_title' => 'My visit' ) );
		add_filter( 'option_ishot_booking_settings', static fn( $v ) => array_merge( is_array( $v ) ? $v : array(), array( 'manage_url' => get_permalink( $id ) ) ) );
		add_filter( 'default_option_ishot_booking_settings', static fn( $v ) => array_merge( is_array( $v ) ? $v : array(), array( 'manage_url' => get_permalink( $id ) ) ) );
		remove_action( 'template_redirect', 'redirect_canonical' );
		add_action( 'wp_head', 'print_emoji_detection_script', 7 );
		$this->go_to( get_permalink( $id ) );
		do_action( 'template_redirect' );
		$this->assertFalse( has_action( 'wp_head', 'print_emoji_detection_script' ) );
	}
}
