/**
 * Editor registration: the block is rendered on the server (render.php), so the editor shows the same chips through
 * ServerSideRender, read-only in the canvas. They follow the categories in use, so nothing is edited here.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { Disabled } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';

const Empty = () => <p className="fo-muted small">{ __( 'Category filter: shown once a category has a published post.', 'ishot-blocks' ) }</p>;

registerBlockType( metadata.name, {
	edit: ( { attributes } ) => (
		<div { ...useBlockProps() }>
			<Disabled>
				<ServerSideRender block={ metadata.name } attributes={ attributes } EmptyResponsePlaceholder={ Empty } />
			</Disabled>
		</div>
	),
	save: () => null,
} );
