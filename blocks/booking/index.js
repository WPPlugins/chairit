/* ChairIt - blok Afspraak maken (editor). Geen build-stap nodig: gebruikt de wp-globals. */
( function ( blocks, element, blockEditor, components, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var settings = window.chairitBookingEditor || { locations: [] };

	blocks.registerBlockType( 'chairit/booking', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var steps = [ __( 'Treatment', 'chairit' ), __( 'Staff member', 'chairit' ), __( 'Date and time', 'chairit' ), __( 'Your details', 'chairit' ) ];

			return el(
				element.Fragment,
				null,
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Booking', 'chairit' ) },
						settings.locations.length > 1 &&
							el( components.SelectControl, {
								label: __( 'Location', 'chairit' ),
								help: __( 'Leave empty to let visitors choose.', 'chairit' ),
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
						el( components.RadioControl, {
							label: __( 'Display', 'chairit' ),
							selected: attributes.display || 'inline',
							options: [
								{ value: 'inline', label: __( 'On the page', 'chairit' ) },
								{ value: 'popup', label: __( 'As a pop-up, opened with a button', 'chairit' ) },
							],
							onChange: function ( value ) {
								setAttributes( { display: value } );
							},
						} ),
						'popup' === attributes.display &&
							el( components.TextControl, {
								label: __( 'Button text', 'chairit' ),
								help: __( 'Tip: a menu item or link to #chairit-booking also opens the pop-up.', 'chairit' ),
								value: attributes.buttonText,
								placeholder: __( 'Book an appointment', 'chairit' ),
								onChange: function ( value ) {
									setAttributes( { buttonText: value } );
								},
								__nextHasNoMarginBottom: true,
							} ),
						'popup' !== attributes.display &&
						el( components.RadioControl, {
							label: __( 'Layout', 'chairit' ),
							selected: attributes.layout || 'steps',
							options: [
								{ value: 'steps', label: __( 'Steps: one choice per screen', 'chairit' ) },
								{ value: 'single', label: __( 'Everything on one screen', 'chairit' ) },
							],
							onChange: function ( value ) {
								setAttributes( { layout: value } );
							},
						} ),
						el( components.SelectControl, {
							label: __( 'Treatments', 'chairit' ),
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
						} )
					),
					el(
						components.PanelBody,
						{ title: __( 'Accent colour', 'chairit' ), initialOpen: false },
						el( components.ColorPalette, {
							value: attributes.accentColor,
							onChange: function ( value ) {
								setAttributes( { accentColor: value || '' } );
							},
						} )
					)
				),
				el(
					'div',
					blockEditor.useBlockProps( { className: 'chairit-booking-editor' } ),
					el(
						components.Placeholder,
						{
							icon: 'calendar-alt',
							label: __( 'Book an appointment', 'chairit' ),
							instructions: 'single' === attributes.layout ? __( 'Visitors book a treatment here, with everything on one screen. The booking form is shown on the website.', 'chairit' ) : __( 'Visitors book a treatment here. The booking form is shown on the website.', 'chairit' ),
						},
						el(
							'ol',
							{ className: 'chairit-booking-editor__steps' },
							steps.map( function ( step, index ) {
								return el( 'li', { key: index }, el( 'span', null, index + 1 ), step );
							} )
						)
					)
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n );
