/**
 * Pure helpers of the ishot/hero-slideshow editor (index.js), kept apart so node can test them
 * (tests/blocks/hero-edit.test.mjs).
 */

/** The `focus` meta format the server accepts (IShot\Blocks\Media::focus): two percentages. */
const FOCUS = /^\d{1,3}(\.\d+)?% \d{1,3}(\.\d+)?%$/;

/**
 * The slides after "Replace image" in the static variant: the chosen image takes slide 1's place and every other slide
 * is kept in its order (for a switch back to the slideshow). If the chosen image is already a later slide it moves to
 * the front, so no image is listed twice. Fix round 2 (r1 spec M1, quality M2): one rule, replace swaps slide 1.
 *
 * @param {number[]} slides Current slide ids.
 * @param {number}   id     The chosen image.
 * @return {number[]} The new slide ids.
 */
export function replaceFirstSlide( slides, id ) {
	if ( ! id ) {
		return slides;
	}
	return [ id, ...slides.slice( 1 ).filter( ( s ) => s !== id ) ];
}

/**
 * The slides after "Remove image" (static) or "Remove all slides" (slideshow): none. In the static variant the other
 * stored slides go too (the panel says how many), so the image never silently changes to the next slide.
 *
 * @return {number[]} No slide ids.
 */
export function removeSlides() {
	return [];
}

/**
 * The image's focus point as a CSS object-position (the attachment's `focus` meta, exposed in REST by ishot-booking),
 * or undefined when it is missing or malformed: the canvas crops as the front end does.
 *
 * @param {Object|undefined} media A REST media object.
 * @return {string|undefined} The object-position.
 */
export function focusOf( media ) {
	const focus = media?.meta?.focus;
	return typeof focus === 'string' && FOCUS.test( focus ) ? focus : undefined;
}
