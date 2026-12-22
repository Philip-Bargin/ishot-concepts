/**
 * The submit handlers of view.js, kept apart so tests/blocks/form-shell.test.mjs runs it on a minimal DOM.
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

/**
 * The newsletter form (Task 3.5a, src/pages/Journal.jsx:25-31 at eafae59): a valid submit puts the server's status in
 * the form's place. Nothing is sent.
 *
 * @param {Event}           event The submit event.
 * @param {HTMLFormElement} form  The newsletter form.
 */
export function onNewsletterSubmit( event, form ) {
	event.preventDefault();
	const html = form.getAttribute( 'data-ishot-status' ) || '';
	if ( '' === html || ! form.checkValidity() ) {
		return;
	}
	form.insertAdjacentHTML( 'beforebegin', html );
	form.remove();
}
