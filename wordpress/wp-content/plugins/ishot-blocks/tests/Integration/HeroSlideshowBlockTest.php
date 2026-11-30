<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\HeroSlideshow;
use IShot\Blocks\Icons;
use IShot\Blocks\Media;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * The `ishot/hero-slideshow` block (Task 2.2): the prototype's HeroSlideshow (src/components/HeroSlideshow.jsx with
 * the Home copy, src/pages/Home.jsx:36-52) and the static Creative hero (src/pages/Creative.jsx:16-42) at eafae59.
 */
final class HeroSlideshowBlockTest extends WP_UnitTestCase {

	/** @var list<int> */
	private array $images = array();

	public function set_up(): void {
		parent::set_up();
		foreach ( array( 'Phone birthday', 'Gown stair', 'Graduate', 'Denim smile' ) as $i => $alt ) {
			$id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/33772.jpg' );
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
			update_post_meta( $id, 'focus', ( 50 + $i ) . '% 45%' );
			$this->images[] = $id;
		}
	}

	public function tear_down(): void {
		foreach ( $this->images as $id ) {
			wp_delete_attachment( $id, true );
		}
		$this->images = array();
		parent::tear_down();
	}

	/** The Home hero's attributes (Home.jsx:36-52) with the given slides. */
	private static function home( array $slides ): array {
		return array(
			'variant'    => 'slideshow',
			'slides'     => $slides,
			'label'      => 'Featured work',
			'eyebrow'    => 'Monrovia · Liberia',
			'titleLines' => array( 'iShot', 'Concept' ),
			'tagline'    => 'Premium photography that turns your moments into timeless visual stories.',
			'primary'    => array(
				'text' => 'Book a session',
				'url'  => '/book/',
			),
			'secondary'  => array(
				'text' => 'View gallery',
				'url'  => '/portfolio/',
			),
		);
	}

	/** The Creative hero's attributes (Creative.jsx:16-42). */
	private static function creative( array $slides ): array {
		return array(
			'variant'    => 'static',
			'slides'     => $slides,
			'eyebrow'    => 'Creative direction',
			'titleLines' => array( 'Ideas, directed into images' ),
			'tagline'    => 'From mood and styling to set and story, we direct the whole creative so every frame is intentional.',
			'primary'    => array(
				'text' => 'Start a concept',
				'url'  => '/book/?service=s4',
			),
		);
	}

	private static function html( array $attributes ): string {
		return HeroSlideshow::render( HeroSlideshow::data( $attributes ) );
	}

	/**
	 * The prototype's HeroSlideshow as React serialises it in its paused state (reduced motion, or after a pause or the
	 * 5-minute stop), on slide 1: the server's safe state. One accepted difference (brief Task 2.2): React prints
	 * `aria-hidden="false"` on the active slide; the block prints no aria-hidden there, which means the same.
	 *
	 * @param list<int> $ids Attachment ids.
	 */
	private static function prototypeSlideshow( array $ids ): string {
		$n      = count( $ids );
		$slides = '';
		foreach ( $ids as $i => $id ) {
			$slides .= '<div class="ish-slide' . ( 0 === $i ? ' is-active' : '' ) . '" role="group" aria-roledescription="slide" aria-label="' . ( $i + 1 ) . ' of ' . $n . '"' . ( 0 === $i ? '' : ' aria-hidden="true"' ) . '>'
				. '<img class="ish-cover" src="x" srcset="x" sizes="100vw" alt="' . esc_attr( get_post_meta( $id, '_wp_attachment_image_alt', true ) ) . '" loading="' . ( 0 === $i ? 'eager' : 'lazy' ) . '"' . ( 0 === $i ? ' fetchpriority="high"' : '' ) . ' decoding="async" style="object-position:' . get_post_meta( $id, 'focus', true ) . '">'
				. '</div>';
		}
		$controls = '';
		if ( $n > 1 ) {
			$dots = '';
			for ( $i = 0; $i < $n; $i++ ) {
				$dots .= '<button type="button" aria-label="Show slide ' . ( $i + 1 ) . '"' . ( 0 === $i ? ' aria-current="true"' : '' ) . '></button>';
			}
			$controls = '<div class="ish-hero__controls"><button type="button" class="fo-icon-btn" aria-label="Play slideshow">' . Icons::svg( 'play' ) . '</button>'
				. '<div class="fo-dots" role="group" aria-label="Choose a slide">' . $dots . '</div></div>';
		}
		return '<section class="fo-hero ish-on-photo" aria-roledescription="carousel" aria-label="Featured work">'
			. '<div class="fo-hero__media">' . $slides . '</div>'
			. '<div class="fo-hero__body"><div class="fo-container ish-hero__inner">'
			. '<p class="fo-eyebrow">Monrovia · Liberia</p>'
			. '<h1 class="fo-hero__title"><span class="ish-hero__line">iShot</span> <span class="ish-hero__line">Concept</span></h1>'
			. '<div class="fo-hero__row"><p class="small ish-hero__tagline">Premium photography that turns your moments into timeless visual stories.</p>'
			. '<div class="ish-actions"><a href="/book" class="fo-btn fo-btn--primary">Book a session</a><a href="/portfolio" class="fo-btn fo-btn--outline">View gallery</a></div></div>'
			. $controls
			. '</div></div></section>';
	}

