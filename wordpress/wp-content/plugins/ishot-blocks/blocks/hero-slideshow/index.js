/**
 * Editor for ishot/hero-slideshow: a real edit UI (the owner edits the hero's words and photos), drawn with the same
 * design-system classes as the server markup (render.php), so the canvas shows the hero's frame. Nothing moves in the
 * editor: slide 1 is shown and the controls are drawn still, out of the tab order (the module that plays the slides runs on the front end
 * only). Words are edited in place (rich text with no formats: the server prints plain text); the photos are chosen
 * and ordered in the media library's gallery (reorder and remove there); both button links use the link control in
 * the inspector, with the variant and the screen-reader label. The block saves nothing but its attributes.
 */
import { registerBlockType } from '@wordpress/blocks';
import {
	BlockControls,
	InspectorControls,
	MediaUpload,
	MediaUploadCheck,
	RichText,
	useBlockProps,
	__experimentalLinkControl as LinkControl,
} from '@wordpress/block-editor';
import { Button, PanelBody, SelectControl, TextControl, ToolbarButton, ToolbarGroup } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { Fragment } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import metadata from './block.json';
import { focusOf, removeSlides, replaceFirstSlide } from './edit-helpers.js';

const NO_FORMATS = [];

/** The Lucide play icon as the server prints it (Icons::svg( 'play' )): the controls are drawn paused. */
const PlayIcon = () => (
	<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="square" strokeLinejoin="round" className="lucide lucide-play" aria-hidden="true" focusable="false">
		<polygon points="6 3 20 12 6 21 6 3" />
	</svg>
);

function Cover( { media } ) {
	if ( ! media?.source_url ) {
		return null;
	}
	const url = media.media_details?.sizes?.large?.source_url || media.source_url;
	const objectPosition = focusOf( media );
	return <img className="ish-cover" src={ url } alt={ media.alt_text || '' } style={ objectPosition ? { objectPosition } : undefined } />;
}

function ButtonLink( { label, value, onChange } ) {
	return (
		<PanelBody title={ label } initialOpen={ false }>
			<LinkControl
				value={ value.url ? { url: value.url } : null }
				settings={ [] }
				onChange={ ( next ) => onChange( { ...value, url: next?.url ?? '' } ) }
				onRemove={ () => onChange( { ...value, url: '' } ) }
			/>
			<p className="components-base-control__help">{ __( 'Edit the button text on the hero itself. A button is not shown on the site when it has no text, or when its link is not a page on this site, a web address, an email address or a phone number (tel:).', 'ishot-blocks' ) }</p>
		</PanelBody>
	);
}

