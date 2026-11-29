/**
 * ishot/marquee: the prototype's Marquee behaviour (src/components/ui.jsx:173-201; ruling R-2-6).
 *
 * The server prints the paused safe state, with the toggle `hidden` (without JavaScript it could do nothing). On
 * hydration the toggle is revealed and the row plays, unless the visitor prefers reduced motion (then it stays paused,
 * and app.css keeps the toggle out of sight, as in the prototype). The toggle swaps the `is-paused` class, the button's label and its play/pause icon. Every
 * play stops itself after `stopAfter` ms (5 minutes, WCAG 2.2.2); a pause cancels that timer.
 *
 * The changes are made directly on the elements: no directive reads reactive state, so nothing re-renders over them.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

const timers = new WeakMap();

function setPlaying( section, playing, context ) {
	const button = section.querySelector( '.ish-marquee__toggle' );
	section.classList.toggle( 'is-paused', ! playing );
	if ( button ) {
		button.setAttribute( 'aria-label', playing ? context.pauseLabel : context.playLabel );
		button.innerHTML = playing ? context.pauseIcon : context.playIcon;
	}
	window.clearTimeout( timers.get( section ) );
	timers.delete( section );
	if ( playing ) {
		const { pauseLabel, playLabel, pauseIcon, playIcon } = context;
		const snapshot = { pauseLabel, playLabel, pauseIcon, playIcon };
		timers.set(
			section,
			window.setTimeout( () => setPlaying( section, false, snapshot ), context.stopAfter )
		);
	}
}

store( 'ishot/marquee', {
	actions: {
		toggle() {
			const { ref } = getElement();
			const section = ref?.closest( '.fo-marquee' );
			if ( section ) {
				setPlaying( section, section.classList.contains( 'is-paused' ), getContext() );
			}
		},
	},
	callbacks: {
		start() {
			const { ref } = getElement();
			if ( ! ref ) {
				return;
			}
			ref.querySelector( '.ish-marquee__toggle' )?.removeAttribute( 'hidden' );
			if ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
				return;
			}
			setPlaying( ref, true, getContext() );
		},
	},
} );
