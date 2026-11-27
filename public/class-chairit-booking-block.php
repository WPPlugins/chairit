<?php
/**
 * Blok en shortcode Afspraak maken.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * De boekingsflow op de website: vestiging → behandeling → behandelaar → datum en tijd → gegevens → bevestiging.
 *
 * Blok: chairit/booking. Shortcode (voor klassieke thema's): [chairit_booking location="1" audience="women"].
 * Met ?chairit_appointment=<code> in de URL toont het blok de afspraak (bekijken/annuleren).
 */
class Chairit_Booking_Block {

	/**
	 * Behandelaren (met vestigingen, behandelingen en roosters).
	 *
	 * @var Chairit_Staff
	 */
	private $staff;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Staff|null $staff Behandelaren.
	 */
	public function __construct( $staff = null ) {
		$this->staff = $staff instanceof Chairit_Staff ? $staff : new Chairit_Staff( new Chairit_Locations() );
	}

	/**
	 * Registreert scripts, stijl, blok en shortcode (op init).
	 */
	public function register() {
		$dir = CHAIRIT_PLUGIN_URL . 'blocks/booking/';

		wp_register_script(
			'chairit-booking-editor',
			$dir . 'index.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			chairit_asset_version( 'blocks/booking/index.js' ),
			true
		);
		wp_set_script_translations( 'chairit-booking-editor', 'chairit', CHAIRIT_PLUGIN_DIR . 'languages' );

		wp_register_script( 'chairit-booking-view', $dir . 'view.js', array(), chairit_asset_version( 'blocks/booking/view.js' ), true );
		wp_register_style( 'chairit-booking', $dir . 'style.css', array(), chairit_asset_version( 'blocks/booking/style.css' ) );

		register_block_type(
			CHAIRIT_PLUGIN_DIR . 'blocks/booking',
			array( 'render_callback' => array( $this, 'render_block' ) )
		);

		add_shortcode( 'chairit_booking', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Geeft de editor de vestigingen mee.
	 */
	public function editor_data() {
		$locations = array_map(
			static function ( $location ) {
				return array(
					'id'   => (int) $location->id,
					'name' => $location->name,
				);
			},
			( new Chairit_Locations() )->all( true )
		);

		wp_add_inline_script(
			'chairit-booking-editor',
			'window.chairitBookingEditor = ' . wp_json_encode( array( 'locations' => $locations ) ) . ';',
			'before'
		);
	}

	/**
	 * Weergave van het blok.
	 *
	 * @param array $attributes Blokattributen.
	 * @return string
	 */
	public function render_block( $attributes ) {
		$style = '';
		if ( ! empty( $attributes['accentColor'] ) && sanitize_hex_color( $attributes['accentColor'] ) ) {
			$style = '--chairit-accent:' . sanitize_hex_color( $attributes['accentColor'] ) . ';';
		}
		return $this->render(
			$attributes,
			get_block_wrapper_attributes(
				array(
					'class' => 'chairit-booking',
					'style' => $style,
				)
			)
		);
	}

	/**
	 * Weergave van de shortcode.
	 *
	 * @param array|string $atts Shortcode-attributen.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'location' => 0,
				'audience' => '',
				'layout'   => 'steps',
				'display'  => 'inline',
				'button'   => '',
			),
			$atts,
			'chairit_booking'
		);

		wp_enqueue_style( 'chairit-booking' );
		wp_enqueue_script( 'chairit-booking-view' );

		return $this->render(
			array(
				'locationId' => absint( $atts['location'] ),
				'audience'   => sanitize_key( $atts['audience'] ),
				'layout'     => sanitize_key( $atts['layout'] ),
				'display'    => sanitize_key( $atts['display'] ),
				'buttonText' => sanitize_text_field( $atts['button'] ),
			),
			'class="wp-block-chairit-booking chairit-booking"'
		);
	}

	/**
	 * Bouwt de HTML: een container met de gegevens voor view.js en een melding zonder JavaScript.
	 *
	 * @param array  $attributes         Attributen.
	 * @param string $wrapper_attributes Attributen voor de buitenste div (al ge-escaped).
	 * @return string
	 */
	public function render( array $attributes, $wrapper_attributes ) {
		$data = $this->data( $attributes );

		if ( empty( $data['services'] ) ) {
			if ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_posts' ) ) {
				return sprintf( '<div %1$s><p>%2$s</p></div>', $wrapper_attributes, esc_html__( 'Nothing to book yet. Add treatments, staff members with a schedule and opening hours under ChairIt.', 'chairit' ) );
			}
			return '';
		}

		$phone = '';
		foreach ( $data['locations'] as $location ) {
			if ( '' !== $location['phone'] ) {
				$phone = $location['phone'];
				break;
			}
		}

		return sprintf(
			'<div %1$s data-chairit-booking="%2$s"><div class="chairit-booking__loading" aria-hidden="true"><span></span><span></span><span></span></div><noscript><p>%3$s</p></noscript></div>',
			$wrapper_attributes,
			esc_attr( wp_json_encode( $data ) ),
			esc_html(
				'' === $phone
					? __( 'Online booking requires JavaScript. Please enable it or contact the salon.', 'chairit' )
					/* translators: %s: phone number. */
					: sprintf( __( 'Online booking requires JavaScript. Please enable it or call us at %s.', 'chairit' ), $phone )
			)
		);
	}

	/**
	 * Gegevens voor de boekingsflow.
	 *
	 * @param array $attributes Attributen.
	 * @return array
	 */
	public function data( array $attributes ) {
		$services_repo = $this->staff->services();
		$schedules     = $this->staff->schedules();
		$locations     = array();
		$staff         = array();
		$services      = array();
		$audiences     = array();
		$preset        = isset( $attributes['locationId'] ) ? (int) $attributes['locationId'] : 0;

		// Behandelaren die kunnen werken: actief en met een rooster op een vestiging.
		$staff_locations = array();
		foreach ( $this->staff->all( true ) as $member ) {
			$bookable_at = array();
			foreach ( $schedules->all_for_staff( $member->id ) as $location_id => $weekly ) {
				if ( null !== $weekly && Chairit_Schedules::summary( $weekly ) !== '' ) {
					$bookable_at[] = (int) $location_id;
				}
			}
			$bookable_at = array_values( array_intersect( $bookable_at, $this->staff->location_ids( $member->id ) ) );
			if ( empty( $bookable_at ) ) {
				continue;
			}
			$staff_locations[ (int) $member->id ] = $bookable_at;
			$staff[]                              = array(
				'id'          => (int) $member->id,
				'name'        => $member->name,
				'color'       => $member->color,
				'initials'    => self::initials( $member->name ),
				'photo'       => Chairit_Staff::photo_url( $member ),
				'description' => $member->description,
			);
		}//end foreach

		// Behandelingen met per vestiging de behandelaren die ze uitvoeren.
		$audience_filter = isset( $attributes['audience'] ) && in_array( $attributes['audience'], array( 'women', 'men', 'children' ), true ) ? $attributes['audience'] : '';
		$labels          = Chairit_Services::audience_labels();
		foreach ( $services_repo->listing(
			array(
				'active_only' => true,
				'audience'    => $audience_filter,
			)
		) as $service ) {
			$by_location = array();
			foreach ( $services_repo->staff_ids( $service->id ) as $staff_id ) {
				foreach ( isset( $staff_locations[ $staff_id ] ) ? $staff_locations[ $staff_id ] : array() as $location_id ) {
					if ( $preset && $preset !== $location_id ) {
						continue;
					}
					$by_location[ $location_id ][] = $staff_id;
				}
			}
			if ( empty( $by_location ) ) {
				continue;
			}

			$services[] = array(
				'id'          => (int) $service->id,
				'name'        => $service->name,
				'description' => $service->description,
				'category'    => null === $service->category_id ? __( 'Other', 'chairit' ) : $service->category_name,
				'audience'    => $service->audience,
				'duration'    => Chairit_Format::duration( $service->duration ),
				'price'       => Chairit_Format::price( $service->price, $service->price_type ),
				// Ruwe waarden om het totaal van meerdere behandelingen te berekenen.
				'minutes'     => (int) $service->duration,
				'amount'      => null === $service->price ? null : (float) $service->price,
				'priceType'   => $service->price_type,
				'staff'       => (object) $by_location,
			);
			if ( 'all' !== $service->audience ) {
				$audiences[ $service->audience ] = $labels[ $service->audience ];
			}
			foreach ( array_keys( $by_location ) as $location_id ) {
				$locations[ $location_id ] = true;
			}
		}//end foreach

		$location_rows = array();
		foreach ( ( new Chairit_Locations() )->all( true ) as $location ) {
			if ( isset( $locations[ (int) $location->id ] ) ) {
				$location_rows[] = array(
					'id'      => (int) $location->id,
					'name'    => $location->name,
					'address' => $location->address,
					'phone'   => $location->phone,
					'photo'   => Chairit_Locations::photo_url( $location, 'medium' ),
				);
			}
		}

		// Volgorde van doelgroepen gelijk aan de prijslijst.
		$ordered = array();
		foreach ( array( 'women', 'men', 'children' ) as $key ) {
			if ( isset( $audiences[ $key ] ) ) {
				$ordered[] = array(
					'key'   => $key,
					'label' => $audiences[ $key ],
				);
			}
		}

		return array(
			'rest'          => esc_url_raw( rest_url( Chairit_Booking_Api::NAMESPACE_V1 . '/' ) ),
			'layout'        => isset( $attributes['layout'] ) && 'single' === $attributes['layout'] ? 'single' : 'steps',
			'display'       => isset( $attributes['display'] ) && 'popup' === $attributes['display'] ? 'popup' : 'inline',
			'buttonText'    => isset( $attributes['buttonText'] ) ? sanitize_text_field( $attributes['buttonText'] ) : '',
			'locations'     => $location_rows,
			'services'      => $services,
			'staff'         => $staff,
			'audiences'     => count( $ordered ) > 1 ? $ordered : array(),
			'maxServices'   => Chairit_Booking::MAX_SERVICES,
			'money'         => array(
				'currency' => Chairit_Format::currency(),
				'locale'   => str_replace( '_', '-', determine_locale() ),
			),
			'needsApproval' => Chairit_Settings::needs_approval(),
			'newsletter'    => (bool) Chairit_Settings::get( 'newsletter_optin' ),
			'phoneRequired' => (bool) Chairit_Settings::get( 'phone_required' ),
			/**
			 * Vinkje voor sms over de afspraak (Pro). Null = geen vinkje; anders label.
			 *
			 * @param array|null $sms Standaard null.
			 */
			'sms'           => apply_filters( 'chairit_booking_sms', null ),
			'privacyUrl'    => (string) get_privacy_policy_url(),
			/**
			 * Online betalen in het boekingsblok (Pro). Null = uit; anders services, required en texts.
			 *
			 * @param array|null $payments Standaard null.
			 */
			'payments'      => apply_filters( 'chairit_booking_payments', null ),
			/**
			 * Codeveld in het boekingsblok (Pro: cadeaubonnen). Null = geen veld; anders texts.
			 *
			 * @param array|null $codes Standaard null.
			 */
			'codes'         => apply_filters( 'chairit_booking_codes', null ),
			/**
			 * Veld "Verjaardag" in het boekingsblok (Pro: alleen met een actief verjaardagsbericht). Null = geen veld; anders label, help, months.
			 *
			 * @param array|null $birthday Standaard null.
			 */
			'birthday'      => apply_filters( 'chairit_booking_birthday', null ),
			'texts'         => $this->texts(),
		);
	}

	/**
	 * Vertaalde teksten voor view.js.
	 *
	 * @return string[]
	 */
	private function texts() {
		$cancel_hours = (int) Chairit_Settings::get( 'cancel_hours' );
		return array(
			'cancelPolicy'     => $cancel_hours > 0 ? sprintf(
				/* translators: %d: number of hours. */
				_n( 'Can’t make it? Please cancel at least %d hour in advance, via the link in your email.', 'Can’t make it? Please cancel at least %d hours in advance, via the link in your email.', $cancel_hours, 'chairit' ),
				$cancel_hours
			) : '',
			'stepLocation'     => __( 'Location', 'chairit' ),
			'stepService'      => __( 'Treatment', 'chairit' ),
			'stepStaff'        => __( 'Staff member', 'chairit' ),
			'stepTime'         => __( 'Date and time', 'chairit' ),
			'stepDetails'      => __( 'Your details', 'chairit' ),
			'chooseLocation'   => __( 'Where would you like to go?', 'chairit' ),
			'chooseService'    => __( 'Which treatment would you like?', 'chairit' ),
			'chooseStaff'      => __( 'With whom?', 'chairit' ),
			'chooseTime'       => __( 'When suits you?', 'chairit' ),
			'yourDetails'      => __( 'Almost done', 'chairit' ),
			'noPreference'     => __( 'No preference', 'chairit' ),
			'noPreferenceTip'  => __( 'The first available staff member', 'chairit' ),
			'back'             => __( 'Back', 'chairit' ),
			'change'           => __( 'Change', 'chairit' ),
			'previousWeek'     => __( 'Previous week', 'chairit' ),
			'nextWeek'         => __( 'Next week', 'chairit' ),
			'morning'          => __( 'Morning', 'chairit' ),
			'afternoon'        => __( 'Afternoon', 'chairit' ),
			'evening'          => __( 'Evening', 'chairit' ),
			'noSlotsDay'       => __( 'No times available on this day.', 'chairit' ),
			'noSlotsWeek'      => __( 'No times available this week.', 'chairit' ),
			/* translators: %s: date, e.g. "Tuesday 14 October". */
			'firstAvailable'   => __( 'First available: %s', 'chairit' ),
			'noSlotsAtAll'     => __( 'No times available in the coming period. Please contact us.', 'chairit' ),
			'loading'          => __( 'Loading available times…', 'chairit' ),
			'name'             => __( 'Name', 'chairit' ),
			'email'            => __( 'Email', 'chairit' ),
			'phone'            => __( 'Phone', 'chairit' ),
			'phoneHelp'        => __( 'Optional, in case we need to reach you.', 'chairit' ),
			'phoneHelpNeeded'  => __( 'So we can reach you about your appointment.', 'chairit' ),
			'smsPhone'         => __( 'Enter your mobile number, or untick the text message box.', 'chairit' ),
			'notes'            => __( 'Anything we should know?', 'chairit' ),
			'notesPlaceholder' => __( 'Optional', 'chairit' ),
			'privacy'          => __( 'We only use your details for your appointments with us.', 'chairit' ),
			'privacyLink'      => __( 'Privacy policy', 'chairit' ),
			'book'             => __( 'Confirm appointment', 'chairit' ),
			'request'          => __( 'Request appointment', 'chairit' ),
			'booking'          => __( 'One moment…', 'chairit' ),
			'summary'          => __( 'Your appointment', 'chairit' ),
			'nothingYet'       => __( 'Choose a treatment to get started.', 'chairit' ),
			'doneTitle'        => __( 'See you soon!', 'chairit' ),
			/* translators: %s: email address of the client. */
			'doneText'         => __( 'Your appointment is confirmed. We have sent a confirmation to %s.', 'chairit' ),
			'requestTitle'     => __( 'Request received', 'chairit' ),
			/* translators: %s: email address of the client. */
			'requestText'      => __( 'We will confirm your appointment as soon as possible. You will receive an email at %s.', 'chairit' ),
			'addToCalendar'    => __( 'Add to calendar', 'chairit' ),
			'bookAnother'      => __( 'Book another appointment', 'chairit' ),
			'manageTitle'      => __( 'Your appointment', 'chairit' ),
			'cancel'           => __( 'Cancel appointment', 'chairit' ),
			'cancelConfirm'    => __( 'Yes, cancel', 'chairit' ),
			'cancelSure'       => __( 'Are you sure you want to cancel this appointment?', 'chairit' ),
			'keep'             => __( 'No, keep it', 'chairit' ),
			'cancelled'        => __( 'Your appointment has been cancelled.', 'chairit' ),
			'cannotCancel'     => __( 'This appointment can no longer be cancelled online. Please contact us.', 'chairit' ),
			'notFound'         => __( 'This appointment could not be found.', 'chairit' ),
			'error'            => __( 'Something went wrong. Please try again.', 'chairit' ),
			'required'         => __( 'Please fill in this field.', 'chairit' ),
			'invalidEmail'     => __( 'Please enter a valid email address.', 'chairit' ),
			'with'             => __( 'With', 'chairit' ),
			'at'               => __( 'Location', 'chairit' ),
			'when'             => __( 'When', 'chairit' ),
			'price'            => __( 'Price', 'chairit' ),
			'duration'         => __( 'Duration', 'chairit' ),
			'status'           => __( 'Status', 'chairit' ),
			'honeypot'         => __( 'Leave this field empty', 'chairit' ),
			'chooseTimeFirst'  => __( 'Choose a time first.', 'chairit' ),
			'openButton'       => __( 'Book an appointment', 'chairit' ),
			'close'            => __( 'Close', 'chairit' ),
			/* translators: 1: current step number, 2: total number of steps. */
			'stepOf'           => __( 'Step %1$s of %2$s', 'chairit' ),
			'chooseStaffFirst' => __( 'Choose a treatment first.', 'chairit' ),
			'newsletterLabel'  => __( 'Yes, send me news and offers by email. I can unsubscribe at any time.', 'chairit' ),
			'remember'         => __( 'Remember my details on this device', 'chairit' ),
			'lastTime'         => __( 'Last time', 'chairit' ),
			'rebook'           => __( 'Book this again', 'chairit' ),
			'continue'         => __( 'Continue', 'chairit' ),
			'total'            => __( 'Total', 'chairit' ),
			'multiHint'        => __( 'You can choose more than one treatment.', 'chairit' ),
			'notTogether'      => __( 'Not possible together with your choice', 'chairit' ),
			/* translators: %d: maximum number of treatments. */
			'maxReached'       => sprintf( __( 'You can choose up to %d treatments.', 'chairit' ), Chairit_Booking::MAX_SERVICES ),
			'remove'           => __( 'Remove', 'chairit' ),
			/* translators: %d: number of minutes. */
			'minutesFormat'    => __( '%d min', 'chairit' ),
			/* translators: %d: number of hours. */
			'hoursFormat'      => __( '%d h', 'chairit' ),
			/* translators: 1: number of hours, 2: number of minutes. */
			'hoursMinutes'     => __( '%1$d h %2$d min', 'chairit' ),
			/* translators: %s: price, e.g. "€ 35". */
			'priceFrom'        => __( 'from %s', 'chairit' ),
			'onRequest'        => __( 'On request', 'chairit' ),
		);
	}

	/**
	 * Initialen van een naam.
	 *
	 * @param string $name Naam.
	 * @return string
	 */
	private static function initials( $name ) {
		$words = preg_split( '/\s+/', trim( $name ) );
		$last  = count( $words ) > 1 ? mb_substr( end( $words ), 0, 1 ) : '';
		return mb_strtoupper( mb_substr( $words[0], 0, 1 ) . $last );
	}
}
