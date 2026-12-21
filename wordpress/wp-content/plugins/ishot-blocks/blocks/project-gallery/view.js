/**
 * ishot/project-gallery: Load more in place (Portfolio.jsx:57-61; Task 2.3a) and the lightbox (Lightbox.jsx,
 * hooks.js useFocusTrap; Task 2.3b).
 *
 * Lightbox: each tile opens its gallery's dialog (printed hidden by the server, named in the masonry's context) at that
 * tile, among the tiles currently shown only (the prototype passes `visible`, so after Load more the new photos take
 * part). Focus goes to Close; Tab and Shift+Tab wrap at the ends (as useFocusTrap). Task 2.3c: while open, the
 * dialog has tabindex="-1", so a click on its photo or caption focuses the dialog itself, never the page behind
 * (D23), and Tab and Shift+Tab from it go to the first and last control; everything outside the dialog and its
 * ancestors is `inert` (D27), including elements added while it is open, and exactly that inert is removed again on
 * close. Escape, Close and a click on the backdrop close it, and so do leaving the page (pagehide) and the dialog
 * being removed from the document; focus returns to the opening tile; the body does not scroll while it is open; ←/→ and a pointer swipe of 50 px or more
 * (without Alt, Ctrl or Meta) navigate, wrapping; the neighbours are preloaded. Fix round 1: each photo change after the
 * first is announced in the dialog's polite live region (WCAG 4.1.3; the caption is aria-hidden, as in the prototype),
 * and the click that ends a pointer drag never counts as a backdrop click. The focus trap is this module's own (ruling R-2-13: the theme's
 * site-header copy cannot be shared across packages). The keyboard handler and the backdrop click call preventDefault()
 * or read the event synchronously, so they are wrapped in withSyncEvent() too (D15). Tiles get `aria-haspopup="dialog"`
 * from `state.tilePopup`, which only this store defines, so the server never announces a dialog that cannot open (D12).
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
import { FOCUSABLE, announceText, counterText, inertTargets, isArrowNavigation, isDrag, isLateSibling, nameText, swipeStep, trapTarget, visibleItems, wrap } from './lightbox.js';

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

/** Tiles Load more has just focused and scrolled itself (D11), so the focus listener below leaves them alone. */
const placed = new WeakSet();

/**
 * D18 (owner 2026-12-21): every gallery tile that takes keyboard focus is scrolled clear of the sticky bars, as D11
 * does for Load more. Tabbing backwards, the browser's own focus scroll (`scroll-padding-top`) clears the header only,
 * so the sticky filter row covered up to 84% of a tile at 390 px. Keyboard focus only (`:focus-visible`): a pointer
 * click on a tile opens the lightbox and must not move the page. One listener on the document, so the server markup is
 * unchanged.
 */
document.addEventListener( 'focusin', ( event ) => {
	const tile = event.target;
	if ( ! ( tile instanceof Element ) || ! tile.matches( '.fo-masonry .ish-tile' ) ) {
		return;
	}
	if ( placed.has( tile ) ) {
		placed.delete( tile );
		return;
	}
	let keyboard = true;
	try {
		keyboard = tile.matches( ':focus-visible' );
	} catch ( e ) {
		// A browser without :focus-visible: treat the focus as keyboard focus.
	}
	if ( keyboard ) {
		clearOfStickyBars( tile );
	}
} );

/**
 * The open lightbox of each dialog: { items, index, opener, overflow, counter, name, swipeX, swipeY, dragged, inert,
 * observer, onPageHide }.
 */
const sessions = new WeakMap();

const dialogOf = ( el ) => el?.closest( '.fo-lightbox' ) ?? null;

/**
 * Shows item `index` of the session: counter, name, caption, a new image (it fades in, as the prototype's keyed img) and,
 * when `announce` is set (navigation, not the first show from open: moving focus to Close already announces the dialog),
 * the live region's text. The text and attributes are written directly, which is safe only while no directive binds
 * these nodes (none does: the dialog's directives are event handlers only).
 */
