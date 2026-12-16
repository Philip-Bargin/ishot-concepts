<?php
namespace IShot\Blocks;

/**
 * The `ishot/testimonials` block (Task 2.4b): the prototype's Testimonials (src/components/Testimonials.jsx:13-69 at
 * eafae59, styles index.css:245-256). A band section with the section heading ("Kind words", "What clients say") and
 * its own action, `div.ish-actions.ish-quotes__nav` with previous and next buttons, then the swipe row of Quote cards
 * (`div#testimonial-track.ish-quotes`, keyboard-focusable because it scrolls sideways on small screens).
 *
 * Data (R-2-18): published `ishot_testimonial` posts (iShot Booking) with the client's consent recorded and the content
 * status approved, by `menu_order ASC, date DESC`. An entry whose quote is empty or longer than the field's 600-character
 * maxLength is skipped, never truncated. Fewer than three: nothing at all (plan §1). The prototype's placeholder state
 * (the `ish-placeholder` class and the "Placeholder testimonials." notice) is never printed, and no rating either.
 *
 * The nav is printed `hidden` and revealed by the block's module (view.js), which scrolls the track by one card.
 */
final class Testimonials {

	public const POST_TYPE = 'ishot_testimonial';

	/** iShot Booking's approved content status (Fields::APPROVED). */
	public const APPROVED = 'approved';

	/** The Quote field's maxLength (iShot Booking Fields, ishot_testimonial `quote`). */
	public const MAX_QUOTE = 600;

	/** The section shows only with at least this many testimonials (plan §1), and shows this many. */
	public const MINIMUM = 3;

	/**
	 * The approved testimonials, as plain text, the first $limit (0 = all) of those that qualify.
	 *
	 * @param int    $limit     How many to return at most; 0 for all.
	 * @param string $post_type The post type to read (a test seam for "plugin not active").
	 * @return list<array{quote: string, name: string, session: string}>
	 */
	public static function approved( int $limit = self::MINIMUM, string $post_type = self::POST_TYPE ): array {
		if ( ! post_type_exists( $post_type ) ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => -1, // a handful; the limit applies after unqualified entries are left out
				'has_password'   => false, // a password-protected entry's text is meant to stay hidden
				'no_found_rows'  => true,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'date'       => 'DESC',
					'ID'         => 'DESC',
				),
			)
		);

		$items = array();
		foreach ( $posts as $post ) {
			if ( ! self::consented( get_post_meta( $post->ID, 'consent', true ) ) ) {
				continue; // no recorded consent: never shown
			}
			if ( self::APPROVED !== get_post_meta( $post->ID, 'content_status', true ) ) {
				continue; // placeholder (or unknown) content is never presented as a client's words
			}
			$quote = Services::text( (string) get_post_meta( $post->ID, 'quote', true ) );
			if ( '' === $quote || mb_strlen( $quote, 'UTF-8' ) > self::MAX_QUOTE ) {
				continue; // skipped, never truncated (R-2-18)
			}
			$items[] = array(
				'quote'   => $quote,
				'name'    => Services::text( (string) get_post_meta( $post->ID, 'client_name', true ) ),
				'session' => Services::text( (string) get_post_meta( $post->ID, 'session_type', true ) ),
			);
		}
		return $limit > 0 ? array_slice( $items, 0, $limit ) : $items;
	}

	/**
	 * Whether a stored `consent` value records consent: only true as iShot Booking's boolean meta stores it ('1', or
	 * true / 1 / 'true'). Anything else, including a stray string such as 'no' that a plain boolean cast would accept,
	 * is no consent.
	 *
	 * @param mixed $value get_post_meta( $id, 'consent', true ).
	 */
	public static function consented( mixed $value ): bool {
		return true === $value || 1 === $value || ( is_string( $value ) && in_array( strtolower( trim( $value ) ), array( '1', 'true' ), true ) );
	}

	/**
	 * The section's markup; '' for fewer than three testimonials. Every value is escaped here.
	 *
	 * @param list<array{quote: string, name: string, session: string}> $items From approved().
	 */
	public static function render( array $items ): string {
		if ( count( $items ) < self::MINIMUM ) {
			return '';
		}
		$quotes = '';
		foreach ( $items as $item ) {
			$quotes .= '<figure class="fo-quote"><blockquote>' . esc_html( $item['quote'] ) . '</blockquote>'
				. '<figcaption><span class="fo-avatar" aria-hidden="true"></span>'
				. '<span class="ish-quote__meta">' . esc_html( $item['name'] ) . '<small>' . esc_html( $item['session'] ) . '</small></span></figcaption></figure>';
		}
		$nav = '<div class="ish-actions ish-quotes__nav" hidden>'
			. '<button type="button" class="fo-icon-btn" aria-controls="testimonial-track" aria-label="' . esc_attr__( 'Previous testimonial', 'ishot-blocks' ) . '" data-wp-on--click="actions.prev">' . Icons::svg( 'chevron-left' ) . '</button>'
			. '<button type="button" class="fo-icon-btn" aria-controls="testimonial-track" aria-label="' . esc_attr__( 'Next testimonial', 'ishot-blocks' ) . '" data-wp-on--click="actions.next">' . Icons::svg( 'chevron-right' ) . '</button>'
			. '</div>';

		return '<section class="fo-section fo-band" aria-labelledby="testimonials-title" data-wp-interactive="ishot/testimonials" data-wp-init="callbacks.start"><div class="fo-container">'
			. '<div class="fo-heading"><div class="fo-heading__row"><div class="ish-stack">'
			. '<p class="fo-eyebrow">' . esc_html__( 'Kind words', 'ishot-blocks' ) . '</p>'
			. '<h2 id="testimonials-title" class="fo-h2">' . esc_html__( 'What clients say', 'ishot-blocks' ) . '</h2></div>'
			. $nav . '</div></div>'
			. '<div id="testimonial-track" class="ish-quotes" role="region" aria-label="' . esc_attr__( 'Testimonials, scroll sideways on small screens', 'ishot-blocks' ) . '" tabindex="0">' . $quotes . '</div>'
			. '</div></section>';
	}
}
