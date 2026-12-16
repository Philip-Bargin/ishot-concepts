<?php
namespace IShot\Blocks;

/**
 * The prototype's photo hero (Task 2.2), used by the `ishot/hero-slideshow` block, in its two variants (ruling R-2-8):
 * - `slideshow`: HeroSlideshow (src/components/HeroSlideshow.jsx at eafae59) with its children (Home.jsx:36-52);
 * - `static`: the Creative direction hero (src/pages/Creative.jsx:16-42): one image, `h1.ish-display-xl`, no controls.
 *
 * The server prints the slideshow's safe state: slide 1 active and the only slide exposed (`aria-hidden` on the others),
 * paused ("Play slideshow", the play icon). The controls are printed `hidden` (without JavaScript they could do nothing;
 * the module removes it when it starts, as the marquee's toggle). The block's Interactivity API module (view.js) plays
 * the slides unless the visitor prefers reduced motion, cross-fades by the `is-active` class every 6 s, holds on hover
 * and focus, stops itself 5 minutes after a play starts (WCAG 2.2.2), and never announces an auto-advance.
 *
 * data() reads the block attributes (and the images) into plain values; render() is pure apart from the locale.
 */
final class HeroSlideshow {

	public const VARIANTS = array( 'slideshow', 'static' );

	/** HeroSlideshow.jsx INTERVAL. */
	public const INTERVAL_MS = 6000;

	/** HeroSlideshow.jsx MAX_RUNTIME: moving content stops itself after 5 minutes (WCAG 2.2.2). */
	public const STOP_AFTER_MS = 300000;

	/**
	 * The block attributes as plain values: text decoded from the editor's rich text (tags dropped, entities decoded),
	 * empty title lines dropped, and the images rendered by Media::cover() (ids that are not images are left out; the
	 * static variant uses the first image only). Malformed values become empty ones.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return array{variant: string, label: string, eyebrow: string, lines: list<string>, tagline: string, primary: array{text: string, url: string}, secondary: array{text: string, url: string}, images: list<string>}
	 */
	public static function data( array $attributes ): array {
		$variant = in_array( $attributes['variant'] ?? '', self::VARIANTS, true ) ? (string) $attributes['variant'] : 'slideshow';

		$lines = $attributes['titleLines'] ?? array();
		$lines = is_string( $lines ) ? array( $lines ) : ( is_array( $lines ) ? $lines : array() );
		$lines = array_values( array_filter( array_map( array( self::class, 'text' ), $lines ), static fn( string $l ): bool => '' !== $l ) );

		$ids    = is_array( $attributes['slides'] ?? null ) ? $attributes['slides'] : array();
		$images = array();
		foreach ( $ids as $id ) {
			if ( ! is_numeric( $id ) ) {
				continue;
			}
			$img = Media::cover( (int) $id, array() === $images );
			if ( '' !== $img ) {
				$images[] = $img;
			}
			if ( 'static' === $variant && array() !== $images ) {
				break;
			}
		}

		return array(
			'variant'   => $variant,
			'label'     => self::text( $attributes['label'] ?? '' ),
			'eyebrow'   => self::text( $attributes['eyebrow'] ?? '' ),
			'lines'     => $lines,
			'tagline'   => self::text( $attributes['tagline'] ?? '' ),
			'primary'   => self::link( $attributes['primary'] ?? null ),
			'secondary' => self::link( $attributes['secondary'] ?? null ),
			'images'    => $images,
		);
	}

