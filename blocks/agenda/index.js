/* ChairIt - blok Teamagenda (editor). Geen build-stap nodig: gebruikt de wp-globals. */
( function ( blocks, element, blockEditor, components, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var settings = window.chairitAgendaEditor || { locations: [] };

	blocks.registerBlockType( 'chairit/agenda', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;

			return el(
				element.Fragment,
				null,
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Team agenda', 'chairit' ) },
						settings.locations.length > 1 &&
							el( components.SelectControl, {
								label: __( 'Location', 'chairit' ),
								help: __( 'The location shown first. Staff members can switch locations in the agenda.', 'chairit' ),
								value: attributes.locationId,
								options: [ { value: 0, label: __( 'Their own location', 'chairit' ) } ].concat(
									settings.locations.map( function ( location ) {
										return { value: location.id, label: location.name };
									} )
								),
								onChange: function ( value ) {
									setAttributes( { locationId: parseInt( value, 10 ) || 0 } );
								},
								__nextHasNoMarginBottom: true,
							} ),
						el( 'p', { className: 'components-base-control__help' }, __( 'Only logged-in staff members (role "Salon staff" or administrators) see the agenda. Everyone else sees a login button. This page is never cached.', 'chairit' ) )
					),
					el( blockEditor.PanelColorSettings, {
						title: __( 'Colour', 'chairit' ),
						colorSettings: [
							{
								value: attributes.accentColor,
								onChange: function ( value ) {
									setAttributes( { accentColor: value || '' } );
								},
								label: __( 'Accent colour', 'chairit' ),
							},
						],
					} )
				),
				el(
					'div',
					blockEditor.useBlockProps( { className: 'chairit-agenda-placeholder' } ),
					el( components.Placeholder, {
						icon: 'calendar',
						label: __( 'Team agenda', 'chairit' ),
						instructions: __( 'The agenda of all staff members appears here for logged-in staff. Visitors and clients see a login button.', 'chairit' ),
					} )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n );
