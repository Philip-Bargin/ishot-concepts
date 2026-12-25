/**
 * ishot/booking-flow, up to the Confirm step (src/pages/Book.jsx). Frontend\BookingFlow prints the markup and the first
 * value of every `state` read by a directive; the getters here take over from those.
 *
 * `state.flow` is the state of state.js. What is typed stays in the fields and is read from them on Continue and Back;
 * it is kept in memory only, never in the browser's storage.
 *
 * The slot picker and the error lines change their own elements: see blocks/shared/.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';
import { dateLong, dateShort } from '../shared/settings.js';
import { formErrors } from '../shared/errors.js';
import { announce, moveFocus } from '../shared/focus.js';
import { attachSlotPicker } from '../shared/slot-picker.js';
import {
	CONFIRM, DATE, DETAILS, SERVICE,
	blockedReason, chooseService, chooseSlot, chosenService, detailErrors, nextStep, previousStep, timeRange,
} from './state.js';

let root;
let picker;
let errors;
/** The step whose heading had the focus last. */
let arrivedAt;

/** The fields as they are now; a browser may have filled some in itself. */
function typed() {
	const field = ( name ) => root.querySelector( `#b-${ name }` );
	const texts = [ 'name', 'email', 'phone', 'location', 'notes' ].map( ( name ) => [ name, field( name ).value.trim() ] );
	return { ...Object.fromEntries( texts ), consent: field( 'consent' ).checked, account: Boolean( field( 'account' )?.checked ) };
}

/**
 * Scrolls a field that has the focus clear of the header and of the bar of small screens. Firefox leaves one that is
 * partly in view where it is, and WebKit shows only a part of a tall one. Not for a pressed checkbox (it is not
 * :focus-visible): it would move away before the click.
 */
function clear( field ) {
	if ( field.matches( ':focus-visible' ) ) {
		field.scrollIntoView( { block: 'nearest' } );
	}
}

const { state } = store( 'ishot/booking-flow', {
	state: {
		get heading() {
			return `0${ state.flow.step + 1 } · ${ state.texts.steps[ state.flow.step ] }`;
		},
		// Of one item of the list of steps, and of one service.
		get isCurrent() {
			return getContext().step === state.flow.step ? 'step' : null;
		},
		get isDone() {
			return getContext().step < state.flow.step;
		},
		get isChosen() {
			return getContext().service === state.flow.service;
		},
		get atService() {
			return SERVICE === state.flow.step;
		},
		get atDate() {
			return DATE === state.flow.step;
		},
		get atDetails() {
			return DETAILS === state.flow.step;
		},
		get atConfirm() {
			return CONFIRM === state.flow.step;
		},
		get barHidden() {
			return ! state.ready || state.atConfirm;
		},
		get hint() {
			return blockedReason( state.flow, state.texts.hints );
		},
		get blocked() {
			return state.hint ? 'true' : null;
		},
		get hintId() {
			return state.hint ? 'step-hint' : null;
		},
		get notice() {
			return state.lost ? state.texts.lost[ state.lost ] : '';
		},
		get service() {
			return chosenService( state.flow )?.short ?? state.texts.notChosen;
		},
		get date() {
			return dateShort( state.flow.date ) || state.texts.notChosen;
		},
		get time() {
			return timeRange( state.flow ) || state.texts.notChosen;
		},
		get duration() {
			return chosenService( state.flow )?.duration ?? '–';
		},
		get price() {
			return chosenService( state.flow )?.price ?? state.texts.notChosen;
		},
		get deposit() {
			return chosenService( state.flow )?.deposit ?? state.texts.deposit;
		},
		get hasTime() {
			return Boolean( state.flow.time );
		},
		get barService() {
			return chosenService( state.flow )?.short ?? state.texts.noService;
		},
		get barDate() {
			const { date, time } = state.flow;
			return [ dateShort( date ) || state.texts.pickDate, time ].filter( Boolean ).join( ' · ' );
		},
		get title() {
			return chosenService( state.flow )?.title ?? '';
		},
		get when() {
			return state.hasTime ? `${ dateLong( state.flow.date ) }, ${ timeRange( state.flow ) }` : state.texts.newTime;
		},
	},
	actions: {
		chooseService() {
			const { service } = getContext();
			if ( service === state.flow.service ) {
				return;
			}
			state.flow = chooseService( state.flow, service );
			state.unbookable = false;
			state.lost = '';
			picker.setService( service );
		},
		next() {
			const flow = { ...state.flow, details: typed() };
			state.flow = nextStep( flow );
			if ( DETAILS === flow.step ) {
				errors.submit();
			}
		},
		back() {
			state.flow = previousStep( { ...state.flow, details: typed() } );
		},
	},
	callbacks: {
		start() {
			root = getElement().ref;
			errors = formErrors( root, () => detailErrors( { details: typed() }, state.texts.messages ) );
			picker = attachSlotPicker( root.querySelector( '#slots' ), {
				serviceId: state.flow.service,
				onChange( date, time, lost ) {
					state.flow = chooseSlot( state.flow, date, time );
					state.lost = lost;
					announce( state.notice );
				},
			} );
			root.querySelector( '.ish-form' ).addEventListener( 'focusin', ( { target } ) => requestAnimationFrame( () => clear( target ) ) );
			arrivedAt = state.flow.step;
			state.ready = true;
			if ( DATE === arrivedAt ) {
				picker.open();
			}
		},
		/** After the page shows another step: its heading takes the focus, and the picker looks for what changed. */
		arrive() {
			const { step } = state.flow;
			if ( ! picker || step === arrivedAt ) {
				return;
			}
			arrivedAt = step;
			moveFocus( root.querySelector( '.ish-step-title' ) );
			if ( DATE === step ) {
				picker.open();
			}
		},
	},
} );
