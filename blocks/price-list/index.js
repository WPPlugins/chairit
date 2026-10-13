/* ChairIt - blok Prijslijst (editor). Geen build-stap nodig: gebruikt de wp-globals. */
( function ( blocks, element, blockEditor, components, ServerSideRender, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var settings = window.chairitPriceListEditor || { categories: [], locations: [] };

	function options( first, items ) {
		return [ { value: 0, label: first } ].concat(
			items.map( function ( item ) {
				return { value: item.id, label: item.name };
			} )
		);
	}

	blocks.registerBlockType( 'chairit/price-list', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;

			function toggle( key, label ) {
				return el( components.ToggleControl, {
					label: label,
					checked: !! attributes[ key ],
					onChange: function ( value ) {
						var update = {};
						update[ key ] = value;
						setAttributes( update );
					},
					__nextHasNoMarginBottom: true,
				} );
			}

			return el(
				element.Fragment,
				null,
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Price list', 'chairit' ) },
						el( components.SelectControl, {
							label: __( 'Show', 'chairit' ),
							value: attributes.audience,
							options: [
								{ value: '', label: __( 'Everything, with tabs', 'chairit' ) },
								{ value: 'women', label: __( 'Women only', 'chairit' ) },
								{ value: 'men', label: __( 'Men only', 'chairit' ) },
								{ value: 'children', label: __( 'Kids only', 'chairit' ) },
							],
							onChange: function ( value ) {
								setAttributes( { audience: value } );
							},
							__nextHasNoMarginBottom: true,
						} ),
						el( components.SelectControl, {
							label: __( 'Category', 'chairit' ),
							value: attributes.categoryId,
							options: options( __( 'All categories', 'chairit' ), settings.categories ),
							onChange: function ( value ) {
								setAttributes( { categoryId: parseInt( value, 10 ) || 0 } );
							},
							__nextHasNoMarginBottom: true,
						} ),
						settings.locations.length > 1 &&
							el( components.SelectControl, {
								label: __( 'Location', 'chairit' ),
								help: __( 'Only treatments offered at this location.', 'chairit' ),
								value: attributes.locationId,
								options: options( __( 'All locations', 'chairit' ), settings.locations ),
								onChange: function ( value ) {
									setAttributes( { locationId: parseInt( value, 10 ) || 0 } );
								},
								__nextHasNoMarginBottom: true,
							} ),
						toggle( 'showDuration', __( 'Show duration', 'chairit' ) ),
						toggle( 'showDescription', __( 'Show description', 'chairit' ) )
					)
				),
				el(
					'div',
					blockEditor.useBlockProps(),
					el( ServerSideRender, { block: 'chairit/price-list', attributes: attributes } )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.serverSideRender, window.wp.i18n );
