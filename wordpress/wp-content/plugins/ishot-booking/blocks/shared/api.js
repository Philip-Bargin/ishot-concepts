/**
 * The one way the booking blocks talk to `ishot/v1` (docs/phase-3e-integration.md).
 *
 * request() never throws and never retries. It answers an Outcome whose `kind` claims no more than the server
 * guaranteed:
 *
 *   ok         2xx with a JSON object or list, or a calendar file (text/calendar: `data` is its text)
 *   invalid    400: field errors in `fields`, else `message` says why
 *   signin     401
 *   forbidden  403: this account may not
 *   reload     403 rest_cookie_invalid_nonce: the page is out of date, the account is fine
 *   gone       404 with one of the plugin's own codes
 *   conflict   409 ishot_slot_taken: free times in `alternatives` (may be empty)
 *   stale      409 ishot_stale: changed elsewhere, load it again
 *   reused     409 ishot_key_reused: this message was NOT stored; send it with a new key
 *   refused    422: `message` says why. After an `unknown` cancel it can mean that the cancel was saved.
 *   limited    429
 *   busy       503 ishot_busy: this request changed nothing
 *   unknown    everything else: it may or may not be saved
 *
 * A 400, 401, 403, 422 or 429 counts only with a code of WordPress (rest_*) or of the plugin (ishot_*): anything else
 * comes from another program, a security plugin say, and is `unknown`. Core uses rest_* codes for other refusals too,
 * so say "not a client account" only for `code` rest_forbidden.
 *
 * `unknown` also includes no answer, a timeout, the caller's own abort, a redirect, any body that is not JSON (an HTML
 * 403 or 503 of a host or proxy), rest_no_route (REST blocked by a plugin: the booking is not gone), and answers
 * of the plugin itself:
 *   - 503 ishot_unconfirmed: a booking was saved, or may have been: send the same key again. After a PATCH the change was
 *     saved: load the booking again. (503 ishot_unknown: that change may or may not be saved.)
 *   - 503 ishot_not_saved (contact): the contract promises only that sending again with the same key is safe. The
 *     message may be stored after all (the reply to COMMIT was lost, or an earlier request with this key stored it
 *     and could not be read), so "nothing was stored" must not be claimed. Show `message`.
 *
 * Nothing is logged or stored here. The manage token belongs in `headers`, never in `path` or `body`.
 *
 * @typedef {Object} Outcome
 * @property {string}      kind         See above.
 * @property {number}      status       The HTTP status; 0 when there was no answer.
 * @property {string}      code         The error's code; '' when there is none.
 * @property {*}           data         The answer's body when `ok`; otherwise the error's `data`, or null.
 * @property {Object<string, string>} fields The server's text per field; {} when it named none. Core's texts are
 *                                      technical English: prefer the form's own message for the field.
 * @property {string}      message      The server's sentence for the visitor; '' when `ok`, when it is not ours to show, or
 *                                      when it only lists parameter names (core's 400): then show a general one.
 * @property {string[]}    alternatives ISO times in studio time; empty except for `conflict`.
 * @property {number|null} retryAfter   Seconds to wait, when the server said so (also for `unknown`).
 * @property {number|null} total        X-WP-Total of a list.
 * @property {number|null} totalPages   X-WP-TotalPages of a list.
 */

let rest = '';

/**
 * Sets the API's address for every request of this module. settings.js does it from the page's settings.
 *
 * @param {string} url `rest_url( 'ishot/v1/' )`, pretty or plain (`?rest_route=`).
 */
export function setRest( url ) {
	rest = url;
}

