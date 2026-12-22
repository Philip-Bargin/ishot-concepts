/**
 * Editor registration: the block is rendered on the server (render.php), so the editor shows the same markup through
 * ServerSideRender, read-only in the canvas, for the post being edited (block context postId). Its content is the
 * post's own (featured image, gallery, excerpt, category, location: edited in the post's fields), and the template
 * that places it sets the variant. Only the byline's initials and name are edited here (sidebar). In a template there is no post, so the canvas shows a
 * short description instead of an empty box.
 */
import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { Disabled, PanelBody, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';

const Empty = () => <p className="fo-muted small">{ __( 'Post details: shown on each project or journal post.', 'ishot-blocks' ) }</p>;

registerBlockType( metadata.name, {
	edit: ( { attributes, setAttributes, context } ) => (
		<div { ...useBlockProps() }>
			{ 'byline' === attributes.variant && (
				<InspectorControls>
					<PanelBody title={ __( 'Byline', 'ishot-blocks' ) }>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Name', 'ishot-blocks' ) }
							value={ attributes.name }
							onChange={ ( name ) => setAttributes( { name } ) }
						/>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Initials in the circle', 'ishot-blocks' ) }
							value={ attributes.initials }
							onChange={ ( initials ) => setAttributes( { initials } ) }
						/>
					</PanelBody>
				</InspectorControls>
			) }
			<Disabled>
				<ServerSideRender
					block={ metadata.name }
					attributes={ attributes }
					urlQueryArgs={ context.postId ? { post_id: context.postId } : {} }
					EmptyResponsePlaceholder={ Empty }
				/>
			</Disabled>
		</div>
	),
	save: () => null,
} );
