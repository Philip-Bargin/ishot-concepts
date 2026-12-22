<?php
/**
 * Task 3.6 (R-3-14): the booking pages' shells `page-book.html`, `page-account.html` and `page-manage-booking.html`:
 * the prototype's title block (src/pages/Book.jsx:197-211, Account.jsx:38, ManageBooking.jsx:107-113 at eafae59) with
 * the sample notice, and no booking UI, block, script or mount point (Phase 3e).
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

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/journal/%postname%/' );
	}

	public function tear_down(): void {
		unset( $GLOBALS['_wp_current_template_id'], $GLOBALS['_wp_current_template_content'] );
		parent::tear_down();
	}

	/** @return array<string, array{string, string, string, list<string>}> slug, page title, container classes, stack (tag|text) */
	public static function shells(): array {
		return array(
			'book'           => array( 'book', 'Book a session', 'fo-container ish-stack', array( 'p|Booking', 'h1|Book a session', 'p|Choose a service, a date and a time. No account needed.', 'div|' . self::NOTICE ) ),
			'account'        => array( 'account', 'My bookings', 'fo-container ish-stack', array( 'p|Your account', 'h1|My bookings', 'div|' . self::NOTICE ) ),
			'manage-booking' => array( 'manage-booking', 'Manage booking', 'fo-container fo-container--content ish-stack ish-stack--lg', array( 'div|' . self::NOTICE, 'p|Manage booking', 'h1|Manage booking' ) ),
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
		$this->assertSame( 1, $xpath->query( '//h1' )->length );
		$this->assertSame( 1, $xpath->query( '//main/*' )->length, 'nothing but the title section' );
		$this->assertSame( 1, $xpath->query( '//main/section[contains(@class,"fo-section") and contains(@class,"ish-title--compact")]' )->length );
		$box = $xpath->query( '//main/section/div' )->item( 0 );
		$this->assertSame( $container, trim( (string) preg_replace( '/\s*\b(wp-\S+|is-layout-\S+)/', '', $box->getAttribute( 'class' ) ) ) );
		$found = array();
		foreach ( $xpath->query( './*', $box ) as $el ) {
			$found[] = $el->nodeName . '|' . trim( (string) preg_replace( '/\s+/', ' ', $el->textContent ) );
		}
		$this->assertSame( $stack, $found );
		$this->assertSame( 0, $xpath->query( '//main//*[self::form or self::input or self::button or self::script or self::iframe]' )->length, 'no booking UI' );
	}

	public function test_book_is_labelled_by_its_title(): void {
		$xpath = $this->request( 'book', 'Book a session' );
		$this->assertSame( 1, $xpath->query( '//main/section[@aria-labelledby="book-title"]//h1[@id="book-title" and contains(@class,"fo-h1")]' )->length );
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

	/** @dataProvider shells */
	public function test_the_shell_adds_no_script_of_its_own( string $slug, string $title ): void {
		$handles = function ( string $url ): array {
			$GLOBALS['wp_scripts'] = null;
			$this->go_to( $url );
			do_action( 'wp_enqueue_scripts' );
			get_the_block_template_html();
			$queue = wp_scripts()->queue;
			sort( $queue );
			return $queue;
		};
		$plain = $handles( get_permalink( self::factory()->post->create( array( 'post_type' => 'page', 'post_name' => 'plain' ) ) ) );
		$this->request( $slug, $title );
		$this->assertSame( $plain, $handles( home_url( add_query_arg( array() ) ) ) );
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
}
