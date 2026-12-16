/**
 * ishot/share-links: the prototype's Share behaviour (src/pages/Article.jsx:27-37 at eafae59).
 *
 * Copy link writes the post's permalink (the block context `url`, printed by the server) with the Clipboard API. On
 * success the status line (`role="status"`, so screen readers announce it) says "Link copied." (context `copied`, the
 * server's translation); when the browser refuses or has no Clipboard API, the line stays empty, as the prototype. The
 * action is a generator so the context is still in scope after the promise settles. Focus is never moved.
 *
 * The server prints Copy link `hidden` (without JavaScript it could do nothing); the init callback reveals it only when
 * the Clipboard API exists (it is missing on an insecure origin), so no dead control is shown (fix round 1, M-1).
 *
 * The action never calls preventDefault() and reads no event, so it needs no withSyncEvent() wrapper (D15 scope).
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

store( 'ishot/share-links', {
	actions: {
		*copy() {
			const context = getContext();
			try {
				yield navigator.clipboard.writeText( context.url );
				context.message = context.copied;
			} catch {
				context.message = '';
			}
		},
	},
	callbacks: {
		start() {
			if ( typeof navigator !== 'undefined' && navigator.clipboard && typeof navigator.clipboard.writeText === 'function' ) {
				getElement().ref?.querySelector( '.ish-social > button.fo-icon-btn' )?.removeAttribute( 'hidden' );
			}
		},
	},
} );
