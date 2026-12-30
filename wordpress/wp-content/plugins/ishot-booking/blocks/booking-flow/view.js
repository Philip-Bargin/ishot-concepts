/**
 * ishot/booking-flow (src/pages/Book.jsx). Frontend\BookingFlow prints the markup and the first
 * value of every `state` read by a directive; the getters here take over from those.
 *
 * `state.flow` is the state of state.js. What is typed stays in the fields and is read from them on Continue and Back;
 * it is kept in memory only, never in the browser's storage.
 *
 * The manage token of a saved booking stays in this module: not in the store, the page, its address or the storage.
 *
 * The slot picker and the error lines change their own elements: see blocks/shared/.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';
import { dateLong, dateShort, duration, newKey, range, request, settings, time as clock } from '../shared/settings.js';
import { formErrors } from '../shared/errors.js';
import { announce, moveFocus } from '../shared/focus.js';
import { attachSlotPicker } from '../shared/slot-picker.js';
import {
	CONFIRM, DATE, DETAILS, SERVICE,
	blockedReason, canContinue, chooseService, chooseSlot, chosenService, detailErrors, hasSlot, nextStep, previousStep, timeRange,
} from './state.js';
import { submitBooking } from './submit.js';

const NO_PROBLEM = { kind: '', title: '', text: '', alternatives: [], retry: false, minutes: 0 };

let root;
let picker;
let errors;
/** See submit.js. */
let attempt;
/** The times, as in state.flow, of requests that may have been saved. */
const unconfirmed = new Set();
/** Of the saved booking; '' when its answer had none. */
let token = '';
let waitTimer;
/** The step that is on the page and has taken the focus. Until it is state.flow.step, presses are ignored. */
let arrivedAt;
/** What takes the focus there; null for the heading. */
let onArrival = null;
/** When the step last changed, and for how long a second press may still follow the first. */
let steppedAt = -Infinity;
const DOUBLE_PRESS = 600;

/**
 * @param {Object}    flow    A new object: the page is looked at again even when the step is the same.
 * @param {?Function} arrival Runs once the change is on the page and gives the focus, in place of the heading.
 */
function goTo( flow, arrival = null ) {
	onArrival = arrival;
	state.flow = flow;
}

/** The second press of a double one, or one before the last has been answered: it was not meant for the next step. */
const isRepeated = ( { detail } ) => detail > 1 || state.flow.step !== arrivedAt;

/** '%1$s' or '%s' in a translated text. */
const fill = ( text, ...values ) => text.replace( /%(?:(\d)\$)?s/g, ( all, number = 1 ) => values[ number - 1 ] );

/** Until the wait is over, a press on Send or "Try again" does nothing. */
function wait( seconds ) {
	clearTimeout( waitTimer );
	state.waiting = seconds > 0;
	if ( state.waiting ) {
		waitTimer = setTimeout( () => ( state.waiting = false ), seconds * 1000 );
	}
}

