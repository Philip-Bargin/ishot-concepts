/**
 * Where keyboard focus goes after a change on the page, and what a screen reader is told about one that moves no focus.
 */

/** Long enough for a new live region to be noticed before its first text arrives. */
const SAY_AFTER = 100;
/** Announced texts are removed again, so nobody reading the page meets them. */
const FORGET_AFTER = 5000;

/**
 * Moves focus to the first target that can take it: a heading, an alert, an error summary, a control. One that is
 * missing, removed, hidden or disabled is passed over, so name a fallback after it (the step's heading, say); otherwise focus
 * may drop to the top of the page. Show the target first: with the Interactivity API that is one frame after the
 * state change.
 *
 * @param {...(HTMLElement|null|undefined)} targets In order of preference.
 * @return {HTMLElement|null} The element that has focus now, or null when none could take it.
 */
export function moveFocus( ...targets ) {
	for ( const target of targets ) {
		// One that has focus and was hidden or disabled a moment ago still counts as focused until the browser notices.
		if ( ! target?.isConnected || target.matches( ':disabled' ) || false === target.checkVisibility?.( { visibilityProperty: true } ) ) {
			continue;
		}
		// A heading or a box takes focus from a script only with a tabindex; -1 adds no tab stop.
		const added = target.tabIndex < 0 && ! target.hasAttribute( 'tabindex' );
		if ( added ) {
			target.setAttribute( 'tabindex', '-1' );
		}
		target.focus();
		if ( target.ownerDocument.activeElement === target ) {
			return target;
		}
		if ( added ) {
			target.removeAttribute( 'tabindex' );
		}
	}
	return null;
}

let region = null;

/**
 * Says a text politely: after what is being read, without moving focus. Each call is one announcement, also when the
 * text is the same as before. Not for errors that take focus or have role="alert": those are read already.
 *
 * @param {string} text Translated, plain text. '' says nothing.
 */
export function announce( text ) {
	if ( ! text ) {
		return;
	}
	if ( ! region?.isConnected ) {
		region = document.createElement( 'div' );
		region.className = 'fo-sr';
		region.setAttribute( 'aria-live', 'polite' );
		document.body.append( region );
	}
	const line = document.createElement( 'p' );
	line.textContent = text;
	setTimeout( () => region.append( line ), SAY_AFTER );
	setTimeout( () => line.remove(), SAY_AFTER + FORGET_AFTER );
}
