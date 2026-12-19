/**
 * Editor for ishot/founder: a real edit UI (the owner edits the founder's words and photo), drawn with the same
 * design-system classes as the server markup (src/Founder.php), so the canvas shows the section's layout. The name,
 * title and biography are edited in place (rich text with no formats: the server prints plain text); the photo is
 * chosen in the media library (toolbar and inspector); the status toggle and the link are in the inspector. The canvas
 * shows the server's three states: until the profile is approved it carries the placeholder styling and the "Placeholder
 * profile." notice; approved with the biography still to come (empty, or still the placeholder text: D34 b) the
 * biography shows muted with the placeholder text and the "Placeholder biography." notice; approved with a biography,
 * as written. The block saves only attributes.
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
import { Button, Notice, PanelBody, ToggleControl, ToolbarButton, ToolbarGroup } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';

const NO_FORMATS = [];

/** Founder::PLACEHOLDER['bio'], the block.json default. */
const BIO_PLACEHOLDER = metadata.attributes.bio.default;

/** Icons::svg( 'arrow-right' ) and Icons::svg( 'info' ), as the server prints them. */
const ArrowRight = () => (
	<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="square" strokeLinejoin="round" className="lucide lucide-arrow-right" aria-hidden="true" focusable="false">
		<path d="M5 12h14" />
		<path d="m12 5 7 7-7 7" />
	</svg>
);
const Info = () => (
	<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="square" strokeLinejoin="round" className="lucide lucide-info" aria-hidden="true" focusable="false">
		<circle cx="12" cy="12" r="10" />
		<path d="M12 16v-4" />
		<path d="M12 8h.01" />
	</svg>
);

/** The attachment's focus meta as object-position, validated as on the server (Media::focus). */
const focusOf = ( media ) => {
	const focus = media?.meta?.focus;
	return typeof focus === 'string' && /^\d{1,3}(\.\d+)?% \d{1,3}(\.\d+)?%$/.test( focus ) ? focus : undefined;
};

function Portrait( { id, alt } ) {
	const media = useSelect( ( select ) => ( id ? select( coreStore ).getMedia( id, { context: 'view' } ) : null ), [ id ] );
	if ( ! id || ! media?.source_url ) {
		return <span className="fo-img fo-img--ph ish-r-portrait" data-ratio="4:5" aria-hidden="true" />;
	}
	const url = media.media_details?.sizes?.large?.source_url || media.source_url;
	const objectPosition = focusOf( media );
	return (
		<span className="fo-img ish-r-portrait">
			<img src={ url } alt={ alt } style={ objectPosition ? { objectPosition } : undefined } />
		</span>
	);
}

