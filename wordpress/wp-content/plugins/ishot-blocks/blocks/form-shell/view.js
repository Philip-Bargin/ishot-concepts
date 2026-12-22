/**
 * ishot/form-shell (R-3-9; Task 3.3c): the prototype's ContactForm with online enquiries switched off
 * (src/pages/Contact.jsx:29-44 at eafae59). A submit is stopped before the browser sends anything, no request of any
 * kind is made, and the server's alert (the form's `data-ishot-failure`, the same markup render.php prints for a no-JS
 * submit) is placed where the prototype prints `failure`, before the actions. A second submit keeps the one alert, as
 * the prototype sets the same message again. No validation port: Phase 3e replaces this block. The newsletter
 * variant (Task 3.5a) shows its status in the form's place the same way.
 */
import { onNewsletterSubmit, onSubmit } from './shell.js';

for ( const form of document.querySelectorAll( 'form.ish-form[data-ishot-failure]' ) ) {
	form.addEventListener( 'submit', ( event ) => onSubmit( event, form ) );
}

for ( const form of document.querySelectorAll( 'form[data-ishot-status]' ) ) {
	form.addEventListener( 'submit', ( event ) => onNewsletterSubmit( event, form ) );
}
