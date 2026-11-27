<?php
/**
 * REST-API voor online boeken.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Openbare eindpunten voor het boekingsblok (namespace chairit/v1).
 *
 * GET  /availability                     Vrije tijden per dag.
 * POST /appointments                     Afspraak maken.
 *
 * Een afspraak kan meerdere behandelingen hebben (na elkaar, bij dezelfde behandelaar): geef dan
 * services (lijst met id's) mee in plaats van service.
 * GET  /appointments/{token}             Afspraak bekijken (code uit de e-mail).
 * POST /appointments/{token}/cancel      Afspraak annuleren.
 *
 * Openbaar (klanten hebben geen account): elke aanvraag wordt volledig gecontroleerd,
 * met een honeypot-veld en een limiet per bezoeker tegen misbruik.
 *
 * Filters voor Pro (online betalen): chairit_booking_created, chairit_show_appointment en chairit_appointment_payload.
 */
class Chairit_Booking_Api {

	const NAMESPACE_V1 = 'chairit/v1';

	/**
	 * Maximaal aantal boekingen per bezoeker per tijdvak.
	 */
	const RATE_LIMIT = 5;

	/**
	 * Tijdvak voor de limiet (seconden).
	 */
	const RATE_WINDOW = 600;

	/**
	 * Boeken.
	 *
	 * @var Chairit_Booking
	 */
	private $booking;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Booking|null $booking Boeken.
	 */
	public function __construct( $booking = null ) {
		$this->booking = $booking instanceof Chairit_Booking ? $booking : new Chairit_Booking();
	}

	/**
	 * Registreert de routes (op rest_api_init).
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/availability',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'availability' ),
				// Openbaar: alleen vrije tijden, geen persoonsgegevens.
				'permission_callback' => '__return_true',
				'args'                => array(
					'service'  => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
					'services' => self::services_arg(),
					'location' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'staff'    => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
					'from'     => array(
						'type'    => 'string',
						'format'  => 'date',
						'default' => '',
					),
					'days'     => array(
						'type'    => 'integer',
						'default' => 7,
						'minimum' => 1,
						'maximum' => 14,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/appointments',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create' ),
				// Openbaar: klanten boeken zonder account. Geen nonce, want die zou op gecachete pagina's
				// verlopen; daarom volledige controle in create(), een honeypot en een limiet per bezoeker.
				'permission_callback' => '__return_true',
				'args'                => array(
					'service'    => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'services'   => self::services_arg(),
					'location'   => array(
						'type'     => 'integer',
						'required' => true,
					),
					'staff'      => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'date'       => array(
						'type'     => 'string',
						'required' => true,
					),
					'time'       => array(
						'type'     => 'string',
						'required' => true,
					),
					'name'       => array(
						'type'     => 'string',
						'required' => true,
					),
					'email'      => array(
						'type'     => 'string',
						'required' => true,
					),
					'phone'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'notes'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'newsletter' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'sms'        => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'payment'    => array(
						'type'    => 'string',
						'enum'    => array( '', 'online', 'salon' ),
						'default' => '',
					),
					// Cadeaubon en/of kortingscode (Pro). De gratis versie geeft ze alleen door; code = één code (ouder blok).
					'code'       => array(
						'type'      => 'string',
						'default'   => '',
						'maxLength' => 40,
					),
					'codes'      => array(
						'type'     => 'array',
						'items'    => array(
							'type'      => 'string',
							'maxLength' => 40,
						),
						'default'  => array(),
						'maxItems' => 3,
					),
					// Verjaardag (MM-DD, Pro: voor een verjaardagsbericht); leeg = niet ingevuld.
					'birthday'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'website'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'page'       => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/appointments/(?P<token>[a-f0-9]{32})',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'show' ),
				// Alleen met de geheime code (32 tekens) uit de bevestigingsmail; zonder klantgegevens behalve de naam.
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/appointments/(?P<token>[a-f0-9]{32})/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'cancel' ),
				// Alleen met de geheime code (32 tekens) uit de bevestigingsmail, en alleen binnen de annuleertermijn.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Vrije tijden per dag.
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return WP_REST_Response
	 */
	public function availability( WP_REST_Request $request ) {
		$today = Chairit_Booking::now()->format( 'Y-m-d' );
		$from  = (string) $request['from'];
		$from  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) && $from > $today ? $from : $today;

