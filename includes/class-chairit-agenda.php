<?php
/**
 * Teamagenda voor de medewerkers van de salon.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * De agenda van alle behandelaren: bekijken, afspraken inplannen en verplaatsen, tijd blokkeren.
 *
 * Alleen voor medewerkers: wie de capability chairit_agenda heeft. Dat zijn beheerders
 * (iedereen met manage_options) en gebruikers met de rol "Salon staff" (chairit_staff).
 * Klanten zien de agenda nooit; de REST-routes (Chairit_Agenda_Api) controleren de capability.
 *
 * Een afspraak die de salon inplant is altijd bevestigd (source "salon"). Overlap met een andere
 * afspraak of blokkade, of buiten de werktijden: eerst een waarschuwing, met "toch inplannen" (force).
 */
class Chairit_Agenda {

	const CAPABILITY = 'chairit_agenda';
	const ROLE       = 'chairit_staff';

	/**
	 * Statussen die in de agenda staan (geannuleerd en afgewezen niet).
	 */
	const VISIBLE_STATUSES = array( 'awaiting_payment', 'pending', 'confirmed', 'no_show' );

	/**
	 * Boeken (afspraken, behandelaren, blokkades).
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
	 * Boeken.
	 *
	 * @return Chairit_Booking
	 */
	public function booking() {
		return $this->booking;
	}

	// ==== Rechten ====

	/**
	 * Koppelt de rol, de capability en het doorsturen na het inloggen.
	 */
	public static function register() {
		add_action( 'init', array( __CLASS__, 'add_role' ) );
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_admins' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
	}

	/**
	 * Rol "Salon staff": mag inloggen en de agenda gebruiken, verder niets in WordPress.
	 */
	public static function add_role() {
		if ( ! get_role( self::ROLE ) ) {
			add_role(
				self::ROLE,
				__( 'Salon staff', 'chairit' ),
				array(
					'read'           => true,
					self::CAPABILITY => true,
				)
			);
		}
	}

