/**
 * Sends an enquiry and says what its answer means for the page: nothing here touches the page, and nothing is sent
 * again by itself. What each answer guarantees is in docs/phase-3e-integration.md; api.js gives it a `kind`.
 *
 * @typedef {Object} Attempt Kept in memory between two presses, for the same Idempotency-Key.
 * @property {string} key
 * @property {string} sent   The body as sent. Any change makes another message of it, with a new key.
 *
 * @typedef {Object} Result
 * @property {string}   kind     sent, or one of PROBLEMS.
 * @property {string[]} [fields] Names of the form's fields that were refused.
 */

/** The fields the error summary can show. */
const FIELDS = [ 'name', 'email', 'enquiry', 'date', 'message', 'consent' ];

/** Each has its text in Frontend\ContactForm::problems(), in this order. */
export const PROBLEMS = [ 'invalid', 'limited', 'notSaved', 'reused', 'refused', 'unknown' ];

/** @return {Result} */
function read( { kind, status, code, data, fields } ) {
	switch ( kind ) {
		case 'ok':
			// Only the plugin's own answer says that the message was stored.
			return { kind: 202 === status && 'received' === data?.status ? 'sent' : 'unknown' };
		case 'invalid':
			return { kind, fields: FIELDS.filter( ( name ) => name in fields ) };
		case 'limited':
		case 'reused':
			return { kind };
		case 'signin':
		case 'forbidden':
		case 'reload':
		case 'refused':
			return { kind: 'refused' };
		default:
			return { kind: 'ishot_not_saved' === code ? 'notSaved' : 'unknown' };
	}
}

/**
 * @param {Object}   message        name, email, phone, enquiry, date, message, consent and website (the honeypot).
 * @param {?Attempt} attempt        What the last call answered.
 * @param {Object}   deps
 * @param {Function} deps.request   request() of blocks/shared/api.js. No nonce is sent: the API needs none here, and an
 *                                  old one would refuse the message of somebody who is signed in.
 * @param {Function} deps.newKey
 * @return {Promise<{attempt: ?Attempt, result: Result}>}
 */
export async function sendEnquiry( message, attempt, { request, newKey } ) {
	const sent = JSON.stringify( message );
	const now = attempt?.sent === sent ? attempt : { key: newKey(), sent };
	const result = read( await request( '/contact', { method: 'POST', headers: { 'Idempotency-Key': now.key }, body: message } ) );
	// A key that is answered, or belongs to another text, is never used again.
	return { attempt: [ 'sent', 'reused' ].includes( result.kind ) ? null : now, result };
}
