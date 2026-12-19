<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\Founder;
use IShot\Blocks\Icons;
use IShot\Blocks\Media;
use IShot\Blocks\Notice;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 2.5: the `ishot/founder` block (D4), the prototype's Founder (src/components/Founder.jsx:10-37 at eafae59, styles
 * index.css:261-264). Placeholder state: the prototype's placeholder profile (src/prototype/sampleContent.js
 * founderPlaceholder) with `ish-placeholder` on the name, title and bio and the "Placeholder profile." notice. Approved:
 * the owner's text without either; approved with an empty name prints nothing. Task 3.0a (D34 b): approved with the
 * biography empty or still the placeholder text is the prototype's pending-biography state (Founder.jsx:21-39).
 */
final class FounderBlockTest extends WP_UnitTestCase {

	/** src/prototype/sampleContent.js founderPlaceholder at eafae59. */
	private const NAME  = "Founder's name";
	private const TITLE = 'Founder & CEO';
	private const BIO   = "A short biography goes here, 60 to 100 words in the founder's own voice: how iShot Concept started, the work they love, and what clients can expect when they step in front of the camera.";

	private int $photo = 0;

	public function tear_down(): void {
		if ( $this->photo > 0 ) {
			wp_delete_attachment( $this->photo, true );
			$this->photo = 0;
		}
		parent::tear_down();
	}

	private function photo(): int {
		$this->photo = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/33772.jpg' );
		update_post_meta( $this->photo, '_wp_attachment_image_alt', 'Attachment alt text' );
		update_post_meta( $this->photo, 'focus', '60% 25%' );
		return $this->photo;
	}

	private static function html( array $attributes = array() ): string {
		return Founder::render( Founder::data( $attributes ) );
	}

	/** Approved attributes (test copy, not business content). */
	private static function approved( array $over = array() ): array {
		return $over + array(
			'status' => 'approved',
			'name'   => 'Test Person',
			'title'  => 'Test title',
			'bio'    => 'A test biography.',
		);
	}

	/**
	 * Founder.jsx as React serialises it, with $media for the photo or placeholder frame.
	 *
	 * @param bool $ph The placeholder state (person.placeholder).
	 */
	private static function prototype( string $media, string $name, string $title, string $bio, bool $ph ): string {
		return '<section class="fo-section" aria-labelledby="founder-title"><div class="fo-container ish-split ish-founder">' . $media
			. '<div class="ish-stack ish-stack--lg"><p class="fo-eyebrow">Meet the founder</p><div class="ish-stack">'
			. '<h2 id="founder-title" class="ish-h3' . ( $ph ? ' ish-placeholder' : '' ) . '">' . esc_html( $name ) . '</h2>'
			. '<p class="small' . ( $ph ? ' ish-placeholder' : ' fo-muted' ) . '">' . esc_html( $title ) . '</p></div>'
			. '<p class="body-lg' . ( $ph ? ' ish-placeholder' : '' ) . '">' . esc_html( $bio ) . '</p>'
			. '<a class="fo-btn fo-btn--text" href="/about/">Read our story ' . Icons::svg( 'arrow-right' ) . '</a>'
			. ( $ph ? Notice::render( 'Placeholder profile.', "The founder's photo, name, title and biography are still to be supplied." ) : '' )
			. '</div></div></section>';
	}

	public function test_block_is_registered_as_a_section_block_offered_in_the_inserter_once_per_page(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/founder' );
		$this->assertNotNull( $type );
		$this->assertSame( 3, $type->api_version );
		$this->assertTrue( $type->supports['inserter'], 'a whole section: offered in the inserter' );
		$this->assertStringContainsString( 'offered in the inserter', (string) $type->description );
		$this->assertFalse( $type->supports['multiple'] ?? true, 'once per page: its heading id (founder-title) is fixed, as in the prototype' );
		$this->assertStringContainsString( 'once per page', (string) $type->description );
		$this->assertFalse( $type->supports['customClassName'] ?? true );
		$this->assertNotEmpty( $type->editor_script_handles, 'a real edit UI' );
		$this->assertSame( array( 'placeholder', 'approved' ), $type->attributes['status']['enum'] );
		$this->assertSame( 'placeholder', $type->attributes['status']['default'] );
		$this->assertSame( self::NAME, $type->attributes['name']['default'] );
		$this->assertSame( self::TITLE, $type->attributes['title']['default'] );
		$this->assertSame( self::BIO, $type->attributes['bio']['default'] );
		$this->assertSame( 0, $type->attributes['photo']['default'] );
		$this->assertSame( 'Read our story', $type->attributes['linkText']['default'] );
		$this->assertSame( '/about/', $type->attributes['linkUrl']['default'] );
	}

