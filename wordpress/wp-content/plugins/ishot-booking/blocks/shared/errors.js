/**
 * The errors of a form: fills the error lines of Frontend\FormMarkup::field() and consent(), and its errorSummary().
 * For the booking and the contact form.
 *
 * An error appears when a field is left and on submit, never while typing; typing only takes one away, once it is put
 * right. The page is changed directly on the elements: put no directive that reads state on a control or an error line,
 * or a render would undo it.
 */
import { moveFocus } from './focus.js';

/**
 * @param {HTMLElement} root Holds the error summary and the fields. The summary's links say which fields can have an
 *                           error: `#b-name` is the control of the field `name`.
 * @param {function(): Object<string, string>} check One message per field that is wrong now, as validate() answers.
 * @return {{submit: function(): boolean, show: function(Object<string, string>): string[]}} See below.
 */
export function formErrors( root, check ) {
	const page = root.ownerDocument;
	const summary = root.querySelector( '[data-titles]' );
	const titles = JSON.parse( summary.dataset.titles );
	const heading = summary.querySelector( 'strong' );
	/** Field name => its control, its error line and its item in the summary. */
	const fields = new Map( [ ...summary.querySelectorAll( 'li' ) ].map( ( item ) => {
		const id = item.firstElementChild.hash.slice( 1 );
		return [ id.slice( id.indexOf( '-' ) + 1 ), { control: page.getElementById( id ), line: page.getElementById( `${ id }-error` ), item } ];
	} ) );
	/** Field name => the message shown. */
	const shown = new Map();

	const nameOf = ( control ) => [ ...fields.keys() ].find( ( name ) => fields.get( name ).control === control );

	/** @param {string} message '' for none. */
	function draw( name, message ) {
		const { control, line } = fields.get( name );
		const ids = ( control.getAttribute( 'aria-describedby' ) ?? '' ).split( ' ' ).filter( ( id ) => id && id !== line.id );
		if ( message ) {
			shown.set( name, message );
			ids.push( line.id );
			control.setAttribute( 'aria-invalid', 'true' );
		} else {
			shown.delete( name );
			control.removeAttribute( 'aria-invalid' );
		}
		if ( ids.length ) {
			control.setAttribute( 'aria-describedby', ids.join( ' ' ) );
		} else {
			control.removeAttribute( 'aria-describedby' );
		}
		line.querySelector( 'span' ).textContent = message;
		line.hidden = ! message;
	}

	/** Its text is written only when it differs: in an alert every writing is read out. */
	function drawSummary() {
		const write = ( element, text ) => {
			if ( element.textContent !== text ) {
				element.textContent = text;
			}
		};
		for ( const [ name, { item } ] of fields ) {
			write( item.querySelector( 'span' ), shown.get( name ) ?? '' );
			item.hidden = ! shown.has( name );
		}
		write( heading, titles[ shown.size - 1 ] ?? '' );
		summary.hidden = ! shown.size;
	}

	/**
	 * Shows these errors and no others, for example the answer's. With any, the summary takes the focus.
	 *
	 * @return {string[]} The names that are no field of the summary, such as `start`: nothing is shown for them, so the
	 *                    caller has to say what is wrong.
	 */
	function show( messages ) {
		for ( const name of fields.keys() ) {
			draw( name, messages[ name ] ?? '' );
		}
		drawSummary();
		if ( shown.size ) {
			moveFocus( summary );
		}
		return Object.keys( messages ).filter( ( name ) => ! fields.has( name ) );
	}

	function leave( name ) {
		// Without a message of its own, one from the server stays until the field changes.
		const message = check()[ name ];
		if ( message && message !== shown.get( name ) ) {
			draw( name, message );
		}
		if ( ! summary.hidden ) {
			drawSummary();
		}
	}

	// While a pointer is pressed nothing may move: the button it is on would slip away before the click.
	let pressed = false;
	let left = [];
	page.addEventListener( 'pointerdown', () => ( pressed = true ), true );
	for ( const end of [ 'pointerup', 'pointercancel' ] ) {
		page.addEventListener( end, () => {
			pressed = false;
			setTimeout( () => left.splice( 0 ).forEach( leave ) ); // After the click that follows.
		}, true );
	}

	root.addEventListener( 'focusout', ( { target } ) => {
		const name = nameOf( target );
		if ( name && pressed ) {
			left.push( name );
		} else if ( name ) {
			leave( name );
		}
	} );
	root.addEventListener( 'input', ( { target } ) => {
		const name = nameOf( target );
		if ( shown.has( name ) && ! check()[ name ] ) {
			draw( name, '' );
		}
	} );
	summary.addEventListener( 'click', ( event ) => {
		const link = event.target.closest( 'a' );
		if ( link ) {
			event.preventDefault();
			moveFocus( page.getElementById( link.hash.slice( 1 ) ) );
		}
	} );

	return {
		/** On Continue or Send: shows every error. True when there is none. */
		submit() {
			show( check() );
			return ! shown.size;
		},
		show,
	};
}
