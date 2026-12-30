/**
 * The steps of the booking flow (src/pages/Book.jsx) as functions of a plain state: nothing here touches the page or
 * changes the state it is given. Which services, days and times there are is the server's answer.
 *
 * @typedef {Object} FlowState
 * @property {number} step     SERVICE, DATE, DETAILS or CONFIRM.
 * @property {{id: number, title: string, short: string}[]} services The bookable ones, as printed by PHP.
 * @property {number} service  The chosen one's id; 0 for none.
 * @property {string} date     'YYYY-MM-DD'; '' for none.
 * @property {string} time     'HH:MM', studio time; '' for none.
 * @property {number} minutes  The length of the session, from the finish time that was chosen; 0 for none.
 * @property {{name: string, email: string, phone: string, location: string, notes: string, consent: boolean, account: boolean}} details
 */
import { later } from '../shared/format.js';
import { validate } from '../shared/validation.js';

export const SERVICE = 0;
export const DATE = 1;
export const DETAILS = 2;
export const CONFIRM = 3;

/** The English fallbacks of Frontend\BookingFlow's texts, by step. */
export const STEPS = [ 'Service', 'Date & time', 'Your details', 'Confirm' ];
export const HINTS = [ 'Choose a service to continue.', 'Choose a date, a start time and a finish time to continue.', '', '' ];

const REQUIRED = [ 'name', 'email', 'consent' ];

export const chosenService = ( state ) => state.services.find( ( { id } ) => id === state.service );

/** Whether the date, the start and the finish are all chosen. */
export const hasSlot = ( { date, time, minutes } ) => Boolean( date && time && minutes );

/** One message per field that is wrong, as validate() answers. */
export const detailErrors = ( state, messages ) => validate( state.details, REQUIRED, messages );

/** @param {FlowState} state */
export function canContinue( state ) {
	const service = Boolean( chosenService( state ) );
	const slot = hasSlot( state );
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
	const lost = DETAILS === state.step && ! hasSlot( state );
	return { ...state, step: lost ? DATE : state.step + 1 };
}

export function previousStep( state ) {
	const lost = CONFIRM === state.step && ! hasSlot( state );
	return { ...state, step: lost ? DATE : Math.max( state.step - 1, SERVICE ) };
}

/** Another service has other start times and lengths, so both are cleared; the date stays. */
export function chooseService( state, id ) {
	return id === state.service || ! state.services.some( ( service ) => id === service.id ) ? state : { ...state, service: id, time: '', minutes: 0 };
}

/** What the slot picker says is chosen now. */
export const chooseSlot = ( state, date, time, minutes ) => ( { ...state, date, time, minutes } );

/** '09:00–10:00', from the start to the finish; '09:00' until the finish is chosen. '' without a time. */
export function timeRange( { time, minutes } ) {
	return time && minutes ? `${ time }–${ later( time, minutes ) }` : time;
}
