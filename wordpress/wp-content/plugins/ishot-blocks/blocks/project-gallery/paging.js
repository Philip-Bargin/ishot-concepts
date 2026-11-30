/**
 * Pure helpers of the ishot/project-gallery module (view.js), kept apart so they run under `node --test`
 * (tests/blocks/gallery-paging.test.mjs). The server applies the same rules (ProjectGallery::shown(), ::pad2()).
 */

/** Portfolio.jsx pad2: at least two digits. */
export const pad2 = ( n ) => String( n ).padStart( 2, '0' );

/** How many photos are shown after one more Load more: `step` more, capped at the total. */
export const nextShown = ( shown, total, step ) => Math.max( 0, Math.min( total, shown + step ) );

/** The count line from the server's translated template ("Showing %1$s / %2$s"), both numbers two-digit. */
export const countText = ( template, shown, total ) =>
	String( template ).split( '%1$s' ).join( pad2( shown ) ).split( '%2$s' ).join( pad2( total ) );

/** The no-JavaScript address of the next page, as the server prints it on Load more (`?shown=N`). */
export const moreHref = ( shown, step, param = 'shown' ) => `?${ param }=${ shown + step }`;

/** The page address with `param` set to `shown`, every other part kept (for history.replaceState). */
export function withShown( href, param, shown ) {
	const url = new URL( href );
	url.searchParams.set( param, String( shown ) );
	return url.toString();
}
