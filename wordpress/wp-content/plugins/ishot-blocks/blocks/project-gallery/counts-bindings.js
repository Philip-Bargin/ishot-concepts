/**
 * Editor side of the plugin's `ishot/counts` block-bindings source (src/CountsBinding.php; Task 3.2, owner decision
 * Q-3 (b)). Without getValues, the editor shows the source's label in place of a bound value, so a stats figure would
 * read "iShot live counts". The values are the server's own live counts, printed before this script as
 * `window.ishotCountsBindings` (CountsBinding::editorData()); a count of 0 gives '' (the front end then leaves that stat
 * out). Read-only: the figures are counted, never typed.
 * Built as the third editorScript of ishot/project-gallery, because the build compiles block.json entries only.
 */
import { registerBlockBindingsSource } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';

const values = () => ( typeof window !== 'undefined' && window.ishotCountsBindings ) || {};

registerBlockBindingsSource( {
	name: 'ishot/counts',
	label: __( 'iShot live counts', 'ishot-blocks' ),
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
	canUserEditValue() {
		return false;
	},
} );
