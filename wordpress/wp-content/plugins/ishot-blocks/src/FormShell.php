<?php
namespace IShot\Blocks;

/**
 * The `ishot/form-shell` block (ruling R-3-9): a form exactly as the prototype prints it at rest, which sends nothing.
 *
 * `newsletter` (Task 3.5a), its only variant: the journal's sign-up form (src/pages/Journal.jsx:25-42 at eafae59). The
 * newsletter stays off by owner decision (Q-6). The address has no `name`, so a submit carries only the hidden marker
 * `ishot_form_shell=newsletter`. With JavaScript, view.js stops the submit and puts the prototype's status
 * (Journal.jsx:18-22, wording pending Q-7) in the form's place; without it, the form posts to the same page and this
 * block, seeing the marker, prints the same status. It reads no other field, stores nothing and echoes nothing back.
 *
 * The Contact page's enquiry form was the default variant until Phase 3e; it is iShot Booking's `ishot/contact-form` now.
 */
final class FormShell {

	public const MARKER     = 'ishot_form_shell';
	public const NEWSLETTER = 'newsletter';

	/**
	 * The form, or its status when this request is the form's own no-JS submit. '' for any other variant, and on a live
	 * site (Q-7: visitors are not offered a form that sends nothing), wherever the block stands.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param array<string, mixed> $post       The request's POST fields (only the marker is read).
	 * @param string               $method     The request method.
	 */
	public static function render( array $attributes, array $post, string $method ): string {
		if ( self::NEWSLETTER !== ( $attributes['variant'] ?? '' ) || ! Services::placeholdersShown() ) {
			return '';
		}
		$status = self::newsletterStatus();
		if ( 'POST' === strtoupper( $method ) && self::NEWSLETTER === ( $post[ self::MARKER ] ?? '' ) ) {
			return $status;
		}
		// `action="#newsletter-title"`: the reply opens at the section's heading, right above the status, not at the top of the page.
		return '<form class="ish-stack" method="post" action="#newsletter-title" data-ishot-status="' . esc_attr( $status ) . '">'
			. '<label class="fo-label" for="nl-email">' . esc_html__( 'Email address', 'ishot-blocks' ) . '</label>'
			. '<div class="fo-newsletter"><input id="nl-email" class="fo-input" type="email" required autocomplete="email">'
			. '<button type="submit" class="fo-btn fo-btn--primary">' . esc_html__( 'Subscribe', 'ishot-blocks' ) . '</button></div>'
			. '<p class="fo-help">' . esc_html__( "One email when there's something worth reading. Unsubscribe any time.", 'ishot-blocks' ) . '</p>'
			. '<input type="hidden" name="' . self::MARKER . '" value="' . self::NEWSLETTER . '"></form>';
	}

	/** Journal.jsx:19-21. */
	public static function newsletterStatus(): string {
		return '<p class="body" role="status">' . esc_html__( 'Prototype: nothing was sent. Newsletter sign-up arrives in a later phase.', 'ishot-blocks' ) . '</p>';
	}
}
