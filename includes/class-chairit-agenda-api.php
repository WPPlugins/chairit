<?php
/**
 * REST-API van de teamagenda.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eindpunten voor de agenda (namespace chairit/v1), alleen voor medewerkers (capability chairit_agenda).
 * Inloggen via de WordPress-cookie met een wp_rest-nonce; klantgegevens gaan alleen naar medewerkers.
 *
 * GET    /agenda                            Agenda van een vestiging (dag of week).
 * POST   /agenda/appointments               Afspraak inplannen.
 * POST   /agenda/appointments/{id}          Afspraak wijzigen of verplaatsen.
 * POST   /agenda/appointments/{id}/status   Bevestigen, afwijzen, annuleren, no-show.
 * GET    /agenda/clients                    Klant zoeken.
 * POST   /agenda/blocks                     Tijd blokkeren.
 * POST   /agenda/blocks/{id}                Blokkade wijzigen.
 * DELETE /agenda/blocks/{id}                Blokkade verwijderen.
 */
class Chairit_Agenda_Api {

	/**
	 * Agenda.
	 *
	 * @var Chairit_Agenda
	 */
	private $agenda;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Agenda|null $agenda Agenda.
	 */
	public function __construct( $agenda = null ) {
		$this->agenda = $agenda instanceof Chairit_Agenda ? $agenda : new Chairit_Agenda();
	}

	/**
	 * Alleen medewerkers.
	 *
	 * @return bool
	 */
	public function permission() {
		return Chairit_Agenda::can_use();
	}

