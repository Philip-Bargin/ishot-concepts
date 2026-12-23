/**
 * The click handler of view.js, kept apart so tests/blocks/map.test.mjs runs it on a minimal DOM.
 *
 * Puts the prototype's Google Maps embed (src/pages/Contact.jsx:231-236 at eafae59) in the frame, in place of the
 * question, and focuses it, because the link that had the focus is gone. A click that opens a new tab or window, or a
 * frame with no address, follows the link to Google Maps.
 *
 * @param {MouseEvent}        event The click event.
 * @param {HTMLAnchorElement} link  The "Show map" link.
 */
export function showMap( event, link ) {
	const frame = link.closest( '[data-ishot-map]' );
	const src = frame?.dataset.ishotMap;
	if ( ! src || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ) {
		return;
	}
	event.preventDefault();
	const map = frame.ownerDocument.createElement( 'iframe' );
	map.title = frame.dataset.ishotMapTitle || '';
	map.referrerPolicy = 'strict-origin-when-cross-origin';
	map.src = src;
	frame.replaceChildren( map );
	map.focus();
}
