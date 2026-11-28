/**
 * Editor registration: the block is rendered on the server (render.php), so the editor shows the
 * same markup through ServerSideRender. Read-only in the canvas (links and buttons are disabled).
 * The contact variant's two notes (ruling R-2-7) are edited in the inspector and from a "Notes" toolbar button; an
 * empty note is left out. The toolbar button is what keeps them editable inside a contentOnly section (the Contact page
 * section, D6): there WordPress 6.7 shows the locked section's card in the inspector, not this block's panel, while
 * block toolbar controls stay available (the note attributes have the content role, so the block can be selected).
 */
import { registerBlockType } from '@wordpress/blocks';
import { BlockControls, InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { Disabled, Dropdown, PanelBody, TextControl, ToolbarButton, ToolbarGroup } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';

const NoteFields = ( { attributes, setAttributes } ) => (
	<>
		<TextControl
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			label={ __( 'Note after the address', 'ishot-blocks' ) }
			help={ __( 'Leave empty to show the address alone.', 'ishot-blocks' ) }
			value={ attributes.addressNote }
			onChange={ ( addressNote ) => setAttributes( { addressNote } ) }
		/>
		<TextControl
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			label={ __( 'Note under the phone number', 'ishot-blocks' ) }
			help={ __( 'Leave empty to show no note.', 'ishot-blocks' ) }
			value={ attributes.phoneNote }
			onChange={ ( phoneNote ) => setAttributes( { phoneNote } ) }
		/>
	</>
);

registerBlockType( metadata.name, {
	edit: ( { attributes, setAttributes } ) => (
		<>
			{ attributes.variant === 'contact' && (
				<>
					<InspectorControls>
						<PanelBody title={ __( 'Notes', 'ishot-blocks' ) }>
							<NoteFields attributes={ attributes } setAttributes={ setAttributes } />
						</PanelBody>
					</InspectorControls>
					<BlockControls group="other">
						<ToolbarGroup>
							<Dropdown
								popoverProps={ { placement: 'bottom-start' } }
								renderToggle={ ( { isOpen, onToggle } ) => (
									<ToolbarButton aria-expanded={ isOpen } onClick={ onToggle }>
										{ __( 'Notes', 'ishot-blocks' ) }
									</ToolbarButton>
								) }
								renderContent={ () => (
									<div style={ { minWidth: 280, padding: 16 } }>
										<NoteFields attributes={ attributes } setAttributes={ setAttributes } />
									</div>
								) }
							/>
						</ToolbarGroup>
					</BlockControls>
				</>
			) }
			<div { ...useBlockProps() }>
				<Disabled>
					<ServerSideRender block={ metadata.name } attributes={ attributes } />
				</Disabled>
			</div>
		</>
	),
	save: () => null,
} );
