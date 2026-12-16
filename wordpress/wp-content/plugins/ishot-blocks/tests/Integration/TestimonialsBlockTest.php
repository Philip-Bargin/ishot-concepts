<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\Icons;
use IShot\Blocks\Testimonials;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 2.4b: Testimonials::approved() and the `ishot/testimonials` block, the prototype's Testimonials
 * (src/components/Testimonials.jsx:13-69 at eafae59, styles index.css:245-256). The data are the published
 * `ishot_testimonial` posts with the client's consent and an approved content status (R-2-18). Fewer than three:
 * nothing at all. WordPress never prints the prototype's placeholder state (the `ish-placeholder` class and the
 * "Placeholder testimonials." notice): it has no placeholder testimonials to show (plan §1).
 */
final class TestimonialsBlockTest extends WP_UnitTestCase {

	private const QUOTE = "A client's own words about their session appear here, 15 to 40 words, once they agree to publication.";

	public function set_up(): void {
		parent::set_up();
		foreach ( get_posts( array( 'post_type' => 'ishot_testimonial', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}

	/**
	 * A testimonial as wp-admin saves one (meta saved before wp_after_insert_post, where iShot Booking's consent and
	 * approval guards run).
	 *
	 * @param array<string, mixed> $meta Overrides of quote, client_name, session_type, consent, content_status.
	 */
	private function testimonial( string $quote, string $name, int $menu_order = 0, array $meta = array(), string $status = 'publish', string $date = '' ): int {
		$post = array(
			'post_type'   => 'ishot_testimonial',
			'post_status' => $status,
			'post_title'  => $name,
			'menu_order'  => $menu_order,
			'meta_input'  => $meta + array(
				'quote'          => $quote,
				'client_name'    => $name,
				'session_type'   => 'Session of ' . $name,
				'consent'        => true,
				'content_status' => 'approved',
			),
		);
		if ( '' !== $date ) {
			$post['post_date'] = $date;
		}
		return (int) wp_insert_post( $post );
	}

	/**
	 * A testimonial published while valid, then given one bad meta value; asserts it is still published, so a test
	 * using it proves the block's filter and not iShot Booking's publish guard.
	 *
	 * @param mixed $value The bad value.
	 */
	private function publishedThen( string $quote, string $name, string $key, mixed $value, int $menu_order = 0 ): int {
		$id = $this->testimonial( $quote, $name, $menu_order );
		$this->assertSame( 'publish', get_post_status( $id ), $name . ' is published before the bad value is written' );
		update_post_meta( $id, $key, $value );
		$this->assertSame( 'publish', get_post_status( $id ), $name . ' stays published with the bad value' );
		return $id;
	}

	/** Review 2.4b r0 M-1: one section per page, so its fixed ids (the prototype's) never collide. */
	public function test_the_block_can_be_used_once_per_page(): void {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/testimonials' );
		$this->assertNotNull( $type );
		$this->assertFalse( $type->supports['multiple'] ?? true );
	}

	/** Three approved, consented testimonials A, B, C (menu_order 1, 2, 3). */
	private function three(): void {
		foreach ( array( 'A', 'B', 'C' ) as $i => $name ) {
			$this->testimonial( 'Quote ' . $name, $name, $i + 1 );
		}
	}

	private static function block(): string {
		return trim( do_blocks( '<!-- wp:ishot/testimonials /-->' ) );
	}

	/** The prototype's Testimonials as React serialises it, without its placeholder class and notice. */
	private static function prototype( array $items ): string {
		$quotes = '';
		foreach ( $items as list( $quote, $name, $session ) ) {
			$quotes .= '<figure class="fo-quote"><blockquote>' . esc_html( $quote ) . '</blockquote><figcaption><span class="fo-avatar" aria-hidden="true"></span>'
				. '<span class="ish-quote__meta">' . esc_html( $name ) . '<small>' . esc_html( $session ) . '</small></span></figcaption></figure>';
		}
		return '<section class="fo-section fo-band" aria-labelledby="testimonials-title"><div class="fo-container">'
			. '<div class="fo-heading"><div class="fo-heading__row"><div class="ish-stack"><p class="fo-eyebrow">Kind words</p><h2 id="testimonials-title" class="fo-h2">What clients say</h2></div>'
			. '<div class="ish-actions ish-quotes__nav">'
			. '<button type="button" class="fo-icon-btn" aria-controls="testimonial-track" aria-label="Previous testimonial">' . Icons::svg( 'chevron-left' ) . '</button>'
			. '<button type="button" class="fo-icon-btn" aria-controls="testimonial-track" aria-label="Next testimonial">' . Icons::svg( 'chevron-right' ) . '</button>'
			. '</div></div></div>'
			. '<div id="testimonial-track" class="ish-quotes" role="region" aria-label="Testimonials, scroll sideways on small screens" tabindex="0">' . $quotes . '</div>'
			. '</div></section>';
	}

	/** The render without the Interactivity directives and the nav's server-side `hidden` (its safe state). */
	private static function withoutDirectives( string $html ): string {
		$html = (string) preg_replace( '/(<div class="ish-actions ish-quotes__nav") hidden/', '$1', $html );
		return (string) preg_replace( '/\sdata-wp-[a-z-]+(?:="[^"]*"|=\'[^\']*\')?/', '', $html );
	}

	private static function items( int $n ): array {
		$out = array();
		for ( $i = 1; $i <= $n; $i++ ) {
			$out[] = array(
				'quote'   => self::QUOTE,
				'name'    => 'Client name',
				'session' => 'Session type',
			);
		}
		return $out;
	}

	public function test_block_is_registered_as_an_interactive_section_block_offered_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/testimonials' );
		$this->assertNotNull( $type );
		$this->assertSame( 3, $type->api_version );
		$this->assertTrue( $type->supports['inserter'], 'a whole section: offered in the inserter' );
		$this->assertStringContainsString( 'offered in the inserter', (string) $type->description );
		$this->assertFalse( $type->supports['customClassName'] ?? true );
		$this->assertFalse( $type->supports['className'] ?? true );
		$this->assertTrue( $type->supports['interactivity'] );
		$this->assertNotEmpty( $type->editor_script_handles );
		$this->assertNotEmpty( $type->view_script_module_ids, 'previous/next come from an Interactivity API module' );
	}

	public function test_markup_matches_the_prototype_without_its_placeholder_state(): void {
		$html     = Testimonials::render( self::items( 3 ) );
		$expected = self::prototype( array_fill( 0, 3, array( self::QUOTE, 'Client name', 'Session type' ) ) );
		$this->assertSame( MarkupNormaliser::normalise( $expected ), MarkupNormaliser::normalise( self::withoutDirectives( $html ) ) );
		$this->assertSame( $expected, self::withoutDirectives( $html ), 'exact markup once the directives and the safe-state hidden are removed' );
		$this->assertStringNotContainsString( 'ish-placeholder', $html );
		$this->assertStringNotContainsString( 'ish-notice', $html );
		$this->assertStringNotContainsString( 'Placeholder', $html );
		$this->assertStringNotContainsString( 'lucide-star', $html, 'no rating is printed' );
	}

	public function test_the_nav_is_printed_hidden_and_wired_to_the_module(): void {
		$tags = new \WP_HTML_Tag_Processor( Testimonials::render( self::items( 3 ) ) );
		$tags->next_tag( 'section' );
		$this->assertSame( 'ishot/testimonials', $tags->get_attribute( 'data-wp-interactive' ) );
		$this->assertSame( 'callbacks.start', $tags->get_attribute( 'data-wp-init' ) );
		$tags->next_tag( array( 'class_name' => 'ish-quotes__nav' ) );
		$this->assertTrue( $tags->get_attribute( 'hidden' ), 'without JavaScript the buttons could do nothing' );
		$tags->next_tag( 'button' );
		$this->assertSame( 'actions.prev', $tags->get_attribute( 'data-wp-on--click' ) );
		$tags->next_tag( 'button' );
		$this->assertSame( 'actions.next', $tags->get_attribute( 'data-wp-on--click' ) );
		$tags->next_tag( 'div' );
		$this->assertSame( 'testimonial-track', $tags->get_attribute( 'id' ) );
		$this->assertSame( '0', $tags->get_attribute( 'tabindex' ), 'the swipe row is reachable by keyboard (WCAG 2.1.1)' );
	}

	public function test_three_approved_testimonials_render_in_the_block(): void {
		$this->three();
		$html  = self::block();
		$xpath = new \DOMXPath( self::dom( $html ) );
		$this->assertSame( 1, $xpath->query( '//section[@aria-labelledby="testimonials-title"]' )->length );
		$this->assertSame( array( 'Quote A', 'Quote B', 'Quote C' ), self::texts( $xpath, '//figure/blockquote' ) );
		$this->assertSame( array( 'ASession of A', 'BSession of B', 'CSession of C' ), self::texts( $xpath, '//span[@class="ish-quote__meta"]' ) );
		$this->assertSame( array( 'Session of A', 'Session of B', 'Session of C' ), self::texts( $xpath, '//span[@class="ish-quote__meta"]/small' ) );
	}

	public function test_fewer_than_three_print_nothing(): void {
		$this->assertSame( '', self::block(), 'none' );
		$this->testimonial( 'Quote A', 'A', 1 );
		$this->testimonial( 'Quote B', 'B', 2 );
		$this->assertCount( 2, Testimonials::approved() );
		$this->assertSame( '', self::block(), 'two' );
		$this->assertSame( '', Testimonials::render( self::items( 2 ) ) );
		$this->assertSame( '', Testimonials::render( array() ) );
	}

	public function test_without_consent_draft_placeholder_or_protected_entries_are_left_out(): void {
		$this->three();
		// Published while valid (iShot Booking's guard would draft them otherwise), then given the bad value, so the
		// block's own filter is what leaves them out (review 2.4b r0 M-2).
		$this->publishedThen( 'No consent', 'D', 'consent', false );
		$this->testimonial( 'Draft', 'E', 0, array(), 'draft' );
		$this->publishedThen( 'Placeholder', 'F', 'content_status', 'placeholder' );
		$this->testimonial( 'Pending', 'G', 0, array(), 'pending' );
		$locked = $this->testimonial( 'Protected', 'H', 0 );
		wp_update_post( array( 'ID' => $locked, 'post_password' => 'pass' ) );
		$this->assertSame( array( 'Quote A', 'Quote B', 'Quote C' ), array_column( Testimonials::approved(), 'quote' ) );
	}

	/** A consent recorded as anything but true (iShot Booking's guard drafts such a post on publish; old data may not be). */
	public function test_consent_must_be_true_even_on_a_published_post(): void {
		$this->three();
		foreach ( array( '', '0', 'false', 'no' ) as $i => $value ) {
			$id = $this->testimonial( 'Bad consent ' . $i, 'X' . $i, 0 );
			update_post_meta( $id, 'consent', $value );
		}
		$this->assertSame( array( 'Quote A', 'Quote B', 'Quote C' ), array_column( Testimonials::approved(), 'quote' ) );
	}

	public function test_only_two_approved_with_others_excluded_print_nothing(): void {
		$this->testimonial( 'Quote A', 'A', 1 );
		$this->testimonial( 'Quote B', 'B', 2 );
		$this->publishedThen( 'Placeholder', 'C', 'content_status', 'placeholder', 3 );
		$this->publishedThen( 'No consent', 'D', 'consent', false, 4 );
		$this->assertSame( '', self::block() );
	}

	/** R-2-18: an empty quote, or one over the field's 600-character maxLength, is skipped, never truncated. */
	public function test_empty_and_overlong_quotes_are_skipped_never_truncated(): void {
		$this->testimonial( '', 'Empty', 1 );
		$this->testimonial( "  \n ", 'Blank', 2 );
		$this->testimonial( str_repeat( 'é', 601 ), 'Long', 3 );
		$this->testimonial( 'Quote A', 'A', 4 );
		$this->testimonial( 'Quote B', 'B', 5 );
		$this->assertSame( array( 'Quote A', 'Quote B' ), array_column( Testimonials::approved(), 'quote' ) );
		$this->assertSame( '', self::block(), 'the skipped ones do not count towards three' );

		$exact = str_repeat( 'é', 600 );
		$this->testimonial( $exact, 'Exact', 6 );
		$this->assertSame( array( 'Quote A', 'Quote B', $exact ), array_column( Testimonials::approved(), 'quote' ), '600 characters (multibyte) is allowed, whole' );
		$this->assertStringContainsString( '<blockquote>' . $exact . '</blockquote>', self::block() );
	}

	public function test_order_is_menu_order_then_newest_first(): void {
		$this->testimonial( 'Old 1', 'Old1', 1, array(), 'publish', '2026-01-01 10:00:00' );
		$this->testimonial( 'New 1', 'New1', 1, array(), 'publish', '2026-06-01 10:00:00' );
		$this->testimonial( 'First', 'First', 0, array(), 'publish', '2025-01-01 10:00:00' );
		$this->testimonial( 'Last', 'Last', 2, array(), 'publish', '2026-12-01 10:00:00' );
		$this->assertSame( array( 'First', 'New 1', 'Old 1', 'Last' ), array_column( Testimonials::approved( 0 ), 'quote' ) );
		$this->assertSame( array( 'First', 'New 1', 'Old 1' ), array_column( Testimonials::approved(), 'quote' ), 'the default limit is 3' );
		$this->assertSame( array( 'First' ), array_column( Testimonials::approved( 1 ), 'quote' ) );
		$this->assertSame( array( 'First', 'New 1', 'Old 1' ), self::texts( new \DOMXPath( self::dom( self::block() ) ), '//blockquote' ), 'the block shows three' );
	}

	public function test_approved_returns_plain_text_fields(): void {
		$this->testimonial( "<b>Lovely</b>\n\nsession &amp; photos", '<i>Ada</i>', 1, array( 'session_type' => 'Portrait <script>x</script>' ) );
		$this->assertSame(
			array(
				array(
					'quote'   => 'Lovely session & photos',
					'name'    => 'Ada',
					'session' => 'Portrait',
				),
			),
			Testimonials::approved()
		);
	}

	public function test_without_the_testimonial_post_type_there_is_nothing(): void {
		$this->three();
		$this->assertSame( array(), Testimonials::approved( 3, 'ishot_no_such_type' ) );
	}

	public function test_values_are_escaped(): void {
		$items = array_fill(
			0,
			3,
			array(
				'quote'   => '<script>q</script>',
				'name'    => '"><img src=x onerror=1>',
				'session' => '<b>s</b>',
			)
		);
		$html = Testimonials::render( $items );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( '&lt;script&gt;q&lt;/script&gt;', $html );
	}

	private static function dom( string $html ): \DOMDocument {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		return $doc;
	}

	/** @return list<string> */
	private static function texts( \DOMXPath $xpath, string $query ): array {
		$out = array();
		foreach ( $xpath->query( $query ) as $node ) {
			$out[] = trim( (string) preg_replace( '/\s+/u', ' ', $node->textContent ) );
		}
		return $out;
	}
}
