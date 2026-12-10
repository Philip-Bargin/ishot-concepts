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
 * useFocusTrap's Tab rule: the element to move focus to, or null to let the browser move it. Tab on the last control
 * wraps to the first, Shift+Tab on the first to the last; focus outside the list (after a click on the photo, which
 * is not focusable) is brought back in, so Tab never leaves the modal dialog.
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