	/**
	 * The hero's markup. Images are already-escaped Media::cover() markup; every other value is escaped here.
	 *
	 * @param array{variant: string, label: string, eyebrow: string, lines: list<string>, tagline: string, primary: array{text: string, url: string}, secondary: array{text: string, url: string}, images: list<string>} $data From data().
	 */
	public static function render( array $data ): string {
		$is_static = 'static' === $data['variant'];

		$inner = '' === $data['eyebrow'] ? '' : '<p class="fo-eyebrow">' . esc_html( $data['eyebrow'] ) . '</p>';
		if ( $is_static ) {
			$inner .= '<h1 class="ish-display-xl">' . esc_html( implode( ' ', $data['lines'] ) ) . '</h1>';
		} else {
			$spans  = array_map( static fn( string $line ): string => '<span class="ish-hero__line">' . esc_html( $line ) . '</span>', $data['lines'] );
			$inner .= '<h1 class="fo-hero__title">' . implode( ' ', $spans ) . '</h1>';
		}
		$inner .= self::row( $data, $is_static );

		if ( $is_static ) {
			return '<section class="fo-hero ish-on-photo"><div class="fo-hero__media">' . ( $data['images'][0] ?? '' ) . '</div>'
				. '<div class="fo-hero__body"><div class="fo-container ish-hero__inner">' . $inner . '</div></div></section>';
		}

		$count  = count( $data['images'] );
		$slides = '';
		foreach ( $data['images'] as $i => $img ) {
			/* translators: 1: slide number, 2: number of slides. */
			$name    = sprintf( __( '%1$d of %2$d', 'ishot-blocks' ), $i + 1, $count );
			$slides .= '<div class="ish-slide' . ( 0 === $i ? ' is-active' : '' ) . '" role="group" aria-roledescription="slide" aria-label="' . esc_attr( $name ) . '"'
				. ( 0 === $i ? '' : ' aria-hidden="true"' ) . '>' . $img . '</div>';
		}
		if ( $count > 1 ) {
			$inner .= self::controls( $count );
		}

		$label   = '' === $data['label'] ? __( 'Featured work', 'ishot-blocks' ) : $data['label'];
		$context = wp_interactivity_data_wp_context(
			array(
				'playLabel'  => __( 'Play slideshow', 'ishot-blocks' ),
				'pauseLabel' => __( 'Pause slideshow', 'ishot-blocks' ),
				'playIcon'   => Icons::svg( 'play' ),
				'pauseIcon'  => Icons::svg( 'pause' ),
				'interval'   => self::INTERVAL_MS,
				'stopAfter'  => self::STOP_AFTER_MS,
			)
		);

		return '<section class="fo-hero ish-on-photo" aria-roledescription="carousel" aria-label="' . esc_attr( $label ) . '"'
			. ' data-wp-interactive="ishot/hero-slideshow" ' . $context . ' data-wp-init="callbacks.start"'
			. ' data-wp-on--mouseenter="actions.hold" data-wp-on--mouseleave="actions.release"'
			. ' data-wp-on--focusin="actions.hold" data-wp-on--focusout="actions.releaseFocus">'
			. '<div class="fo-hero__media">' . $slides . '</div>'
			. '<div class="fo-hero__body"><div class="fo-container ish-hero__inner">' . $inner . '</div></div></section>';
	}

	/**
	 * `div.fo-hero__row`: the tagline and the buttons; '' when all are empty. Home wraps its buttons in `.ish-actions`
	 * (Home.jsx:42-49); Creative's single button sits directly in the row (Creative.jsx:35-37), so the static variant
	 * wraps them only when there are two.
	 *
	 * @param array{tagline: string, primary: array{text: string, url: string}, secondary: array{text: string, url: string}} $data From data().
	 */
	private static function row( array $data, bool $is_static ): string {
		$buttons = '';
		$n       = 0;
		foreach ( array(
			'primary'   => 'fo-btn--primary',
			'secondary' => 'fo-btn--outline',
		) as $key => $modifier ) {
			$url = self::href( $data[ $key ]['url'] );
			if ( '' === $data[ $key ]['text'] || '' === $url ) {
				continue;
			}
			$buttons .= '<a class="fo-btn ' . $modifier . '" href="' . $url . '">' . esc_html( $data[ $key ]['text'] ) . '</a>';
			++$n;
		}
		if ( '' !== $buttons && ( ! $is_static || $n > 1 ) ) {
			$buttons = '<div class="ish-actions">' . $buttons . '</div>';
		}
		$tagline = '' === $data['tagline'] ? '' : '<p class="small ish-hero__tagline">' . esc_html( $data['tagline'] ) . '</p>';
		return '' === $tagline . $buttons ? '' : '<div class="fo-hero__row">' . $tagline . $buttons . '</div>';
	}

