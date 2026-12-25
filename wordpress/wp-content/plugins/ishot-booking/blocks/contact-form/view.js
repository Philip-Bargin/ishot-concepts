/**
 * ishot/contact-form (src/pages/Contact.jsx): markup and texts are Frontend\ContactForm's, what an answer means is
 * send.js's. What is typed stays in the fields and is read from them when it is sent.
 */
import { getElement, store } from '@wordpress/interactivity';
import { formErrors } from '../shared/errors.js';
import { announce, moveFocus } from '../shared/focus.js';
import { newKey, request } from '../shared/settings.js';
import { validate } from '../shared/validation.js';
import { sendEnquiry } from './send.js';

const REQUIRED = [ 'name', 'email', 'enquiry', 'message', 'consent' ];

/** The block's element, its form and the form's errors, from start() on. */
let root;
let form;
let errors;
/** See send.js. */
let attempt = null;
/** Gives the focus once the change is on the page. */
let onArrival = null;

const field = ( name ) => form.querySelector( `#f-${ name }` );

/** The fields as they are now; a browser may have filled some in itself. */
function typed() {
	const texts = [ 'name', 'email', 'phone', 'enquiry', 'date', 'message' ].map( ( name ) => [ name, field( name ).value.trim() ] );
	return { ...Object.fromEntries( texts ), consent: field( 'consent' ).checked, website: field( 'website' ).value };
}

/** The date is optional, but half a date, which the browser gives as none, must not be lost without a word. */
function check() {
	const { badInput, rangeUnderflow } = field( 'date' ).validity;
	const wrong = ( badInput && state.texts.date ) || ( rangeUnderflow && state.texts.datePast );
	return { ...validate( typed(), REQUIRED, state.texts.messages ), ...( wrong ? { date: wrong } : {} ) };
}

/** Changes what is shown, and moves the focus after that. */
function show( change, arrival ) {
	onArrival = arrival;
	Object.assign( state, change );
	state.changes += 1;
}

/** Shows what became of the message: see Result in send.js. */
function tell( { kind, fields = [] } ) {
	if ( 'sent' === kind ) {
		show( { sent: true, problem: '' }, () => moveFocus( root.querySelector( '#f-sent' ) ) );
		return;
	}
	if ( fields.length ) {
		const { messages, datePast } = state.texts;
		const texts = { ...messages, email: messages.email_format, date: datePast };
		show( { problem: '' }, () => errors.show( Object.fromEntries( fields.map( ( name ) => [ name, texts[ name ] ] ) ) ) );
		return;
	}
	show( { problem: state.texts.problems[ kind ] }, () => moveFocus( root.querySelector( '#f-problem' ) ) );
}

/** Never by itself: only when the person presses. The same message again is stored once (send.js). */
async function send( event ) {
	event.preventDefault();
	if ( state.sending ) {
		return;
	}
	state.problem = '';
	if ( ! errors.submit() ) {
		return;
	}
	state.sending = true;
	announce( state.texts.sending );
	const after = await sendEnquiry( typed(), attempt, { request, newKey } );
	attempt = after.attempt;
	state.sending = false;
	tell( after.result );
}

const { state } = store( 'ishot/contact-form', {
	state: {
		get hasProblem() {
			return Boolean( state.problem );
		},
		get busy() {
			return state.sending ? 'true' : null;
		},
	},
	actions: {
		/** "Send another message": an empty form, as in the prototype. */
		again() {
			form.reset();
			errors.show( {} );
			show( { sent: false }, () => moveFocus( field( 'name' ) ) );
		},
	},
	callbacks: {
		start() {
			root = getElement().ref;
			form = root.querySelector( 'form' );
			errors = formErrors( form, check );
			// Not a directive: those may run after the browser has already begun to send the form itself.
			form.addEventListener( 'submit', send );
			state.ready = true;
		},
		arrive() {
			if ( state.changes && onArrival ) {
				const arrival = onArrival;
				onArrival = null;
				arrival();
			}
		},
	},
} );
