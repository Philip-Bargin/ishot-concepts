/**
 * Calendar arithmetic on 'YYYY-MM-DD' strings, in UTC throughout, so the visitor's own zone never moves a day.
 * No booking rule: which days are open is what GET /availability/month answered.
 */
const utc = ( year, month, day ) => new Date( Date.UTC( year, month - 1, day ) );
const toIso = ( date ) => date.toISOString().slice( 0, 10 );
/** Days in a month (1-12, or beyond: 13 is next January). */
const lastDay = ( year, month ) => utc( year, month + 1, 0 ).getUTCDate();
/** 0 for Monday to 6 for Sunday. */
const weekday = ( date ) => ( date.getUTCDay() + 6 ) % 7;

/**
 * The cells of a month, Monday first: null for each blank before the 1st, then one cell per day.
 *
 * @param {string}   month 'YYYY-MM'.
 * @param {string[]} open  The open days, as answered by the API.
 * @return {Array<{iso: string, day: number, open: boolean}|null>} Cells.
 */
export function monthCells( month, open ) {
	const [ year, number ] = month.split( '-' ).map( Number );
	const blanks = Array.from( { length: weekday( utc( year, number, 1 ) ) }, () => null );
	const days = Array.from( { length: lastDay( year, number ) }, ( _, i ) => {
		const iso = toIso( utc( year, number, i + 1 ) );
		return { iso, day: i + 1, open: open.includes( iso ) };
	} );
	return [ ...blanks, ...days ];
}

/**
 * The day a key moves to in a date grid: arrows by day or week, Home and End to the week's Monday and Sunday, PageUp
 * and PageDown by a month (the last day when the month is shorter). Any other key stays. It may land on a closed day.
 *
 * @param {string} iso 'YYYY-MM-DD'.
 * @param {string} key KeyboardEvent.key.
 * @return {string} 'YYYY-MM-DD'.
 */
export function moveDay( iso, key ) {
	const [ year, month, day ] = iso.split( '-' ).map( Number );
	const inWeek = weekday( utc( year, month, day ) );
	const days = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7, Home: -inWeek, End: 6 - inWeek }[ key ];
	if ( undefined !== days ) {
		return toIso( utc( year, month, day + days ) );
	}
	const months = { PageUp: -1, PageDown: 1 }[ key ];
	if ( undefined !== months ) {
		return toIso( utc( year, month + months, Math.min( day, lastDay( year, month + months ) ) ) );
	}
	return iso;
}