function Edit( { attributes, setAttributes } ) {
	const { variant, slides, label, eyebrow, titleLines, tagline, primary, secondary } = attributes;
	const isStatic = variant === 'static';
	const ids = isStatic ? slides.slice( 0, 1 ) : slides;
	const media = useSelect( ( select ) => ids.map( ( id ) => select( coreStore ).getMedia( id, { context: 'view' } ) ), [ ids.join( ',' ) ] );
	const lines = titleLines.length ? titleLines : [ '' ];
	const setLine = ( i, value ) => setAttributes( { titleLines: lines.map( ( l, j ) => ( j === i ? value : l ) ) } );
	const blockProps = useBlockProps( { className: 'fo-hero ish-on-photo' } );

	const picker = ( render ) => (
		<MediaUploadCheck>
			<MediaUpload
				allowedTypes={ [ 'image' ] }
				gallery={ ! isStatic }
				multiple={ ! isStatic }
				value={ isStatic ? slides[ 0 ] : slides }
				title={ isStatic ? __( 'Hero image', 'ishot-blocks' ) : __( 'Hero slides', 'ishot-blocks' ) }
				onSelect={ ( picked ) => {
					if ( isStatic ) {
						// The chosen image replaces slide 1; the other slides are kept for a switch back to the slideshow.
						setAttributes( { slides: replaceFirstSlide( slides, picked?.id ) } );
						return;
					}
					const list = Array.isArray( picked ) ? picked : [ picked ];
					setAttributes( { slides: list.map( ( m ) => m.id ).filter( Boolean ) } );
				} }
				render={ render }
			/>
		</MediaUploadCheck>
	);
	const pickLabel = isStatic
		? ( slides.length ? __( 'Replace image', 'ishot-blocks' ) : __( 'Choose image', 'ishot-blocks' ) )
		: ( slides.length ? __( 'Edit slides', 'ishot-blocks' ) : __( 'Choose slides', 'ishot-blocks' ) );

	const button = ( key, modifier, value, placeholder ) => (
		<RichText
			tagName="span"
			className={ `fo-btn ${ modifier }` }
			value={ value.text }
			allowedFormats={ NO_FORMATS }
			withoutInteractiveFormatting
			disableLineBreaks
			placeholder={ placeholder }
			aria-label={ placeholder }
			onChange={ ( text ) => setAttributes( { [ key ]: { ...value, text } } ) }
		/>
	);

	return (
		<>
			<BlockControls>
				<ToolbarGroup>{ picker( ( { open } ) => <ToolbarButton onClick={ open }>{ pickLabel }</ToolbarButton> ) }</ToolbarGroup>
			</BlockControls>
			<InspectorControls>
				<PanelBody title={ __( 'Hero', 'ishot-blocks' ) }>
					<p className="components-base-control__help">{ __( 'Use once per page, at the top: its title is the page’s main heading.', 'ishot-blocks' ) }</p>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Variant', 'ishot-blocks' ) }
						value={ variant }
						options={ [
							{ value: 'slideshow', label: __( 'Slideshow', 'ishot-blocks' ) },
							{ value: 'static', label: __( 'Static image', 'ishot-blocks' ) },
						] }
						help={ __( 'Switching keeps your slides and title lines: the static image is the first slide and its title is the lines joined. Editing the static title makes it one line.', 'ishot-blocks' ) }
						onChange={ ( next ) => setAttributes( { variant: next } ) }
					/>
					{ ! isStatic && (
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Slideshow label (read by screen readers)', 'ishot-blocks' ) }
							placeholder={ __( 'Featured work', 'ishot-blocks' ) }
							value={ label }
							onChange={ ( next ) => setAttributes( { label: next } ) }
						/>
					) }
				</PanelBody>
				<PanelBody title={ isStatic ? __( 'Image', 'ishot-blocks' ) : __( 'Slides', 'ishot-blocks' ) }>
					<p>
						{ isStatic
							? ( slides.length ? __( 'One image chosen.', 'ishot-blocks' ) : __( 'No image chosen.', 'ishot-blocks' ) )
							: sprintf(
								/* translators: %d: number of slides. */
								__( '%d slide(s). Reorder or remove them in the gallery.', 'ishot-blocks' ),
								slides.length
							) }
					</p>
					{ isStatic && slides.length > 1 && (
						<p className="components-base-control__help ish-hero-kept-slides">
							{ sprintf(
								/* translators: %d: number of slideshow slides kept besides the static image. */
								_n(
									'%d more slide is kept for the slideshow variant. Replace image keeps it; Remove image removes it too.',
									'%d more slides are kept for the slideshow variant. Replace image keeps them; Remove image removes them too.',
									slides.length - 1,
									'ishot-blocks'
								),
								slides.length - 1
							) }
						</p>
					) }
					{ picker( ( { open } ) => (
						<Button variant="secondary" onClick={ open }>
							{ pickLabel }
						</Button>
					) ) }
					{ slides.length > 0 && (
						<Button variant="tertiary" isDestructive onClick={ () => setAttributes( { slides: removeSlides() } ) }>
							{ isStatic ? __( 'Remove image', 'ishot-blocks' ) : __( 'Remove all slides', 'ishot-blocks' ) }
						</Button>
					) }
				</PanelBody>
				{ ! isStatic && (
					<PanelBody title={ __( 'Title lines', 'ishot-blocks' ) } initialOpen={ false }>
						<p>{ __( 'Each line of the title starts on its own line.', 'ishot-blocks' ) }</p>
						<Button variant="secondary" onClick={ () => setAttributes( { titleLines: [ ...lines, '' ] } ) }>
							{ __( 'Add a line', 'ishot-blocks' ) }
						</Button>
						{ lines.length > 1 && (
							<Button variant="tertiary" onClick={ () => setAttributes( { titleLines: lines.slice( 0, -1 ) } ) }>
								{ __( 'Remove the last line', 'ishot-blocks' ) }
							</Button>
						) }
					</PanelBody>
				) }
				<ButtonLink label={ __( 'Primary button link', 'ishot-blocks' ) } value={ primary } onChange={ ( next ) => setAttributes( { primary: next } ) } />
				<ButtonLink label={ __( 'Secondary button link', 'ishot-blocks' ) } value={ secondary } onChange={ ( next ) => setAttributes( { secondary: next } ) } />
			</InspectorControls>
			<section { ...blockProps }>
				<div className="fo-hero__media">
					{ isStatic
						? <Cover media={ media[ 0 ] } />
						: ids.map( ( id, i ) => (
							<div key={ `${ id }-${ i }` } className={ `ish-slide${ i === 0 ? ' is-active' : '' }` } aria-hidden={ i === 0 ? undefined : 'true' }>
								<Cover media={ media[ i ] } />
							</div>
						) ) }
				</div>
				<div className="fo-hero__body">
					<div className="fo-container ish-hero__inner">
						<RichText
							tagName="p"
							className="fo-eyebrow"
							value={ eyebrow }
							allowedFormats={ NO_FORMATS }
							disableLineBreaks
							placeholder={ __( 'Eyebrow (optional)', 'ishot-blocks' ) }
							aria-label={ __( 'Eyebrow', 'ishot-blocks' ) }
							onChange={ ( next ) => setAttributes( { eyebrow: next } ) }
						/>
						{ isStatic ? (
							<RichText
								tagName="h1"
								className="ish-display-xl"
								value={ titleLines.join( ' ' ) }
								allowedFormats={ NO_FORMATS }
								disableLineBreaks
								placeholder={ __( 'Title', 'ishot-blocks' ) }
								aria-label={ __( 'Title', 'ishot-blocks' ) }
								onChange={ ( next ) => {
									if ( next !== titleLines.join( ' ' ) ) {
										setAttributes( { titleLines: [ next ] } );
									}
								} }
							/>
						) : (
							<h1 className="fo-hero__title">
								{ lines.map( ( line, i ) => (
									<Fragment key={ i }>
										{ i > 0 && ' ' }
										<RichText
											tagName="span"
											className="ish-hero__line"
											value={ line }
											allowedFormats={ NO_FORMATS }
											disableLineBreaks
											/* translators: %d: title line number. */
											placeholder={ sprintf( __( 'Title line %d', 'ishot-blocks' ), i + 1 ) }
											aria-label={ sprintf( __( 'Title line %d', 'ishot-blocks' ), i + 1 ) }
											onChange={ ( next ) => setLine( i, next ) }
										/>
									</Fragment>
								) ) }
							</h1>
						) }
						<div className="fo-hero__row">
							<RichText
								tagName="p"
								className="small ish-hero__tagline"
								value={ tagline }
								allowedFormats={ NO_FORMATS }
								disableLineBreaks
								placeholder={ __( 'Tagline (optional)', 'ishot-blocks' ) }
								aria-label={ __( 'Tagline', 'ishot-blocks' ) }
								onChange={ ( next ) => setAttributes( { tagline: next } ) }
							/>
							<div className="ish-actions">
								{ button( 'primary', 'fo-btn--primary', primary, __( 'Primary button text', 'ishot-blocks' ) ) }
								{ button( 'secondary', 'fo-btn--outline', secondary, __( 'Secondary button text (optional)', 'ishot-blocks' ) ) }
							</div>
						</div>
						{ ! isStatic && ids.length > 1 && (
							<div className="ish-hero__controls" aria-hidden="true">
								<button type="button" className="fo-icon-btn" tabIndex={ -1 }>
									<PlayIcon />
								</button>
								<div className="fo-dots">
									{ ids.map( ( id, i ) => (
										<button key={ `${ id }-${ i }` } type="button" tabIndex={ -1 } aria-current={ i === 0 ? 'true' : undefined } />
									) ) }
								</div>
							</div>
						) }
					</div>
				</div>
			</section>
		</>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => null,
} );
