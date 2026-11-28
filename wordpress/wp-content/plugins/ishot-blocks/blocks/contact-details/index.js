/**
 * Editor registration: the block is rendered on the server (render.php), so the editor shows the
 * same markup through ServerSideRender. Read-only in the canvas (links and buttons are disabled).
 * The contact variant's two notes (ruling R-2-7) are edited in the inspector; an empty note is left out.
 */
import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { Disabled, PanelBody, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';

registerBlockType( metadata.name, {
	edit: ( { attributes, setAttributes } ) => (
		<>
			{ attributes.variant === 'contact' && (
				<InspectorControls>
					<PanelBody title={ __( 'Notes', 'ishot-blocks' ) }>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Note after the address', 'ishot-blocks' ) }
							help={ __( 'Leave empty to show the address alone.', 'ishot-blocks' ) }
							value={ attributes.addressNote }
							onChange={ ( addressNote ) => setAttributes( { addressNote } ) }
						/>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Note under the phone number', 'ishot-blocks' ) }
							help={ __( 'Leave empty to show no note.', 'ishot-blocks' ) }
							value={ attributes.phoneNote }
							onChange={ ( phoneNote ) => setAttributes( { phoneNote } ) }
						/>
					</PanelBody>
				</InspectorControls>
			) }
			<div { ...useBlockProps() }>
				<Disabled>
					<ServerSideRender block={ metadata.name } attributes={ attributes } />
				</Disabled>
			</div>
		</>
	),
	save: () => null,
} );