	/**
	 * The prototype's Creative hero (Creative.jsx:16-42). Accepted differences (brief Task 2.2, Media::cover): the img
	 * carries `loading="eager"` (the browser default the prototype leaves implicit) and `decoding="async"`.
	 */
	private static function prototypeStatic( int $id ): string {
		return '<section class="fo-hero ish-on-photo"><div class="fo-hero__media">'
			. '<img class="ish-cover" src="x" srcset="x" sizes="100vw" alt="' . esc_attr( get_post_meta( $id, '_wp_attachment_image_alt', true ) ) . '" loading="eager" fetchpriority="high" decoding="async" style="object-position:' . get_post_meta( $id, 'focus', true ) . '">'
			. '</div><div class="fo-hero__body"><div class="fo-container ish-hero__inner">'
			. '<p class="fo-eyebrow">Creative direction</p>'
			. '<h1 class="ish-display-xl">Ideas, directed into images</h1>'
			. '<div class="fo-hero__row"><p class="small ish-hero__tagline">From mood and styling to set and story, we direct the whole creative so every frame is intentional.</p>'
			. '<a href="/book?service=s4" class="fo-btn fo-btn--primary">Start a concept</a></div>'
			. '</div></div></section>';
	}

	/** Interactivity directives and the no-JS `hidden` on the controls are WordPress-only; R4 compares the rest. */
	private static function withoutDirectives( string $html ): string {
		$html = (string) preg_replace( '/(<div class="ish-hero__controls") hidden/', '$1', $html );
		return (string) preg_replace( '/\sdata-wp-[a-z-]+(?:="[^"]*"|=\'[^\']*\')?/', '', $html );
	}

	private static function xpath( string $html ): \DOMXPath {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		return new \DOMXPath( $doc );
	}

	public function test_block_is_registered_as_an_interactive_section_block_with_its_attributes(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/hero-slideshow' );
		$this->assertNotNull( $type );
		$this->assertSame( 3, $type->api_version );
		$this->assertTrue( $type->supports['inserter'], 'a whole section: offered in the inserter' );
		$this->assertTrue( $type->supports['interactivity'] );
		$this->assertFalse( $type->supports['html'] ?? true );
		$this->assertFalse( $type->supports['customClassName'] ?? true, 'render() prints no wrapper attributes' );
		$this->assertNotEmpty( $type->editor_script_handles, 'a real edit UI' );
		$this->assertNotEmpty( $type->view_script_module_ids, 'motion comes from an Interactivity API module' );
		$this->assertSame( array( 'slideshow', 'static' ), $type->attributes['variant']['enum'] );
		$this->assertSame( 'slideshow', $type->attributes['variant']['default'] );
		$this->assertSame( 'array', $type->attributes['slides']['type'] );
		$this->assertSame( 'array', $type->attributes['titleLines']['type'] );
		foreach ( array( 'label', 'eyebrow', 'tagline' ) as $name ) {
			$this->assertSame( 'string', $type->attributes[ $name ]['type'], $name );
		}
		foreach ( array( 'primary', 'secondary' ) as $name ) {
			$this->assertSame( 'object', $type->attributes[ $name ]['type'], $name );
		}
	}

