/**
 * ishot/hero-slideshow: the prototype's HeroSlideshow behaviour (src/components/HeroSlideshow.jsx at eafae59).
 *
 * The server prints the safe state: slide 1 active, the others `aria-hidden`, paused ("Play slideshow", play icon),
 * the controls `hidden`. On hydration the module reveals the controls and plays, unless the visitor prefers reduced
 * motion (then it stays paused; the controls still show, as in the prototype). While playing, the next slide becomes
 * active every `interval` ms (the cross-fade is the `.is-active` opacity transition in app.css). Hover or focus inside
 * the hero holds it; leaving releases it (one shared flag, as the prototype's `held`). The button toggles play and
 * pause (label and icon); a dot shows its slide. Every play, automatic or manual, stops itself `stopAfter` ms after
 * that play started, and a pause cancels the running stop (WCAG 2.2.2; as the marquee, ruling R-2-6). The automatic
 * first play stops at 5:00 exactly as the prototype; after a manual play the stop is 5 minutes from that play, so it
 * can come earlier or later than the prototype's single stop 5:00 after page load. Only classes and attributes
 * change: focus is never moved and nothing is announced (no live region), and only the active slide is exposed.
 * `start()` returns its cleanup on every path after the element check (data-wp-init runs it as the effect cleanup when
 * Preact unmounts the element): both timers are cleared. A hero removed from the DOM some other way (no unmount) clears
 * both on its next tick (`isConnected` check in the interval and the stop timeout), so no timer outlives the page section.
 *
 * The changes are made directly on the elements: no directive reads reactive state, so nothing re-renders over them.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

const instances = new WeakMap();

function instance( section ) {
	let s = instances.get( section );
	if ( ! s ) {
		s = { index: 0, playing: false, held: false, timer: 0, stop: 0, ctx: null };
		instances.set( section, s );
	}
	return s;
}

const slidesOf = ( section ) => [ ...section.querySelectorAll( '.fo-hero__media > .ish-slide' ) ];
const dotsOf = ( section ) => [ ...section.querySelectorAll( '.fo-dots > button' ) ];

function show( section, index ) {
	instance( section ).index = index;
	slidesOf( section ).forEach( ( slide, i ) => {
		slide.classList.toggle( 'is-active', i === index );
		if ( i === index ) {
			slide.removeAttribute( 'aria-hidden' );
		} else {
			slide.setAttribute( 'aria-hidden', 'true' );
		}
	} );
	dotsOf( section ).forEach( ( dot, i ) => {
		if ( i === index ) {
			dot.setAttribute( 'aria-current', 'true' );
		} else {
			dot.removeAttribute( 'aria-current' );
		}
	} );
}

/** (Re)starts the advance timer when playing, not held and there is more than one slide, as the prototype's effect. */
function schedule( section ) {
	const s = instance( section );
	window.clearInterval( s.timer );
	s.timer = 0;
	const count = slidesOf( section ).length;
	if ( s.playing && ! s.held && count > 1 ) {
		s.timer = window.setInterval( () => {
			if ( ! section.isConnected ) {
				stop( section ); // removed from the page without a Preact unmount (e.g. by another script)
				return;
			}
			show( section, ( s.index + 1 ) % count );
		}, s.ctx.interval );
	}
}

function setPlaying( section, playing ) {
	const s = instance( section );
	s.playing = playing;
	const button = section.querySelector( '.ish-hero__controls .fo-icon-btn' );
	if ( button ) {
		button.setAttribute( 'aria-label', playing ? s.ctx.pauseLabel : s.ctx.playLabel );
		button.innerHTML = playing ? s.ctx.pauseIcon : s.ctx.playIcon;
	}
	window.clearTimeout( s.stop );
	s.stop = playing
		? window.setTimeout( () => ( section.isConnected ? setPlaying( section, false ) : stop( section ) ), s.ctx.stopAfter )
		: 0;
	schedule( section );
}

function setHeld( section, held ) {
	const s = instance( section );
	if ( s.held !== held ) {
		s.held = held;
		schedule( section );
	}
}

/** Clears both timers (the element left the page). */
function stop( section ) {
	const s = instance( section );
	window.clearInterval( s.timer );
	window.clearTimeout( s.stop );
	s.timer = 0;
	s.stop = 0;
}

const sectionOf = () => getElement().ref?.closest( '.fo-hero' );

store( 'ishot/hero-slideshow', {
	actions: {
		toggle() {
			const section = sectionOf();
			if ( section && instance( section ).ctx ) {
				setPlaying( section, ! instance( section ).playing );
			}
		},
		show() {
			const { ref } = getElement();
			const section = sectionOf();
			if ( section ) {
				const index = dotsOf( section ).indexOf( ref );
				if ( index >= 0 ) {
					show( section, index );
				}
			}
		},
		hold() {
			const section = sectionOf();
			if ( section && instance( section ).ctx ) {
				setHeld( section, true );
			}
		},
		release() {
			const section = sectionOf();
			if ( section && instance( section ).ctx ) {
				setHeld( section, false );
			}
		},
		/** focusout: release only when focus leaves the hero (the prototype's onBlur relatedTarget check). */
		releaseFocus( event ) {
			const section = sectionOf();
			if ( section && instance( section ).ctx && ! section.contains( event?.relatedTarget ?? null ) ) {
				setHeld( section, false );
			}
		},
	},
	callbacks: {
		start() {
			const { ref } = getElement();
			if ( ! ref ) {
				return;
			}
			const { playLabel, pauseLabel, playIcon, pauseIcon, interval, stopAfter } = getContext();
			instance( ref ).ctx = { playLabel, pauseLabel, playIcon, pauseIcon, interval, stopAfter };
			ref.querySelector( '.ish-hero__controls' )?.removeAttribute( 'hidden' );
			if ( ! ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) ) {
				setPlaying( ref, true );
			}
			return () => stop( ref );
		},
	},
} );
