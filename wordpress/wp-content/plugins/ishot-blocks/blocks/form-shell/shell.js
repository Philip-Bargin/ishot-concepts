/**
 * The submit handler of view.js, kept apart so tests/blocks/form-shell.test.mjs runs it on a minimal DOM.
 *
 * @param {Event}           event The submit event.
 * @param {HTMLFormElement} form  The shell form.
 */
export function onSubmit( event, form ) {
	event.preventDefault();
	if ( form.querySelector( ':scope > .fo-alert--danger' ) ) {
		return;
	}
	const html = form.getAttribute( 'data-ishot-failure' ) || '';
	const actions = form.querySelector( ':scope > .ish-actions' );
	if ( '' === html || ! actions ) {
		return;
	}
	actions.insertAdjacentHTML( 'beforebegin', html );
}