	public function test_the_default_block_is_the_prototype_placeholder_profile(): void {
		$expected = self::prototype( Media::placeholder( 'portrait' ), self::NAME, self::TITLE, self::BIO, true );
		$html     = trim( do_blocks( '<!-- wp:ishot/founder /-->' ) );
		$this->assertSame( MarkupNormaliser::normalise( $expected ), MarkupNormaliser::normalise( $html ) );
		$this->assertSame( $expected, $html, 'exact markup' );
	}

	public function test_placeholder_state_keeps_the_placeholder_classes_and_notice_on_edited_text(): void {
		$html = self::html(
			array(
				'name'  => 'Edited name',
				'title' => 'Edited title',
				'bio'   => 'Edited bio.',
			)
		);
		$this->assertSame( self::prototype( Media::placeholder( 'portrait' ), 'Edited name', 'Edited title', 'Edited bio.', true ), $html );
	}

	public function test_placeholder_state_with_empty_text_shows_the_placeholder_copy(): void {
		$html = self::html(
			array(
				'name'  => '',
				'title' => ' ',
				'bio'   => '',
			)
		);
		$this->assertSame( self::prototype( Media::placeholder( 'portrait' ), self::NAME, self::TITLE, self::BIO, true ), $html );
	}

	public function test_an_unknown_status_is_the_placeholder_state(): void {
		$this->assertStringContainsString( 'Placeholder profile.', self::html( self::approved( array( 'status' => 'published' ) ) ) );
	}

	public function test_approved_has_no_placeholder_classes_or_notice(): void {
		$html = self::html( self::approved() );
		$this->assertSame( self::prototype( Media::placeholder( 'portrait' ), 'Test Person', 'Test title', 'A test biography.', false ), $html );
		$this->assertStringNotContainsString( 'ish-placeholder', $html );
		$this->assertStringNotContainsString( 'fo-alert', $html );
		$this->assertStringNotContainsString( 'Placeholder', $html );
	}

