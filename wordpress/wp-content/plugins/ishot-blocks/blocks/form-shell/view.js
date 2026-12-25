/**
 * ishot/form-shell (R-3-9; Task 3.5a): the prototype's newsletter form, which is switched off (Q-6). A submit is stopped
 * before the browser sends anything, no request of any kind is made, and the server's status (the form's
 * `data-ishot-status`, the same markup render.php prints for a no-JS submit) takes the form's place.
 */
import { onNewsletterSubmit } from './shell.js';

for ( const form of document.querySelectorAll( 'form[data-ishot-status]' ) ) {
	form.addEventListener( 'submit', ( event ) => onNewsletterSubmit( event, form ) );
}
