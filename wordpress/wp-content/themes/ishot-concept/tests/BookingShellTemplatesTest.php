<?php
/**
 * Task 3.6 (R-3-14): the booking pages' shells `page-book.html`, `page-account.html` and `page-manage-booking.html`:
 * the prototype's title block (src/pages/Book.jsx:197-211, Account.jsx:38, ManageBooking.jsx:107-113 at eafae59) with
 * the sample notice. Phase 3e put the booking blocks in place of the notice: Task 4 on `page-book.html`, Task 6 on
 * `page-manage-booking.html` and Task 7 on `page-account.html`, whose blocks print the title too.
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

	private function request( string $slug, string $title, string $status = 'placeholder' ): DOMXPath {
		$id = self::factory()->post->create( array( 'post_type' => 'page', 'post_name' => $slug, 'post_title' => $title, 'post_content' => '' ) );
		update_post_meta( $id, 'content_status', $status );
		$this->go_to( get_permalink( $id ) );
		get_page_template();
		$this->assertSame( get_stylesheet() . '//page-' . $slug, $GLOBALS['_wp_current_template_id'] ?? '' );
		return self::xpath( (string) get_the_block_template_html() );
	}

	/** @param list<string> $stack Title block children. */
	private function assertTitleBlock( DOMXPath $xpath, string $container, array $stack, string $section = '//main/section' ): void {
		$this->assertSame( 1, $xpath->query( '//h1' )->length );
		$this->assertSame( 1, $xpath->query( $section . '[contains(@class,"fo-section") and contains(@class,"ish-title--compact")]' )->length );
		$box = $xpath->query( $section . '/div' )->item( 0 );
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

	/** Phase 3e Task 7: the block prints the page's title too: its lead depends on who is signed in. */
	public function test_the_account_page_is_its_block_alone(): void {
		foreach ( array( 'placeholder', 'approved' ) as $status ) {
			$xpath = $this->request( 'account', 'My bookings', $status );
			$this->assertSame( 1, $xpath->query( '//main/*' )->length );
			$this->assertSame( 1, $xpath->query( '//main/*[@data-wp-interactive="ishot/my-bookings"]' )->length );
			$this->assertSame( 0, $xpath->query( '//main//*[contains(., "' . self::NOTICE . '")]' )->length );
			$this->assertTitleBlock( $xpath, 'fo-container ish-stack', array( 'p|Your account', 'h1|My bookings', 'p|Sign in to see and change your bookings.' ), '//main/div/section[1]' );
			wp_delete_post( get_queried_object_id(), true );
		}
		$content = (string) file_get_contents( get_theme_file_path( 'templates/page-account.html' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$this->assertValidBlockMarkup( $content, 'account' );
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

	/** Review 3.6 r0, m-4: text the owner typed into one of these pages is not dropped; an empty page adds nothing. */
	public function test_the_shell_prints_the_page_text_when_there_is_any(): void {
		foreach ( array( 'book' => self::BOOK, 'manage-booking' => array( 'manage-booking', 'Manage booking' ), 'account' => array( 'account', 'My bookings' ) ) as $slug => $shell ) {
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
