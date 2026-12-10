/**
 * ishot/project-gallery: Load more in place (Portfolio.jsx:57-61; Task 2.3a).
 *
 * The server prints the first `?shown=` photos and the rest `hidden`, and Load more as a link to the current address
 * with the next `?shown=`, so paging works without JavaScript. With this module a plain click instead reveals the next
 * `step` photos in place, updates the aria-live count, moves focus to the first newly shown tile (its button) and scrolls
 * it clear of the sticky bars (D11), and
 * replaces the page address with the new `?shown=` (every other query argument kept), so a reload or Back keeps the
 * place, without adding a history entry. When every photo is shown, Load more is removed; otherwise its link points at
 * the next page. A modified or middle click (new tab, new window) and anything unexpected leave the link to the
 * browser.
 *
 * The action calls preventDefault() synchronously, so from WordPress 6.8 it must be wrapped in withSyncEvent() (owner
 * decision D15): otherwise core warns, and a later release would run it asynchronously, after the browser has followed
 * the link. WordPress 6.7 has no withSyncEvent export, and a named import of a missing export stops a module from
 * loading at all, so the API is imported as a namespace and the wrapper falls back to the plain function there
 * (verified once on WordPress 7.2, acceptance item D15; tests/blocks/gallery-module.test.mjs guards the build).
 *
 * The changes are made directly on the elements: no directive reads reactive state, so nothing re-renders over them.
 */
import * as interactivity from '@wordpress/interactivity';
import { countText, isModifiedClick, nextPage, withShown } from './paging.js';

const { store, getContext, getElement } = interactivity;
// A computed key: a static `interactivity.withSyncEvent` would let the bundler turn the namespace back into a named import.
const SYNC_EVENT = [ 'with', 'Sync', 'Event' ].join( '' );
const syncEvent = typeof interactivity[ SYNC_EVENT ] === 'function' ? interactivity[ SYNC_EVENT ] : ( fn ) => fn;

/** Space left between a revealed tile and the sticky bars above it, in CSS pixels. */
const FOCUS_GAP = 16;

/**
 * D11 (WCAG 2.4.11): scrolls the newly focused tile so that no sticky or fixed bar above it (the header, the gallery's
 * own sticky filter row) covers it, and so that it is on screen; instant under reduced motion. `html { scroll-padding-top }`
 * covers only the header, so the browser's own focus scroll left the tile partly under the filter row.
 */
function clearOfStickyBars( tile ) {
	const box = tile.getBoundingClientRect();
	let covered = 0;
	document.querySelectorAll( 'header, .ish-filters' ).forEach( ( bar ) => {
		const style = window.getComputedStyle( bar );
		// Only bars before the tile in the page can stick above it.
		if ( ! ( bar.compareDocumentPosition( tile ) & Node.DOCUMENT_POSITION_FOLLOWING ) ) {
			return;
		}
		const rect = bar.getBoundingClientRect();
		if ( 'fixed' === style.position ) {
			covered = Math.max( covered, rect.bottom );
		} else if ( 'sticky' === style.position ) {
			// Where the bar sits once stuck (its `top` plus its height), not where it is before the scroll.
			covered = Math.max( covered, ( parseFloat( style.top ) || 0 ) + rect.height );
		}
	} );
	if ( box.top >= covered + FOCUS_GAP && box.bottom <= window.innerHeight ) {
		return;
	}
	const reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	window.scrollBy( { top: box.top - covered - FOCUS_GAP, behavior: reduce ? 'auto' : 'smooth' } );
}

store( 'ishot/project-gallery', {
	actions: {
		more: syncEvent( ( event ) => {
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
			const tile = revealed[ 0 ]?.querySelector( '.ish-tile' );
			if ( tile ) {
				tile.focus( { preventScroll: true } );
				clearOfStickyBars( tile );
			}
		} ),
	},
} );
