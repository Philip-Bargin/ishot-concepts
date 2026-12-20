/**
 * Editor registration: rendered on the server (render.php) and shown through ServerSideRender, read-only in the canvas
 * (the embedded map is not interactive while editing). The place is set in the inspector; empty uses the studio
 * address from Booking → Settings.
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
			<InspectorControls>
				<PanelBody title={ __( 'Map', 'ishot-blocks' ) }>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Place', 'ishot-blocks' ) }
						help={ __( 'Leave empty to use the studio address.', 'ishot-blocks' ) }
						value={ attributes.place }
						onChange={ ( place ) => setAttributes( { place } ) }
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...useBlockProps() }>
				<Disabled>
					<ServerSideRender block={ metadata.name } attributes={ attributes } />
				</Disabled>
			</div>
		</>
	),
	save: () => null,
} );