function show( dialog, session, announce = false ) {
	const { items, index } = session;
	const item = items[ index ];
	const total = items.length;
	dialog.setAttribute( 'aria-label', nameText( session.name, item.label, index, total ) );
	const counter = dialog.querySelector( '.fo-lightbox__bar > span' );
	if ( counter ) {
		counter.textContent = counterText( session.counter, index, total, item.label );
	}
	const caption = dialog.querySelector( '.ish-lb__caption' );
	if ( caption ) {
		caption.textContent = item.alt;
	}
	const live = dialog.querySelector( '[aria-live]' );
	if ( live ) {
		live.textContent = announce ? announceText( session.name, item, index, total ) : '';
	}
	dialog.querySelectorAll( '.fo-lightbox__stage > button' ).forEach( ( button ) => {
		button.disabled = total < 2;
	} );
	const img = document.createElement( 'img' );
	img.className = 'ish-lb__img';
	img.sizes = '100vw';
	if ( item.srcset ) {
		img.srcset = item.srcset;
	}
	img.src = item.src;
	img.alt = item.alt;
	img.setAttribute( 'draggable', 'false' );
	dialog.querySelector( '.ish-lb__figure' )?.replaceChildren( img );
	if ( total > 1 ) {
		for ( const p of [ items[ wrap( index, 1, total ) ], items[ wrap( index, -1, total ) ] ] ) {
			const pre = new window.Image();
			pre.sizes = '100vw';
			if ( p.srcset ) {
				pre.srcset = p.srcset;
			}
			pre.src = p.src;
		}
	}
}

function go( dialog, step ) {
	const session = sessions.get( dialog );
	// With one photo nothing changes, so nothing is announced (fix round 1 re-review m1).
	if ( session && session.items.length > 1 ) {
		session.index = wrap( session.index, step, session.items.length );
		show( dialog, session, true );
	}
}

function close( dialog ) {
	const session = sessions.get( dialog );
	if ( ! session ) {
		return;
	}
	sessions.delete( dialog );
	session.observer?.disconnect();
	window.removeEventListener( 'pagehide', session.onPageHide );
	// Task 2.3c (D27): only the inert this session added, before focus goes back to the tile (an inert tile cannot take
	// it). The session owns the inert of the elements it listed: nothing else in the theme or plugins sets `inert`, so
	// an inert another script put on one of them while the dialog was open would be cleared here too.
	session.inert.forEach( ( el ) => el.removeAttribute( 'inert' ) );
	dialog.removeAttribute( 'tabindex' );
	dialog.hidden = true;
	dialog.querySelector( '.ish-lb__figure' )?.replaceChildren();
	document.body.style.overflow = session.overflow;
	if ( session.opener instanceof window.HTMLElement && session.opener.isConnected ) {
		session.opener.focus();
	}
}

/** The dialog's focusable controls that are rendered (hooks.js items()). */
const controls = ( dialog ) => [ ...dialog.querySelectorAll( FOCUSABLE ) ].filter( ( el ) => el.getClientRects().length > 0 );

