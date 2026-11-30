/**
 * ishot/project-gallery: Load more in place (Portfolio.jsx:57-61; Task 2.3a).
 *
 * The server prints the first `?shown=` photos and the rest `hidden`, and Load more as a link to the current address
 * with the next `?shown=`, so paging works without JavaScript. With this module a plain click instead reveals the next
 * `step` photos in place, updates the aria-live count, moves focus to the first newly shown tile (its button), and
 * replaces the page address with the new `?shown=` (every other query argument kept), so a reload or Back keeps the
 * place, without adding a history entry. When every photo is shown, Load more is removed; otherwise its link points at
 * the next page. A modified or middle click (new tab, new window) and anything unexpected leave the link to the
 * browser.
 *
 * WordPress 6.7 lets this action call preventDefault() synchronously; from 6.8 such actions are wrapped in
 * withSyncEvent() (acceptance list entry).
 *
 * The changes are made directly on the elements: no directive reads reactive state, so nothing re-renders over them.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';
import { countText, isModifiedClick, nextPage, withShown } from './paging.js';

store( 'ishot/project-gallery', {
	actions: {
		more( event ) {
			if ( isModifiedClick( event ) ) {
				return;
			}
			const { ref } = getElement();
			const count = ref?.closest( '.ish-count' );
			const list = count?.previousElementSibling;
			if ( ! list || ! list.classList.contains( 'fo-masonry' ) ) {
				return;
			}
			const context = getContext();
			const items = Array.from( list.children );
			const shown = items.filter( ( item ) => ! item.hidden ).length;
			const { target, next } = nextPage( shown, items.length, context.step );
			if ( next <= shown ) {
				return;
			}
			event.preventDefault();

			const revealed = items.slice( shown, next );
			revealed.forEach( ( item ) => item.removeAttribute( 'hidden' ) );
			const live = count.querySelector( '[aria-live]' );
			if ( live ) {
				live.textContent = countText( context.countTemplate, next, items.length );
			}
			try {
				window.history.replaceState( window.history.state, '', withShown( window.location.href, context.param, target ) );
			} catch ( e ) {
				// An address that cannot be replaced (sandboxed frame) changes nothing on the page.
			}
			if ( next >= items.length ) {
				ref.remove();
			} else {
				ref.setAttribute( 'href', withShown( window.location.href, context.param, target + context.step ) );
			}
			revealed[ 0 ]?.querySelector( '.ish-tile' )?.focus();
		},
	},
} );
