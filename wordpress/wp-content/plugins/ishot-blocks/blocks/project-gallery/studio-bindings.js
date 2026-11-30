/**
 * Editor side of the plugin's `ishot/studio` block-bindings source (src/StudioBinding.php). Without getValues, the
 * editor shows the source's label in place of a bound value, so a bound button's link would read "iShot studio
 * details". The values are the server's own, printed before this script as `window.ishotStudioBindings`
 * (StudioBinding::editorData()); a key with no value gives '' (the front end then leaves the button out).
 * Built as the second editorScript of ishot/project-gallery, because the build compiles block.json entries only.
 */
import { registerBlockBindingsSource } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';

const values = () => ( typeof window !== 'undefined' && window.ishotStudioBindings ) || {};

registerBlockBindingsSource( {
	name: 'ishot/studio',
	label: __( 'iShot studio details', 'ishot-blocks' ),
	getValues( { bindings } ) {
		const known = values();
		const out = {};
		for ( const [ attribute, binding ] of Object.entries( bindings ) ) {
			const key = binding?.args?.key;
			if ( typeof key === 'string' && Object.prototype.hasOwnProperty.call( known, key ) ) {
				out[ attribute ] = String( known[ key ] ?? '' );
			}
		}
		return out;
	},
} );
