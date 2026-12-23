/**
 * ishot/map (Q-8, owner decision 2026-12-21): "Show map" loads the Google map in place. Nothing is requested from Google
 * before that; without this module the link opens Google Maps.
 */
import { showMap } from './map.js';

for ( const link of document.querySelectorAll( '[data-ishot-map] .ish-map__ask > a' ) ) {
	link.addEventListener( 'click', ( event ) => showMap( event, link ) );
}
