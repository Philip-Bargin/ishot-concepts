/**
 * The two lists of My bookings, without a page. What is in them, in which order and on which page are the API's answers.
 */

/** The booking an address is about, `#booking-12`; 0 for none. The id is no secret: the server checks whose it is. */
export const bookingIn = ( hash ) => Number( /^#booking-([1-9]\d{0,14})$/.exec( hash )?.[ 1 ] ?? 0 );

/**
 * @typedef {Object} ListState
 * @property {'loading'|'ready'|'failed'} status `failed`: the last request; what is in `items` stays right.
 * @property {Object[]} items
 * @property {boolean}  hasMore
 * @property {boolean}  busy       A request is on its way.
 * @property {boolean}  limited    Failed because of too many requests.
 * @property {boolean}  isOutdated The page's nonce or the sign-in has ended: only a reload helps.
 */

/**
 * @param {Object} options
 * @param {function(number): Promise<Object>} options.ask      Asks for a page, from 1: an Outcome of request().
 * @param {function(ListState): void}         options.onChange After every change.
 */
export function bookingList( { ask, onChange } ) {
	let state = { status: 'loading', items: [], hasMore: false, busy: false, limited: false, isOutdated: false };
	let pages = 0;
	/** Counts load(): an answer to an earlier request is ignored. */
	let turn = 0;

	const set = ( changes ) => {
		state = { ...state, ...changes };
		onChange( state );
	};

	/** @return {Promise<number|null>} The id of the first booking that is new in the list, 0 for none; null when there was no answer. */
	async function read() {
		const mine = turn;
		set( { busy: true } );
		const { kind, data, totalPages } = await ask( pages + 1 );
		if ( mine !== turn ) {
			return null;
		}
		// Of a list that is loaded again, nothing older than the first page stays.
		const items = pages ? state.items : [];
		if ( 'ok' !== kind || ! Array.isArray( data ) ) {
			set( { busy: false, status: 'failed', items, hasMore: pages > 0 && state.hasMore, limited: 'limited' === kind, isOutdated: 'reload' === kind } );
			return null;
		}
		pages++;
		// Between two pages a booking can move to the next one: it is shown once.
		const known = new Set( items.map( ( { id } ) => id ) );
		const added = data.filter( ( { id } ) => ! known.has( id ) );
		const hasMore = pages < ( totalPages ?? 0 );
		if ( data.length && ! added.length && hasMore ) {
			return read(); // Nothing new on this page, but there may be on the next.
		}
		set( { busy: false, status: 'ready', items: [ ...items, ...added ], hasMore, limited: false } );
		return added[ 0 ]?.id ?? 0;
	}

	return {
		/** Begins again with the first page. @param {boolean} keep Shows what there is until the answer comes: somebody is reading it. */
		load( keep = false ) {
			turn++;
			pages = 0;
			set( keep ? { isOutdated: false } : { status: 'loading', items: [], hasMore: false, isOutdated: false } );
			return read();
		},
		/** The next page; after a failure the same one again. */
		more: async () => ( state.busy ? null : read() ),
	};
}
