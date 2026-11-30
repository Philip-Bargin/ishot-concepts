/**
 * Editor registration: the gallery is rendered on the server (render.php), so the editor shows the same markup through
 * ServerSideRender, read-only in the canvas. The photos are the media library's category-tagged images (their order is
 * the media library's), so nothing is edited here but the mode, the category and, for recent work, how many to show.
 */
import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { Disabled, PanelBody, SelectControl, __experimentalNumberControl as NumberControl } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';

const MODES = [
	{ value: 'recent', label: __( 'Recent work (photos only)', 'ishot-blocks' ) },
	{ value: 'portfolio', label: __( 'Portfolio (filter, count, Load more)', 'ishot-blocks' ) },
];

function Edit( { attributes, setAttributes } ) {
	const terms = useSelect(
		( select ) => select( coreStore ).getEntityRecords( 'taxonomy', 'ishot_category', { per_page: -1, orderby: 'id', order: 'asc', context: 'view' } ),
		[]
	);
	const categories = [
		{ value: '', label: __( 'All categories', 'ishot-blocks' ) },
		...( terms || [] ).map( ( term ) => ( { value: term.slug, label: term.name } ) ),
	];

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Gallery', 'ishot-blocks' ) }>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Mode', 'ishot-blocks' ) }
						value={ attributes.mode }
						options={ MODES }
						onChange={ ( mode ) => setAttributes( { mode } ) }
					/>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Category', 'ishot-blocks' ) }
						help={ __( 'On a category page the page’s own category is used instead.', 'ishot-blocks' ) }
						value={ attributes.category }
						options={ categories }
						onChange={ ( category ) => setAttributes( { category } ) }
					/>
					{ attributes.mode === 'recent' && (
						<NumberControl
							__next40pxDefaultSize
							label={ __( 'Number of photos (0 = all)', 'ishot-blocks' ) }
							min={ 0 }
							value={ attributes.limit }
							onChange={ ( value ) => setAttributes( { limit: Math.max( 0, parseInt( value, 10 ) || 0 ) } ) }
						/>
					) }
				</PanelBody>
			</InspectorControls>
			<div { ...useBlockProps() }>
				<Disabled>
					<ServerSideRender block={ metadata.name } attributes={ attributes } />
				</Disabled>
			</div>
		</>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => null,
} );