	/**
	 * Registreert de routes (op rest_api_init).
	 */
	public function register_routes() {
		$ns         = Chairit_Booking_Api::NAMESPACE_V1;
		$permission = array( $this, 'permission' );
		$integer    = array(
			'type'    => 'integer',
			'minimum' => 0,
		);
		$string     = array( 'type' => 'string' );
		$boolean    = array( 'type' => 'boolean' );

		register_rest_route(
			$ns,
			'/agenda',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'index' ),
				'permission_callback' => $permission,
				'args'                => array(
					'location' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'from'     => array(
						'type'     => 'string',
						'format'   => 'date',
						'required' => true,
					),
					'days'     => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
						'maximum' => 7,
					),
				),
			)
		);

		$appointment_args = array(
			'location' => $integer,
			'staff'    => $integer,
			'service'  => $integer,
			'services' => array(
				'type'     => 'array',
				'items'    => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'maxItems' => Chairit_Booking::MAX_SERVICES,
			),
			'date'     => $string,
			'time'     => $string,
			'duration' => $integer,
			'client'   => $integer,
			'name'     => $string,
			'email'    => $string,
			'phone'    => $string,
			'notes'    => $string,
			'notify'   => $boolean,
			'force'    => $boolean,
		);

		register_rest_route(
			$ns,
			'/agenda/appointments',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create' ),
				'permission_callback' => $permission,
				'args'                => $appointment_args,
			)
		);

		register_rest_route(
			$ns,
			'/agenda/appointments/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update' ),
				'permission_callback' => $permission,
				'args'                => $appointment_args,
			)
		);

		register_rest_route(
			$ns,
			'/agenda/appointments/(?P<id>\d+)/status',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => $permission,
				'args'                => array(
					'action' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'confirm', 'decline', 'cancel', 'no_show', 'undo_no_show' ),
					),
					'notify' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);

		register_rest_route(
			$ns,
			'/agenda/clients',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'clients' ),
				'permission_callback' => $permission,
				'args'                => array(
					'search' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		$block_args = array(
			'location' => $integer,
			'staff'    => $integer,
			'date'     => $string,
			'start'    => $string,
			'end'      => $string,
			'title'    => $string,
			'all_day'  => $boolean,
			'end_date' => $string,
		);

		register_rest_route(
			$ns,
			'/agenda/breaks',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'move_break' ),
				'permission_callback' => $permission,
				'args'                => array(
					'location' => $integer,
					'staff'    => $integer,
					'date'     => $string,
					'start'    => $string,
					'end'      => $string,
					'action'   => array(
						'type'    => 'string',
						'enum'    => array( 'move', 'skip', 'reset' ),
						'default' => 'move',
					),
					'force'    => $boolean,
				),
			)
		);

		register_rest_route(
			$ns,
			'/agenda/blocks',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_block' ),
				'permission_callback' => $permission,
				'args'                => $block_args,
			)
		);

		register_rest_route(
			$ns,
			'/agenda/blocks/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_block' ),
					'permission_callback' => $permission,
					'args'                => $block_args,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_block' ),
					'permission_callback' => $permission,
				),
			)
		);
	}

	/**
	 * Agenda van een vestiging.
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return WP_REST_Response|WP_Error
	 */
	public function index( WP_REST_Request $request ) {
		$data = $this->agenda->range( (int) $request['location'], (string) $request['from'], (int) $request['days'] );
		return $this->respond( $data );
	}

	/**
	 * Afspraak inplannen.
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create( WP_REST_Request $request ) {
		$appointment = $this->agenda->create(
			array(
				'location_id' => (int) $request['location'],
				'staff_id'    => (int) $request['staff'],
				'service_id'  => (int) $request['service'],
				'service_ids' => array_map( 'intval', (array) $request['services'] ),
				'date'        => (string) $request['date'],
				'time'        => (string) $request['time'],
				'duration'    => (int) $request['duration'],
				'client_id'   => (int) $request['client'],
				'name'        => (string) $request['name'],
				'email'       => (string) $request['email'],
				'phone'       => (string) $request['phone'],
				'notes'       => (string) $request['notes'],
				'notify'      => null === $request['notify'] ? true : (bool) $request['notify'],
				'force'       => (bool) $request['force'],
			)
		);
		if ( is_wp_error( $appointment ) ) {
			return $this->respond( $appointment );
		}
		$response = rest_ensure_response( $this->agenda->appointment_payload( $appointment ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * Afspraak wijzigen of verplaatsen (alleen meegestuurde velden).
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update( WP_REST_Request $request ) {
		$map   = array(
			'staff'    => 'staff_id',
			'service'  => 'service_id',
			'services' => 'service_ids',
			'date'     => 'date',
			'time'     => 'time',
			'duration' => 'duration',
			'notes'    => 'notes',
			'name'     => 'name',
			'email'    => 'email',
			'phone'    => 'phone',
			'notify'   => 'notify',
			'force'    => 'force',
		);
		$input = array();
		foreach ( $map as $param => $key ) {
			if ( $request->has_param( $param ) ) {
				$input[ $key ] = $request[ $param ];
			}
		}
		return $this->respond( $this->agenda->update( (int) $request['id'], $input ), true );
	}

	/**
	 * Status wijzigen.
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return WP_REST_Response|WP_Error
	 */
	public function status( WP_REST_Request $request ) {
		return $this->respond( $this->agenda->set_status( (int) $request['id'], (string) $request['action'], (bool) $request['notify'] ), true );
	}

	/**
	 * Klanten zoeken op naam, e-mail of telefoon (minstens 2 tekens).
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return WP_REST_Response
	 */
	public function clients( WP_REST_Request $request ) {
		$search = trim( sanitize_text_field( (string) $request['search'] ) );
		if ( mb_strlen( $search ) < 2 ) {
			return rest_ensure_response( array() );
		}
		$clients = new Chairit_Clients();
		$rows    = $clients->search(
			array(
				'search' => $search,
				'limit'  => 8,
			)
		);
		$counts  = ( new Chairit_Appointments() )->no_show_counts( wp_list_pluck( $rows, 'id' ) );

		return rest_ensure_response(
			array_map(
				static function ( $client ) use ( $counts ) {
					return array(
						'id'       => (int) $client->id,
						'name'     => $client->name,
						'email'    => $client->email,
						'phone'    => $client->phone,
						'visits'   => (int) $client->visits,
						'no_shows' => isset( $counts[ (int) $client->id ] ) ? $counts[ (int) $client->id ] : 0,
					);
				},
				$rows
			)
		);
	}

	/**
	 * Tijd blokkeren.
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_block( WP_REST_Request $request ) {
		$block = $this->agenda->booking()->blocks()->create( self::block_input( $request ) );
		if ( is_wp_error( $block ) ) {
			return $this->respond( $block );
		}
		$response = rest_ensure_response( $this->agenda->block_payload( $block ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * Blokkade wijzigen.
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_block( WP_REST_Request $request ) {
		$block = $this->agenda->booking()->blocks()->update( (int) $request['id'], self::block_input( $request ) );
		return is_wp_error( $block ) ? $this->respond( $block ) : rest_ensure_response( $this->agenda->block_payload( $block ) );
	}

	/**
	 * Blokkade verwijderen.
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_block( WP_REST_Request $request ) {
		if ( ! $this->agenda->booking()->blocks()->delete( (int) $request['id'] ) ) {
			return new WP_Error( 'chairit_not_found', __( 'This blocked time could not be found.', 'chairit' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * Pauze op één dag verschuiven, overslaan of terugzetten.
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return WP_REST_Response|WP_Error
	 */
	public function move_break( WP_REST_Request $request ) {
		$result = $this->agenda->move_break(
			array(
				'location_id' => (int) $request['location'],
				'staff_id'    => (int) $request['staff'],
				'date'        => (string) $request['date'],
				'action'      => (string) $request['action'],
				'start'       => (string) $request['start'],
				'end'         => (string) $request['end'],
				'force'       => (bool) $request['force'],
			)
		);
		return is_wp_error( $result ) ? $this->respond( $result ) : rest_ensure_response( array( 'break' => $result ) );
	}

	/**
	 * Invoer voor een blokkade.
	 *
	 * @param WP_REST_Request $request Verzoek.
	 * @return array
	 */
	private static function block_input( WP_REST_Request $request ) {
		return array(
			'location_id' => (int) $request['location'],
			'staff_id'    => (int) $request['staff'],
			'date'        => (string) $request['date'],
			'start'       => (string) $request['start'],
			'end'         => (string) $request['end'],
			'title'       => (string) $request['title'],
			'all_day'     => (bool) $request['all_day'],
			'end_date'    => (string) $request['end_date'],
		);
	}

	/**
	 * Antwoord: gegevens of een fout met de juiste HTTP-status.
	 *
	 * @param mixed $result      Gegevens, afspraak of WP_Error.
	 * @param bool  $appointment Het resultaat is een afspraak (omzetten naar agendagegevens).
	 * @return WP_REST_Response|WP_Error
	 */
	private function respond( $result, $appointment = false ) {
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			if ( ! is_array( $data ) || ! isset( $data['status'] ) ) {
				$codes = array(
					'chairit_not_found' => 404,
					'chairit_busy'      => 503,
					'chairit_db_error'  => 500,
				);
				$code  = $result->get_error_code();
				$result->add_data( array_merge( is_array( $data ) ? $data : array(), array( 'status' => isset( $codes[ $code ] ) ? $codes[ $code ] : 400 ) ) );
			}
			return $result;
		}
		return rest_ensure_response( $appointment ? $this->agenda->appointment_payload( $result ) : $result );
	}
}
