/**
 * Pure helpers of the ishot/project-gallery lightbox (view.js; Task 2.3b), kept apart so they run under `node --test`
 * (tests/blocks/gallery-lightbox.test.mjs). The rules are the prototype's Lightbox.jsx and useFocusTrap (hooks.js) at
 * eafae59.
 */
import { pad2 } from './paging.js';

/** Lightbox.jsx SWIPE_MIN: a horizontal pointer swipe of at least this many CSS pixels navigates. */
export const SWIPE_MIN = 50;

/** hooks.js FOCUSABLE: the elements the focus trap cycles through. */
export const FOCUSABLE =
	'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/** A server template ("%1$s / %2$s · %3$s") with its numbered placeholders replaced, each value inserted literally. */
export const format = ( template, ...values ) =>
	String( template ).replace( /%(\d+)\$s/g, ( match, n ) => ( values[ n - 1 ] === undefined ? match : String( values[ n - 1 ] ) ) );

/** Lightbox.jsx counter: "NN / NN · label" (index is 0-based). */
export const counterText = ( template, index, total, label ) => format( template, pad2( index + 1 ), pad2( total ), label );

/** Lightbox.jsx aria-label: "{label} photograph, N of M" (index is 0-based). */
export const nameText = ( template, label, index, total ) => format( template, label, index + 1, total );

/**
 * Fix round 1 (WCAG 4.1.3): what the dialog's polite live region says after navigating: the new name, then the photo's
 * alt text (the caption is aria-hidden, as in the prototype).
 */
export const announceText = ( template, item, index, total ) => {
	const name = nameText( template, item.label, index, total );
	return item.alt ? `${ name }. ${ item.alt }` : name;
};

/** A pointer that moved this many CSS pixels or more (either axis) was dragged, not clicked. */
export const DRAG_MIN = 5;

/** Fix round 1: whether a pointer movement was a drag, so the click that ends it must not close the dialog. */
export const isDrag = ( dx, dy ) => Math.abs( dx ) >= DRAG_MIN || Math.abs( dy ) >= DRAG_MIN;

/**
 * Fix round 1: 1 or -1 for ←/→ (Lightbox.jsx), 0 for any other key or when Alt, Ctrl or Meta is held (Alt+← is the
 * browser's Back, Ctrl/Meta+arrows are text and tab shortcuts).
 */
export const isArrowNavigation = ( event ) => {
	if ( event.altKey || event.ctrlKey || event.metaKey ) {
		return 0;
	}
	if ( event.key === 'ArrowRight' ) {
		return 1;
	}
	return event.key === 'ArrowLeft' ? -1 : 0;
};

/** Lightbox.jsx go(): the index `step` away, wrapping both ways. */
export const wrap = ( index, step, total ) => ( total > 0 ? ( ( ( index + step ) % total ) + total ) % total : 0 );

/** Lightbox.jsx onPointerUp: 1 (next) for a swipe left, -1 (previous) for a swipe right, 0 under SWIPE_MIN. */
export const swipeStep = ( dx ) => ( Math.abs( dx ) >= SWIPE_MIN ? ( dx < 0 ? 1 : -1 ) : 0 );

/**
 * The items of the tiles currently shown (Portfolio.jsx passes `visible` to Gallery): `hidden[i]` is whether tile i is
 * hidden. `positions` maps each lightbox index back to its tile.
 */
export function visibleItems( items, hidden ) {
	const out = { items: [], positions: [] };
	hidden.forEach( ( isHidden, i ) => {
		if ( ! isHidden && i < items.length ) {
			out.items.push( items[ i ] );
			out.positions.push( i );
		}
	} );
	return out;
}

/**
 * useFocusTrap's Tab rule (hooks.js at eafae59): the element to move focus to, or null to let the browser move it. Tab on
 * the last control wraps to the first, Shift+Tab on the first to the last. Focus anywhere else that is not a control is
 * treated as an end too (Tab → first, Shift+Tab → last). Since Task 2.3c (D23) that is above all the dialog itself: the
 * open dialog has tabindex="-1", so a click on its photo, caption or counter focuses the dialog (before, it focused the
 * skip link's target `<main tabindex=-1>` outside the dialog, the root defect). From the dialog the browser's own Tab
 * would reach Close, but its Shift+Tab would leave for the browser's toolbar, so both are handled here. It also stays as
 * the safety net for focus the browser drops on `<body>` (for example when the focused control is removed or disabled).
 */
export function trapTarget( list, active, backwards ) {
	if ( ! list.length ) {
		return null;
	}
	const first = list[ 0 ];
	const last = list[ list.length - 1 ];
	if ( ! list.includes( active ) ) {
		return backwards ? last : first;
	}
	if ( backwards && active === first ) {
		return last;
	}
	if ( ! backwards && active === last ) {
		return first;
	}
	return null;
}

/**
 * Task 2.3c (D27): the elements to make `inert` while `dialog` is open, so the page behind the modal dialog cannot be
 * reached by Tab, a pointer or a screen reader's virtual cursor. Walking from the dialog up to `root` (the body), each
 * ancestor's other element children are listed; the dialog and its ancestors stay live, and the dialog is not moved
 * (the markup stays the prototype's). Elements that are already inert are left out, so the caller removes exactly the
 * inert it added and the page's own inert survives. A dialog that is not inside `root` gives nothing.
 */
export function inertTargets( dialog, root ) {
	const out = [];
	let node = dialog;
	while ( node && node !== root ) {
		const parent = node.parentElement;
		if ( ! parent ) {
			return [];
		}
		for ( const sibling of parent.children ) {
			if ( sibling !== node && ! sibling.hasAttribute( 'inert' ) ) {
				out.push( sibling );
			}
		}
		node = parent;
	}
	return node === root ? out : [];
}

/**
 * Fix round 1 (review m3): whether `node`, just added to the document, is a new element child of one of the dialog's
 * strict ancestors (up to and including `root`, the body), outside the chain, and not inert already: the page behind
 * gained an element that must be inert too. Review r1 M1: `contains` is inclusive, so a node added to the dialog itself
 * (its parent is the dialog) or anywhere inside it is excluded explicitly; the dialog's content always stays live.
 */
export const isLateSibling = ( node, dialog, root ) => {
	const parent = node?.parentElement;
	return (
		node?.nodeType === 1 &&
		!! parent &&
		! node.hasAttribute( 'inert' ) &&
		! node.contains( dialog ) &&
		! dialog.contains( parent ) &&
		parent.contains( dialog ) &&
		root.contains( parent )
	);
};
