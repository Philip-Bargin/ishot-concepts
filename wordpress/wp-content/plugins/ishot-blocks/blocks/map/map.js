/**
 * The click handler of view.js, kept apart so tests/blocks/map.test.mjs runs it on a minimal DOM.
 *
 * Puts the prototype's Google Maps embed (src/pages/Contact.jsx:231-236 at eafae59) in the frame, in place of the
 * notice, and focuses it, because the button that had the focus is gone.
 *
 * @param {HTMLButtonElement} button The "Show map" button.
 */
export function showMap( button ) {
	const frame = button.closest( '[data-ishot-map]' );
	if ( ! frame?.dataset.ishotMap ) {
		return;
	}
	const map = frame.ownerDocument.createElement( 'iframe' );
	map.title = frame.dataset.ishotMapTitle || '';
	map.referrerPolicy = 'strict-origin-when-cross-origin';
	map.src = frame.dataset.ishotMap;
	frame.replaceChildren( map );
	map.focus();
}