/** Shows what became of the request: see Result in submit.js. */
function show( { kind, step, timeGone, title, fields = [], alternatives = [], wait: seconds = 0, retry = false, booking, token: secret, earlier } ) {
	if ( 'done' === kind ) {
		token = secret;
		state.canManage = Boolean( secret );
		state.booking = { ...booking, earlier, title: state.title, email: state.flow.details.email };
		state.problem = NO_PROBLEM;
		// The page's own title belongs to the steps, as in the prototype.
		document.getElementById( 'book-title' )?.closest( 'section' )?.setAttribute( 'hidden', '' );
		goTo( { ...state.flow }, () => moveFocus( root.querySelector( '#done-title' ) ) );
		return;
	}
	const { minutes } = state.flow;
	if ( timeGone ) {
		// The picker holds the date and time as well: only through it do both change. The date stays.
		picker.refresh();
	}
	wait( seconds );
	if ( fields.length ) {
		const { name, email_format: email, consent } = state.texts.messages;
		state.problem = NO_PROBLEM;
		goTo( { ...state.flow, step }, () => errors.show( Object.fromEntries( fields.map( ( field ) => [ field, { name, email, consent }[ field ] ] ) ) ) );
		return;
	}
	const [ heading, text ] = state.texts.problems[ kind ];
	state.problem = { kind, title: title || heading, text, alternatives, retry, minutes };
	goTo( { ...state.flow, step }, () => moveFocus( root.querySelector( '#b-problem' ) ) );
}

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
			// Not beside the services: no time can be chosen there.
			if ( ! state.lost || state.atService ) {
				return '';
			}
			return state.texts.lost[ state.lostOwn ? 'own' : state.lost ];
		},
		/** Whether to say that an earlier request may have been saved: not where the problem says it itself. */
		get hasDoubt() {
			const { kind } = state.problem;
			return Boolean( state.doubt ) && ! kind.startsWith( 'conflictOwn' ) && ! kind.startsWith( 'unknown' );
		},
		get sendHint() {
			return state.waiting ? state.texts.waiting : '';
		},
		get sendHintId() {
			return state.waiting ? 'send-hint' : null;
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
			return duration( state.flow.minutes ) || '–';
		},
		get price() {
			return chosenService( state.flow )?.price ?? state.texts.notChosen;
		},
		get deposit() {
			return chosenService( state.flow )?.deposit ?? state.texts.deposit;
		},
		get hasTime() {
			return hasSlot( state.flow );
		},
		get barService() {
			return chosenService( state.flow )?.short ?? state.texts.noService;
		},
		get barDate() {
			return [ dateShort( state.flow.date ) || state.texts.pickDate, timeRange( state.flow ) ].filter( Boolean ).join( ' · ' );
		},
		get title() {
			return chosenService( state.flow )?.title ?? '';
		},
		get when() {
			return state.hasTime ? `${ dateLong( state.flow.date ) }, ${ timeRange( state.flow ) }` : state.texts.newTime;
		},
		get cannotSend() {
			return ! state.sending && ( state.waiting || ! canContinue( { ...state.flow, step: CONFIRM } ) ) ? 'true' : null;
		},
		get locked() {
			return state.sending ? 'true' : null;
		},
		get clash() {
			return state.problem.kind.startsWith( 'conflict' );
		},
		/** Only the studio can help: its contact details are shown. */
		get closed() {
			return 'closed' === state.problem.kind;
		},
		get alternative() {
			const { start } = getContext();
			return `${ dateShort( start ) }, ${ clock( start ) }`;
		},
		// The saved booking: its date and time are the server's.
		get done() {
			return Boolean( state.booking );
		},
		get doneRef() {
			return state.done ? fill( state.texts.reference, state.booking.reference ) : '';
		},
		get doneWhat() {
			const { title, start, end } = state.booking ?? {};
			return state.done ? `${ title }, ${ dateLong( start ) }, ${ range( start, end ) }` : '';
		},
		get doneText() {
			if ( ! state.done ) {
				return '';
			}
			return 'confirmed' === state.booking.status ? state.texts.confirmed : fill( state.texts.held, state.booking.email );
		},
		get doneUntil() {
			const { status, hold_expires_at: until } = state.booking ?? {};
			return until && 'confirmed' !== status ? fill( state.texts.until, dateLong( until ), clock( until ) ) : '';
		},
		get doneEarlier() {
			return Boolean( state.booking?.earlier );
		},
		get doneAccount() {
			return Boolean( state.booking?.account );
		},
		get whatsapp() {
			if ( ! state.done || ! settings.whatsapp ) {
				return null;
			}
			const { title, start, reference } = state.booking;
			return `${ settings.whatsapp }?text=${ encodeURIComponent( fill( state.texts.whatsapp, title, dateShort( start ), clock( start ), reference ) ) }`;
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
			state.problem = NO_PROBLEM;
			picker.setService( service );
		},
		next( event ) {
			if ( isRepeated( event ) ) {
				return;
			}
			const flow = { ...state.flow, details: typed() };
			goTo( nextStep( flow ) );
			if ( state.flow.step !== flow.step ) {
				state.problem = NO_PROBLEM;
			}
			if ( DETAILS === flow.step ) {
				errors.submit();
			}
		},
		back( event ) {
			if ( isRepeated( event ) || state.sending ) {
				return;
			}
			state.problem = NO_PROBLEM;
			goTo( previousStep( { ...state.flow, details: typed() } ) );
			if ( state.atService ) {
				state.lost = '';
			}
		},
		/** Never by itself: only when the person presses. The same request again cannot book twice (submit.js). */
		async send( event ) {
			if ( isRepeated( event ) || state.sending || state.cannotSend ) {
				return;
			}
			state.sending = true;
			announce( state.texts.sending );
			const website = root.querySelector( '#b-website' ).value;
			const slot = `${ state.flow.date }T${ state.flow.time }`; // Before the wait: the picker may change it meanwhile.
			const after = await submitBooking( { flow: state.flow, attempt }, { request, newKey, nonce: settings.nonce, website } );
			attempt = after.attempt;
			if ( attempt?.unsure ) {
				unconfirmed.add( slot );
			} else if ( ! attempt?.own ) {
				unconfirmed.delete( slot ); // Else an earlier request may still hold it.
			}
			state.doubt = ( attempt?.own && 'own' ) || ( attempt?.unsure && 'unsure' ) || '';
			state.sending = false;
			show( after.result );
		},
		/** One of the free times named with a clash: they are for the length that was asked for. */
		takeAlternative() {
			picker.setStart( getContext().start, state.problem.minutes );
			goTo( { ...state.flow }, () => moveFocus( root.querySelector( '.ish-step-title' ) ) );
		},
		pickDate() {
			state.problem = NO_PROBLEM;
			goTo( { ...state.flow, step: DATE } );
		},
		async saveCalendar() {
			if ( state.fetching ) {
				return;
			}
			state.fetching = true;
			state.calendarError = '';
			const { kind, data, message } = await request( '/manage/calendar.ics', { headers: { 'X-Ishot-Manage-Token': token } } );
			state.fetching = false;
			if ( 'ok' !== kind || 'string' !== typeof data ) {
				state.calendarError = message || state.texts.calendar;
				return;
			}
			const href = URL.createObjectURL( new Blob( [ data ], { type: 'text/calendar;charset=utf-8' } ) );
			Object.assign( document.createElement( 'a' ), { href, download: `ishot-${ state.booking.reference.replace( /\W/g, '' ) }.ics` } ).click();
			setTimeout( () => URL.revokeObjectURL( href ), 60_000 ); // Safari reads it after the click.
		},
		/** The address ManageUrl::for() makes: after the # it is never sent to a server. */
		manage() {
			window.location.assign( `${ state.manageUrl }#token=${ token }` );
		},
	},
	callbacks: {
		start() {
			root = getElement().ref;
			// Back can bring a sent booking back with its token: on a shared computer, to somebody else.
			window.addEventListener( 'pageshow', ( { persisted } ) => persisted && token && window.location.reload() );
			errors = formErrors( root, () => detailErrors( { details: typed() }, state.texts.messages ) );
			picker = attachSlotPicker( root.querySelector( '#slots' ), {
				serviceId: state.flow.service,
				// The only place where the flow's date and time follow the picker's: see show().
				onChange( date, time, lost, minutes ) {
					state.lostOwn = Boolean( lost ) && unconfirmed.has( `${ state.flow.date }T${ state.flow.time }` );
					state.flow = chooseSlot( state.flow, date, time, minutes );
					state.lost = lost;
					if ( time ) {
						state.problem = NO_PROBLEM;
					}
					announce( state.notice );
				},
			} );
			root.querySelector( '.ish-form' ).addEventListener( 'focusin', ( { target } ) => requestAnimationFrame( () => clear( target ) ) );
			// The second press of a double one lands on what the new step has put there: a link would leave the form.
			document.addEventListener( 'click', ( event ) => {
				if ( event.detail > 1 && performance.now() - steppedAt < DOUBLE_PRESS && event.target.closest( 'a' ) ) {
					event.preventDefault();
				}
			}, true );
			arrivedAt = state.flow.step;
			state.ready = true;
			if ( DATE === arrivedAt ) {
				picker.open();
			}
		},
		/** After the page shows another step: its heading takes the focus, and the picker looks for what changed. */
		arrive() {
			const { step } = state.flow;
			if ( ! picker || ( step === arrivedAt && ! onArrival ) ) {
				return;
			}
			const before = arrivedAt;
			const arrival = onArrival;
			arrivedAt = step;
			steppedAt = performance.now();
			onArrival = null;
			arrival?.();
			// Also when the arrival had nothing to give it to: what had the focus may be hidden now.
			const { activeElement } = document;
			if ( ! arrival || ! root.contains( activeElement ) || ! activeElement.checkVisibility() ) {
				moveFocus( root.querySelector( '.ish-step-title' ), root.querySelector( '#done-title' ) );
			}
			if ( SERVICE === before ) {
				announce( state.notice ); // Of what was lost meanwhile.
			}
			if ( CONFIRM === before && state.hasDoubt ) {
				announce( state.texts.doubt );
			}
			if ( DATE === step ) {
				picker.open();
			}
		},
	},
} );
