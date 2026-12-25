/**
 * The token of an emailed link, `/manage-booking/#token=<64 hex>` (Frontend\ManageUrl). It opens the booking to whoever has
 * it, so it is taken out of the address at once, before any request: then it is not in the browser's Back list, a bookmark
 * or a shared address either. The caller keeps it in memory only.
 */

/**
 * @param {Location} location
 * @param {History}  history
 * @return {string|null} Null when the address has none, or one that cannot be a token.
 */
export function takeToken( location, history ) {
	const { hash, pathname, search } = location;
	if ( hash ) {
		history.replaceState( null, '', pathname + search );
	}
	return /^#token=([0-9a-f]{64})$/.exec( hash )?.[ 1 ] ?? null;
}
