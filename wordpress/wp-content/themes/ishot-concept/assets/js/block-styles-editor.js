/**
 * Editor canvas: a block using one of the theme's block styles gets the same design-system class on its block
 * wrapper as inc/BlockStyles.php gives it on the front end, so the canvas shows the real design-system CSS.
 * Plain JavaScript, no build step; enqueued on enqueue_block_editor_assets with window.ishotBlockStyles
 * (block => style => classes, from IShot\Theme\BlockStyles::editorClasses()) printed before it.
 */
( function ( wp, map ) {
	if ( ! wp || ! wp.hooks || ! wp.compose || ! wp.element || ! map ) {
		return;
	}
	const { createElement } = wp.element;

	/** The style name in a className (`is-style-{name}`), or ''. */
	const styleOf = ( className ) => {
		const match = /(?:^|\s)is-style-([a-z0-9-]+)(?:\s|$)/.exec( className || '' );
		return match ? match[ 1 ] : '';
	};

	const withStyleClass = wp.compose.createHigherOrderComponent(
		( BlockListBlock ) => ( props ) => {
			const classes = ( map[ props.name ] || {} )[ styleOf( props.attributes && props.attributes.className ) ];
			if ( ! classes ) {
				return createElement( BlockListBlock, props );
			}
			const wrapperProps = props.wrapperProps || {};
			return createElement( BlockListBlock, {
				...props,
				wrapperProps: { ...wrapperProps, className: [ wrapperProps.className, classes ].filter( Boolean ).join( ' ' ) },
			} );
		},
		'withIshotBlockStyleClass'
	);

	wp.hooks.addFilter( 'editor.BlockListBlock', 'ishot/block-style-classes', withStyleClass );
} )( window.wp, window.ishotBlockStyles );
