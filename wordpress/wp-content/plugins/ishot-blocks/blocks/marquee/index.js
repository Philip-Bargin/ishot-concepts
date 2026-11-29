/**
 * Editor registration: the block is rendered on the server (render.php), so the editor shows the same (paused)
 * markup through ServerSideRender, read-only in the canvas. The section's accessible name is edited in the inspector.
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
				<PanelBody title={ __( 'Accessibility', 'ishot-blocks' ) }>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Section label (read by screen readers)', 'ishot-blocks' ) }
						help={ __( 'The words come from the portfolio categories. Leave empty for the default name.', 'ishot-blocks' ) }
						placeholder={ __( 'Categories we shoot', 'ishot-blocks' ) }
						value={ attributes.label }
						onChange={ ( label ) => setAttributes( { label } ) }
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
