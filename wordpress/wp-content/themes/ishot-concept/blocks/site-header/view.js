import { store, getElement } from '@wordpress/interactivity';

// The prototype's useFocusTrap (src/lib/hooks.js): the same selector and behaviour.
const FOCUSABLE =
	'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

// The button that opened the sheet. Not document.activeElement: Safari does not focus a button that is clicked.
let openedBy = null;

/**
 * What to make `inert` while the sheet is open, as behind the photo viewer (inertTargets() in ishot-blocks' lightbox.js):
 * the siblings of the sheet and of each of its ancestors, without those that are inert already.
 */
const pageBehind = ( sheet ) => {
	const out = [];
	for ( let node = sheet; node.parentElement && node !== node.ownerDocument.body; node = node.parentElement ) {
		out.push( ...[ ...node.parentElement.children ].filter( ( el ) => el !== node && ! el.hasAttribute( 'inert' ) ) );
	}
	return out;
};

const { state, actions } = store( 'ishot/site-header', {
	state: {
		isOpen: false,
	},
	actions: {
		open() {
			openedBy = getElement().ref;
			state.isOpen = true;
		},
		close() {
			state.isOpen = false;
		},
	},
	callbacks: {
		/**
		 * Runs on the sheet whenever `isOpen` changes. While open: focus moves inside (to
		 * [data-autofocus] or the first focusable element), Tab and Shift+Tab wrap, Escape closes, the
		 * page behind is inert and the body cannot scroll. The cleanup (on close) undoes that and returns focus to the opener.
		 */
		trap() {
			if ( ! state.isOpen ) {
				return undefined;
			}
			const { ref: root } = getElement();
			if ( ! root ) {
				return undefined;
			}
			const opener = openedBy ?? root.ownerDocument.activeElement;
			const items = () =>
				[ ...root.querySelectorAll( FOCUSABLE ) ].filter(
					( el ) => el.getClientRects().length > 0
				);

			// When the sheet is opened before its region has hydrated, this callback can run while the
			// sheet still carries `hidden` (the bind directive updates it a frame later), and focus() on a
			// hidden element does nothing. Wait for the sheet to render (at most ~30 frames).
			let frame = 0;
			const focusIn = ( tries = 30 ) => {
				if ( root.hidden && tries > 0 ) {
					frame = root.ownerDocument.defaultView.requestAnimationFrame( () => focusIn( tries - 1 ) );
					return;
				}
				( root.querySelector( '[data-autofocus]' ) ?? items()[ 0 ] )?.focus();
			};
			focusIn();

			const onKey = ( e ) => {
				if ( e.key === 'Escape' ) {
					e.preventDefault();
					actions.close();
					return;
				}
				if ( e.key !== 'Tab' ) {
					return;
				}
				const list = items();
				if ( ! list.length ) {
					return;
				}
				// Every Tab is moved here, not only at the ends as in the prototype: Safari's Tab skips links unless the
				// visitor changes a setting, so the last link never had the focus there and Tab left the sheet.
				const at = list.indexOf( root.ownerDocument.activeElement );
				const step = e.shiftKey ? -1 : 1;
				const from = at < 0 && e.shiftKey ? 0 : at;
				e.preventDefault();
				list[ ( from + step + list.length ) % list.length ].focus();
			};

			const { body } = root.ownerDocument;
			const prevOverflow = body.style.overflow;
			body.style.overflow = 'hidden';
			const behind = pageBehind( root );
			behind.forEach( ( el ) => el.setAttribute( 'inert', '' ) );
			// What is added beside the sheet, or beside one of its ancestors, while it is open (a chat button, a notice).
			const late = new root.ownerDocument.defaultView.MutationObserver( ( records ) => {
				for ( const el of records.flatMap( ( { addedNodes } ) => [ ...addedNodes ] ) ) {
					if ( el.nodeType === 1 && ! el.contains( root ) && el.parentElement?.contains( root ) && el.parentElement !== root && ! el.hasAttribute( 'inert' ) ) {
						el.setAttribute( 'inert', '' );
						behind.push( el );
					}
				}
			} );
			late.observe( body, { childList: true, subtree: true } );
			root.ownerDocument.addEventListener( 'keydown', onKey );
			return () => {
				root.ownerDocument.defaultView.cancelAnimationFrame( frame );
				root.ownerDocument.removeEventListener( 'keydown', onKey );
				body.style.overflow = prevOverflow;
				late.disconnect();
				behind.forEach( ( el ) => el.removeAttribute( 'inert' ) ); // before focus(): an inert opener takes none
				if (
					opener instanceof HTMLElement &&
					opener.isConnected
				) {
					opener.focus();
				}
			};
		},
	},
} );
