/**
 * ishot/project-gallery: Load more in place (Portfolio.jsx:57-61; Task 2.3a).
 *
 * The server prints the first `?shown=` photos and the rest `hidden`, and Load more as a link to the next `?shown=`, so
 * paging works without JavaScript. With this module a click instead reveals the next `step` photos in place, updates
 * the aria-live count, moves focus to the first newly shown tile (its button), and replaces the page address with the
 * new `?shown=` (so a reload or Back keeps the place, without adding a history entry). When every photo is shown, Load
 * more is removed; otherwise its link points at the next page. Anything unexpected leaves the link to do its work.
 *
 * The changes are made directly on the elements: no directive reads reactive state, so nothing re-renders over them.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';
import { countText, moreHref, nextShown, withShown } from './paging.js';

store( 'ishot/project-gallery', {
	actions: {
		more( event ) {
			const { ref } = getElement();
			const count = ref?.closest( '.ish-count' );
			const list = count?.previousElementSibling;
			if ( ! list || ! list.classList.contains( 'fo-masonry' ) ) {
				return;
			}
			const context = getContext();
			const items = Array.from( list.children );
			const shown = items.filter( ( item ) => ! item.hidden ).length;
			const next = nextShown( shown, items.length, context.step );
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
				window.history.replaceState( window.history.state, '', withShown( window.location.href, context.param, next ) );
			} catch ( e ) {
				// An address that cannot be replaced (sandboxed frame) changes nothing on the page.
			}
			if ( next >= items.length ) {
				ref.remove();
			} else {
				ref.setAttribute( 'href', moreHref( next, context.step, context.param ) );
			}
			revealed[ 0 ]?.querySelector( '.ish-tile' )?.focus();
		},
	},
} );