	/** The pause/play button and the dots (HeroSlideshow.jsx:69-91), printed paused on slide 1 and `hidden` until the module starts. */
	private static function controls( int $count ): string {
		$dots = '';
		for ( $i = 1; $i <= $count; $i++ ) {
			/* translators: %d: slide number. */
			$dots .= '<button type="button" aria-label="' . esc_attr( sprintf( __( 'Show slide %d', 'ishot-blocks' ), $i ) ) . '"' . ( 1 === $i ? ' aria-current="true"' : '' ) . ' data-wp-on--click="actions.show"></button>';
		}
		return '<div class="ish-hero__controls" hidden>'
			. '<button type="button" class="fo-icon-btn" aria-label="' . esc_attr__( 'Play slideshow', 'ishot-blocks' ) . '" data-wp-on--click="actions.toggle">' . Icons::svg( 'play' ) . '</button>'
			. '<div class="fo-dots" role="group" aria-label="' . esc_attr__( 'Choose a slide', 'ishot-blocks' ) . '">' . $dots . '</div>'
			. '</div>';
	}

	/** The schemes a hero button may link to. */
	private const SCHEMES = array( 'http', 'https', 'mailto', 'tel' );

	/**
	 * A button href, as an owner types it in the link control:
	 * - an allowed scheme (any case) is kept (`HTTPS://x` → `https://x`); a scheme with nothing after it (`mailto:`) is
	 *   refused;
	 * - an address without a scheme (`wa.me/231…`, `instagram.com/x`, `localhost:8888/x`) gets `https://`, as esc_url's
	 *   own `http://` default would, but secure;
	 * - any other value without a scheme is a path on this site: `book` is `/book` (esc_url alone would give
	 *   `http://book`), and `/…`, `#…`, `?…` are kept;
	 * - a whole-value email address (`studio@example.com`) becomes `mailto:`;
	 * - any other scheme, and anything protocol-relative (`//host`, `/\/host` once esc_url strips the backslash, and the
	 *   same written with character references or control characters, which are resolved first), is refused.
	 * '' when refused or empty: the button is then not printed. Public so ishot/founder's text link (Task 2.5) follows the
	 * same rules.
	 */
	public static function href( string $url ): string {
		// Character references and control characters are resolved first, so `/&#47;host` or `/<TAB>/host` cannot
		// reach the browser as `//host` (r2 quality N1); a value that starts with two slashes or backslashes is refused.
		$url = trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		if ( '' === $url || 1 === preg_match( '#^[/\\\\]{2}#', $url ) ) {
			return '';
		}
		// A whole-value email address is a mail link, not a site path (r2 spec N-2).
		if ( 1 === preg_match( '/^[^\s\/@:?#]+@[a-z0-9\-]+(\.[a-z0-9\-]+)*\.[a-z]{2,}$/i', $url ) && is_email( $url ) ) {
			return esc_url( 'mailto:' . $url, self::SCHEMES );
		}
		if ( 1 === preg_match( '/^([a-z][a-z0-9+.\-]*):(.*)$/is', $url, $m ) && in_array( strtolower( $m[1] ), self::SCHEMES, true ) ) {
			if ( '' === trim( $m[2], ' /' ) ) {
				return '';
			}
			$out = esc_url( strtolower( $m[1] ) . ':' . $m[2], self::SCHEMES );
		} elseif ( 1 === preg_match( '#^(localhost|[a-z0-9\-]+(\.[a-z0-9\-]+)*\.[a-z]{2,})(:\d+)?([/?\#]|$)#i', $url ) ) {
			$out = esc_url( 'https://' . $url, self::SCHEMES );
		} elseif ( 1 === preg_match( '/^[a-z][a-z0-9+.\-]*:/i', $url ) ) {
			return '';
		} else {
			$out = esc_url( in_array( $url[0], array( '/', '#', '?' ), true ) ? $url : '/' . $url );
		}
		return str_starts_with( $out, '//' ) ? '' : $out;
	}

	/** A plain-text value: tags dropped, entities decoded, whitespace trimmed; '' for anything that is not a string. */
	private static function text( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		return trim( html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * A button attribute `{text, url}` as two strings.
	 *
	 * @return array{text: string, url: string}
	 */
	private static function link( mixed $value ): array {
		$value = is_array( $value ) ? $value : array();
		return array(
			'text' => self::text( $value['text'] ?? '' ),
			'url'  => is_string( $value['url'] ?? null ) ? trim( $value['url'] ) : '',
		);
	}
}
