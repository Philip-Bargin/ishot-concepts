/**
 * Editor canvas: a block using one of the theme's block styles gets the same design-system class on its block
 * wrapper as inc/BlockStyles.php gives it on the front end, so the canvas shows the real design-system CSS.
 * Plain JavaScript, no build step; enqueued on enqueue_block_editor_assets with, printed before it:
 * - window.ishotBlockStyles: block => style => classes (IShot\Theme\BlockStyles::editorClasses());
 * - window.ishotStrip: the strip's image figure classes, the tall image's position and the owner help text
 *   (BlockStyles::stripEditorConfig()).
 * As on the front end:
 * - each image in a strip gallery gets `fo-img ish-r-strip`, the middle one of five `fo-img ish-r-tall`;
 * - a styled or strip image takes its attachment's `focus` meta as object-position (editor.css reads the
 *   --ishot-focus custom property set here), unless the image has its own size or aspect ratio (the front end then
 *   keeps core's inline style).
 * The gallery inspector shows the strip help text (five-photo design, decorative photos) while the style is applied.
 */
( function ( wp, map, strip ) {
	if ( ! wp || ! wp.hooks || ! wp.compose || ! wp.element || ! wp.data || ! map ) {
		return;
	}
	const { createElement, Fragment } = wp.element;
	const { useSelect } = wp.data;

	/** Same pattern as IShot\Blocks\Media::focus() (two percentages); the REST schema is stricter still. */
	const FOCUS = /^\d{1,3}(\.\d+)?% \d{1,3}(\.\d+)?%$/;

	/** The style name in a className (`is-style-{name}`), or ''. */
	const styleOf = ( className ) => {
		const match = /(?:^|\s)is-style-([a-z0-9-]+)(?:\s|$)/.exec( className || '' );
		return match ? match[ 1 ] : '';
	};

	/** The strip figure classes for the image block clientId, or '' when it is not in a strip gallery. */
	const stripClasses = ( select, clientId ) => {
		const editor = select( 'core/block-editor' );
		const parent = editor.getBlockRootClientId( clientId );
		if ( ! parent || 'core/gallery' !== editor.getBlockName( parent ) ) {
			return '';
		}
		if ( 'strip' !== styleOf( ( editor.getBlockAttributes( parent ) || {} ).className ) ) {
			return '';
		}
		const tall = editor.getBlockCount( parent ) === strip.count && editor.getBlockIndex( clientId ) + 1 === strip.tallIndex;
		return tall ? strip.tall : strip.item;
	};

	const withStyleClass = wp.compose.createHigherOrderComponent(
		( BlockListBlock ) => ( props ) => {
			const attributes = props.attributes || {};
			const isImage = 'core/image' === props.name;
			const inStrip = useSelect( ( select ) => ( isImage && strip ? stripClasses( select, props.clientId ) : '' ), [ isImage, props.clientId ] );
			const classes = [ ( map[ props.name ] || {} )[ styleOf( attributes.className ) ], inStrip ].filter( Boolean ).join( ' ' );
			// Core prints these on the front-end img as an inline style: the img then keeps its own size (no frame
			// fill) and, with any inline style, BlockStyles::focus() adds no object-position. The canvas follows suit.
			const ownSize = !! ( attributes.aspectRatio || attributes.width || attributes.height );
			const ownStyle = ownSize || !! ( attributes.style && ( attributes.style.border || attributes.style.shadow ) );
			const id = attributes.id;
			const focus = useSelect(
				( select ) => {
					if ( ! isImage || ! classes || ! id || ownStyle || ! select( 'core' ) ) {
						return '';
					}
					const media = select( 'core' ).getMedia( id, { context: 'view' } );
					const value = media && media.meta ? media.meta.focus : '';
					return 'string' === typeof value && FOCUS.test( value ) ? value : '';
				},
				[ isImage, classes, id, ownStyle ]
			);
			if ( ! classes ) {
				return createElement( BlockListBlock, props );
			}
			const wrapperProps = props.wrapperProps || {};
			const fill = isImage && ! ownSize ? 'ishot-fill' : '';
			const next = { ...wrapperProps, className: [ wrapperProps.className, classes, fill ].filter( Boolean ).join( ' ' ) };
			if ( focus ) {
				next.style = { ...( wrapperProps.style || {} ), '--ishot-focus': focus };
			}
			return createElement( BlockListBlock, { ...props, wrapperProps: next } );
		},
		'withIshotBlockStyleClass'
	);

	wp.hooks.addFilter( 'editor.BlockListBlock', 'ishot/block-style-classes', withStyleClass );

	// The strip's rules, shown to the owner in the gallery inspector while the style is applied.
	if ( strip && wp.blockEditor && wp.components ) {
		const { InspectorControls } = wp.blockEditor;
		const { PanelBody } = wp.components;
		const withStripHelp = wp.compose.createHigherOrderComponent(
			( BlockEdit ) => ( props ) => {
				const edit = createElement( BlockEdit, props );
				if ( 'core/gallery' !== props.name || 'strip' !== styleOf( ( props.attributes || {} ).className ) ) {
					return edit;
				}
				return createElement(
					Fragment,
					null,
					edit,
					createElement(
						InspectorControls,
						null,
						createElement( PanelBody, { title: strip.title }, createElement( 'p', { className: 'ishot-strip-help' }, strip.help ) )
					)
				);
			},
			'withIshotStripHelp'
		);
		wp.hooks.addFilter( 'editor.BlockEdit', 'ishot/strip-help', withStripHelp );
	}
} )( window.wp, window.ishotBlockStyles, window.ishotStrip );
