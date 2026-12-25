<?php
/**
 * Title: Contact
 * Slug: ishot-concept/contact
 * Categories: ishot-pages
 * Description: The Contact page: title with the studio's contact details, social links and the enquiry form, a map of the studio, and a closing call to action. Inserted by site setup as the Contact page's content.
 * Inserter: no
 *
 * The prototype's Contact (src/pages/Contact.jsx:187-244 at eafae59), in its order (Task 3.3c):
 *  1. title (192-225): section.fo-section.ish-title > div.fo-container.fo-container--content.ish-split.ish-split--top >
 *     a large stack (eyebrow, the page's h1#contact-title, the lead, `ishot/contact-details` contact variant with the
 *     prototype notes, div.ish-social > `ishot/social-links`) beside `ishot/contact-form` (the enquiry form,
 *     from iShot Booking: without that plugin the block prints nothing and the contact details stay);
 *  2. map (227-239): the section heading without a link (D4), "Find us" / "Monrovia, Liberia" #map-title (the
 *     prototype's `contact.location`, fixed copy), then `ishot/map` from the Studio address (R-3-22; loaded only on request, Q-8);
 *  3. CTA (241): the `cta-band` pattern with "Know your date?" / "Book a session" / "Pick a service, a date and a time
 *     in a few steps." / "Start booking" → /book/.
 * The contact details, social links and map read Booking → Settings → Studio details, so they follow the studio's own
 * values. Every outer group is `contentOnly` and locked against move and remove (D6, ishot_theme_lock_sections()); no
 * core/pattern and no core/html (R-3-8).
 *
 * @package IShot\Theme
 */

$ishot_contact_map_heading = str_replace(
	array( 'How we work', '"anchor":"process-title"', 'id="process-title">Our process<' ),
	array( 'Find us', '"anchor":"map-title"', 'id="map-title">Monrovia, Liberia<' ),
	ishot_theme_pattern_markup( 'section-heading-plain' )
);

$ishot_contact_cta = str_replace(
	array( 'Ready when you are', 'Let&#39;s create that magic', 'Your story is waiting to be told. Let&#39;s make it unforgettable.', '>Book a session</a>' ),
	array( 'Know your date?', 'Book a session', 'Pick a service, a date and a time in a few steps.', '>Start booking</a>' ),
	ishot_theme_pattern_markup( 'cta-band' )
);

ob_start();
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup: the section patterns are the theme's own files.
?>
<!-- wp:group {"tagName":"section","className":"fo-section ish-title","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section ish-title"><!-- wp:group {"className":"fo-container fo-container\u002d\u002dcontent ish-split ish-split\u002d\u002dtop","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container fo-container--content ish-split ish-split--top"><!-- wp:group {"className":"ish-stack ish-stack\u002d\u002dlg","layout":{"type":"default"}} -->
<div class="wp-block-group ish-stack ish-stack--lg"><!-- wp:paragraph {"className":"fo-eyebrow"} -->
<p class="fo-eyebrow">Get in touch</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":1,"className":"fo-h1","anchor":"contact-title"} -->
<h1 class="wp-block-heading fo-h1" id="contact-title">Let&#39;s talk</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"lead fo-muted"} -->
<p class="lead fo-muted">Tell us about your moment and we&#39;ll shape the right session.</p>
<!-- /wp:paragraph -->

<!-- wp:ishot/contact-details {"variant":"contact"} /-->

<!-- wp:group {"className":"ish-social","layout":{"type":"default"}} -->
<div class="wp-block-group ish-social"><!-- wp:ishot/social-links /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:ishot/contact-form /--></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","className":"fo-section","templateLock":"contentOnly","layout":{"type":"default"}} -->
<section class="wp-block-group fo-section"><!-- wp:group {"className":"fo-container","layout":{"type":"default"}} -->
<div class="wp-block-group fo-container"><?php echo $ishot_contact_map_heading; ?>

<!-- wp:ishot/map /--></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<?php echo $ishot_contact_cta; ?>
<?php
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
echo ishot_theme_lock_sections( (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the markup above.
