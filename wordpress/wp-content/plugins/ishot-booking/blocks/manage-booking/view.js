/**
 * ishot/manage-booking (src/pages/ManageBooking.jsx): the shared panel for the booking of an emailed link. Only this module
 * knows the token; it goes out in a header and nowhere else.
 */
import { getElement, store } from '@wordpress/interactivity';
import { request } from '../shared/settings.js';
import { attachManagePanel } from '../shared/manage-panel.js';
import { takeToken } from './token.js';

const { location, history } = window;

/** Whether the address had a link's token, good or not. Without one, after a reload say, no link is called invalid. */
let hadLink;
let token;

function readLink() {
	hadLink = '' !== location.hash;
	token = takeToken( location, history );
}
readLink();

const send = ( path, options ) => request( path, { ...options, headers: { 'X-Ishot-Manage-Token': token } } );

store( 'ishot/manage-booking', {
	callbacks: {
		start() {
			const panel = attachManagePanel( getElement().ref, {
				load: async () => ( token ? send( '/manage' ) : { kind: hadLink ? 'gone' : 'none' } ),
				change: ( body ) => send( '/manage', { method: 'PATCH', body } ),
				times: ( path, query, options ) => send( `/manage${ path }?${ query }`, options ),
			} );
			panel.open();
			// Another link opened in the same tab changes only the hash. Others are the page's own, such as "Skip to content".
			window.addEventListener( 'hashchange', () => {
				if ( /token/i.test( location.hash ) ) {
					readLink();
					panel.open();
				}
			} );
		},
	},
} );
