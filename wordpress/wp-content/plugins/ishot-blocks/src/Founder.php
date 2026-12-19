<?php
namespace IShot\Blocks;

/**
 * The `ishot/founder` block (Task 2.5, D4): the prototype's Founder (src/components/Founder.jsx:10-37 at eafae59, styles
 * index.css:261-264). A split section: the 4:5 portrait (or the placeholder frame) left; the "Meet the founder"
 * eyebrow, the name (`h2#founder-title.ish-h3`), the title, the biography and the "Read our story" text link right.
 *
 * Three states (attribute `status`, and the biography):
 * - `placeholder` (default): the prototype's placeholder profile (src/prototype/sampleContent.js founderPlaceholder):
 *   `ish-placeholder` on the name, title and biography, and the "Placeholder profile." notice. An emptied field shows
 *   the placeholder copy again, so the section never looks finished while it is not.
 * - `approved` with the biography still to come (empty, or still the placeholder text: D34 b): the prototype's pending
 *   state (Founder.jsx:21-39 with data.js `founder`, bio null): the owner's name in ink and title, the placeholder
 *   biography with `ish-placeholder` and the "Placeholder biography." notice. The placeholder biography is never
 *   presented as approved text.
 * - `approved` with a biography: the owner's text, without either.
 * Approved with an empty name prints nothing at all; an approved empty title leaves the title line out.
 *
 * The content is the block's own (attributes, and the photo attachment's image and `focus` meta), so it needs no other
 * plugin. data() reads the attributes into plain values; render() is pure apart from the locale and escapes everything.
 */
final class Founder {

	public const STATUSES = array( 'placeholder', 'approved' );

	/** src/prototype/sampleContent.js founderPlaceholder at eafae59 (the block.json defaults). */
	public const PLACEHOLDER = array(
		'name'  => "Founder's name",
		'title' => 'Founder & CEO',
		'bio'   => "A short biography goes here, 60 to 100 words in the founder's own voice: how iShot Concept started, the work they love, and what clients can expect when they step in front of the camera.",
	);

	/** The text link's defaults (Founder.jsx:26-28, with WordPress's trailing slash), used when the attribute is not set. */
	private const LINK = array(
		'text' => 'Read our story',
		'url'  => '/about/',
	);

	/** The prototype Photo's default `sizes` (src/components/ui.jsx:12): half the width from 768 px (the split). */
	private const SIZES = '(min-width: 768px) 50vw, 100vw';

	/**
	 * The block attributes as plain values: text without tags or entities, the link's checked href ('' = no link), and
	 * the media frame already rendered (Media::photo with alt "{name}, {title}", or the placeholder frame). `pending`:
	 * approved, with the biography empty or still the placeholder text (the block.json default), D34 (b).
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return array{placeholder: bool, pending: bool, name: string, title: string, bio: string, media: string, linkText: string, href: string}
	 */
	public static function data( array $attributes ): array {
		$placeholder = 'approved' !== ( $attributes['status'] ?? '' );
		$text        = array();
		foreach ( array( 'name', 'title', 'bio' ) as $key ) {
			$value        = self::text( $attributes[ $key ] ?? '' );
			$text[ $key ] = '' === $value && $placeholder ? self::PLACEHOLDER[ $key ] : $value;
		}
		$photo = is_numeric( $attributes['photo'] ?? null ) ? (int) $attributes['photo'] : 0;
		$alt   = '' === $text['title'] ? $text['name'] : $text['name'] . ', ' . $text['title'];

		return array(
			'placeholder' => $placeholder,
			'pending'     => ! $placeholder && ( '' === $text['bio'] || self::PLACEHOLDER['bio'] === $text['bio'] ),
			'name'        => $text['name'],
			'title'       => $text['title'],
			'bio'         => $text['bio'],
			'media'       => $photo > 0 ? Media::photo( $photo, 'portrait', self::SIZES, false, $alt ) : Media::placeholder( 'portrait' ),
			'linkText'    => self::text( $attributes['linkText'] ?? self::LINK['text'] ),
			'href'        => HeroSlideshow::href( is_string( $attributes['linkUrl'] ?? null ) ? $attributes['linkUrl'] : self::LINK['url'] ),
		);
	}

	/**
	 * The section's markup; '' when an approved profile has no name. Media is already-escaped Media markup; every other
	 * value is escaped here.
	 *
	 * @param array{placeholder: bool, pending: bool, name: string, title: string, bio: string, media: string, linkText: string, href: string} $data From data().
	 */
	public static function render( array $data ): string {
		if ( '' === $data['name'] ) {
			return '';
		}
		$ph      = $data['placeholder'];
		$pending = $data['pending'];
		$bio     = $pending ? self::PLACEHOLDER['bio'] : $data['bio'];
		$notice  = '';
		if ( $ph ) {
			$notice = Notice::render( __( 'Placeholder profile.', 'ishot-blocks' ), __( "The founder's photo, name, title and biography are still to be supplied.", 'ishot-blocks' ) );
		} elseif ( $pending ) {
			$notice = Notice::render( __( 'Placeholder biography.', 'ishot-blocks' ), __( "The founder's biography is still to be supplied.", 'ishot-blocks' ) );
		}
		$title = '' === $data['title'] ? '' : '<p class="small' . ( $ph ? ' ish-placeholder' : ' fo-muted' ) . '">' . esc_html( $data['title'] ) . '</p>';
		$link  = '' === $data['linkText'] || '' === $data['href'] ? '' : '<a class="fo-btn fo-btn--text" href="' . esc_url( $data['href'] ) . '">' . esc_html( $data['linkText'] ) . ' ' . Icons::svg( 'arrow-right' ) . '</a>';

		return '<section class="fo-section" aria-labelledby="founder-title"><div class="fo-container ish-split ish-founder">' . $data['media']
			. '<div class="ish-stack ish-stack--lg"><p class="fo-eyebrow">' . esc_html__( 'Meet the founder', 'ishot-blocks' ) . '</p>'
			. '<div class="ish-stack"><h2 id="founder-title" class="ish-h3' . ( $ph ? ' ish-placeholder' : '' ) . '">' . esc_html( $data['name'] ) . '</h2>' . $title . '</div>'
			. '<p class="body-lg' . ( $ph || $pending ? ' ish-placeholder' : '' ) . '">' . esc_html( $bio ) . '</p>'
			. $link
			. $notice
			. '</div></div></section>';
	}

	/** Rich text as plain text: line breaks become spaces, tags are dropped, entities decoded, whitespace collapsed. */
	private static function text( mixed $value ): string {
		return is_string( $value ) ? Services::text( (string) preg_replace( '/<br\s*\/?>/i', ' ', $value ) ) : '';
	}
}
