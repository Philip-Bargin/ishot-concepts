/**
 * Sends the booking request and says what its answer means for the page: nothing here touches the page, and nothing is
 * sent again by itself. What each answer guarantees is in docs/phase-3e-integration.md; api.js gives it a `kind`.
 *
 * @typedef {Object} Attempt  Kept in memory between two presses, for the same Idempotency-Key.
 * @property {string}  key
 * @property {string}  sent   The body as sent. Any change makes another request of it, with a new key.
 * @property {boolean} unsure An answer was lost, so a booking may be saved under the key.
 * @property {boolean} own    The same of an earlier key: a clash may be with the person's own request.
 *
 * @typedef {Object} Result
 * @property {string}   kind           done, or the name of a text of Frontend\BookingFlow::problems().
 * @property {number}   [step]         The step to show it on.
 * @property {boolean}  [clear]        The chosen time is gone.
 * @property {string}   [title]        The server's own sentence.
 * @property {string[]} [fields]       Names of the form's fields that were refused.
 * @property {string[]} [alternatives] ISO times.
 * @property {number}   [wait]         Seconds before the next press counts.
 * @property {boolean}  [retry]        Offer "Try again".
 * @property {Object}   [booking]      When done: reference, status, start, end, hold_expires_at, and `account`: whether an
 *                                     account was asked for. It never says whether there was one already.
 * @property {string}   [token]        When done: of the manage link; '' for a repeated request. Keep it in memory only.
 */
import { CONFIRM, DATE, DETAILS, SERVICE, canContinue } from './state.js';

/** The fields the error summary can show. */
const FIELDS = [ 'name', 'email', 'consent' ];
/** The statuses in which the studio still holds the time for the client. */
const HELD = [ 'requested', 'pending_deposit', 'confirmed' ];
const LIMITED_WAIT = 30;
const BUSY_WAIT = 2;

function bodyOf( { service, date, time, details }, website ) {
	const { name, email, phone, location, notes, consent, account } = details;
	return { service, start: `${ date }T${ time }`, name, email, phone, location, notes, consent, create_account: account, website };
}

function done( { reference, status, start, end, hold_expires_at, account, token } ) {
	return {
		kind: 'done',
		booking: { reference, status, start, end, hold_expires_at, account: [ 'check_email', 'not_created' ].includes( account ) },
		token: /^[0-9a-f]{64}$/.test( token ) ? token : '',
	};
}

/** @return {Result} */
function read( { kind, data, code, message, fields, alternatives, retryAfter }, { unsure, own } ) {
	// True of every answer that is not understood: sending the same request again cannot book twice.
	const unknown = { kind: 'unknown', step: CONFIRM, wait: retryAfter ?? 0, retry: true };
	switch ( kind ) {
		case 'ok':
			if ( ! data.reference ) {
				return unknown;
			}
			return HELD.includes( data.status ) ? done( data ) : { kind: 'lapsed', step: DATE, clear: true };
		case 'conflict':
			if ( ! alternatives.length ) {
				return { kind: own ? 'conflictOwnNone' : 'conflictNone', step: CONFIRM, clear: true, alternatives };
			}
			return { kind: own ? 'conflictOwn' : 'conflict', step: CONFIRM, clear: true, alternatives };
		case 'refused':
			return { kind, step: 'ishot_unknown_service' === code ? SERVICE : DATE, clear: true, title: message };
		case 'invalid': {
			const known = FIELDS.filter( ( name ) => name in fields );
			return { kind, step: known.length ? DETAILS : CONFIRM, fields: known };
		}
		case 'limited':
			return { kind, step: CONFIRM, wait: LIMITED_WAIT };
		case 'busy':
			// "Nothing was changed" is true of this request, but an earlier one with the key may have been saved.
			return unsure ? unknown : { kind, step: CONFIRM, wait: retryAfter ?? BUSY_WAIT, retry: true };
		case 'reload':
			return { kind, step: CONFIRM };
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
		return { flow, attempt: null, result };
	}
	// The server looks for a booking of this key before it refuses a time: then there is none.
	const settled = [ 'conflict', 'refused' ].includes( outcome.kind );
	return {
		flow,
		attempt: { ...now, unsure: ! settled && ( now.unsure || 'unknown' === result.kind ), own: now.own && ! settled },
		result,
	};
}
