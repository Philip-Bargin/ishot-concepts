/**
 * Dates, times and amounts as text, in the prototype's words (src/prototype/bookingMock.js). The API answers studio
 * time with its offset ('2026-12-14T09:00:00+00:00'): the date and time are read from the string itself and never
 * converted, so every visitor sees the studio's clock. A missing value is '', never "Invalid Date" or a zero.
 */
const LONG = new Intl.DateTimeFormat( 'en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' } );
/** Joined here because browsers disagree on "Monday, 14 …" and "Monday 14 …"; the emails print no comma. */
const long = ( date ) => LONG.formatToParts( date ).filter( ( part ) => 'literal' !== part.type ).map( ( part ) => part.value ).join( ' ' );

/**
 * @param {string|null} iso A date, alone or with a time.
 * @return {string} 'Monday 14 December 2026'.
 */
export function dateLong( iso ) {
	const day = /^\d{4}-\d{2}-\d{2}/.exec( iso ?? '' )?.[ 0 ];
	const date = new Date( `${ day }T00:00:00Z` );
	// An impossible day (30 February) is refused or rolls over: neither may be shown.
	return Number.isNaN( date.getTime() ) || date.toISOString().slice( 0, 10 ) !== day ? '' : long( date );
}

/**
 * @param {string|null} iso A date with a time, or the 'HH:MM' of GET /availability.
 * @return {string} 'HH:MM'.
 */
export function time( iso ) {
	return /^(?:\d{4}-\d{2}-\d{2}T)?(\d{2}:\d{2})/.exec( iso ?? '' )?.[ 1 ] ?? '';
}

/**
 * @param {string|null} start
 * @param {string|null} end
 * @return {string} '09:00–10:30'; '' unless both are known.
 */
export function range( start, end ) {
	return time( start ) && time( end ) ? `${ time( start ) }–${ time( end ) }` : '';
}

/**
 * @param {number|null} min Minutes.
 * @return {string} '45 min', '1 hr', '2 hrs 30 min'.
 */
export function duration( min ) {
	if ( ! ( min > 0 ) ) {
		return '';
	}
	const hours = Math.floor( min / 60 );
	const rest = min % 60;
	return [ hours && `${ hours } hr${ hours > 1 ? 's' : '' }`, rest && `${ rest } min` ].filter( Boolean ).join( ' ' );
}

/**
 * An amount as the emails print it (Notifications\Renderer::money()). '' when the studio entered none, zero included
 * (Service::enteredAmount()): say then that the studio will confirm it.
 *
 * @param {number|string|null} amount
 * @param {string|null}        currency Three-letter code.
 * @return {string} 'USD 1,250.00'.
 */
export function money( amount, currency ) {
	const value = [ 'number', 'string' ].includes( typeof amount ) ? Number( amount ) : 0;
	if ( ! ( value > 0 ) || ! currency ) {
		return '';
	}
	return `${ currency } ${ value.toLocaleString( 'en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 } ) }`;
}
