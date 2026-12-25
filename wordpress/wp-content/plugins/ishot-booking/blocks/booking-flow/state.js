/**
 * The steps of the booking flow (src/pages/Book.jsx) as functions of a plain state: nothing here touches the page or
 * changes the state it is given. Which services, days and times there are is the server's answer.
 *
 * @typedef {Object} FlowState
 * @property {number} step     SERVICE, DATE, DETAILS or CONFIRM.
 * @property {{id: number, title: string, short: string, minutes: number}[]} services The bookable ones, as printed by PHP.
 * @property {number} service  The chosen one's id; 0 for none.
 * @property {string} date     'YYYY-MM-DD'; '' for none.
 * @property {string} time     'HH:MM', studio time; '' for none.
 * @property {{name: string, email: string, phone: string, location: string, notes: string, consent: boolean, account: boolean}} details
 */
import { validate } from '../shared/validation.js';

export const SERVICE = 0;
export const DATE = 1;
export const DETAILS = 2;
export const CONFIRM = 3;

/** The English fallbacks of Frontend\BookingFlow's texts, by step. */
export const STEPS = [ 'Service', 'Date & time', 'Your details', 'Confirm' ];
export const HINTS = [ 'Choose a service to continue.', 'Choose a date and a start time to continue.', '', '' ];

const REQUIRED = [ 'name', 'email', 'consent' ];

export const chosenService = ( state ) => state.services.find( ( { id } ) => id === state.service );

/** One message per field that is wrong, as validate() answers. */
export const detailErrors = ( state, messages ) => validate( state.details, REQUIRED, messages );

/** @param {FlowState} state */
export function canContinue( state ) {
	const service = Boolean( chosenService( state ) );
	const slot = Boolean( state.date && state.time );
	const details = ! Object.keys( detailErrors( state ) ).length;
	return [ service, slot, details, service && slot && details ][ state.step ];
}

/**
 * The hint beside a blocked Continue. '' when it is not blocked, and for the details: there the error summary says
 * what is missing.
 */
export function blockedReason( state, hints = HINTS ) {
	return canContinue( state ) ? '' : hints[ state.step ];
}

/** The state itself when it cannot go on. */
export function nextStep( state ) {
	if ( ! canContinue( state ) || state.step === CONFIRM ) {
		return state;
	}
	// The time can be lost while the details are filled in: then it is chosen again first.
	const lost = DETAILS === state.step && ! ( state.date && state.time );
	return { ...state, step: lost ? DATE : state.step + 1 };
}

export function previousStep( state ) {
	const lost = CONFIRM === state.step && ! ( state.date && state.time );
	return { ...state, step: lost ? DATE : Math.max( state.step - 1, SERVICE ) };
}

/** Another duration changes which start times fit, so the time is cleared; the date stays. */
export function chooseService( state, id ) {
	return id === state.service || ! state.services.some( ( service ) => id === service.id ) ? state : { ...state, service: id, time: '' };
}

/** What the slot picker says is chosen now. */
export const chooseSlot = ( state, date, time ) => ( { ...state, date, time } );

/** '09:00–10:00', from the start to the end of the session. '' without a service or a time. */
export function timeRange( state ) {
	const service = chosenService( state );
	if ( ! service || ! state.time ) {
		return '';
	}
	const [ hours, minutes ] = state.time.split( ':' ).map( Number );
	const end = hours * 60 + minutes + service.minutes;
	const pad = ( number ) => String( number ).padStart( 2, '0' );
	return `${ state.time }–${ pad( Math.floor( end / 60 ) % 24 ) }:${ pad( end % 60 ) }`;
}