store( 'ishot/project-gallery', {
	state: {
		tilePopup: 'dialog',
	},
	actions: {
		open() {
			const { ref } = getElement();
			const context = getContext();
			const dialog = context?.lightbox ? document.getElementById( context.lightbox ) : null;
			const tiles = Array.from( ref?.closest( '.fo-masonry' )?.children ?? [] );
			const position = tiles.indexOf( ref?.closest( 'li' ) );
			if ( ! dialog || position < 0 || sessions.has( dialog ) ) {
				return;
			}
			const { items, positions } = visibleItems( Array.from( context.items ), tiles.map( ( li ) => li.hidden ) );
			const index = positions.indexOf( position );
			if ( index < 0 ) {
				return;
			}
			const session = {
				items: items.map( ( item ) => ( { src: item.src, srcset: item.srcset, alt: item.alt, label: item.label } ) ),
				index,
				opener: ref,
				overflow: document.body.style.overflow,
				counter: context.counter,
				name: context.name,
				swipeX: null,
				swipeY: null,
				dragged: false,
				inert: [],
				observer: null,
				onPageHide: () => close( dialog ),
			};
			sessions.set( dialog, session );
			show( dialog, session );
			dialog.hidden = false;
			document.body.style.overflow = 'hidden';
			// Task 2.3c (D23): the open dialog is programmatically focusable, so a click on its non-focusable content
			// focuses the dialog instead of the nearest focusable ancestor (<main tabindex=-1>, outside the dialog). A
			// pointer focus shows no ring (the design system's ring is :focus-visible only); Tab never stops on it.
			dialog.setAttribute( 'tabindex', '-1' );
			// Task 2.3c (D27): the page behind is inert while the dialog is open; the dialog is not moved.
			session.inert = inertTargets( dialog, document.body );
			session.inert.forEach( ( el ) => el.setAttribute( 'inert', '' ) );
			// Leaving the page (for example into the back/forward cache) or the dialog being removed closes the session,
			// so no inert is left behind. An element added beside the dialog's ancestor chain while it is open (a
			// script-injected banner) is made inert too and released on close (fix round 1, review m3).
			window.addEventListener( 'pagehide', session.onPageHide );
			if ( typeof window.MutationObserver === 'function' ) {
				session.observer = new window.MutationObserver( ( records ) => {
					if ( ! dialog.isConnected ) {
						close( dialog );
						return;
					}
					for ( const record of records ) {
						for ( const node of record.addedNodes ) {
							if ( isLateSibling( node, dialog, document.body ) ) {
								node.setAttribute( 'inert', '' );
								session.inert.push( node );
							}
						}
					}
				} );
				session.observer.observe( document.body, { childList: true, subtree: true } );
			}
			( dialog.querySelector( '[data-autofocus]' ) ?? controls( dialog )[ 0 ] )?.focus();
		},
		close() {
			close( dialogOf( getElement().ref ) );
		},
		prev() {
			go( dialogOf( getElement().ref ), -1 );
		},
		next() {
			go( dialogOf( getElement().ref ), 1 );
		},
		backdrop: syncEvent( ( event ) => {
			const { ref } = getElement();
			const session = sessions.get( ref );
			// Fix round 1: the click that ends a drag (a swipe from the stage onto the bar or caption lands on the dialog
			// itself, their common ancestor) is not a backdrop click.
			if ( session && ( session.swipeX !== null || session.dragged ) ) {
				session.dragged = false;
				return;
			}
			if ( event.target === ref ) {
				close( ref );
			}
		} ),
		keydown: syncEvent( ( event ) => {
			const { ref } = getElement();
			if ( ! sessions.has( ref ) ) {
				return;
			}
			if ( event.key === 'Escape' ) {
				event.preventDefault();
				close( ref );
			} else if ( event.key === 'ArrowRight' || event.key === 'ArrowLeft' ) {
				// Alt+← is the browser's Back; Ctrl and Meta arrows are its shortcuts too (fix round 1).
				const step = isArrowNavigation( event );
				if ( step ) {
					go( ref, step );
				}
			} else if ( event.key === 'Tab' ) {
				const target = trapTarget( controls( ref ), document.activeElement, event.shiftKey );
				if ( target ) {
					event.preventDefault();
					target.focus();
				}
			}
		} ),
		// swipeStart and swipeEnd only read clientX/clientY: they never call preventDefault(), stopPropagation() or read
		// currentTarget, so they need no withSyncEvent() (D15 scope). The swipe starts on the stage (Lightbox.jsx) and
		// ends wherever the pointer is released inside the dialog (pointerup is bound on the dialog, fix round 1).
		swipeStart( event ) {
			const session = sessions.get( dialogOf( getElement().ref ) );
			if ( session ) {
				session.swipeX = event.clientX;
				session.swipeY = event.clientY;
				session.dragged = false;
			}
		},
		// A pointer the browser cancels (a native drag of selected text, a touch scroll) sends no pointerup: drop the
		// swipe, or the backdrop would wait for it forever (found by the fix round 1 e2e).
		swipeCancel() {
			const session = sessions.get( dialogOf( getElement().ref ) );
			if ( session ) {
				session.swipeX = null;
				session.swipeY = null;
				session.dragged = false;
			}
		},
		swipeEnd( event ) {
			const dialog = dialogOf( getElement().ref );
			const session = sessions.get( dialog );
			if ( ! session || session.swipeX === null ) {
				return;
			}
			const dx = event.clientX - session.swipeX;
			const dy = event.clientY - session.swipeY;
			session.swipeX = null;
			session.swipeY = null;
			// The click that follows this pointerup (same task) must not close the dialog; any later click may.
			session.dragged = isDrag( dx, dy );
			if ( session.dragged ) {
				window.setTimeout( () => {
					session.dragged = false;
				}, 0 );
			}
			const step = swipeStep( dx );
			if ( step ) {
				go( dialog, step );
			}
		},
		more: syncEvent( ( event ) => {
			if ( isModifiedClick( event ) ) {
				return;
			}
			const { ref } = getElement();
			const count = ref?.closest( '.ish-count' );
			// The gallery's lightbox dialog sits between the list and the count (Task 2.3b, as Gallery.jsx).
			let list = count?.previousElementSibling;
			while ( list && list.classList.contains( 'fo-lightbox' ) ) {
				list = list.previousElementSibling;
			}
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
				placed.add( tile );
				tile.focus( { preventScroll: true } );
				clearOfStickyBars( tile );
			}
		} ),
	},
} );
