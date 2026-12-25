/**
 * The page's settings, printed by Frontend\Blocks::shell(): { rest, nonce?, timezoneLabel, whatsapp, email, phone,
 * privacyUrl, loginUrl }. `nonce` is there for signed-in visitors only. Every view.js imports this file, so request()
 * knows the site's API address.
 *
 * Kept apart from api.js because @wordpress/interactivity exists only in the browser.
 */
import { getConfig } from '@wordpress/interactivity';
import { setRest } from './api.js';

export const settings = getConfig( 'ishot/booking' );

setRest( settings.rest );
