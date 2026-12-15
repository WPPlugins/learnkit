/**
 * LearnKit Blocks — Editor Script
 *
 * Registers the LearnKit block category group and adds inspector panel
 * support for conditional display (visibility attribute) across all blocks.
 */

( function ( blocks, element, blockEditor, components ) {
	var el            = element.createElement;
	var addFilter     = wp.hooks.addFilter;
	var InspectorControls = blockEditor.InspectorControls;
	var PanelBody     = components.PanelBody;
	var SelectControl = components.SelectControl;
	var Fragment      = element.Fragment;

	// LearnKit blocks that support conditional display — only the registered
	// ones, provided by PHP (GutenbergBlocks::editor_assets()).
	var LK_BLOCKS_WITH_VISIBILITY = ( window.learnkitBlocksEditor && window.learnkitBlocksEditor.visibilityBlocks ) || [
		'learnkit/course-grid',
		'learnkit/enrollment-button',
		'learnkit/progress-bar',
	];

	/**
	 * Add visibility attribute to supported blocks.
	 */
	addFilter(
		'blocks.registerBlockType',
		'learnkit/add-visibility-attribute',
		function ( settings, name ) {
			if ( LK_BLOCKS_WITH_VISIBILITY.indexOf( name ) === -1 ) {
				return settings;
			}
			settings.attributes = Object.assign( settings.attributes || {}, {
				visibility: { type: 'string', default: 'all' },
			} );
			return settings;
		}
	);

	/**
	 * Add Visibility panel to the inspector for supported blocks.
	 */
	addFilter(
		'editor.BlockEdit',
		'learnkit/add-visibility-control',
		function ( BlockEdit ) {
			return function ( props ) {
				if ( LK_BLOCKS_WITH_VISIBILITY.indexOf( props.name ) === -1 ) {
					return el( BlockEdit, props );
				}

				return el(
					Fragment,
					null,
					el( BlockEdit, props ),
					el(
						InspectorControls,
						null,
						el(
							PanelBody,
							{ title: 'LearnKit: Conditional Display', initialOpen: false },
							el( SelectControl, {
								label: 'Show This Block To',
								value: props.attributes.visibility || 'all',
								options: [
									{ label: 'Everyone',              value: 'all' },
									{ label: 'Logged-in users only',  value: 'logged_in' },
									{ label: 'Enrolled users only',   value: 'enrolled' },
									{ label: 'Non-enrolled only',     value: 'not_enrolled' },
								],
								onChange: function ( val ) {
									props.setAttributes( { visibility: val } );
								},
							} )
						)
					)
				);
			};
		}
	);

} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components
);
