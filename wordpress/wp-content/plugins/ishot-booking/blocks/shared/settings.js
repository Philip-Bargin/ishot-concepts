/**
 * The one import of a view.js for everything that depends on the page: the settings, request() with the site's API
 * address, and the formats in the site's language. Do not import those from api.js or format.js in a view: without
 * this file they know neither.
 *
 * `settings` is printed by Frontend\Blocks::shell(): { rest, nonce?, timezoneLabel, whatsapp, email, phone,
 * privacyUrl, loginUrl, locale, units }. `nonce` is there for signed-in visitors only.
 *
 * Kept apart from api.js because @wordpress/interactivity exists only in the browser.
 */
import { getConfig } from '@wordpress/interactivity';
import { setRest } from './api.js';
import { setFormat } from './format.js';

export { newKey, request } from './api.js';
export { dateLong, dateShort, duration, later, money, monthName, range, time } from './format.js';

export const settings = getConfig( 'ishot/booking' );

setRest( settings.rest );
setFormat( settings );