		$service  = self::service_ids( $request );
		$location = (int) $request['location'];
		$staff    = (int) $request['staff'];

		$days = array();
		foreach ( $this->booking->days( $service, $location, $staff, $from, (int) $request['days'] ) as $day ) {
			$timestamp = ( new DateTimeImmutable( $day['date'], wp_timezone() ) )->getTimestamp();
			$days[]    = array(
				'date'    => $day['date'],
				'weekday' => wp_date( 'D', $timestamp ),
				'day'     => wp_date( 'j', $timestamp ),
				'month'   => wp_date( 'M', $timestamp ),
				'label'   => wp_date( 'l j F', $timestamp ),
				'slots'   => array_map(
					static function ( $slot ) use ( $day ) {
						$minutes = Chairit_Opening_Hours::minutes( $slot['time'] );
						return array(
							'time'   => $slot['time'],
							'label'  => wp_date( get_option( 'time_format' ), ( new DateTimeImmutable( $day['date'] . ' ' . $slot['time'], wp_timezone() ) )->getTimestamp() ),
							'period' => $minutes < 720 ? 'morning' : ( $minutes < 1080 ? 'afternoon' : 'evening' ),
						);
					},
					$day['slots']
				),
			);
		}//end foreach

		$has_slots = false;
		foreach ( $days as $day ) {
			$has_slots = $has_slots || ! empty( $day['slots'] );
		}

