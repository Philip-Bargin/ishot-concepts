/**
 * ishot/my-bookings (src/pages/Account.jsx): the lists of a signed-in client, and the shared panel for the booking the
 * address names (#booking-12). Signed out, or for staff, the page is the server's alone and nothing here runs.
 */
import { getContext, getElement, store } from '@wordpress/interactivity';
import { dateLong, range, request, settings } from '../shared/settings.js';
import { announce, moveFocus } from '../shared/focus.js';
import { attachManagePanel, fill } from '../shared/manage-panel.js';
import { bookingIn, bookingList } from './lists.js';

const { location } = window;
const NAMES = [ 'upcoming', 'past' ];
const NO_OUTCOME = { id: 0, kind: '', text: '' };

let root;
let panel;
let lists;
/** What the lists show is no longer so, or was never asked for. */
let isStale = true;
/** Counts every opening and leaving of a booking. */
let visit = 0;
/** Counts refresh(). */
let refreshes = 0;
/** What had the focus in the lists when they last changed. */
let focused = null;
/** The last answer to a change of the open booking: the panel may still be looking what to say about it. */
let answered = null;
/** Bookings of which a change was lost: it may still be saved, whatever a later answer says. */
const doubted = new Set();

/** After the sign-in has ended only a reload helps, whatever the server calls it. */
async function ask( path, options ) {
	const outcome = await request( `/me/bookings${ path }`, { ...options, nonce: settings.nonce } );
	return 'signin' === outcome.kind ? { ...outcome, kind: 'reload' } : outcome;
}
const find = ( selector ) => root.querySelector( selector );
/** After the page shows the new state. */
const drawn = () => new Promise( ( resolve ) => window.requestAnimationFrame( () => setTimeout( resolve ) ) );
const linkTo = ( id ) => ( id ? find( `a[href="#booking-${ id }"]` ) : null );

const { state } = store( 'ishot/my-bookings', {
	state: {
		get isOpen() {
			return state.id > 0;
		},
		get isOutdated() {
			return NAMES.some( ( name ) => state.lists[ name ].isOutdated );
		},
		get hasLists() {
			return ! state.isOutdated;
		},
		/** What became of a change after the person had left the booking. */
		get isSaved() {
			return 'saved' === state.outcome.kind;
		},
		get isUnsaved() {
			return Boolean( state.outcome.kind ) && ! state.isSaved;
		},
		/** Of the list around the element. */
		get list() {
			return state.lists[ getContext().list ];
		},
		get items() {
			return state.list.items;
		},
		get hasItems() {
			return state.items.length > 0;
		},
		get isLoading() {
			return state.started && 'loading' === state.list.status;
		},
		get isEmpty() {
			return 'ready' === state.list.status && ! state.hasItems;
		},
		get hasFailed() {
			return 'failed' === state.list.status;
		},
		get failure() {
			return state.hasFailed ? state.texts[ state.list.limited ? 'limited' : 'failed' ] : '';
		},
		get canLoadMore() {
			return state.list.hasMore && ! state.hasFailed;
		},
		get isBusy() {
			return state.list.busy ? 'true' : null;
		},
		/** Of the booking around the element, and of one status badge in it. */
		get isStatus() {
			const { item, status } = getContext();
			return item.status === status;
		},
		get service() {
			return getContext().item.service.title || state.texts.session;
		},
		get when() {
			const { start, end, reference } = getContext().item;
			return fill( state.texts.when, dateLong( start ), range( start, end ), reference );
		},
		get href() {
			return `#booking-${ getContext().item.id }`;
		},
		get which() {
			return fill( state.texts.which, state.service, dateLong( getContext().item.start ) );
		},
	},
	actions: {
		reloadPage: () => location.reload(),
		more: readMore,
		retry: readMore,
	},
	callbacks: {
		start() {
			root = getElement().ref;
			const element = find( '[data-wp-interactive="ishot/manage-panel"]' );
			if ( ! element ) {
				return; // Signed out, or no client.
			}
			lists = Object.fromEntries( NAMES.map( ( name ) => [ name, bookingList( {
				ask: ( page ) => ask( `?when=${ name }&page=${ page }` ),
				onChange: ( next ) => {
					if ( root.contains( document.activeElement ) ) {
						focused = document.activeElement;
					}
					state.lists[ name ] = next;
				},
			} ) ] ) );
			panel = attachManagePanel( element, { load, change, times: ( path, query, options ) => ask( `/${ state.id }${ path }?${ query }`, options ) } );
			state.started = true;
			window.addEventListener( 'hashchange', () => follow( true ) );
			// Back can bring the page back with its memory: on a shared computer, after signing out.
			window.addEventListener( 'pageshow', ( { persisted } ) => persisted && location.reload() );
			follow( false );
			if ( ! state.id ) {
				refresh();
			}
		},
	},
} );

/**
 * "Load more" and "Try again" of the list around the button. The button may go with the answer: the focus then goes to the
 * first booking that is new, or to what is said instead. Not when the person has gone on meanwhile.
 */
