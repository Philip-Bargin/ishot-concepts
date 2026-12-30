/**
 * Sends the booking request and says what its answer means for the page: nothing here touches the page, and nothing is
 * sent again by itself. What each answer guarantees is in docs/phase-3e-integration.md; api.js gives it a `kind`.
 *
 * @typedef {Object} Attempt  Kept in memory between two presses, for the same Idempotency-Key.
 * @property {string}  key
 * @property {string}  sent   The body as sent. Any change makes another request of it, with a new key.
 * @property {boolean} unsure An answer was lost, so a booking may be saved under the key.
 * @property {boolean} own    The same of an earlier key, which nothing settles any more: a clash may be with the person's
 *                            own request, and a new booking may be their second.
 *
 * @typedef {Object} Result
 * @property {string}   kind           done, or one of PROBLEMS.
 * @property {number}   [step]         The step to show it on.
 * @property {boolean}  [timeGone]     The chosen time is not free, or cannot be booked.
 * @property {string}   [title]        The server's own sentence.
 * @property {string[]} [fields]       Names of the form's fields that were refused.
 * @property {string[]} [alternatives] ISO times.
 * @property {number}   [wait]         Seconds before the next press counts.
 * @property {boolean}  [retry]        Offer "Try again".
 * @property {Object}   [booking]      When done: reference, status, start, end, hold_expires_at, and `account`: whether an
 *                                     account was asked for. It never says whether there was one already.
 * @property {string}   [token]        When done: of the manage link; '' for a repeated request. Keep it in memory only.
 * @property {boolean}  [earlier]      When done: an earlier request with other details may have been saved as well.
 */
import { CONFIRM, DATE, DETAILS, SERVICE, canContinue } from './state.js';

/** The fields the error summary can show. */
const FIELDS = [ 'name', 'email', 'consent' ];
/** The statuses in which the studio still holds the time for the client. */
const HELD = [ 'requested', 'pending_deposit', 'confirmed' ];
const LIMITED_WAIT = 30;
const BUSY_WAIT = 2;
/** A proxy may name any time; the server itself says 2. */
const MAX_WAIT = 30;

/** Each has its texts in Frontend\BookingFlow::problems(), in this order. */
export const PROBLEMS = [ 'conflict', 'conflictNone', 'conflictOwn', 'conflictOwnNone', 'refused', 'invalid', 'limited', 'busy', 'unknown', 'unknownOwn', 'reload', 'lapsed', 'closed' ];
/** Refusals that another time does not change. */
const CLOSED = [ 'ishot_too_many_open', 'ishot_too_many_today' ];

function bodyOf( { service, date, time, minutes, details }, website ) {
	const { name, email, phone, location, notes, consent, account } = details;
	return { service, start: `${ date }T${ time }`, duration_min: minutes, name, email, phone, location, notes, consent, create_account: account, website };
}

function done( { reference, status, start, end, hold_expires_at, account, token, replayed }, { sent, own } ) {
	// A repeated request does not hear about the account again.
	const asked = Boolean( replayed ) && JSON.parse( sent ).create_account;
	return {
		kind: 'done',
		booking: { reference, status, start, end, hold_expires_at, account: asked || [ 'check_email', 'not_created' ].includes( account ) },
		token: /^[0-9a-f]{64}$/.test( token ) ? token : '',
		earlier: own,
	};
}

/** @return {Result} */
function read( { kind, data, code, message, fields, alternatives, retryAfter }, now ) {
	const { unsure, own } = now;
	const wait = Math.min( retryAfter ?? ( 'busy' === kind ? BUSY_WAIT : 0 ), MAX_WAIT );
	// For every answer that is not understood. Sending the same request again cannot book it twice; an earlier one with
	// other details may still be a second booking.
	const unknown = { kind: own ? 'unknownOwn' : 'unknown', step: CONFIRM, wait, retry: true };
	switch ( kind ) {
		case 'ok':
			if ( ! data.reference ) {
				return unknown;
			}
			return HELD.includes( data.status ) ? done( data, now ) : { kind: 'lapsed', step: DATE, timeGone: true };
		case 'conflict':
			return { kind: `conflict${ own ? 'Own' : '' }${ alternatives.length ? '' : 'None' }`, step: CONFIRM, timeGone: true, alternatives };
		case 'refused':
			if ( CLOSED.includes( code ) ) {
				return { kind: 'closed', step: CONFIRM, title: message };
			}
			return { kind, step: 'ishot_unknown_service' === code ? SERVICE : DATE, timeGone: true, title: message };
		case 'invalid': {
			const known = FIELDS.filter( ( name ) => name in fields );
			return { kind, step: known.length ? DETAILS : CONFIRM, fields: known };
		}
		case 'limited':
			return { kind, step: CONFIRM, wait: LIMITED_WAIT };
		case 'busy':
			// "Nothing was changed" is true of this request, but an earlier one with the key may have been saved.
			return unsure ? unknown : { kind, step: CONFIRM, wait, retry: true };
		case 'reload':
			return { kind, step: CONFIRM };
		case 'signin':
		case 'forbidden':
			// WordPress refused this one before the plugin saw it, but the same request may have been saved before.
			return unsure ? unknown : { kind: 'closed', step: CONFIRM };
		default:
			return unknown;
	}
}

/**
 * @param {{flow: import('./state.js').FlowState, attempt?: Attempt}} state
 * @param {Object}   deps
 * @param {Function} deps.request   request() of blocks/shared/api.js.
 * @param {Function} deps.newKey
 * @param {string}   [deps.nonce]
 * @param {string}   [deps.website] The honeypot's value.
 * @return {Promise<{flow: Object, attempt: ?Attempt, result?: Result}>} Without a result when the request is not complete.
 */
export async function submitBooking( { flow, attempt = null }, { request, newKey, nonce, website = '' } ) {
	if ( ! canContinue( { ...flow, step: CONFIRM } ) ) {
		return { flow, attempt };
	}
	const body = bodyOf( flow, website );
	const sent = JSON.stringify( body );
	const now = attempt?.sent === sent ? attempt : { key: newKey(), sent, unsure: false, own: Boolean( attempt?.unsure || attempt?.own ) };
	const outcome = await request( '/bookings', { method: 'POST', nonce, headers: { 'Idempotency-Key': now.key }, body } );
	const result = read( outcome, now );
	if ( 'ok' === outcome.kind && outcome.data.reference ) {
		// What it sent is answered; the next request gets a new key.
		return { flow, attempt: 'done' !== result.kind && now.own ? { ...now, sent: '', unsure: false } : null, result };
	}
	// The server looks for a booking of this key before it refuses a time: then there is none. Of an earlier key it says nothing.
	const settled = [ 'conflict', 'refused' ].includes( outcome.kind );
	return {
		flow,
		attempt: { ...now, unsure: ! settled && ( now.unsure || 'unknown' === result.kind || 'unknownOwn' === result.kind ) },
		result,
	};
}