	public function test_the_slideshow_matches_the_prototype_in_its_paused_state(): void {
		$html = self::html( self::home( $this->images ) );
		$this->assertSame( MarkupNormaliser::normalise( self::prototypeSlideshow( $this->images ) ), MarkupNormaliser::normalise( self::withoutDirectives( $html ) ) );
	}

	public function test_the_static_variant_matches_the_creative_hero(): void {
		$html = self::html( self::creative( array( $this->images[1] ) ) );
		$this->assertSame( MarkupNormaliser::normalise( self::prototypeStatic( $this->images[1] ) ), MarkupNormaliser::normalise( $html ) );
		$this->assertStringNotContainsString( 'data-wp-', $html, 'nothing moves: no module' );
		$this->assertStringNotContainsString( 'aria-roledescription', $html, 'no carousel roles' );
		$this->assertStringContainsString( '<a class="fo-btn fo-btn--primary" href="/book/?service=s4">Start a concept</a>', $html );
	}

	public function test_the_static_variant_shows_only_the_first_image(): void {
		$x = self::xpath( self::html( self::creative( $this->images ) ) );
		$this->assertSame( 1, $x->query( '//div[@class="fo-hero__media"]/img[@class="ish-cover"]' )->length );
		$this->assertSame( 0, $x->query( '//button' )->length );
	}

	public function test_buttons_keep_their_hrefs(): void {
		$html = self::html( self::home( $this->images ) );
		$this->assertStringContainsString( '<div class="ish-actions"><a class="fo-btn fo-btn--primary" href="/book/">Book a session</a><a class="fo-btn fo-btn--outline" href="/portfolio/">View gallery</a></div>', $html );
	}

	public function test_slide_one_is_eager_and_high_priority_and_the_others_lazy(): void {
		$x    = self::xpath( self::html( self::home( $this->images ) ) );
		$imgs = $x->query( '//div[contains(@class,"ish-slide")]/img' );
		$this->assertSame( 4, $imgs->length );
		$this->assertSame( 'eager', $imgs->item( 0 )->getAttribute( 'loading' ) );
		$this->assertSame( 'high', $imgs->item( 0 )->getAttribute( 'fetchpriority' ) );
		for ( $i = 1; $i < 4; $i++ ) {
			$this->assertSame( 'lazy', $imgs->item( $i )->getAttribute( 'loading' ) );
			$this->assertFalse( $imgs->item( $i )->hasAttribute( 'fetchpriority' ) );
		}
	}

	public function test_only_slide_one_is_active_and_exposed(): void {
		$x      = self::xpath( self::html( self::home( $this->images ) ) );
		$slides = $x->query( '//div[contains(concat(" ",@class," ")," ish-slide ")]' );
		$this->assertSame( 'ish-slide is-active', $slides->item( 0 )->getAttribute( 'class' ) );
		$this->assertFalse( $slides->item( 0 )->hasAttribute( 'aria-hidden' ) );
		$this->assertSame( '1 of 4', $slides->item( 0 )->getAttribute( 'aria-label' ) );
		for ( $i = 1; $i < 4; $i++ ) {
			$this->assertSame( 'ish-slide', $slides->item( $i )->getAttribute( 'class' ) );
			$this->assertSame( 'true', $slides->item( $i )->getAttribute( 'aria-hidden' ) );
			$this->assertSame( ( $i + 1 ) . ' of 4', $slides->item( $i )->getAttribute( 'aria-label' ) );
		}
		$dots = $x->query( '//div[@class="fo-dots"]/button' );
		$this->assertSame( 4, $dots->length );
		$this->assertSame( 'true', $dots->item( 0 )->getAttribute( 'aria-current' ) );
		$this->assertFalse( $dots->item( 1 )->hasAttribute( 'aria-current' ) );
	}