async function readMore() {
	const { list } = getContext();
	const { ref } = getElement();
	const { busy, status } = state.lists[ list ];
	if ( busy ) {
		return;
	}
	const pressed = document.activeElement; // Safari gives a button that is clicked no focus: the page's <main> has it then.
	const added = await lists[ list ].more();
	await drawn();
	if ( state.id || ! [ document.body, ref, pressed ].includes( document.activeElement ) ) {
		return;
	}
	const isAgain = 'failed' === status;
	if ( state.isOutdated ) {
		moveFocus( find( '#account-outdated' ) );
	} else if ( null !== added ) {
		if ( ! moveFocus( linkTo( added ) ) ) {
			moveFocus( find( `#${ list }-title` ) );
			announce( isAgain ? '' : state.texts.noMore );
		}
	} else if ( 'failed' === state.lists[ list ].status ) {
		if ( isAgain ) {
			announce( state.texts[ state.lists[ list ].limited ? 'limited' : 'failed' ] ); // The alert is the same as before: it is not read again.
		}
		moveFocus( find( `#${ list }-failed button` ) );
	}
}

/**
 * Loads both lists again.
 *
 * @param {boolean} keep They are being read: they stay until the answers come, and so does the focus.
 * @return {Promise<boolean>} Whether they are shown now, by this very call.
 */
async function refresh( keep = false ) {
	const mine = ++refreshes;
	isStale = false;
	focused = null;
	await Promise.all( NAMES.map( ( name ) => lists[ name ].load( keep ) ) );
	await drawn();
	if ( mine !== refreshes || state.id ) {
		return false;
	}
	if ( focused && ! focused.checkVisibility() && document.body === document.activeElement ) {
		const link = focused.getAttribute( 'href' );
		moveFocus( state.isOutdated ? find( '#account-outdated' ) : null, link ? find( `.ish-booking a[href="${ link }"]` ) : null, find( '#account-title' ) );
	}
	return NAMES.every( ( name ) => 'ready' === state.lists[ name ].status );
}

/** The panel's booking. */
async function load() {
	const outcome = await ask( `/${ state.id }` );
	if ( 'ok' === outcome.kind ) {
		const { id, status, start } = outcome.data;
		const listed = NAMES.flatMap( ( name ) => state.lists[ name ].items ).find( ( item ) => item.id === id );
		isStale ||= listed?.status !== status || listed.start !== start;
	}
	return outcome;
}

async function change( body ) {
	const { id } = state;
	const { booking } = panel.state;
	const mine = visit;
	isStale = true;
	answered = null;
	const outcome = await ask( `/${ id }`, { method: 'PATCH', body } );
	isStale = true;
	const result = resultOf( id, outcome );
	if ( mine !== visit ) {
		tellLate( id, booking, result );
		return outcome;
	}
	answered = { booking, result };
	if ( id === state.outcome.id ) {
		state.outcome = NO_OUTCOME; // About an earlier change to it: the panel now says more.
	}
	return outcome;
}

/** What an answer to a change means for somebody who is not looking at the booking. */
function resultOf( id, { kind, code } ) {
	if ( 'ok' === kind || 'ishot_unconfirmed' === code ) {
		doubted.delete( id );
		return 'saved';
	}
	if ( [ 'unknown', 'invalid' ].includes( kind ) ) {
		doubted.add( id );
	}
	return doubted.has( id ) ? 'notKnown' : 'notSaved';
}

/** For the lists: shown now, or when the person comes back to them. */
function keepOutcome( id, booking, result ) {
	const text = fill( state.texts[ result ], booking.service.title || state.texts.session, dateLong( booking.start ) );
	state.outcome = { id, kind: result, text };
	return text;
}

/** The person has left the booking before its change was answered: the panel says nothing about it any more. */
async function tellLate( id, booking, result ) {
	const text = keepOutcome( id, booking, result );
	if ( ! state.id ) {
		if ( state.isSaved ) {
			announce( text ); // The other box is an alert, which is read when it appears.
		}
		refresh( true );
		return;
	}
	announce( text );
	const { status, busy } = panel.state;
	if ( id === state.id && ( ! busy || 'loading' === status ) ) {
		panel.open(); // It may have been loaded just before the change was saved.
	}
}

/** Shows what the address names. Other hashes are the page's own, such as "Skip to content". */
async function follow( isMove ) {
	const { hash } = location;
	const id = bookingIn( hash );
	const before = state.id;
	if ( id === before || ( ! id && ! [ '', '#bookings' ].includes( hash ) ) ) {
		return;
	}
	if ( id && ! before ) {
		state.outcome = NO_OUTCOME; // It has been read.
	}
	if ( answered && panel.state.busy ) {
		keepOutcome( before, answered.booking, answered.result ); // Left before the panel could say it.
	}
	answered = null;
	visit++;
	state.id = id;
	if ( id ) {
		panel.open();
		await drawn();
		if ( isMove && id === state.id ) {
			moveFocus( find( '#manage-head' ), find( '#manage-title' ) );
		}
		return;
	}
	panel.close();
	const wasStale = isStale;
	const shown = wasStale ? refresh() : null;
	await drawn();
	if ( ! state.id ) {
		moveFocus( wasStale ? null : linkTo( before ), find( '#account-title' ) );
	}
	if ( await shown ) {
		announce( state.isSaved ? `${ state.outcome.text } ${ state.texts.loaded }` : state.texts.loaded );
	}
}
