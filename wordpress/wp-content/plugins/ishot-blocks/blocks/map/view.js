/**
 * ishot/map (Q-8, owner decision 2026-12-21): "Show map" loads the Google map in place. Nothing is requested from Google
 * before that.
 */
import { showMap } from './map.js';

for ( const button of document.querySelectorAll( '[data-ishot-map] button' ) ) {
	button.addEventListener( 'click', () => showMap( button ) );
}
