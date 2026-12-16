/**
 * Editor registration: the block is rendered on the server (render.php), so the editor shows the same markup through
 * ServerSideRender, read-only in the canvas. Testimonials are edited in wp-admin (with the client's consent), so nothing
 * is edited here. While fewer than three approved testimonials with consent exist the block prints nothing, so the
 * canvas explains why the section is empty instead of showing an empty box.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { Disabled } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';

const Empty = () => (
	<p className="fo-muted small">
		{ __( 'Testimonials appear here once at least 3 approved testimonials with client consent are published.', 'ishot-blocks' ) }
	</p>
);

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