/** With plain permalinks the address already has a query, so the path's own one continues it. */
function address( path ) {
	const joined = path.replace( /^\/+/, '' );
	return rest.replace( /\/*$/, '/' ) + ( rest.includes( '?' ) ? joined.replace( '?', '&' ) : joined );
}

const BY_STATUS = { 400: 'invalid', 401: 'signin', 403: 'forbidden', 422: 'refused', 429: 'limited' };
const BY_CODE = {
	'403 rest_cookie_invalid_nonce': 'reload',
	'409 ishot_slot_taken': 'conflict',
	'409 ishot_stale': 'stale',
	'409 ishot_key_reused': 'reused',
	'503 ishot_busy': 'busy',
};

const OURS = /^(rest|ishot)_/;

function errorKind( status, code ) {
	if ( 404 === status && code.startsWith( 'ishot_' ) ) {
		return 'gone';
	}
	return BY_CODE[ `${ status } ${ code }` ] ?? ( OURS.test( code ) ? BY_STATUS[ status ] : undefined ) ?? 'unknown';
}

function count( value ) {
	return /^\d+$/.test( value ?? '' ) ? Number( value ) : null;
}

/** `params` of a 400: field => text. Core sends a list of names for missing ones; that and anything else is {}. */
function fieldErrors( params ) {
	const entries = params && 'object' === typeof params && ! Array.isArray( params ) ? Object.entries( params ) : [];
	return Object.fromEntries( entries.filter( ( [ , text ] ) => 'string' === typeof text ) );
}

function parse( text ) {
	try {
		return JSON.parse( text );
	} catch {
		return null;
	}
}

function outcome( response, text ) {
	const { status, headers } = response;
	const base = {
		kind: 'unknown',
		status,
		code: '',
		data: null,
		fields: {},
		message: '',
		alternatives: [],
		retryAfter: count( headers.get( 'Retry-After' ) ),
		total: count( headers.get( 'X-WP-Total' ) ),
		totalPages: count( headers.get( 'X-WP-TotalPages' ) ),
	};
	if ( response.ok && /^text\/calendar\b/.test( headers.get( 'Content-Type' ) ?? '' ) ) {
		return { ...base, kind: 'ok', data: text };
	}
	const body = parse( text );
	if ( null === body || 'object' !== typeof body ) {
		return base;
	}
	if ( response.ok ) {
		return { ...base, kind: 'ok', data: body };
	}
	if ( 'string' !== typeof body.code ) {
		return base;
	}
	const kind = errorKind( status, body.code );
	const data = body.data ?? null;
	// A sentence of another program ("There has been a critical error…") says nothing about the booking.
	// With `params` it is core's "Invalid parameter(s): email".
	const show = ( 'unknown' !== kind || body.code.startsWith( 'ishot_' ) ) && ! data?.params;
	return {
		...base,
		kind,
		code: body.code,
		data,
		fields: fieldErrors( data?.params ),
		message: show && 'string' === typeof body.message ? body.message : '',
		alternatives: 'conflict' === kind && Array.isArray( data?.alternatives ) ? data.alternatives : [],
		retryAfter: Number.isInteger( data?.retry_after ) && data.retry_after >= 0 ? data.retry_after : base.retryAfter,
	};
}

/**
 * @param {string} path                Below `ishot/v1`, with its query: '/availability?service=4&date=2026-12-14'.
 * @param {Object} [options]
 * @param {string} [options.method]
 * @param {Object} [options.body]      Sent as JSON.
 * @param {Object} [options.headers]   Idempotency-Key, X-Ishot-Manage-Token.
 * @param {string} [options.nonce]     Signed-in clients: the page's `nonce`.
 * @param {number} [options.timeoutMs] For the whole answer, body included.
 * @param {AbortSignal} [options.signal] Gives the request up. A change may have been saved all the same.
 * @return {Promise<Outcome>} Never rejects.
 */
export async function request( path, options ) {
	try {
		return await send( path, options ?? {} );
	} catch {
		return outcome( { status: 0, headers: new Headers(), ok: false }, '' );
	}
}

async function send( path, { method = 'GET', body, headers = {}, nonce, timeoutMs = 20000, signal } ) {
	signal?.throwIfAborted();
	const controller = new AbortController();
	const abort = () => controller.abort();
	const timer = setTimeout( abort, timeoutMs );
	signal?.addEventListener( 'abort', abort );
	try {
		const response = await fetch( address( path ), {
			method,
			headers: {
				Accept: 'application/json',
				...( undefined === body ? {} : { 'Content-Type': 'application/json' } ),
				...( nonce ? { 'X-WP-Nonce': nonce } : {} ),
				...headers,
			},
			body: undefined === body ? undefined : JSON.stringify( body ),
			cache: 'no-store',
			credentials: 'same-origin',
			// The API never redirects. Following one could hand the token to another address, or turn a POST into a GET.
			redirect: 'error',
			signal: controller.signal,
		} );
		return outcome( response, await response.text() );
	} finally {
		clearTimeout( timer );
		signal?.removeEventListener( 'abort', abort );
	}
}

/** @return {string} An Idempotency-Key: 32 hex characters. */
export function newKey() {
	return Array.from( crypto.getRandomValues( new Uint8Array( 16 ) ), ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
}
