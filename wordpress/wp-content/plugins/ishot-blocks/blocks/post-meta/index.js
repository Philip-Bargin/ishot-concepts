/**
 * Editor registration: the block is rendered on the server (render.php), so the editor shows the same markup through
 * ServerSideRender, read-only in the canvas, for the post being edited (block context postId). Its content is the
 * post's own (featured image, gallery, excerpt, category, location: edited in the post's fields), and the template
 * that places it sets the variant, so nothing is edited here. In a template there is no post, so the canvas shows a
 * short description instead of an empty box.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { Disabled } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';

const Empty = () => <p className="fo-muted small">{ __( 'Post details: the project’s details, shown on each project.', 'ishot-blocks' ) }</p>;

registerBlockType( metadata.name, {
	edit: ( { attributes, context } ) => (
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
	),
	save: () => null,
} );
