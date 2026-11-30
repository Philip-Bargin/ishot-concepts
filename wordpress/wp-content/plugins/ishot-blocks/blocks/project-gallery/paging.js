/**
 * Pure helpers of the ishot/project-gallery module (view.js), kept apart so they run under `node --test`
 * (tests/blocks/gallery-paging.test.mjs). The server applies the same rules (ProjectGallery::shown(), ::pad2()).
 */

/** Portfolio.jsx pad2: at least two digits. */
export const pad2 = ( n ) => String( n ).padStart( 2, '0' );

/**
 * Test-only mirror of ProjectGallery::shown() (view.js does not import it, so it is not in the build): a `?shown=` value
 * (digits only, at most 9) rounded up to a whole page (a multiple of `step`, at least `step`: 17 → 32, 33 → 48), capped
 * at the total; anything else gives one page. It documents and pins the server rule next to nextPage(), which the
 * module uses and which must land on the same whole pages; keep the two in step.
 */
export function shownFor( raw, total, step ) {
	let n = step;
	if ( ( typeof raw === 'number' && Number.isInteger( raw ) ) || ( typeof raw === 'string' && /^\d{1,9}$/.test( raw ) ) ) {
		n = Math.max( step, Math.ceil( Number( raw ) / step ) * step );
	}
	return Math.max( 0, Math.min( n, total ) );
}

/**
 * One Load more: `target` is the next whole page (the `?shown=` value written to the address, as the no-JavaScript
 * link would), `next` how many photos are then shown (the target capped at the total).
 */
export function nextPage( shown, total, step ) {
	const target = Math.ceil( ( shown + 1 ) / step ) * step;
	return { target, next: Math.max( 0, Math.min( total, target ) ) };
}

/** The count line from the server's translated template ("Showing %1$s / %2$s"), both numbers two-digit. */
export const countText = ( template, shown, total ) =>
	String( template ).split( '%1$s' ).join( pad2( shown ) ).split( '%2$s' ).join( pad2( total ) );

/** The address with `param` set to `shown`, every other part kept (the URL to replace, and Load more's next href). */
export function withShown( href, param, shown ) {
	const url = new URL( href );
	url.searchParams.set( param, String( shown ) );
	return url.toString();
}

/** A click the browser should handle itself (new tab or window, download, any button but the main one). */
export const isModifiedClick = ( event ) =>
	Boolean( event && ( ( event.button ?? 0 ) !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) );
