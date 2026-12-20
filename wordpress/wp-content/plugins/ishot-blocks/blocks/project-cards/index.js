/**
 * Editor registration: the block is rendered on the server (render.php), so the editor shows the same markup through
 * ServerSideRender, read-only in the canvas. Its content comes from the published projects (edited in wp-admin), and
 * the page or template that places it sets which ones, so nothing is edited here. The current post id is passed so the
 * previous/next variant renders around it.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { Disabled } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';

registerBlockType( metadata.name, {
	edit: ( { attributes, context } ) => (
		<div { ...useBlockProps() }>
			<Disabled>
				<ServerSideRender
					block={ metadata.name }
					attributes={ attributes }
					urlQueryArgs={ context.postId ? { post_id: context.postId } : {} }
				/>
			</Disabled>
		</div>
	),
	save: () => null,
} );
