/**
 * Editor registration: the block is rendered on the server (render.php), so the editor shows the
 * same markup through ServerSideRender, for the post being edited (block context postId). In a
 * template there is no post, so the canvas shows a short description instead of an empty box. The message after
 * "Sample content." is set in the inspector.
 */
import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { Disabled, PanelBody, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';

const Empty = () => <p className="fo-muted small">{ __( 'Sample content notice: shown while this content is a placeholder.', 'ishot-blocks' ) }</p>;

registerBlockType( metadata.name, {
	edit: ( { attributes, setAttributes, context } ) => (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Notice', 'ishot-blocks' ) }>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Message', 'ishot-blocks' ) }
						help={ __( 'Shown after "Sample content." Leave empty for the label alone.', 'ishot-blocks' ) }
						value={ attributes.message }
						onChange={ ( message ) => setAttributes( { message } ) }
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...useBlockProps() }>
				<Disabled>
					<ServerSideRender
						block={ metadata.name }
						attributes={ attributes }
						urlQueryArgs={ context.postId ? { post_id: context.postId } : {} }
						EmptyResponsePlaceholder={ Empty }
					/>
				</Disabled>
			</div>
		</>
	),
	save: () => null,
} );
