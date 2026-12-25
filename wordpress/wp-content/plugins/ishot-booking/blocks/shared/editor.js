/**
 * Editor registration of the booking blocks. They depend on the visitor and on live availability, so the editor shows a
 * labelled placeholder, not a form that looks as if it could be filled in. The page itself comes from render.php.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { Placeholder } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/** @param {Object} metadata The block's block.json. */
export function registerPlaceholder( metadata ) {
	registerBlockType( metadata.name, {
		edit: () => (
			<div { ...useBlockProps() }>
				<Placeholder icon="calendar-alt" label={ metadata.title } instructions={ __( 'Preview not available here. This block has no settings.', 'ishot-booking' ) } />
			</div>
		),
		save: () => null,
	} );
}
