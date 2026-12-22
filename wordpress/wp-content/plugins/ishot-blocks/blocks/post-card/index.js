/**
 * Editor registration: the block is rendered on the server (render.php), so the editor shows the same markup through
 * ServerSideRender for each post of the Query Loop (block context postId). A card's content is the post's own; the
 * featured layout's link text and sample-content message are set in the inspector.
 */
import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { Disabled, PanelBody, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';

const Empty = () => <p className="fo-muted small">{ __( 'Journal post card: shown for each post.', 'ishot-blocks' ) }</p>;

registerBlockType( metadata.name, {
	edit: ( { attributes, setAttributes, context } ) => (
		<>
			{ 'featured' === attributes.variant && (
				<InspectorControls>
					<PanelBody title={ __( 'Featured post', 'ishot-blocks' ) }>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Link text', 'ishot-blocks' ) }
							value={ attributes.linkText }
							onChange={ ( linkText ) => setAttributes( { linkText } ) }
						/>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Sample content message', 'ishot-blocks' ) }
							help={ __( 'Shown after "Sample content." while the post is a placeholder.', 'ishot-blocks' ) }
							value={ attributes.notice }
							onChange={ ( notice ) => setAttributes( { notice } ) }
						/>
					</PanelBody>
				</InspectorControls>
			) }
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