	/**
	 * Beheerders (manage_options) mogen altijd in de agenda.
	 *
	 * @param bool[] $allcaps Capabilities van de gebruiker.
	 * @return bool[]
	 */
	public static function grant_admins( $allcaps ) {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ self::CAPABILITY ] = true;
		}
		return $allcaps;
	}

	/**
	 * Medewerkers zonder andere taken in WordPress gaan na het inloggen meteen naar de agenda.
	 *
	 * @param string           $redirect_to Doel.
	 * @param string           $requested   Gevraagd doel.
	 * @param WP_User|WP_Error $user        Gebruiker.
	 * @return string
	 */
	public static function login_redirect( $redirect_to, $requested, $user ) {
		if ( ! $user instanceof WP_User || ! $user->has_cap( self::CAPABILITY ) || $user->has_cap( 'edit_posts' ) ) {
			return $redirect_to;
		}
		if ( '' !== $requested && admin_url() !== $requested && admin_url( '/' ) !== $requested ) {
			return $redirect_to;
		}
		return admin_url( 'admin.php?page=' . Chairit_Admin::AGENDA_SLUG );
	}

	/**
	 * Mag de huidige gebruiker de agenda gebruiken?
	 *
	 * @return bool
	 */
	public static function can_use() {
		return current_user_can( self::CAPABILITY );
	}

	/**
	 * Behandelaar die bij de huidige gebruiker hoort (om de eigen kolom te herkennen).
	 *
	 * @return int 0 = geen.
	 */
	public function own_staff_id() {
		$user_id = get_current_user_id();
		$member  = $user_id ? $this->booking->staff()->get_by_user( $user_id ) : null;
		return $member ? (int) $member->id : 0;
	}

	// ==== Bekijken ====

	/**
	 * Agenda van een vestiging voor één of meer dagen.
	 *
	 * @param int    $location_id Vestiging.
	 * @param string $from        Eerste dag (Y-m-d).
	 * @param int    $days        Aantal dagen (1–7).
	 * @return array|WP_Error location_id, staff, days, appointments, blocks.
	 */
	public function range( $location_id, $from, $days ) {
		$location = ( new Chairit_Locations() )->get( $location_id );
		if ( ! $location ) {
			return new WP_Error( 'chairit_invalid_location', __( 'This location does not exist.', 'chairit' ) );
		}
		if ( ! self::is_date( $from ) ) {
			return new WP_Error( 'chairit_invalid_time', __( 'Choose a date and time.', 'chairit' ) );
		}

		$days      = min( 7, max( 1, (int) $days ) );
		$start     = new DateTimeImmutable( $from, wp_timezone() );
		$to        = $start->modify( "+$days days" )->format( 'Y-m-d 00:00:00' );
		$last      = $start->modify( '+' . ( $days - 1 ) . ' days' )->format( 'Y-m-d 23:59:59' );
		$staff     = $this->booking->staff();
		$schedules = $staff->schedules();
		$hours     = ( new Chairit_Locations() )->hours();

		$members = array();
		foreach ( $staff->for_location( $location->id, true ) as $member ) {
			$members[ (int) $member->id ] = $member;
		}

		$appointments = $this->booking->appointments()->query(
			array(
				'from'        => $from . ' 00:00:00',
				'to'          => $last,
				'statuses'    => self::VISIBLE_STATUSES,
				'location_id' => (int) $location->id,
				'limit'       => 2000,
			)
		);
		// Afspraken van behandelaren die (niet meer) actief zijn op deze vestiging: toch een kolom.
		foreach ( $appointments as $appointment ) {
			if ( ! isset( $members[ (int) $appointment->staff_id ] ) ) {
				$member = $staff->get( $appointment->staff_id );
				if ( $member ) {
					$members[ (int) $member->id ] = $member;
				}
			}
		}

		// Elders ingepland (andere vestiging): bezet, zonder details.
		$elsewhere = array();
		if ( $members ) {
			foreach ( $this->booking->appointments()->query(
				array(
					'from'     => $from . ' 00:00:00',
					'to'       => $last,
					'statuses' => Chairit_Appointments::HOLD_STATUSES,
					'limit'    => 2000,
				)
			) as $other ) {
				if ( (int) $other->location_id !== (int) $location->id && isset( $members[ (int) $other->staff_id ] ) ) {
					$elsewhere[ substr( $other->start_at, 0, 10 ) ][ (int) $other->staff_id ][] = array( substr( $other->start_at, 11, 5 ), substr( $other->end_at, 11, 5 ) );
				}
			}
		}

		$day_rows = array();
		for ( $i = 0; $i < $days; $i++ ) {
			$date    = $start->modify( "+$i days" )->format( 'Y-m-d' );
			$open    = $hours->for_date( $location->id, $date );
			$columns = array();
			foreach ( $members as $id => $member ) {
				$day            = $schedules->day( $id, $location->id, $date );
				$columns[ $id ] = array(
					'working'   => $day['working'],
					'break'     => self::break_info( $day ),
					'absence'   => $day['absence'] ? ( '' !== $day['absence']->note ? $day['absence']->note : __( 'Absent', 'chairit' ) ) : '',
					'elsewhere' => isset( $elsewhere[ $date ][ $id ] ) ? $elsewhere[ $date ][ $id ] : array(),
				);
			}
			$timestamp  = $start->modify( "+$i days" )->getTimestamp();
			$day_rows[] = array(
				'date'  => $date,
				'label' => wp_date( 'l j F', $timestamp ),
				'short' => wp_date( 'D j', $timestamp ),
				'open'  => $open['ranges'],
				'staff' => (object) $columns,
			);
		}//end for

		$no_shows = $this->booking->appointments()->no_show_counts( wp_list_pluck( $appointments, 'client_id' ) );
		$services = $this->booking->appointments()->services_for( $appointments );

		return array(
			'location_id'  => (int) $location->id,
			'today'        => Chairit_Booking::now()->format( 'Y-m-d' ),
			'now'          => Chairit_Booking::now()->format( 'H:i' ),
			'staff'        => array_values( array_map( array( $this, 'staff_payload' ), $members ) ),
			'days'         => $day_rows,
			'appointments' => array_map(
				function ( $appointment ) use ( $no_shows, $services ) {
					return $this->appointment_payload( $appointment, isset( $no_shows[ (int) $appointment->client_id ] ) ? $no_shows[ (int) $appointment->client_id ] : 0, $services[ (int) $appointment->id ] );
				},
				$appointments
			),
			'blocks'       => array_map( array( $this, 'block_payload' ), $this->booking->blocks()->query( $location->id, array_keys( $members ), $from . ' 00:00:00', $to ) ),
		);
	}

	/**
	 * Gegevens van een behandelaar voor de agenda.
	 *
	 * @param object $member Behandelaar.
	 * @return array
	 */
	public function staff_payload( $member ) {
		return array(
			'id'       => (int) $member->id,
			'name'     => $member->name,
			'color'    => '' !== $member->color ? $member->color : Chairit_Staff::DEFAULT_COLOR,
			'initials' => Chairit_Staff::initials( $member->name ),
			'photo'    => Chairit_Staff::photo_url( $member ),
			'active'   => (bool) (int) $member->active,
		);
	}

	/**
	 * Gegevens van een afspraak voor de agenda (alleen voor medewerkers: met contactgegevens).
	 *
	 * @param object        $appointment Afspraak.
	 * @param int           $no_shows    Aantal no-shows van de klant.
	 * @param object[]|null $services  Behandelingen (null = opzoeken).
	 * @return array
	 */
	public function appointment_payload( $appointment, $no_shows = 0, $services = null ) {
		$services = null === $services ? $this->booking->appointments()->services( $appointment ) : $services;
		$labels   = Chairit_Appointments::status_labels();
		$start    = new DateTimeImmutable( $appointment->start_at, wp_timezone() );
		$end      = new DateTimeImmutable( $appointment->end_at, wp_timezone() );
		$now      = Chairit_Booking::now()->format( 'Y-m-d H:i:s' );
		$future   = $appointment->start_at >= $now;
		$status   = $appointment->status;
		$creator  = ! empty( $appointment->created_by ) ? get_userdata( (int) $appointment->created_by ) : false;

		return array(
			'id'            => (int) $appointment->id,
			'staff_id'      => (int) $appointment->staff_id,
			'service_id'    => (int) $appointment->service_id,
			'service_ids'   => array_map( 'intval', wp_list_pluck( $services, 'service_id' ) ),
			'service_names' => wp_list_pluck( $services, 'service_name' ),
			'client_id'     => (int) $appointment->client_id,
			'date'          => $start->format( 'Y-m-d' ),
			'start'         => $start->format( 'H:i' ),
			'end'           => $end->format( 'H:i' ),
			'duration'      => (int) ( ( $end->getTimestamp() - $start->getTimestamp() ) / 60 ),
			'processing'    => Chairit_Appointments::clip_processing( Chairit_Appointments::minutes_of( $appointment ), Chairit_Appointments::decode_processing( isset( $appointment->processing ) ? $appointment->processing : '' ) ),
			'time_label'    => wp_date( get_option( 'time_format' ), $start->getTimestamp() ) . ' – ' . wp_date( get_option( 'time_format' ), $end->getTimestamp() ),
			'date_label'    => wp_date( 'l j F Y', $start->getTimestamp() ),
			'status'        => $status,
			'status_label'  => isset( $labels[ $status ] ) ? $labels[ $status ] : $status,
			'name'          => $appointment->customer_name,
			'email'         => $appointment->customer_email,
			'phone'         => $appointment->customer_phone,
			'notes'         => $appointment->notes,
			'service'       => $appointment->service_name,
			'price'         => Chairit_Format::price( $appointment->price, $appointment->price_type ),
			'price_lines'   => Chairit_Appointments::price_lines( $appointment ),
			'source'        => isset( $appointment->source ) ? $appointment->source : 'online',
			'created_by'    => $creator ? $creator->display_name : '',
			'no_shows'      => (int) $no_shows,
			'editable'      => in_array( $status, Chairit_Appointments::ACTIVE_STATUSES, true ),
			'actions'       => array_values(
				array_filter(
					array(
						'pending' === $status && $future ? 'confirm' : '',
						'pending' === $status && $future ? 'decline' : '',
						'confirmed' === $status && $future ? 'cancel' : '',
						'confirmed' === $status && ! $future ? 'no_show' : '',
						'no_show' === $status ? 'undo_no_show' : '',
					)
				)
			),
		);
	}

	/**
	 * Gegevens van een blokkade voor de agenda.
	 *
	 * @param object $block Blokkade.
	 * @return array
	 */
	public function block_payload( $block ) {
		$all_day = Chairit_Time_Blocks::is_all_day( $block );
		// Laatste dag: bij hele dagen de dag vóór het einde (dat valt om middernacht).
		$last = ( new DateTimeImmutable( $block->end_at, wp_timezone() ) )->modify( '-1 second' )->format( 'Y-m-d' );
		return array(
			'id'       => (int) $block->id,
			'staff_id' => (int) $block->staff_id,
			'date'     => substr( $block->start_at, 0, 10 ),
			'end_date' => $last < substr( $block->start_at, 0, 10 ) ? substr( $block->start_at, 0, 10 ) : $last,
			'all_day'  => $all_day,
			'start'    => $all_day ? '00:00' : substr( $block->start_at, 11, 5 ),
			'end'      => $all_day ? '23:59' : substr( $block->end_at, 11, 5 ),
			'title'    => $block->title,
		);
	}

	// ==== Inplannen en wijzigen ====

	/**
	 * Plant een afspraak in namens de salon (telefonisch, aan de balie).
	 *
	 * @param array $input location_id, staff_id, service_ids (of service_id), date, time, duration (0 = van de behandelingen samen),
	 *                     client_id (bestaande klant) of name/email/phone, notes, notify (klant mailen), force (ondanks waarschuwingen).
	 * @return object|WP_Error De afspraak.
	 */
	public function create( array $input ) {
		$input = wp_parse_args(
			$input,
			array(
				'location_id' => 0,
				'staff_id'    => 0,
				'service_id'  => 0,
				'service_ids' => array(),
				'date'        => '',
				'time'        => '',
				'duration'    => 0,
				'client_id'   => 0,
				'name'        => '',
				'email'       => '',
				'phone'       => '',
				'notes'       => '',
				'notify'      => true,
				'force'       => false,
			)
		);

		$location = ( new Chairit_Locations() )->get( (int) $input['location_id'] );
		$service  = $this->booking->combine( ! empty( $input['service_ids'] ) ? $input['service_ids'] : (int) $input['service_id'] );
		if ( is_wp_error( $service ) ) {
			return $service;
		}
		if ( ! $location ) {
			return new WP_Error( 'chairit_invalid_booking', __( 'This treatment or location is not available.', 'chairit' ) );
		}

		$staff_id = $this->check_staff( (int) $input['staff_id'], (int) $location->id );
		if ( is_wp_error( $staff_id ) ) {
			return $staff_id;
		}

		$duration = (int) $input['duration'] ? (int) $input['duration'] : (int) $service->duration;
		$times    = self::times( (string) $input['date'], (string) $input['time'], $duration );
		if ( is_wp_error( $times ) ) {
			return $times;
		}

		$customer = $this->customer( $input );
		if ( is_wp_error( $customer ) ) {
			return $customer;
		}

		$lock = 'chairit_booking_' . (int) $location->id;
		if ( ! $this->booking->lock( $lock ) ) {
			return new WP_Error( 'chairit_busy', __( 'It is very busy right now. Please try again.', 'chairit' ) );
		}

		if ( empty( $input['force'] ) ) {
			$conflicts = $this->conflicts( $staff_id, (int) $location->id, $service->ids, $times, 0, $service->processing );
			if ( $conflicts ) {
				$this->booking->unlock( $lock );
				return self::conflict_error( $conflicts );
			}
		}

		$id = $this->booking->appointments()->insert(
			array(
				'location_id'    => (int) $location->id,
				'staff_id'       => $staff_id,
				'service_id'     => (int) $service->id,
				'client_id'      => $customer['client_id'] ? $customer['client_id'] : null,
				'start_at'       => $times['start_at'],
				'end_at'         => $times['end_at'],
				'status'         => 'confirmed',
				'customer_name'  => $customer['name'],
				'customer_email' => $customer['email'],
				'customer_phone' => $customer['phone'],
				'notes'          => mb_substr( sanitize_textarea_field( (string) $input['notes'] ), 0, 1000 ),
				'service_name'   => mb_substr( $service->name, 0, 191 ),
				'price'          => $service->price,
				'price_type'     => $service->price_type,
				'processing'     => Chairit_Appointments::encode_processing( $service->processing ),
				'sms_optin'      => 1,
				'source'         => 'salon',
				'created_by'     => get_current_user_id() ? get_current_user_id() : null,
			)
		);
		if ( ! is_wp_error( $id ) ) {
			$this->booking->appointments()->set_services( $id, $service->services );
		}
		$this->booking->unlock( $lock );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$appointment = $this->booking->appointments()->get( $id );
		/** This action is documented in includes/class-chairit-booking.php */
		do_action(
			'chairit_appointment_created',
			$appointment,
			array(
				'by'     => 'salon',
				'notify' => ! empty( $input['notify'] ) && '' !== $customer['email'],
			)
		);
		return $appointment;
	}

	/**
	 * Wijzigt een afspraak: tijd, duur, behandelaar, behandeling, notitie en contactgegevens.
	 * Alleen meegegeven sleutels veranderen.
	 *
	 * @param int   $id    Afspraak.
	 * @param array $input date, time, duration, staff_id, service_ids (of service_id), notes, name, email, phone, notify, force.
	 * @return object|WP_Error De bijgewerkte afspraak.
	 */
	public function update( $id, array $input ) {
		$old = $this->booking->appointments()->get( (int) $id );
		if ( ! $old ) {
			return new WP_Error( 'chairit_not_found', __( 'This appointment could not be found.', 'chairit' ) );
		}
		if ( ! in_array( $old->status, Chairit_Appointments::ACTIVE_STATUSES, true ) ) {
			return new WP_Error( 'chairit_not_editable', __( 'This appointment can no longer be changed.', 'chairit' ) );
		}

		$start   = new DateTimeImmutable( $old->start_at, wp_timezone() );
		$minutes = (int) ( ( strtotime( $old->end_at ) - strtotime( $old->start_at ) ) / 60 );
		$row     = array();

		// Behandeling: naam en prijs gaan mee; de duur alleen als er geen eigen duur is meegegeven.
		$current = array_map( 'intval', wp_list_pluck( $this->booking->appointments()->services( $old ), 'service_id' ) );
		$wanted  = isset( $input['service_ids'] ) ? array_values( array_filter( array_map( 'intval', (array) $input['service_ids'] ) ) ) : ( isset( $input['service_id'] ) ? array( (int) $input['service_id'] ) : $current );
		$service = null;
		if ( $wanted !== $current ) {
			$service = $this->booking->combine( $wanted );
			if ( is_wp_error( $service ) ) {
				return $service;
			}
			$row['service_id']   = (int) $service->id;
			$row['service_name'] = mb_substr( $service->name, 0, 191 );
			$row['price']        = $service->price;
			$row['price_type']   = $service->price_type;
			$row['processing']   = Chairit_Appointments::encode_processing( $service->processing );
			$minutes             = (int) $service->duration;
		}

		$staff_id = (int) $old->staff_id;
		if ( isset( $input['staff_id'] ) && (int) $input['staff_id'] !== $staff_id ) {
			$staff_id = $this->check_staff( (int) $input['staff_id'], (int) $old->location_id );
			if ( is_wp_error( $staff_id ) ) {
				return $staff_id;
			}
			$row['staff_id'] = $staff_id;
		}

		$times = self::times(
			isset( $input['date'] ) ? (string) $input['date'] : $start->format( 'Y-m-d' ),
			isset( $input['time'] ) ? (string) $input['time'] : $start->format( 'H:i' ),
			! empty( $input['duration'] ) ? (int) $input['duration'] : $minutes
		);
		if ( is_wp_error( $times ) ) {
			return $times;
		}
		if ( $times['start_at'] !== $old->start_at || $times['end_at'] !== $old->end_at ) {
			$row['start_at'] = $times['start_at'];
			$row['end_at']   = $times['end_at'];
			if ( $times['start_at'] !== $old->start_at ) {
				// Nieuwe tijd: de herinnering opnieuw laten versturen.
				$row['reminder_sent_at'] = null;
			}
		}

		if ( isset( $input['notes'] ) ) {
			$row['notes'] = mb_substr( sanitize_textarea_field( (string) $input['notes'] ), 0, 1000 );
		}

		if ( isset( $input['name'] ) || isset( $input['email'] ) || isset( $input['phone'] ) ) {
			$customer = $this->customer(
				array(
					'client_id' => 0,
					'name'      => isset( $input['name'] ) ? $input['name'] : $old->customer_name,
					'email'     => isset( $input['email'] ) ? $input['email'] : $old->customer_email,
					'phone'     => isset( $input['phone'] ) ? $input['phone'] : $old->customer_phone,
				)
			);
			if ( is_wp_error( $customer ) ) {
				return $customer;
			}
			$row['customer_name']  = $customer['name'];
			$row['customer_email'] = $customer['email'];
			$row['customer_phone'] = $customer['phone'];
			if ( $customer['client_id'] ) {
				$row['client_id'] = $customer['client_id'];
			}
		}

		$moved = isset( $row['start_at'] ) || isset( $row['staff_id'] ) || isset( $row['service_id'] );
		$lock  = 'chairit_booking_' . (int) $old->location_id;
		if ( ! $this->booking->lock( $lock ) ) {
			return new WP_Error( 'chairit_busy', __( 'It is very busy right now. Please try again.', 'chairit' ) );
		}
		if ( $moved && empty( $input['force'] ) ) {
			$processing = $service ? $service->processing : Chairit_Appointments::decode_processing( $old->processing );
			$conflicts  = $this->conflicts( $staff_id, (int) $old->location_id, $service ? $service->ids : $current, $times, (int) $old->id, $processing );
			if ( $conflicts ) {
				$this->booking->unlock( $lock );
				return self::conflict_error( $conflicts );
			}
		}

		$saved = ! $row || $this->booking->appointments()->update( $old->id, $row );
		if ( $saved && $service ) {
			$this->booking->appointments()->set_services( $old->id, $service->services );
		}
		$this->booking->unlock( $lock );
		if ( ! $saved ) {
			return new WP_Error( 'chairit_db_error', __( 'The changes could not be saved. Please try again.', 'chairit' ) );
		}

		$appointment = $this->booking->appointments()->get( $old->id );
		if ( $moved ) {
			/**
			 * Afspraak verplaatst of gewijzigd door de salon (andere tijd, duur, behandelaar of behandeling).
			 *
			 * @param object $appointment Afspraak (nieuw).
			 * @param object $old         Afspraak (zoals hij was).
			 * @param array  $context     notify: de klant mailen.
			 */
			do_action( 'chairit_appointment_rescheduled', $appointment, $old, array( 'notify' => ! empty( $input['notify'] ) && '' !== (string) $appointment->customer_email ) );
		}
		return $appointment;
	}

	/**
	 * Wijzigt de status vanuit de agenda (bevestigen, afwijzen, annuleren, no-show).
	 *
	 * @param int    $id     Afspraak.
	 * @param string $action confirm, decline, cancel, no_show of undo_no_show.
	 * @param bool   $notify Klant mailen.
	 * @return object|WP_Error
	 */
	public function set_status( $id, $action, $notify = true ) {
		$statuses    = array(
			'confirm'      => 'confirmed',
			'decline'      => 'declined',
			'cancel'       => 'cancelled',
			'no_show'      => 'no_show',
			'undo_no_show' => 'confirmed',
		);
		$appointment = $this->booking->appointments()->get( (int) $id );
		if ( ! $appointment ) {
			return new WP_Error( 'chairit_not_found', __( 'This appointment could not be found.', 'chairit' ) );
		}
		if ( ! isset( $statuses[ $action ] ) ) {
			return new WP_Error( 'chairit_invalid_status', __( 'This change is not possible for this appointment.', 'chairit' ) );
		}
		return $this->booking->change_status( $appointment, $statuses[ $action ], 'salon', array( 'notify' => (bool) $notify ) );
	}

	/**
	 * Waarschuwingen bij inplannen of verplaatsen.
	 *
	 * @param int   $staff_id    Behandelaar.
	 * @param int   $location_id Vestiging.
	 * @param int[] $service_ids Behandeling(en).
	 * @param array $times       date, start, end (H:i).
	 * @param int   $exclude_id  Afspraak die niet meetelt (bij verplaatsen).
	 * @param array $processing  Inwerktijd ([ begin, eind ] in minuten na het begin): dan is de behandelaar vrij.
	 * @return string[] Leeg = geen bezwaren.
	 */
	public function conflicts( $staff_id, $location_id, $service_ids, array $times, $exclude_id = 0, array $processing = array() ) {
		$member   = $this->booking->staff()->get( $staff_id );
		$name     = $member ? $member->name : '';
		$messages = array();

		// Alleen de delen waarin de behandelaar bezig is tellen mee.
		$start    = Chairit_Opening_Hours::minutes( $times['start'] );
		$duration = Chairit_Opening_Hours::minutes( $times['end'] ) - $start;
		$range    = array();
		foreach ( Chairit_Appointments::active_parts( $duration, $processing ) as $part ) {
			$range[] = array( Chairit_Opening_Hours::time_from_minutes( $start + $part[0] ), Chairit_Opening_Hours::time_from_minutes( $start + $part[1] ) );
		}

		if ( self::overlaps( $range, $this->booking->appointments()->busy( $staff_id, $times['date'], $exclude_id ) ) ) {
			/* translators: %s: name of the staff member. */
			$messages[] = sprintf( __( '%s already has an appointment at this time.', 'chairit' ), $name );
		}
		if ( self::overlaps( $range, $this->booking->blocks()->busy( $staff_id, $location_id, $times['date'] ) ) ) {
			/* translators: %s: name of the staff member. */
			$messages[] = sprintf( __( 'This time is blocked for %s.', 'chairit' ), $name );
		}

		$day = $this->booking->staff()->schedules()->day( $staff_id, $location_id, $times['date'] );
		if ( $day['absence'] && empty( $day['working'] ) ) {
			/* translators: %s: name of the staff member. */
			$messages[] = sprintf( __( '%s is absent on this day.', 'chairit' ), $name );
		} elseif ( Chairit_Opening_Hours::subtract_ranges( $range, $day['working'] ) ) {
			/* translators: %s: name of the staff member. */
			$messages[] = sprintf( __( 'This is outside the working hours of %s.', 'chairit' ), $name );
		}
		if ( $day['break'] && self::overlaps( $range, array( $day['break'] ) ) ) {
			/* translators: %s: name of the staff member. */
			$messages[] = sprintf( __( 'This is during the break of %s.', 'chairit' ), $name );
		}

		$unusual = false;
		foreach ( array_map( 'intval', (array) $service_ids ) as $service_id ) {
			$unusual = $unusual || ! in_array( (int) $staff_id, $this->booking->staff()->services()->staff_ids( $service_id ), true );
		}
		if ( $unusual ) {
			$messages[] = count( (array) $service_ids ) > 1
				/* translators: %s: name of the staff member. */
				? sprintf( __( '%s does not normally do all of these treatments.', 'chairit' ), $name )
				/* translators: %s: name of the staff member. */
				: sprintf( __( '%s does not normally do this treatment.', 'chairit' ), $name );
		}
		return $messages;
	}

	/**
	 * Pauze op één dag verschuiven, overslaan of terugzetten naar de vaste pauze.
	 *
	 * @param array $input location_id, staff_id, date, action (move, skip of reset), start en end (bij move), force.
	 * @return array|WP_Error Pauze van die dag (zie break_info()).
	 */
	public function move_break( array $input ) {
		$input = wp_parse_args(
			$input,
			array(
				'location_id' => 0,
				'staff_id'    => 0,
				'date'        => '',
				'action'      => 'move',
				'start'       => '',
				'end'         => '',
				'force'       => false,
			)
		);

		$location = ( new Chairit_Locations() )->get( (int) $input['location_id'] );
		if ( ! $location ) {
			return new WP_Error( 'chairit_invalid_location', __( 'This location does not exist.', 'chairit' ) );
		}
		$staff_id = $this->check_staff( (int) $input['staff_id'], (int) $location->id );
		if ( is_wp_error( $staff_id ) ) {
			return $staff_id;
		}
		$date = (string) $input['date'];
		if ( ! self::is_date( $date ) ) {
			return new WP_Error( 'chairit_invalid_time', __( 'Choose a date and time.', 'chairit' ) );
		}

		$schedules = $this->booking->staff()->schedules();
		if ( 'reset' === $input['action'] ) {
			$schedules->reset_break( $staff_id, $location->id, $date );
			return self::break_info( $schedules->day( $staff_id, $location->id, $date ) );
		}
		if ( 'skip' === $input['action'] ) {
			$schedules->set_break_override( $staff_id, $location->id, $date, '', '' );
			return self::break_info( $schedules->day( $staff_id, $location->id, $date ) );
		}

		$start = Chairit_Opening_Hours::minutes( (string) $input['start'] );
		$end   = Chairit_Opening_Hours::minutes( (string) $input['end'] );
		if ( null === $start || null === $end || $end - $start < Chairit_Services::MIN_DURATION || $end - $start > Chairit_Schedules::MAX_BREAK ) {
			return new WP_Error(
				'chairit_invalid_break',
				/* translators: %d: maximum minutes. */
				sprintf( __( 'Choose a break between 5 and %d minutes on the same day.', 'chairit' ), Chairit_Schedules::MAX_BREAK )
			);
		}
		$break = array( Chairit_Opening_Hours::time_from_minutes( $start ), Chairit_Opening_Hours::time_from_minutes( $end ) );

		if ( empty( $input['force'] ) && self::overlaps( array( $break ), $this->booking->appointments()->busy( $staff_id, $date ) ) ) {
			$member = $this->booking->staff()->get( $staff_id );
			/* translators: %s: name of the staff member. */
			return self::conflict_error( array( sprintf( __( '%s already has an appointment at this time.', 'chairit' ), $member->name ) ) );
		}

		// Weer op de vaste tijd: dan geen afwijking meer bewaren.
		$day     = $schedules->day( $staff_id, $location->id, $date );
		$default = Chairit_Schedules::effective_break( $day['working'], $schedules->get_break( $staff_id, $location->id ), null );
		if ( $default === $break ) {
			$schedules->reset_break( $staff_id, $location->id, $date );
		} else {
			$schedules->set_break_override( $staff_id, $location->id, $date, $break[0], $break[1] );
		}
		return self::break_info( $schedules->day( $staff_id, $location->id, $date ) );
	}

	/**
	 * Pauze van een dag voor de agenda.
	 *
	 * @param array $day Zie Chairit_Schedules::day().
	 * @return array|null start, end en moved (verschoven); null zonder pauze.
	 */
	private static function break_info( array $day ) {
		if ( ! $day['break'] ) {
			return null;
		}
		return array(
			'start' => $day['break'][0],
			'end'   => $day['break'][1],
			'moved' => (bool) $day['break_moved'],
		);
	}

	/**
	 * Fout met de waarschuwingen; de agenda vraagt dan "toch inplannen?".
	 *
	 * @param string[] $conflicts Waarschuwingen.
	 * @return WP_Error
	 */
	private static function conflict_error( array $conflicts ) {
		return new WP_Error(
			'chairit_conflict',
			implode( ' ', $conflicts ),
			array(
				'status'    => 409,
				'conflicts' => $conflicts,
			)
		);
	}

	/**
	 * Bestaande behandelaar die op deze vestiging werkt.
	 *
	 * @param int $staff_id    Behandelaar.
	 * @param int $location_id Vestiging.
	 * @return int|WP_Error
	 */
	private function check_staff( $staff_id, $location_id ) {
		if ( ! $this->booking->staff()->get( $staff_id ) || ! in_array( $location_id, $this->booking->staff()->location_ids( $staff_id ), true ) ) {
			return new WP_Error( 'chairit_invalid_staff', __( 'This staff member does not work at this location.', 'chairit' ) );
		}
		return (int) $staff_id;
	}

	/**
	 * Klantgegevens: een bestaande klant, of naam met optioneel e-mail en telefoon.
	 * Met een e-mailadres komt de klant in het klantenbestand (of wordt bijgewerkt).
	 *
	 * @param array $input client_id, name, email, phone.
	 * @return array|WP_Error client_id, name, email, phone.
	 */
	private function customer( array $input ) {
		$clients = new Chairit_Clients();
		$client  = ! empty( $input['client_id'] ) ? $clients->get( (int) $input['client_id'] ) : null;
		if ( ! empty( $input['client_id'] ) && ! $client ) {
			return new WP_Error( 'chairit_not_found', __( 'This client could not be found.', 'chairit' ) );
		}

		$name  = mb_substr( trim( sanitize_text_field( (string) ( '' !== trim( (string) $input['name'] ) ? $input['name'] : ( $client ? $client->name : '' ) ) ) ), 0, 191 );
		$email = sanitize_email( (string) ( '' !== trim( (string) $input['email'] ) ? $input['email'] : ( $client ? $client->email : '' ) ) );
		$phone = mb_substr( trim( sanitize_text_field( (string) ( '' !== trim( (string) $input['phone'] ) ? $input['phone'] : ( $client ? $client->phone : '' ) ) ) ), 0, 50 );

		if ( '' === $name ) {
			return new WP_Error( 'chairit_name_required', __( 'Enter the name of the client.', 'chairit' ) );
		}
		if ( '' !== trim( (string) $input['email'] ) && ! is_email( $email ) ) {
			return new WP_Error( 'chairit_invalid_email', __( 'Please enter a valid email address.', 'chairit' ) );
		}
		if ( '' !== $phone && ! preg_match( '/^[0-9 +()\-.]{6,}$/', $phone ) ) {
			return new WP_Error( 'chairit_invalid_phone', __( 'Please enter a valid phone number.', 'chairit' ) );
		}

		$client_id = 0;
		if ( '' !== $email ) {
			$client_id = $clients->record_booking( $name, $email, $phone );
		}
		return array(
			'client_id' => $client_id,
			'name'      => $name,
			'email'     => $email,
			'phone'     => $phone,
		);
	}

	/**
	 * Begin- en eindtijd uit datum, tijd en duur (binnen dezelfde dag).
	 *
	 * @param string $date     Datum (Y-m-d).
	 * @param string $time     Tijd (H:i).
	 * @param int    $duration Minuten.
	 * @return array|WP_Error date, start, end (H:i), start_at, end_at.
	 */
	private static function times( $date, $time, $duration ) {
		$start = Chairit_Opening_Hours::minutes( $time );
		if ( ! self::is_date( $date ) || null === $start ) {
			return new WP_Error( 'chairit_invalid_time', __( 'Choose a date and time.', 'chairit' ) );
		}
		if ( $duration < Chairit_Services::MIN_DURATION || $duration > Chairit_Services::MAX_DURATION || $start + $duration > 24 * 60 - 1 ) {
			return new WP_Error( 'chairit_invalid_duration', __( 'Choose a duration that ends on the same day.', 'chairit' ) );
		}
		$begin = Chairit_Opening_Hours::time_from_minutes( $start );
		$end   = Chairit_Opening_Hours::time_from_minutes( $start + $duration );
		return array(
			'date'     => $date,
			'start'    => $begin,
			'end'      => $end,
			'start_at' => $date . ' ' . $begin . ':00',
			'end_at'   => $date . ' ' . $end . ':00',
		);
	}

	/**
	 * Overlapt een tijdvak met bezette tijdvakken?
	 *
	 * @param array $ranges Tijdvakken.
	 * @param array $busy   Bezette tijdvakken.
	 * @return bool
	 */
	private static function overlaps( array $ranges, array $busy ) {
		return Chairit_Opening_Hours::subtract_ranges( $ranges, $busy ) !== $ranges;
	}

	/**
	 * Is dit een geldige datum (Y-m-d)?
	 *
	 * @param string $date Datum.
	 * @return bool
	 */
	public static function is_date( $date ) {
		$moment = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $date );
		return $moment && $moment->format( 'Y-m-d' ) === $date;
	}
}