function Edit( { attributes, setAttributes } ) {
	const { status, name, title, bio, photo, linkText, linkUrl } = attributes;
	const ph = status !== 'approved';
	const plain = ( html ) => ( html || '' ).replace( /<[^>]*>/g, '' ).replace( /\s+/g, ' ' ).trim();
	// Founder::data() `pending`: approved, with the biography empty or still the placeholder text.
	const pending = ! ph && ( ! plain( bio ) || plain( bio ) === BIO_PLACEHOLDER );
	const blockProps = useBlockProps( { className: 'fo-section' } );
	let help = __( 'Approved: shown as written. An approved profile without a name is not shown on the site.', 'ishot-blocks' );
	if ( ph ) {
		help = __( 'Placeholder: the profile shows muted, with a "Placeholder profile." notice, until you approve it.', 'ishot-blocks' );
	} else if ( pending ) {
		help = __( 'Approved, biography still to come: the name, title and photo show as written; the biography shows the muted placeholder text with a "Placeholder biography." notice until you write one.', 'ishot-blocks' );
	}

	const picker = ( render ) => (
		<MediaUploadCheck>
			<MediaUpload
				allowedTypes={ [ 'image' ] }
				value={ photo || undefined }
				title={ __( 'Founder photo', 'ishot-blocks' ) }
				onSelect={ ( picked ) => setAttributes( { photo: picked?.id || 0 } ) }
				render={ render }
			/>
		</MediaUploadCheck>
	);
	const pickLabel = photo ? __( 'Replace photo', 'ishot-blocks' ) : __( 'Choose photo', 'ishot-blocks' );
	const text = ( key, tagName, className, value, label, placeholder = label ) => (
		<RichText
			tagName={ tagName }
			className={ className }
			value={ value }
			allowedFormats={ NO_FORMATS }
			withoutInteractiveFormatting
			disableLineBreaks
			placeholder={ placeholder }
			aria-label={ label }
			onChange={ ( next ) => setAttributes( { [ key ]: next } ) }
		/>
	);

	return (
		<>
			<BlockControls>
				<ToolbarGroup>{ picker( ( { open } ) => <ToolbarButton onClick={ open }>{ pickLabel }</ToolbarButton> ) }</ToolbarGroup>
			</BlockControls>
			<InspectorControls>
				<PanelBody title={ __( 'Profile', 'ishot-blocks' ) }>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Approved', 'ishot-blocks' ) }
						checked={ ! ph }
						help={ help }
						onChange={ ( approved ) => setAttributes( { status: approved ? 'approved' : 'placeholder' } ) }
					/>
					{ ! ph && ! plain( name ) && (
						<Notice status="warning" isDismissible={ false }>
							{ __( 'Add a name: until then this section is not shown on the site.', 'ishot-blocks' ) }
						</Notice>
					) }
				</PanelBody>
				<PanelBody title={ __( 'Photo', 'ishot-blocks' ) }>
					<p>{ photo ? __( 'One photo chosen.', 'ishot-blocks' ) : __( 'No photo chosen: the placeholder frame shows.', 'ishot-blocks' ) }</p>
					{ picker( ( { open } ) => (
						<Button variant="secondary" onClick={ open }>
							{ pickLabel }
						</Button>
					) ) }
					{ photo > 0 && (
						<Button variant="tertiary" isDestructive onClick={ () => setAttributes( { photo: 0 } ) }>
							{ __( 'Remove photo', 'ishot-blocks' ) }
						</Button>
					) }
				</PanelBody>
				<PanelBody title={ __( 'Link', 'ishot-blocks' ) } initialOpen={ false }>
					<LinkControl
						value={ linkUrl ? { url: linkUrl } : null }
						settings={ [] }
						onChange={ ( next ) => setAttributes( { linkUrl: next?.url ?? '' } ) }
						onRemove={ () => setAttributes( { linkUrl: '' } ) }
					/>
					<p className="components-base-control__help">{ __( 'Edit the link text on the section itself. The link is not shown when it has no text, or when its address is not a page on this site, a web address, an email address or a phone number (tel:).', 'ishot-blocks' ) }</p>
				</PanelBody>
			</InspectorControls>
			<section { ...blockProps }>
				<div className="fo-container ish-split ish-founder">
					<Portrait id={ photo } alt={ [ plain( name ), plain( title ) ].filter( Boolean ).join( ', ' ) } />
					<div className="ish-stack ish-stack--lg">
						<p className="fo-eyebrow">{ __( 'Meet the founder', 'ishot-blocks' ) }</p>
						<div className="ish-stack">
							{ text( 'name', 'h2', `ish-h3${ ph ? ' ish-placeholder' : '' }`, name, __( 'Name', 'ishot-blocks' ) ) }
							{ text( 'title', 'p', `small${ ph ? ' ish-placeholder' : ' fo-muted' }`, title, __( 'Title', 'ishot-blocks' ) ) }
						</div>
						{ text( 'bio', 'p', `body-lg${ ph || pending ? ' ish-placeholder' : '' }`, bio, __( 'Biography', 'ishot-blocks' ), pending ? BIO_PLACEHOLDER : undefined ) }
						<span className="fo-btn fo-btn--text">
							<RichText
								tagName="span"
								value={ linkText }
								allowedFormats={ NO_FORMATS }
								withoutInteractiveFormatting
								disableLineBreaks
								placeholder={ __( 'Link text', 'ishot-blocks' ) }
								aria-label={ __( 'Link text', 'ishot-blocks' ) }
								onChange={ ( next ) => setAttributes( { linkText: next } ) }
							/>{ ' ' }
							<ArrowRight />
						</span>
						{ ph && (
							<div className="fo-alert ish-alert--info ish-measure">
								<Info />
								<p>
									<strong>{ __( 'Placeholder profile.', 'ishot-blocks' ) }</strong>{ ' ' }
									{ __( "The founder's photo, name, title and biography are still to be supplied.", 'ishot-blocks' ) }
								</p>
							</div>
						) }
						{ pending && (
							<div className="fo-alert ish-alert--info ish-measure">
								<Info />
								<p>
									<strong>{ __( 'Placeholder biography.', 'ishot-blocks' ) }</strong>{ ' ' }
									{ __( "The founder's biography is still to be supplied.", 'ishot-blocks' ) }
								</p>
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
