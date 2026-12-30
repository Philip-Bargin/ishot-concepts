/**
 * Dates, times and amounts as text, in the prototype's words (src/prototype/bookingMock.js). The API answers studio
 * time with its offset ('2026-12-14T09:00:00+00:00'): the date and time are read from the string itself and never
 * converted, so every visitor sees the studio's clock. A missing value is '', never "Invalid Date" or a zero.
 *
 * Dates are in the site's language and units as translated in PHP, once settings.js has called setFormat(); English
 * until then.
 */
const UNITS = { hour: '%s hr', hours: '%s hrs', minutes: '%s min' };
/** Gregorian dates and Latin digits in every language, like the times beside them. */
const DATE = { timeZone: 'UTC', calendar: 'gregory', numberingSystem: 'latn' };
const LONG = { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' };
const SHORT = { weekday: 'short', day: 'numeric', month: 'short' };
const MONTH = { month: 'long', year: 'numeric' };

/**
 * WordPress has locales that are not valid language tags (pt_PT_ao90): then the language alone, then English. A valid
 * one the browser has no data for is English at once: without 'en-GB' in the list it would be the visitor's language.
 */
function intl( locale, options ) {
	for ( const tag of [ locale, locale.split( '-' )[ 0 ] ] ) {
		try {
			return new Intl.DateTimeFormat( [ tag, 'en-GB' ], { ...DATE, ...options } );
		} catch {
			// Try the next one.
		}
	}
	return new Intl.DateTimeFormat( 'en-GB', { ...DATE, ...options } );
}

/** English is joined here because browsers disagree on "Monday, 14 …" and "Monday 14 …"; the emails print no comma. */
function formatter( locale, options ) {
	const dates = intl( locale, options );
	return dates.resolvedOptions().locale.startsWith( 'en' )
		? ( date ) => dates.formatToParts( date ).filter( ( part ) => 'literal' !== part.type ).map( ( part ) => part.value ).join( ' ' )
		: ( date ) => dates.format( date );
}

let long;
let short;
let month;
let units;

/**
 * @param {Object} [options]
 * @param {string} [options.locale] The page's language, 'de-DE'.
 * @param {{hour: string, hours: string, minutes: string}} [options.units] Patterns with %s for the number.
 */
export function setFormat( { locale = 'en', units: translated = {} } = {} ) {
	units = { ...UNITS, ...translated };
	// All English sites use the prototype's order.
	const tag = /^en\b/i.test( locale ) ? 'en-GB' : locale;
	long = formatter( tag, LONG );
	short = formatter( tag, SHORT );
	month = formatter( tag, MONTH );
}
setFormat();

/** `format` of the day a string starts with. */
function print( iso, format ) {
	const day = /^\d{4}-\d{2}-\d{2}/.exec( iso ?? '' )?.[ 0 ];
	const date = new Date( `${ day }T00:00:00Z` );
	// An impossible day (30 February) is refused or rolls over: neither may be shown.
	return Number.isNaN( date.getTime() ) || date.toISOString().slice( 0, 10 ) !== day ? '' : format( date );
}

/**
 * @param {string|null} iso A date, alone or with a time.
 * @return {string} 'Monday 14 December 2026', in the site's language.
 */
export function dateLong( iso ) {
	return print( iso, long );
}

/**
 * @param {string|null} iso A date, alone or with a time.
 * @return {string} 'Mon 14 Dec', in the site's language.
 */
export function dateShort( iso ) {
	return print( iso, short );
}

/**
 * @param {string|null} yearMonth 'YYYY-MM'.
 * @return {string} 'December 2026', in the site's language.
 */
export function monthName( yearMonth ) {
	return print( `${ yearMonth }-01`, month );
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
 * @param {string} start   'HH:MM'.
 * @param {number} minutes
 * @return {string} 'HH:MM', that much later.
 */
export function later( start, minutes ) {
	const [ hours, rest ] = start.split( ':' ).map( Number );
	const end = hours * 60 + rest + minutes;
	const pad = ( number ) => String( number ).padStart( 2, '0' );
	return `${ pad( Math.floor( end / 60 ) % 24 ) }:${ pad( end % 60 ) }`;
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
	return [ hours && ( hours > 1 ? units.hours : units.hour ).replace( '%s', hours ), rest && units.minutes.replace( '%s', rest ) ].filter( Boolean ).join( ' ' );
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
	// Rounded first: an amount that would print as 0.00 counts as none.
	const value = [ 'number', 'string' ].includes( typeof amount ) ? Number( Number( amount ).toFixed( 2 ) ) : 0;
	if ( ! ( value > 0 ) || ! currency ) {
		return '';
	}
	return `${ currency } ${ value.toLocaleString( 'en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 } ) }`;
}
