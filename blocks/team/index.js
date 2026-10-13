/* ChairIt - blok Team (editor). Geen build-stap nodig: gebruikt de wp-globals. */
( function ( blocks, element, blockEditor, components, ServerSideRender, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var settings = window.chairitTeamEditor || { locations: [] };

	blocks.registerBlockType( 'chairit/team', {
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
						{ title: __( 'Team', 'chairit' ) },
						settings.locations.length > 1 &&
							el( components.SelectControl, {
								label: __( 'Location', 'chairit' ),
								value: attributes.locationId,
								options: [ { value: 0, label: __( 'All locations', 'chairit' ) } ].concat(
									settings.locations.map( function ( location ) {
										return { value: location.id, label: location.name };
									} )
								),
								onChange: function ( value ) {
									setAttributes( { locationId: parseInt( value, 10 ) || 0 } );
								},
								__nextHasNoMarginBottom: true,
							} ),
						el( components.RangeControl, {
							label: __( 'Columns', 'chairit' ),
							value: attributes.columns,
							min: 2,
							max: 4,
							onChange: function ( value ) {
								setAttributes( { columns: value || 3 } );
							},
							__nextHasNoMarginBottom: true,
						} ),
						toggle( 'showStory', __( 'Show story', 'chairit' ) ),
						settings.locations.length > 1 && toggle( 'showLocations', __( 'Show locations', 'chairit' ) )
					)
				),
				el(
					'div',
					blockEditor.useBlockProps(),
					el( ServerSideRender, { block: 'chairit/team', attributes: attributes } )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.serverSideRender, window.wp.i18n );