		$last = end( $days );
		return rest_ensure_response(
			array(
				'days'           => $days,
				'next_available' => $has_slots ? null : $this->booking->next_available( $service, $location, $staff, $from ),
				'has_previous'   => $from > $today,
				'has_next'       => $last && $this->booking->within_window( ( new DateTimeImmutable( $last['date'], wp_timezone() ) )->modify( '+1 day' )->format( 'Y-m-d' ) ),
			)
		);
	}

	/**
	 * Afspraak maken.
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create( WP_REST_Request $request ) {
		// Honeypot: dit veld is voor mensen onzichtbaar.
		if ( '' !== trim( (string) $request['website'] ) ) {
			return new WP_Error( 'chairit_spam', __( 'Your booking could not be processed.', 'chairit' ), array( 'status' => 400 ) );
		}

		$key   = 'chairit_rate_' . md5( self::client_ip() );
		$count = (int) get_transient( $key );
		$limit = self::rate_limit();
		if ( $limit > 0 && $count >= $limit ) {
			return new WP_Error( 'chairit_rate_limited', __( 'Too many bookings in a short time. Please try again later or call us.', 'chairit' ), array( 'status' => 429 ) );
		}

		$appointment = $this->booking->book(
			array(
				'service_ids' => self::service_ids( $request ),
				'location_id' => (int) $request['location'],
				'staff_id'    => (int) $request['staff'],
				'date'        => (string) $request['date'],
				'time'        => (string) $request['time'],
				'name'        => (string) $request['name'],
				'email'       => (string) $request['email'],
				'phone'       => (string) $request['phone'],
				'notes'       => (string) $request['notes'],
				'newsletter'  => (bool) $request['newsletter'],
				'sms'         => (bool) $request['sms'],
				'payment'     => (string) $request['payment'],
				'code'        => (string) $request['code'],
				'codes'       => array_map( 'strval', (array) $request['codes'] ),
				'birthday'    => (string) $request['birthday'],
			)
		);

		if ( is_wp_error( $appointment ) ) {
			$appointment->add_data( array( 'status' => 'chairit_slot_taken' === $appointment->get_error_code() ? 409 : 400 ) );
			return $appointment;
		}

		set_transient( $key, $count + 1, self::RATE_WINDOW );
		$this->remember_page( (string) $request['page'] );

		/**
		 * Na het boeken (Pro: online betaling aanmaken). Extra gegevens voor de website, bijv. payment_url.
		 *
		 * @param array  $extra       Extra gegevens.
		 * @param object $appointment Afspraak.
		 */
		$extra = apply_filters( 'chairit_booking_created', array(), $appointment );
		if ( is_wp_error( $extra ) ) {
			$extra->add_data( array( 'status' => 502 ) );
			return $extra;
		}

		$response = rest_ensure_response( array_merge( $this->payload( $this->booking->appointments()->get( $appointment->id ) ), (array) $extra ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * Afspraak bekijken.
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return WP_REST_Response|WP_Error
	 */
	public function show( WP_REST_Request $request ) {
		$appointment = $this->booking->appointments()->get_by_token( (string) $request['token'] );
		if ( ! $appointment ) {
			return new WP_Error( 'chairit_not_found', __( 'This appointment could not be found.', 'chairit' ), array( 'status' => 404 ) );
		}

		/**
		 * Afspraak bekijken, bijv. na terugkeer van de betaalpagina (Pro: betaalstatus bijwerken).
		 *
		 * @param object $appointment Afspraak.
		 */
		$appointment = apply_filters( 'chairit_show_appointment', $appointment );
		return rest_ensure_response( $this->payload( $appointment ) );
	}

	/**
	 * Afspraak annuleren.
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return WP_REST_Response|WP_Error
	 */
	public function cancel( WP_REST_Request $request ) {
		$appointment = $this->booking->cancel_by_customer( (string) $request['token'] );
		if ( is_wp_error( $appointment ) ) {
			$appointment->add_data( array( 'status' => 'chairit_not_found' === $appointment->get_error_code() ? 404 : 400 ) );
			return $appointment;
		}
		return rest_ensure_response( $this->payload( $appointment ) );
	}

	/**
	 * Gegevens van een afspraak voor de website (zonder klantgegevens behalve de naam).
	 *
	 * @param object $appointment Afspraak.
	 * @return array
	 */
	private function payload( $appointment ) {
		/**
		 * Gegevens van een afspraak voor de website (Pro: de betaling).
		 *
		 * @param array  $data        Gegevens.
		 * @param object $appointment Afspraak.
		 */
		return apply_filters(
			'chairit_appointment_payload',
			array_merge(
				$this->booking->summary( $appointment ),
				array(
					'token'      => $appointment->token,
					'manage_url' => Chairit_Mailer::manage_url( $appointment->token ),
				)
			),
			$appointment
		);
	}

	/**
	 * Parameter services: een of meer behandelingen (lijst of komma's).
	 *
	 * @return array
	 */
	private static function services_arg() {
		return array(
			'type'     => 'array',
			'items'    => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'default'  => array(),
			'maxItems' => Chairit_Booking::MAX_SERVICES,
		);
	}

	/**
	 * Gekozen behandelingen: services (lijst), anders service (één).
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return int[]
	 */
	private static function service_ids( WP_REST_Request $request ) {
		$ids = array_values( array_filter( array_map( 'intval', (array) $request['services'] ) ) );
		return $ids ? $ids : array_filter( array( (int) $request['service'] ) );
	}

	/**
	 * Onthoudt de pagina met het boekingsblok (voor de link in e-mails); alleen eigen site.
	 *
	 * @param string $url Adres van de pagina.
	 */
	private function remember_page( $url ) {
		$url = remove_query_arg( 'chairit_appointment', esc_url_raw( $url ) );
		if ( '' === $url || wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return;
		}
		if ( get_option( 'chairit_booking_url' ) !== $url ) {
			update_option( 'chairit_booking_url', $url, false );
		}
	}

	/**
	 * Maximaal aantal boekingen per bezoeker per tijdvak (0 = geen limiet).
	 * Op een lokale ontwikkelsite (WP_ENVIRONMENT_TYPE local) staat de limiet uit, zodat testen niet vastloopt.
	 *
	 * @return int
	 */
	private static function rate_limit() {
		return (int) apply_filters( 'chairit_booking_rate_limit', 'local' === wp_get_environment_type() ? 0 : self::RATE_LIMIT );
	}

	/**
	 * IP-adres van de bezoeker (alleen gehasht gebruikt, voor de limiet).
	 *
	 * @return string
	 */
	private static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}
}
