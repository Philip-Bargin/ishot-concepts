/**
 * The form checks of src/lib/validation.js, with its messages, and the required message of owner decision Q-3. Run on
 * blur and on submit, never per keystroke. The server checks everything again.
 *
 * The English texts are the fallback: Frontend\FormMarkup::messages() has the same ones translatable, under the same
 * keys, for the third argument.
 */
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export const MESSAGES = {
	name: 'Enter your name.',
	email: 'Enter your email address.',
	email_format: 'Enter an email address like name@example.com.',
	enquiry: 'Choose what your enquiry is about.',
	consent: 'Tick the box so we can reply to you.',
	message: 'Write at least 10 characters.',
};

const text = ( value ) => String( value ?? '' ).trim();

/** Each rule answers the key of its message, or '' when the value is fine. */
const rules = {
	name: ( value ) => ( text( value ) ? '' : 'name' ),
	email: ( value ) => {
		if ( ! text( value ) ) {
			return 'email';
		}
		return EMAIL.test( text( value ) ) ? '' : 'email_format';
	},
	enquiry: ( value ) => ( value ? '' : 'enquiry' ),
	consent: ( value ) => ( value ? '' : 'consent' ),
	// Whole characters, as PHP counts them: an emoji is one.
	message: ( value ) => ( [ ...text( value ) ].length >= 10 ? '' : 'message' ),
};

/**
 * @param {Object<string, *>}      values
 * @param {string[]}               fields     Which to check: name, email, enquiry, consent, message. Others have no rule and are skipped.
 * @param {Object<string, string>} [messages] Translated texts.
 * @return {Record<string, string>} One message per field with a problem.
 */
export function validate( values, fields, messages = {} ) {
	const errors = {};
	for ( const field of fields ) {
		const key = Object.hasOwn( rules, field ) ? rules[ field ]( values[ field ] ) : '';
		if ( key ) {
			errors[ field ] = messages[ key ] || MESSAGES[ key ];
		}
	}
	return errors;
}

/** Input length caps, the API's own (Rest\PublicController, Rest\ContactController). */
export const MAX = { name: 100, email: 254, phone: 30, location: 120, message: 2000 };
