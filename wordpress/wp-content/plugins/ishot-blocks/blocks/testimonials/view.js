/**
 * ishot/testimonials: the prototype's Testimonials behaviour (src/components/Testimonials.jsx:18-24 at eafae59).
 *
 * The server prints the previous/next nav `hidden` (without JavaScript the buttons could do nothing; the track still
 * scrolls by touch, trackpad and keyboard, since it is focusable). On hydration the module reveals the nav; app.css
 * hides it again from 768 px, where the cards sit in a 3-column grid (index.css:256). Previous and next scroll the
 * track by one card width, as the prototype's `step()`: the first card's width (the track's own width when it has no
 * card), smoothly, or instantly for visitors who prefer reduced motion. Scroll snapping (index.css:246-248) lands on the
 * card. Focus is never moved and nothing is announced.
 *
 * The actions read the event target through getElement() only and never call preventDefault(), so they need no
 * withSyncEvent() wrapper (D15 scope).
 */
import { store, getElement } from '@wordpress/interactivity';

const reducedMotion = () => Boolean( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );

function step( dir ) {
	const track = getElement().ref?.closest( '.fo-band' )?.querySelector( '.ish-quotes' );
	if ( ! track ) {
		return;
	}
	const card = track.firstElementChild;
	track.scrollBy( {
		left: dir * ( card ? card.getBoundingClientRect().width : track.clientWidth ),
		behavior: reducedMotion() ? 'auto' : 'smooth',
	} );
}

store( 'ishot/testimonials', {
	actions: {
		prev() {
			step( -1 );
		},
		next() {
			step( 1 );
		},
	},
	callbacks: {
		start() {
			getElement().ref?.querySelector( '.ish-quotes__nav' )?.removeAttribute( 'hidden' );
		},
	},
} );
