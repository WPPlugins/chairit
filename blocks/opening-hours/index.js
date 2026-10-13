/* ChairIt - blok Openingstijden (editor). Geen build-stap nodig: gebruikt de wp-globals. */
( function ( blocks, element, blockEditor, components, ServerSideRender, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var settings = window.chairitOpeningHoursEditor || { locations: [] };

	blocks.registerBlockType( 'chairit/opening-hours', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;

			var options = [ { value: 0, label: __( 'First active location', 'chairit' ) } ].concat(
				settings.locations.map( function ( location ) {
					return { value: location.id, label: location.name };
				} )
			);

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
						{ title: __( 'Opening hours', 'chairit' ) },
						el( components.SelectControl, {
							label: __( 'Location', 'chairit' ),
							value: attributes.locationId,
							options: options,
							onChange: function ( value ) {
								setAttributes( { locationId: parseInt( value, 10 ) || 0 } );
							},
							__nextHasNoMarginBottom: true,
						} ),
						toggle( 'showLocationName', __( 'Show location name', 'chairit' ) ),
						toggle( 'showStatus', __( 'Show whether the location is open now', 'chairit' ) ),
						toggle( 'showExceptions', __( 'Show upcoming changes', 'chairit' ) )
					)
				),
				el(
					'div',
					blockEditor.useBlockProps(),
					el( ServerSideRender, { block: 'chairit/opening-hours', attributes: attributes } )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.serverSideRender, window.wp.i18n );