	public function test_the_server_prints_the_paused_safe_state_with_its_directives(): void {
		$html = self::html( self::home( $this->images ) );
		$tags = new \WP_HTML_Tag_Processor( $html );
		$tags->next_tag( 'section' );
		$this->assertSame( 'ishot/hero-slideshow', $tags->get_attribute( 'data-wp-interactive' ) );
		$this->assertSame( 'callbacks.start', $tags->get_attribute( 'data-wp-init' ) );
		$this->assertSame( 'actions.hold', $tags->get_attribute( 'data-wp-on--mouseenter' ) );
		$this->assertSame( 'actions.release', $tags->get_attribute( 'data-wp-on--mouseleave' ) );
		$this->assertSame( 'actions.hold', $tags->get_attribute( 'data-wp-on--focusin' ) );
		$this->assertSame( 'actions.releaseFocus', $tags->get_attribute( 'data-wp-on--focusout' ) );
		$context = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );
		$this->assertSame( 'Play slideshow', $context['playLabel'] );
		$this->assertSame( 'Pause slideshow', $context['pauseLabel'] );
		$this->assertSame( Icons::svg( 'play' ), $context['playIcon'] );
		$this->assertSame( Icons::svg( 'pause' ), $context['pauseIcon'] );
		$this->assertSame( 6000, $context['interval'], 'HeroSlideshow.jsx INTERVAL' );
		$this->assertSame( 300000, $context['stopAfter'], 'stops itself after 5 minutes (WCAG 2.2.2)' );
		$this->assertStringNotContainsString( 'aria-live', $html, 'nothing is announced on auto-advance' );

