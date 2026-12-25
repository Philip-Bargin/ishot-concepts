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

let root;
let panel;
let lists;
/** What the lists show is no longer so, or was never asked for. */
let isStale = true;

const ask = ( path, options ) => request( `/me/bookings${ path }`, { ...options, nonce: settings.nonce } );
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
			return 'loading' === state.list.status;
		},
		get isEmpty() {
			return 'ready' === state.list.status && ! state.hasItems;
		},
		get hasFailed() {
			return 'failed' === state.list.status;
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
		/** The button goes with the last page, so the focus goes to the first booking that is new. */
		async more() {
			const { list } = getContext();
			const added = await lists[ list ].more();
			await drawn();
			if ( null === added ) {
				moveFocus( find( `#${ list }-failed button:not([hidden])` ) );
			} else if ( ! moveFocus( linkTo( added ) ) ) {
				moveFocus( find( `#${ list }-title` ) );
				announce( state.texts.noMore );
			}
		},
		async retry() {
			const { list } = getContext();
			const added = await lists[ list ].more();
			await drawn();
			if ( null !== added ) {
				moveFocus( linkTo( added ), find( `#${ list }-title` ) );
			}
		},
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

function refresh() {
	isStale = false;
	return Promise.all( NAMES.map( ( name ) => lists[ name ].load() ) );
}

/** The panel's booking. After the sign-in has ended only a reload helps, whatever the server calls it. */
async function load() {
	const outcome = await ask( `/${ state.id }` );
	if ( 'ok' === outcome.kind ) {
		const { id, status, start } = outcome.data;
		const listed = NAMES.flatMap( ( name ) => state.lists[ name ].items ).find( ( item ) => item.id === id );
		isStale ||= listed?.status !== status || listed.start !== start;
	}
	return 'signin' === outcome.kind ? { ...outcome, kind: 'reload' } : outcome;
}

async function change( body ) {
	isStale = true;
	const outcome = await ask( `/${ state.id }`, { method: 'PATCH', body } );
	isStale = true;
	if ( ! state.id ) {
		refresh(); // The person went back to the lists meanwhile.
	}
	return outcome;
}

/** Shows what the address names. Other hashes are the page's own, such as "Skip to content". */
async function follow( isMove ) {
	const { hash } = location;
	const id = bookingIn( hash );
	const before = state.id;
	if ( id === before || ( ! id && ! [ '', '#bookings' ].includes( hash ) ) ) {
		return;
	}
	state.id = id;
	if ( id ) {
		panel.open();
		await drawn();
		if ( isMove && id === state.id ) {
			moveFocus( find( '#manage-head' ), find( '#manage-title' ) );
		}
		return;
	}
	const wasStale = isStale;
	const shown = wasStale ? refresh() : null;
	await drawn();
	if ( ! state.id ) {
		moveFocus( wasStale ? null : linkTo( before ), find( '#account-title' ) );
	}
	if ( shown ) {
		await shown;
		if ( ! state.id && ! state.isOutdated ) {
			announce( state.texts.loaded );
		}
	}
}