	public function test_the_photo_is_a_portrait_frame_with_alt_name_and_title(): void {
		$id   = $this->photo();
		$html = self::html( self::approved( array( 'photo' => $id ) ) );
		$this->assertStringContainsString( Media::photo( $id, 'portrait', '(min-width: 768px) 50vw, 100vw', false, 'Test Person, Test title' ), $html );
		$tags = new \WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'fo-img' ) ) );
		$this->assertTrue( $tags->has_class( 'ish-r-portrait' ) );
		$this->assertFalse( $tags->has_class( 'fo-img--ph' ) );
		$this->assertTrue( $tags->next_tag( 'img' ) );
		$this->assertSame( 'Test Person, Test title', $tags->get_attribute( 'alt' ) );
		$this->assertSame( 'lazy', $tags->get_attribute( 'loading' ) );
		$this->assertStringContainsString( 'object-position:60% 25%', (string) $tags->get_attribute( 'style' ) );
		$this->assertStringContainsString( '(min-width: 768px) 50vw, 100vw', (string) $tags->get_attribute( 'sizes' ) );
	}

	public function test_the_placeholder_profile_shows_a_chosen_photo_with_the_placeholder_alt(): void {
		$id   = $this->photo();
		$html = self::html( array( 'photo' => $id ) );
		$this->assertSame( self::prototype( Media::photo( $id, 'portrait', '(min-width: 768px) 50vw, 100vw', false, self::NAME . ', ' . self::TITLE ), self::NAME, self::TITLE, self::BIO, true ), $html );
	}

	public function test_a_photo_id_that_is_not_an_image_is_the_placeholder_frame(): void {
		$this->assertStringContainsString( Media::placeholder( 'portrait' ), self::html( self::approved( array( 'photo' => 999999 ) ) ) );
	}

	public function test_approved_without_a_title_prints_no_title_line_and_alt_is_the_name(): void {
		$id   = $this->photo();
		$html = self::html( self::approved( array( 'title' => '', 'photo' => $id ) ) );
		$this->assertStringNotContainsString( '<p class="small', $html );
		$tags = new \WP_HTML_Tag_Processor( $html );
		$tags->next_tag( 'img' );
		$this->assertSame( 'Test Person', $tags->get_attribute( 'alt' ) );
	}

	public function test_approved_with_an_empty_name_prints_nothing(): void {
		$this->assertSame( '', self::html( self::approved( array( 'name' => '' ) ) ) );
		$this->assertSame( '', self::html( self::approved( array( 'name' => '  <b> </b> ' ) ) ) );
		$this->assertSame( '', self::html( self::approved( array( 'name' => '', 'bio' => '' ) ) ) );
		$this->assertSame( '', self::html( array( 'status' => 'approved' ) + array( 'bio' => ' ' ) ), 'approved with nothing of its own' );
		$this->assertSame( '', trim( do_blocks( '<!-- wp:ishot/founder {"status":"approved","name":"","bio":"A test biography."} /-->' ) ) );
	}

	/**
	 * D34 (b): Founder.jsx:21-39 at eafae59 for data.js:40-45 `founder` (bio null): the name in ink, the muted title, the
	 * placeholder biography (Founder.jsx:10-11, 27) with ish-placeholder and the "Placeholder biography." notice.
	 */
	public function test_approved_with_an_empty_biography_is_the_pending_biography_state(): void {
		$id   = $this->photo();
		$html = self::html(
			array(
				'status' => 'approved',
				'name'   => 'Judah Darlington Lindah',
				'title'  => 'Founder',
				'bio'    => '',
				'photo'  => $id,
			)
		);
		// Founder.jsx as React serialises it (Photo, ui.jsx:12-27: src, srcset and sizes are not compared under R4).
		$prototype = '<section class="fo-section" aria-labelledby="founder-title"><div class="fo-container ish-split ish-founder">'
			. '<span class="fo-img ish-r-portrait"><img src="x.jpg" alt="Judah Darlington Lindah, Founder" loading="lazy" decoding="async" style="object-position:60% 25%"></span>'
			. '<div class="ish-stack ish-stack--lg"><p class="fo-eyebrow">Meet the founder</p><div class="ish-stack">'
			. '<h2 id="founder-title" class="ish-h3">Judah Darlington Lindah</h2><p class="small fo-muted">Founder</p></div>'
			. '<p class="body-lg ish-placeholder">' . esc_html( self::BIO ) . '</p>'
			. '<a class="fo-btn fo-btn--text" href="/about/">Read our story ' . Icons::svg( 'arrow-right' ) . '</a>'
			. '<div class="fo-alert ish-alert--info ish-measure">' . Icons::svg( 'info' ) . '<p><strong>Placeholder biography.</strong> The founder&#039;s biography is still to be supplied.</p></div>'
			. '</div></div></section>';
		$this->assertSame( MarkupNormaliser::normalise( $prototype ), MarkupNormaliser::normalise( $html ) );
		$this->assertStringContainsString( Notice::render( 'Placeholder biography.', "The founder's biography is still to be supplied." ), $html );
		$this->assertStringContainsString( '<h2 id="founder-title" class="ish-h3">Judah Darlington Lindah</h2>', $html, 'the name in ink' );
		$this->assertStringNotContainsString( 'Placeholder profile.', $html );
		$this->assertSame( 1, substr_count( $html, 'ish-placeholder' ), 'only the biography is muted' );
		$this->assertTrue( Founder::data( array( 'status' => 'approved', 'name' => 'A', 'bio' => '' ) )['pending'] );
	}

	public function test_approved_with_the_default_biography_is_pending(): void {
		$pending = self::html( self::approved( array( 'bio' => '' ) ) );
		$this->assertStringContainsString( 'Placeholder biography.', $pending );
		$this->assertSame( $pending, self::html( self::approved( array( 'bio' => self::BIO ) ) ), 'the placeholder text is never presented as approved' );
		$this->assertSame( $pending, self::html( self::approved( array( 'bio' => ' <b> </b> ' ) ) ), 'a biography with no text' );
		// The block.json default: approved without touching the biography.
		$block = trim( do_blocks( '<!-- wp:ishot/founder {"status":"approved","name":"Test Person","title":"Test title"} /-->' ) );
		$this->assertSame( $pending, $block );
		$this->assertFalse( Founder::data( self::approved() )['pending'] );
		$this->assertFalse( Founder::data( array( 'bio' => '' ) )['pending'], 'the placeholder state is never pending' );
	}

	public function test_pending_photo_alt_is_name_and_title(): void {
		$id   = $this->photo();
		$html = self::html(
			array(
				'status' => 'approved',
				'name'   => 'Judah Darlington Lindah',
				'title'  => 'Founder',
				'bio'    => '',
				'photo'  => $id,
			)
		);
		$this->assertStringContainsString( Media::photo( $id, 'portrait', '(min-width: 768px) 50vw, 100vw', false, 'Judah Darlington Lindah, Founder' ), $html );
		$tags = new \WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( 'img' ) );
		$this->assertSame( 'Judah Darlington Lindah, Founder', $tags->get_attribute( 'alt' ) );
	}

	public function test_text_is_plain_and_escaped(): void {
		$html = self::html(
			self::approved(
				array(
					'name'  => 'Ann <b>"A&amp;B"</b> <script>alert(1)</script>',
					'title' => "O'Brien & <i>Co</i>",
					'bio'   => 'Line one<br>line <em>two</em> <img src=x onerror=alert(1)>',
				)
			)
		);
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( '<i>', $html );
		$this->assertStringNotContainsString( '<em>', $html );
		$this->assertStringNotContainsString( 'onerror', $html );
		$this->assertStringContainsString( '>Ann &quot;A&amp;B&quot;</h2>', $html, 'script elements are dropped with their content' );
		$this->assertStringNotContainsString( 'alert(1)', $html );
		$this->assertStringContainsString( '>O&#039;Brien &amp; Co</p>', $html );
		$this->assertStringContainsString( '>Line one line two</p>', $html );
	}

	public function test_the_link_text_and_address_come_from_the_attributes(): void {
		$html = self::html( self::approved( array( 'linkText' => 'Our <b>story</b>', 'linkUrl' => '/about-us/' ) ) );
		$this->assertStringContainsString( '<a class="fo-btn fo-btn--text" href="/about-us/">Our story ' . Icons::svg( 'arrow-right' ) . '</a>', $html );
	}

	public function test_an_unsafe_or_empty_link_is_not_printed(): void {
		foreach ( array( 'javascript:alert(1)', '//evil.example/', '' ) as $url ) {
			$html = self::html( self::approved( array( 'linkUrl' => $url ) ) );
			$this->assertStringNotContainsString( 'fo-btn', $html, var_export( $url, true ) );
			$this->assertStringNotContainsString( 'javascript', $html );
			$this->assertStringContainsString( 'id="founder-title"', $html, 'the rest of the section still shows' );
		}
		$this->assertStringNotContainsString( 'fo-btn', self::html( self::approved( array( 'linkText' => '' ) ) ), 'no text, no link' );
	}

	public function test_the_block_needs_no_other_plugin_and_reads_no_booking_class(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/Founder.php' );
		$this->assertStringNotContainsString( 'IShot\\Booking', $source, 'its content is the block\'s own' );
	}
}