		$tags->next_tag( array( 'class_name' => 'ish-hero__controls' ) );
		$this->assertTrue( $tags->get_attribute( 'hidden' ), 'without JavaScript the controls could do nothing' );
		$tags->next_tag( 'button' );
		$this->assertSame( 'Play slideshow', $tags->get_attribute( 'aria-label' ), 'paused: the button offers play' );
		$this->assertSame( 'actions.toggle', $tags->get_attribute( 'data-wp-on--click' ) );
		$this->assertStringContainsString( Icons::svg( 'play' ), $html );
		$this->assertStringNotContainsString( 'lucide-pause', self::withoutDirectives( $html ), 'the pause icon is only in the module context' );
		while ( $tags->next_tag( 'button' ) ) {
			$this->assertSame( 'actions.show', $tags->get_attribute( 'data-wp-on--click' ) );
		}
		$view = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/hero-slideshow/view.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$this->assertMatchesRegularExpression( '/removeAttribute\(\s*\'hidden\'\s*\)/', $view, 'the module reveals the controls when it starts' );
	}

	/**
	 * Fix round 1 (quality M1), round 2 (r1 quality M3): data-wp-init's returned function is its effect cleanup. start()
	 * returns it on every path after the element check (the only bare `return;` is that check, so a reduced-motion
	 * early return cannot skip it), and the cleanup clears both timers. Whitespace-tolerant source checks: the module
	 * needs the Interactivity runtime, so it is not loaded here; e2e covers its behaviour.
	 */
	public function test_the_module_start_callback_returns_a_cleanup_that_clears_its_timers(): void {
		$view = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/hero-slideshow/view.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$this->assertSame( 1, preg_match( '/\bstart\s*\(\s*\)\s*\{(.*?)\n\t\t\},/s', $view, $m ), 'callbacks.start found' );
		$body = $m[1];
		$this->assertSame( 1, preg_match_all( '/\breturn\s*;/', $body ), 'one bare return: the missing-element check' );
		$this->assertMatchesRegularExpression( '/if\s*\(\s*!\s*ref\s*\)\s*\{\s*return\s*;/', $body );
		$this->assertMatchesRegularExpression( '/return\s*\(\s*\)\s*=>\s*stop\s*\(\s*ref\s*\)\s*;\s*$/', $body, 'the cleanup is the last statement' );
		$this->assertSame( 1, preg_match( '/function\s+stop\s*\(\s*section\s*\)\s*\{(.*?)\n\}/s', $view, $stop ), 'stop() found' );
		$this->assertMatchesRegularExpression( '/clearInterval\s*\(\s*s\.timer\s*\)/', $stop[1] );
		$this->assertMatchesRegularExpression( '/clearTimeout\s*\(\s*s\.stop\s*\)/', $stop[1] );
	}

	public function test_no_slides_prints_an_empty_media_box_no_controls_and_still_the_h1(): void {
		$x = self::xpath( self::html( self::home( array() ) ) );
		$this->assertSame( 1, $x->query( '//div[@class="fo-hero__media"]' )->length );
		$this->assertSame( 0, $x->query( '//div[@class="fo-hero__media"]/*' )->length );
		$this->assertSame( 0, $x->query( '//*[@class="ish-hero__controls"]' )->length );
		$this->assertSame( 'iShot Concept', trim( preg_replace( '/\s+/', ' ', $x->query( '//h1' )->item( 0 )->textContent ) ) );
	}

	public function test_ids_that_are_not_images_are_dropped(): void {
		$post = self::factory()->post->create();
		$x    = self::xpath( self::html( self::home( array( 999999, $this->images[0], $post, 0 ) ) ) );
		$this->assertSame( 1, $x->query( '//div[contains(@class,"ish-slide")]' )->length );
		$this->assertSame( '1 of 1', $x->query( '//div[contains(@class,"ish-slide")]' )->item( 0 )->getAttribute( 'aria-label' ) );
		$this->assertSame( 0, $x->query( '//*[@class="ish-hero__controls"]' )->length, 'one slide: no controls' );
	}

	public function test_one_slide_prints_no_controls(): void {
		$x = self::xpath( self::html( self::home( array( $this->images[0] ) ) ) );
		$this->assertSame( 1, $x->query( '//div[contains(@class,"ish-slide")]' )->length );
		$this->assertSame( 0, $x->query( '//button' )->length );
	}

	public function test_two_slides_print_the_controls_with_two_dots(): void {
		$x = self::xpath( self::html( self::home( array_slice( $this->images, 0, 2 ) ) ) );
		$this->assertSame( 2, $x->query( '//div[@class="fo-dots"]/button' )->length );
		$this->assertSame( 'Show slide 2', $x->query( '//div[@class="fo-dots"]/button' )->item( 1 )->getAttribute( 'aria-label' ) );
	}

	public function test_empty_optional_fields_are_left_out(): void {
		$attrs              = self::home( $this->images );
		$attrs['eyebrow']   = '  ';
		$attrs['tagline']   = '';
		$attrs['secondary'] = array(
			'text' => '',
			'url'  => '/portfolio/',
		);
		$x = self::xpath( self::html( $attrs ) );
		$this->assertSame( 0, $x->query( '//p[contains(@class,"fo-eyebrow")]' )->length );
		$this->assertSame( 0, $x->query( '//p[contains(@class,"ish-hero__tagline")]' )->length );
		$this->assertSame( 0, $x->query( '//a[contains(@class,"fo-btn--outline")]' )->length );
		$this->assertSame( 1, $x->query( '//a[contains(@class,"fo-btn--primary")]' )->length );

		unset( $attrs['secondary'] );
		$attrs['primary'] = array(
			'text' => 'Book a session',
			'url'  => '',
		);
		$x = self::xpath( self::html( $attrs ) );
		$this->assertSame( 0, $x->query( '//a' )->length, 'no url: no primary button' );
		$attrs['primary'] = array(
			'text' => '',
			'url'  => '/book/',
		);
		$this->assertSame( 0, self::xpath( self::html( $attrs ) )->query( '//a' )->length, 'no text: no primary button' );
	}

	public function test_empty_title_lines_are_dropped(): void {
		$attrs               = self::home( array() );
		$attrs['titleLines'] = array( 'iShot', '', ' ', 'Concept' );
		$this->assertStringContainsString( '<h1 class="fo-hero__title"><span class="ish-hero__line">iShot</span> <span class="ish-hero__line">Concept</span></h1>', self::html( $attrs ) );
	}

	public function test_an_empty_label_uses_the_translated_default(): void {
		$attrs          = self::home( array() );
		$attrs['label'] = '';
		$this->assertStringContainsString( 'aria-label="Featured work"', self::html( $attrs ) );
		$attrs['label'] = 'Recent shoots';
		$this->assertStringContainsString( 'aria-label="Recent shoots"', self::html( $attrs ) );
	}

	public function test_rich_text_values_are_read_as_plain_text(): void {
		$attrs            = self::home( array() );
		$attrs['eyebrow'] = 'Studio &amp; <strong>location</strong>';
		$this->assertStringContainsString( '<p class="fo-eyebrow">Studio &amp; location</p>', self::html( $attrs ) );
	}

	public function test_every_attribute_is_escaped(): void {
		$bad   = '"><script>alert(1)</script>';
		$attrs = array(
			'variant'    => 'slideshow',
			'slides'     => array( $this->images[0], $this->images[1] ),
			'label'      => $bad,
			'eyebrow'    => $bad,
			'titleLines' => array( $bad, $bad ),
			'tagline'    => $bad,
			'primary'    => array(
				'text' => $bad,
				'url'  => 'javascript:alert(1)',
			),
			'secondary'  => array(
				'text' => $bad,
				'url'  => '"><script>',
			),
		);
		$html = self::html( $attrs );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
		$static            = $attrs;
		$static['variant'] = 'static';
		$this->assertStringNotContainsString( '<script', self::html( $static ) );
	}

	/** @return array<string, array{string, string}> URL typed in the link control => expected href ('' = no button). */
	public static function buttonUrls(): array {
		return array(
			'root-relative'        => array( '/book/', '/book/' ),
			'bare word'            => array( 'book', '/book' ),
			'bare path'            => array( 'book/?service=s4', '/book/?service=s4' ),
			'fragment'             => array( '#contact', '#contact' ),
			'query'                => array( '?service=s4', '?service=s4' ),
			'https'                => array( 'https://example.com/a', 'https://example.com/a' ),
			'http'                 => array( 'http://example.com', 'http://example.com' ),
			'mailto'               => array( 'mailto:studio@example.com', 'mailto:studio@example.com' ),
			'tel'                  => array( 'tel:+231881405259', 'tel:+231881405259' ),
			'javascript'           => array( 'javascript:alert(1)', '' ),
			'other scheme'         => array( 'ftp://example.com', '' ),
			'data'                 => array( 'data:text/html,x', '' ),
			'protocol-relative'    => array( '//evil.example/x', '' ),
			'whitespace only'      => array( '   ', '' ),
			// Fix round 2 (r1 spec I-1, quality M1).
			'domain, no scheme'    => array( 'wa.me/231881405259', 'https://wa.me/231881405259' ),
			'domain with path'     => array( 'instagram.com/ishotconcept', 'https://instagram.com/ishotconcept' ),
			'bare domain'          => array( 'example.com', 'https://example.com' ),
			'localhost with port'  => array( 'localhost:8888/x', 'https://localhost:8888/x' ),
			'capitalised word'     => array( 'Book', '/Book' ),
			'uppercase scheme'     => array( 'HTTPS://example.com/a', 'https://example.com/a' ),
			'empty mailto'         => array( 'mailto:', '' ),
			'empty tel'            => array( 'tel:', '' ),
			'empty https'          => array( 'https://', '' ),
			'backslash bypass'     => array( '/\/evil.example', '' ),
			'tab bypass'           => array( "/\t/evil.example", '' ),
			// Fix round 2 verification (owner brief 2026-11-30): one case per remaining category.
			'contact path'         => array( '/contact', '/contact' ),
			'www, no scheme'       => array( 'www.example.com/a', 'https://www.example.com/a' ),
			'mixed-case script'    => array( 'JavaScript:alert(1)', '' ),
			'vbscript'             => array( 'vbscript:msgbox(1)', '' ),
			'userinfo trick'       => array( 'instagram.com@evil.example', 'mailto:instagram.com@evil.example' ),
			'tab inside a scheme'  => array( "java\tscript:alert(1)", '' ),
			'protocol-relative 3'  => array( '///evil.example', '' ),
			// r2 review: character references (quality N1) and bare email addresses (spec N-2).
			'entity slash'         => array( '/&#47;evil.example', '' ),
			'entity backslash'     => array( '/&#92;evil.example', '' ),
			'entity tab'           => array( '/&#9;/evil.example', '' ),
			'named entity slash'   => array( '&sol;&sol;evil.example', '' ),
			'leading backslashes'  => array( '\\\\evil.example', '' ),
			'bare email'           => array( 'studio@example.com', 'mailto:studio@example.com' ),
			'query with amp'       => array( '/book/?a=1&amp;b=2', '/book/?a=1&#038;b=2' ),
		);
	}

	/**
	 * Fix round 1 (quality M3), round 2 (r1 spec I-1, quality M1): a bare word is a path on this site (esc_url alone would
	 * make `book` into `http://book`), an address without a scheme gets https, only http(s), mailto and tel are allowed as
	 * schemes, and nothing may come out protocol-relative.
	 *
	 * @dataProvider buttonUrls
	 */
	public function test_button_urls_are_site_relative_or_an_allowed_scheme( string $typed, string $href ): void {
		$attrs            = self::home( array() );
		$attrs['primary'] = array(
			'text' => 'Book a session',
			'url'  => $typed,
		);
		unset( $attrs['secondary'] );
		$html = self::html( $attrs );
		if ( '' === $href ) {
			$this->assertStringNotContainsString( '<a ', $html );
			return;
		}
		$this->assertStringContainsString( '<a class="fo-btn fo-btn--primary" href="' . esc_attr( $href ) . '">Book a session</a>', $html );
	}

	public function test_an_unknown_variant_falls_back_to_the_slideshow(): void {
		$attrs            = self::home( $this->images );
		$attrs['variant'] = 'bogus';
		$this->assertStringContainsString( 'aria-roledescription="carousel"', self::html( $attrs ) );
	}

	public function test_malformed_attributes_never_fail(): void {
		$html = self::html(
			array(
				'slides'     => 'nope',
				'titleLines' => 'iShot',
				'primary'    => 'x',
				'secondary'  => array( 'text' => array() ),
				'eyebrow'    => array(),
			)
		);
		$this->assertStringContainsString( '<h1 class="fo-hero__title"><span class="ish-hero__line">iShot</span></h1>', $html );
	}

	public function test_the_block_renders_through_do_blocks(): void {
		$attrs = self::home( $this->images );
		$html  = do_blocks( get_comment_delimited_block_content( 'ishot/hero-slideshow', $attrs, '' ) );
		$this->assertSame( MarkupNormaliser::normalise( self::prototypeSlideshow( $this->images ) ), MarkupNormaliser::normalise( self::withoutDirectives( trim( $html ) ) ) );
		$this->assertSame( '', Media::cover( 0 ) );
	}
}
