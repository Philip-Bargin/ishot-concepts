/**
 * @ishot/reveal: the design system's scroll reveal (src/components/Reveal.jsx at 50e60f4; ruling R-2-3).
 * Plain ES module, unbuilt. Registered by IShot\Blocks\Reveal; markup opts in with
 * data-wp-interactive="ishot/reveal" data-wp-init="callbacks.observe".
 *
 * The server never prints fo-reveal (opacity 0), so without JavaScript nothing is hidden. Here:
 * - under reduced motion the element gets "fo-reveal is-in" at once (shown, no motion);
 * - an element already in view, or a browser without IntersectionObserver, is left as printed (visible);
 * - an element below the fold gets fo-reveal, then is-in once when 15 % of it is visible.
 */
import { store, getElement } from '@wordpress/interactivity';

store( 'ishot/reveal', {
	callbacks: {
		observe() {
			const { ref } = getElement();
			if ( ! ref ) {
				return;
			}
			if ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
				ref.classList.add( 'fo-reveal', 'is-in' );
				return;
			}
			if ( ! ( 'IntersectionObserver' in window ) || ref.getBoundingClientRect().top < window.innerHeight ) {
				return;
			}
			ref.classList.add( 'fo-reveal' );
			const io = new IntersectionObserver(
				( [ entry ] ) => {
					if ( entry.isIntersecting ) {
						ref.classList.add( 'is-in' );
						io.disconnect();
					}
				},
				{ threshold: 0.15 }
			);
			io.observe( ref );
		},
	},
} );
