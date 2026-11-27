<?php
/**
 * Online boeken: beschikbaarheid, afspraak maken en annuleren.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Regels van het boeken.
 *
 * Vrije tijden = rooster ∩ openingstijden − afwezigheid − bestaande afspraken,
 * in stappen van de ingestelde tijdstap, niet eerder dan de minimale voorbereidingstijd
 * en niet verder vooruit dan het boekvenster.
 *
 * Geblokkeerde tijd (Chairit_Time_Blocks) telt mee als bezet.
 *
 * Hooks: chairit_appointment_created ( $appointment, $context ), chairit_appointment_status_changed ( $appointment, $old_status, $by, $context ),
 * filter chairit_new_appointment_status (Pro: 'awaiting_payment' bij online betalen).
 */
class Chairit_Booking {

	/**
	 * Maximaal aantal behandelingen in één afspraak.
	 */
	const MAX_SERVICES = 6;

	/**
	 * Vestigingen.
	 *
	 * @var Chairit_Locations
	 */
	private $locations;

	/**
	 * Behandelaren.
	 *
	 * @var Chairit_Staff
	 */
	private $staff;

	/**
	 * Behandelingen.
	 *
	 * @var Chairit_Services
	 */
	private $services;

	/**
	 * Afspraken.
	 *
	 * @var Chairit_Appointments
	 */
	private $appointments;

	/**
	 * Geblokkeerde tijd.
	 *
	 * @var Chairit_Time_Blocks
	 */
	private $blocks;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Staff|null        $staff        Behandelaren (met vestigingen, behandelingen en roosters).
	 * @param Chairit_Appointments|null $appointments Afspraken.
	 */
	public function __construct( $staff = null, $appointments = null ) {
		$this->locations    = new Chairit_Locations();
		$this->staff        = $staff instanceof Chairit_Staff ? $staff : new Chairit_Staff( $this->locations );
		$this->services     = $this->staff->services();
		$this->appointments = $appointments instanceof Chairit_Appointments ? $appointments : new Chairit_Appointments();
		$this->blocks       = new Chairit_Time_Blocks();
	}

	/**
	 * Afspraken.
	 *
	 * @return Chairit_Appointments
	 */
	public function appointments() {
		return $this->appointments;
	}

	/**
	 * Behandelaren (met vestigingen, behandelingen en roosters).
	 *
	 * @return Chairit_Staff
	 */
	public function staff() {
		return $this->staff;
	}

	/**
	 * Geblokkeerde tijd.
	 *
	 * @return Chairit_Time_Blocks
	 */
	public function blocks() {
		return $this->blocks;
	}

	/**
	 * Het huidige moment in de tijdzone van de site (te overschrijven in tests via het filter chairit_now).
	 *
	 * @return DateTimeImmutable
	 */
	public static function now() {
		$now = apply_filters( 'chairit_now', null );
		return $now instanceof DateTimeImmutable ? $now->setTimezone( wp_timezone() ) : current_datetime();
	}

	// ==== Beschikbaarheid ====

	/**
	 * Eén of meer behandelingen samen, zoals ze in één afspraak komen: na elkaar, bij dezelfde behandelaar.
	 *
	 * Naam "Knippen + Kleuren", duur en prijs opgeteld. Prijssoort: vast als alles vast is; "op aanvraag"
	 * als er één op aanvraag is; anders "vanaf". Pro-filters krijgen dit object als "behandeling".
	 *
	 * @param int|int[] $service_ids Behandeling(en), in volgorde.
	 * @return object|WP_Error id (eerste), ids, name, duration, price, price_type, active, services (rijen),
	 *                         processing (inwerktijd: [ begin, eind ] in minuten na het begin).
	 */
	public function combine( $service_ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $service_ids ) ) ) );
		if ( ! $ids || count( $ids ) > self::MAX_SERVICES ) {
			return new WP_Error(
				'chairit_invalid_services',
				/* translators: %d: maximum number of treatments. */
				sprintf( __( 'Choose between 1 and %d treatments.', 'chairit' ), self::MAX_SERVICES )
			);
		}

		$rows = array();
		foreach ( $ids as $id ) {
			$service = $this->services->get( $id );
			if ( ! $service ) {
				return new WP_Error( 'chairit_invalid_booking', __( 'This treatment or location is not available.', 'chairit' ) );
			}
			$rows[] = $service;
		}

		$types = array_values( array_unique( wp_list_pluck( $rows, 'price_type' ) ) );
		$total = 0.0;
		foreach ( $rows as $row ) {
			$total += null === $row->price ? 0 : (float) $row->price;
		}
		if ( in_array( 'on_request', $types, true ) ) {
			$price_type = 'on_request';
			$price      = null;
		} else {
			$price_type = array( 'fixed' ) === $types ? 'fixed' : 'from';
			$price      = number_format( $total, 2, '.', '' );
		}

		$active = 1;
		foreach ( $rows as $row ) {
			$active = $active && (int) $row->active ? 1 : 0;
		}

		// Inwerktijd van elke behandeling, na elkaar.
		$processing = array();
		$offset     = 0;
		foreach ( $rows as $row ) {
			if ( ! empty( $row->processing_minutes ) ) {
				$start        = $offset + (int) $row->processing_start;
				$processing[] = array( $start, $start + (int) $row->processing_minutes );
			}
			$offset += (int) $row->duration;
		}

		return (object) array(
			'id'         => (int) $rows[0]->id,
			'ids'        => $ids,
			'name'       => implode( ' + ', wp_list_pluck( $rows, 'name' ) ),
			'duration'   => array_sum( array_map( 'intval', wp_list_pluck( $rows, 'duration' ) ) ),
			'price'      => $price,
			'price_type' => $price_type,
			'active'     => $active,
			'services'   => $rows,
			'processing' => $processing,
		);
	}

	/**
	 * Actieve behandelaren die alle gekozen behandelingen uitvoeren op een vestiging.
	 *
	 * @param int|int[] $service_ids Behandeling(en).
	 * @param int       $location_id Vestiging.
	 * @return object[]
	 */
	public function eligible_staff( $service_ids, $location_id ) {
		$performers = null;
		foreach ( array_map( 'intval', (array) $service_ids ) as $service_id ) {
			$ids        = $this->services->staff_ids( $service_id );
			$performers = null === $performers ? $ids : array_values( array_intersect( $performers, $ids ) );
		}
		$performers = (array) $performers;
		return array_values(
			array_filter(
				$this->staff->for_location( $location_id, true ),
				static function ( $member ) use ( $performers ) {
					return in_array( (int) $member->id, $performers, true );
				}
			)
		);
	}

	/**
	 * Vrije begintijden op een datum, voor één behandeling of meerdere na elkaar.
	 *
	 * @param int|int[] $service_id  Behandeling(en).
	 * @param int       $location_id Vestiging.
	 * @param int       $staff_id    Behandelaar, of 0 voor "geen voorkeur".
	 * @param string    $date        Datum (Y-m-d).
	 * @return array[] Per tijd: time (H:i) en staff_ids.
	 */
	public function slots( $service_id, $location_id, $staff_id, $date ) {
		$service = $this->combine( $service_id );
		if ( is_wp_error( $service ) || ! $service->active || ! $this->within_window( $date ) ) {
			return array();
		}

		$candidates = $this->eligible_staff( $service->ids, $location_id );
		if ( $staff_id ) {
			$candidates = array_values(
				array_filter(
					$candidates,
					static function ( $member ) use ( $staff_id ) {
						return (int) $member->id === (int) $staff_id;
					}
				)
			);
		}

		$interval = max( 5, (int) Chairit_Settings::get( 'slot_interval' ) );
		$duration = (int) $service->duration;
		// Alleen de delen waarin de behandelaar bezig is moeten vrij zijn; de inwerktijd mag samenvallen
		// met een andere afspraak, een blokkade of een pauze.
		$parts    = Chairit_Appointments::active_parts( $duration, $service->processing );
		$earliest = self::now()->modify( '+' . (int) Chairit_Settings::get( 'min_notice_hours' ) . ' hours' );
		$slots    = array();

		foreach ( $candidates as $member ) {
			$day  = $this->staff->schedules()->day( $member->id, $location_id, $date );
			$busy = array_merge( $this->appointments->busy( $member->id, $date ), $this->blocks->busy( $member->id, $location_id, $date ) );
			$free = array_map(
				static function ( $range ) {
					return array( Chairit_Opening_Hours::minutes( $range[0] ), Chairit_Opening_Hours::minutes( $range[1] ) );
				},
				Chairit_Opening_Hours::subtract_ranges( $day['ranges'], $busy )
			);
			if ( ! $free ) {
				continue;
			}

			$first = (int) ceil( min( array_column( $free, 0 ) ) / $interval ) * $interval;
			$last  = max( array_column( $free, 1 ) );
			for ( $minute = $first; $minute + $duration <= $last; $minute += $interval ) {
				if ( ! self::fits( $free, $parts, $minute ) ) {
					continue;
				}
				$time = Chairit_Opening_Hours::time_from_minutes( $minute );
				if ( new DateTimeImmutable( "$date $time", wp_timezone() ) < $earliest ) {
					continue;
				}
				$slots[ $minute ][] = (int) $member->id;
			}
		}//end foreach

		ksort( $slots );
		$result = array();
		foreach ( $slots as $minute => $staff_ids ) {
			$result[] = array(
				'time'      => Chairit_Opening_Hours::time_from_minutes( $minute ),
				'staff_ids' => $staff_ids,
			);
		}
		return $result;
	}

	/**
	 * Past een afspraak die om $minute begint: valt elk deel waarin de behandelaar bezig is in één vrij tijdvak?
	 *
	 * @param int[][] $free   Vrije tijdvakken in minuten, op volgorde.
	 * @param int[][] $parts  Bezige delen in minuten na het begin.
	 * @param int     $minute Begin.
	 * @return bool
	 */
	private static function fits( array $free, array $parts, $minute ) {
		foreach ( $parts as $part ) {
			$inside = false;
			foreach ( $free as $range ) {
				if ( $range[0] <= $minute + $part[0] && $minute + $part[1] <= $range[1] ) {
					$inside = true;
					break;
				}
			}
			if ( ! $inside ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Vrije tijden voor een reeks dagen.
	 *
	 * @param int|int[] $service_id  Behandeling(en).
	 * @param int       $location_id Vestiging.
	 * @param int       $staff_id    Behandelaar, of 0.
	 * @param string    $from        Eerste dag (Y-m-d).
	 * @param int       $days        Aantal dagen (max. 14).
	 * @return array[] Per dag: date en slots.
	 */
	public function days( $service_id, $location_id, $staff_id, $from, $days ) {
		$start  = new DateTimeImmutable( $from, wp_timezone() );
		$result = array();
		$count  = min( 14, max( 1, (int) $days ) );
		for ( $i = 0; $i < $count; $i++ ) {
			$date     = $start->modify( "+$i days" )->format( 'Y-m-d' );
			$result[] = array(
				'date'  => $date,
				'slots' => $this->slots( $service_id, $location_id, $staff_id, $date ),
			);
		}
		return $result;
	}

	/**
	 * Eerste dag met vrije tijden, vanaf een datum, binnen het boekvenster.
	 *
	 * @param int|int[] $service_id  Behandeling(en).
	 * @param int       $location_id Vestiging.
	 * @param int       $staff_id    Behandelaar, of 0.
	 * @param string    $from        Vanaf (Y-m-d).
	 * @return string|null Datum (Y-m-d).
	 */
	public function next_available( $service_id, $location_id, $staff_id, $from ) {
		$date = new DateTimeImmutable( max( $from, self::now()->format( 'Y-m-d' ) ), wp_timezone() );
		while ( $this->within_window( $date->format( 'Y-m-d' ) ) ) {
			if ( $this->slots( $service_id, $location_id, $staff_id, $date->format( 'Y-m-d' ) ) ) {
				return $date->format( 'Y-m-d' );
			}
			$date = $date->modify( '+1 day' );
		}
		return null;
	}

	/**
	 * Valt een datum binnen het boekvenster (vandaag t/m vandaag + booking_days)?
	 *
	 * @param string $date Datum (Y-m-d).
	 * @return bool
	 */
	public function within_window( $date ) {
		$today = self::now()->format( 'Y-m-d' );
		$last  = self::now()->modify( '+' . (int) Chairit_Settings::get( 'booking_days' ) . ' days' )->format( 'Y-m-d' );
		return $date >= $today && $date <= $last;
	}

	// ==== Boeken ====

	/**
	 * Maakt een afspraak.
	 *
	 * @param array $input service_ids (of service_id), location_id, staff_id (0 = geen voorkeur), date, time, name, email, phone, notes, newsletter (bool), payment ('', online of salon), sms (bool: sms over de afspraak, standaard ja),
	 *                     codes (cadeaubon en/of kortingscode; code mag ook voor één), birthday (MM-DD of '').
	 *                     Pro verwerkt codes en verjaardag via de filters hieronder en chairit_appointment_created.
	 * @return object|WP_Error De afspraak.
	 */
	public function book( array $input ) {
		$input             = wp_parse_args(
			$input,
			array(
				'service_id'  => 0,
				'service_ids' => array(),
				'location_id' => 0,
				'staff_id'    => 0,
				'date'        => '',
				'time'        => '',
				'name'        => '',
				'email'       => '',
				'phone'       => '',
				'notes'       => '',
				'newsletter'  => false,
				'payment'     => '',
				'sms'         => true,
				'code'        => '',
				'codes'       => array(),
				'birthday'    => '',
			)
		);
		$input['codes']    = self::sanitize_codes( array_merge( (array) $input['codes'], array( $input['code'] ) ) );
		$input['code']     = $input['codes'] ? $input['codes'][0] : '';
		$input['birthday'] = self::sanitize_birthday( $input['birthday'] );

		$customer = $this->sanitize_customer( $input );
		if ( is_wp_error( $customer ) ) {
			return $customer;
		}

		$clients = new Chairit_Clients();

		/**
		 * Mag deze klant online boeken? (Pro: de no-show-regel.)
		 *
		 * @param true|string|WP_Error $verdict true = gewoon boeken, 'pending' = alleen als aanvraag, WP_Error = weigeren.
		 * @param string               $email   E-mailadres van de klant.
		 * @param Chairit_Clients      $clients Klanten.
		 */
		$verdict = apply_filters( 'chairit_booking_verdict', true, $customer['customer_email'], $clients );
		if ( is_wp_error( $verdict ) ) {
			return $verdict;
		}

		$service  = $this->combine( ! empty( $input['service_ids'] ) ? $input['service_ids'] : (int) $input['service_id'] );
		$location = $this->locations->get( (int) $input['location_id'] );
		if ( is_wp_error( $service ) ) {
			return $service;
		}
		if ( ! $service->active || ! $location || ! (int) $location->active ) {
			return new WP_Error( 'chairit_invalid_booking', __( 'This treatment or location is not available.', 'chairit' ) );
		}

		/**
		 * Mag deze boeking zo doorgaan? (Pro: weigert "in de salon betalen" als online betalen verplicht is.)
		 *
		 * @param true|WP_Error $check   true = doorgaan, WP_Error = weigeren.
		 * @param string        $email   E-mailadres van de klant.
		 * @param object        $service Behandeling.
		 * @param array         $input   Invoer (o.a. payment: '', online of salon).
		 */
		$check = apply_filters( 'chairit_booking_check', true, $customer['customer_email'], $service, $input );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$date = (string) $input['date'];
		$time = (string) $input['time'];
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || null === Chairit_Opening_Hours::minutes( $time ) ) {
			return new WP_Error( 'chairit_invalid_time', __( 'Choose a date and time.', 'chairit' ) );
		}
		$time = Chairit_Opening_Hours::time_from_minutes( Chairit_Opening_Hours::minutes( $time ) );

		// Voorkom dubbele boekingen: controleer en sla op binnen een databaseslot.
		$lock = 'chairit_booking_' . (int) $location->id;
		if ( ! $this->lock( $lock ) ) {
			return new WP_Error( 'chairit_busy', __( 'It is very busy right now. Please try again.', 'chairit' ) );
		}

		$slot = null;
		foreach ( $this->slots( $service->ids, $location->id, (int) $input['staff_id'], $date ) as $candidate ) {
			if ( $candidate['time'] === $time ) {
				$slot = $candidate;
			}
		}
		if ( null === $slot ) {
			$this->unlock( $lock );
			return new WP_Error( 'chairit_slot_taken', __( 'Sorry, this time is no longer available. Please choose another time.', 'chairit' ) );
		}

		$staff_id = $this->pick_staff( $slot['staff_ids'], $date );

		// Klantenbestand: klant aanmaken of bijwerken; toestemming voor de nieuwsbrief alleen als die gevraagd wordt.
		$client_id = $clients->record_booking(
			$customer['customer_name'],
			$customer['customer_email'],
			$customer['customer_phone'],
			! empty( $input['newsletter'] ) && Chairit_Settings::get( 'newsletter_optin' )
		);
		$start     = new DateTimeImmutable( "$date $time", wp_timezone() );
		$status    = Chairit_Settings::needs_approval() || 'pending' === $verdict ? 'pending' : 'confirmed';

		/**
		 * Status van een nieuwe afspraak (Pro: 'awaiting_payment' als de klant eerst online betaalt).
		 *
		 * @param string $status  pending of confirmed.
		 * @param string $email   E-mailadres van de klant.
		 * @param object $service Behandeling.
		 * @param array  $input   Invoer (o.a. payment: '', online of salon).
		 */
		$filtered = apply_filters( 'chairit_new_appointment_status', $status, $customer['customer_email'], $service, $input );
		$status   = in_array( $filtered, Chairit_Appointments::HOLD_STATUSES, true ) ? $filtered : $status;

		$id = $this->appointments->insert(
			array_merge(
				$customer,
				array(
					'location_id'  => (int) $location->id,
					'staff_id'     => $staff_id,
					'service_id'   => (int) $service->id,
					'client_id'    => $client_id ? $client_id : null,
					'start_at'     => $start->format( 'Y-m-d H:i:s' ),
					'end_at'       => $start->modify( '+' . (int) $service->duration . ' minutes' )->format( 'Y-m-d H:i:s' ),
					'status'       => $status,
					'service_name' => mb_substr( $service->name, 0, 191 ),
					'price'        => $service->price,
					'price_type'   => $service->price_type,
					'processing'   => Chairit_Appointments::encode_processing( $service->processing ),
					'sms_optin'    => ! empty( $input['sms'] ) ? 1 : 0,
				)
			)
		);
		if ( ! is_wp_error( $id ) ) {
			$this->appointments->set_services( $id, $service->services );
		}
		$this->unlock( $lock );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$appointment = $this->appointments->get( $id );
		/**
		 * Nieuwe afspraak.
		 *
		 * @param object $appointment Afspraak.
		 * @param array  $context     by (customer of salon), notify (klant mailen; alleen bij salon), codes (ingevulde codes; Pro:
		 *                            cadeaubon en kortingscode), email en birthday (MM-DD of ''; Pro bewaart hem bij de klant).
		 */
		do_action(
			'chairit_appointment_created',
			$appointment,
			array(
				'by'       => 'customer',
				'codes'    => $input['codes'],
				'email'    => $customer['customer_email'],
				'birthday' => $input['birthday'],
			)
		);
		return $appointment;
	}

	/**
	 * Codes uit het boekingsformulier: hooguit drie, uniek, elk hooguit 40 tekens.
	 *
	 * @param array $codes Codes.
	 * @return string[]
	 */
	public static function sanitize_codes( array $codes ) {
		$clean = array();
		foreach ( $codes as $code ) {
			$code = mb_substr( trim( sanitize_text_field( (string) $code ) ), 0, 40 );
			if ( '' !== $code && ! in_array( strtoupper( $code ), array_map( 'strtoupper', $clean ), true ) ) {
				$clean[] = $code;
			}
		}
		return array_slice( $clean, 0, 3 );
	}

	/**
	 * Verjaardag als MM-DD (zonder jaar), of '' als hij niet klopt.
	 *
	 * @param string $birthday Invoer (MM-DD).
	 * @return string
	 */
	public static function sanitize_birthday( $birthday ) {
		$birthday = trim( (string) $birthday );
		if ( ! preg_match( '/^(\d{2})-(\d{2})$/', $birthday, $match ) ) {
			return '';
		}
		// 2024 is een schrikkeljaar: 29 februari mag.
		return checkdate( (int) $match[1], (int) $match[2], 2024 ) ? $birthday : '';
	}

	/**
	 * Controleert de gegevens van de klant.
	 *
	 * @param array $input Invoer.
	 * @return array|WP_Error Kolommen voor de afspraak.
	 */
	private function sanitize_customer( array $input ) {
		$name  = mb_substr( trim( sanitize_text_field( $input['name'] ) ), 0, 191 );
		$email = sanitize_email( $input['email'] );
		$phone = mb_substr( trim( sanitize_text_field( $input['phone'] ) ), 0, 50 );

		if ( '' === $name ) {
			return new WP_Error( 'chairit_name_required', __( 'Please enter your name.', 'chairit' ) );
		}
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'chairit_invalid_email', __( 'Please enter a valid email address.', 'chairit' ) );
		}
		if ( '' === $phone && Chairit_Settings::get( 'phone_required' ) ) {
			return new WP_Error( 'chairit_phone_required', __( 'Please enter your phone number.', 'chairit' ) );
		}
		if ( '' !== $phone && ! preg_match( '/^[0-9 +()\-.]{6,}$/', $phone ) ) {
			return new WP_Error( 'chairit_invalid_phone', __( 'Please enter a valid phone number.', 'chairit' ) );
		}

		return array(
			'customer_name'  => $name,
			'customer_email' => $email,
			'customer_phone' => $phone,
			'notes'          => mb_substr( sanitize_textarea_field( $input['notes'] ), 0, 1000 ),
		);
	}

	/**
	 * Bij "geen voorkeur": de behandelaar met de minste afspraken die dag.
	 *
	 * @param int[]  $staff_ids Beschikbare behandelaren (in volgorde).
	 * @param string $date      Datum.
	 * @return int
	 */
	private function pick_staff( array $staff_ids, $date ) {
		$best       = (int) $staff_ids[0];
		$best_count = PHP_INT_MAX;
		foreach ( $staff_ids as $staff_id ) {
			$count = $this->appointments->count_on( $staff_id, $date );
			if ( $count < $best_count ) {
				$best       = (int) $staff_id;
				$best_count = $count;
			}
		}
		return $best;
	}

	// ==== Status ====

	/**
	 * Mag de klant deze afspraak nog zelf annuleren?
	 *
	 * @param object $appointment Afspraak.
	 * @return bool
	 */
	public function can_cancel( $appointment ) {
		$hours = (int) Chairit_Settings::get( 'cancel_hours' );
		if ( 0 === $hours || ! in_array( $appointment->status, Chairit_Appointments::ACTIVE_STATUSES, true ) ) {
			return false;
		}
		$deadline = ( new DateTimeImmutable( $appointment->start_at, wp_timezone() ) )->modify( "-$hours hours" );
		return self::now() <= $deadline;
	}

	/**
	 * Annuleren door de klant (via de code uit de e-mail).
	 *
	 * @param string $token Code.
	 * @return object|WP_Error De afspraak.
	 */
	public function cancel_by_customer( $token ) {
		$appointment = $this->appointments->get_by_token( $token );
		if ( ! $appointment ) {
			return new WP_Error( 'chairit_not_found', __( 'This appointment could not be found.', 'chairit' ) );
		}
		if ( ! $this->can_cancel( $appointment ) ) {
			return new WP_Error( 'chairit_cannot_cancel', __( 'This appointment can no longer be cancelled online. Please contact the salon.', 'chairit' ) );
		}
		return $this->change_status( $appointment, 'cancelled', 'customer' );
	}

	/**
	 * Wijzigt de status (door de salon of de klant) en laat de e-mails versturen.
	 *
	 * @param object $appointment Afspraak.
	 * @param string $status      confirmed, declined of cancelled.
	 * @param string $by          salon, customer of system.
	 * @param array  $context     Extra, bijv. notify (false = de klant geen e-mail sturen; agenda).
	 * @return object|WP_Error De bijgewerkte afspraak.
	 */
	public function change_status( $appointment, $status, $by = 'salon', array $context = array() ) {
		$allowed = array(
			// Na het online betalen (of als dat niet lukt).
			'awaiting_payment' => array( 'confirmed', 'pending', 'cancelled' ),
			'pending'          => array( 'confirmed', 'declined', 'cancelled' ),
			'confirmed'        => array( 'cancelled', 'no_show' ),
			'no_show'          => array( 'confirmed' ),
		);
		if ( empty( $allowed[ $appointment->status ] ) || ! in_array( $status, $allowed[ $appointment->status ], true ) ) {
			return new WP_Error( 'chairit_invalid_status', __( 'This change is not possible for this appointment.', 'chairit' ) );
		}
		// No-show kan pas als de afspraak begonnen is.
		if ( 'no_show' === $status && self::now()->format( 'Y-m-d H:i:s' ) < $appointment->start_at ) {
			return new WP_Error( 'chairit_too_early', __( 'An appointment can only be marked as a no-show once it has started.', 'chairit' ) );
		}

		$old = $appointment->status;
		$this->appointments->set_status( $appointment->id, $status );
		$updated = $this->appointments->get( $appointment->id );
		/**
		 * Status gewijzigd.
		 *
		 * @param object $updated Afspraak.
		 * @param string $old     Oude status.
		 * @param string $by      salon, customer of system.
		 * @param array  $context Extra, bijv. notify.
		 */
		do_action( 'chairit_appointment_status_changed', $updated, $old, $by, $context );
		return $updated;
	}

	// ==== Weergave ====

	/**
	 * Samenvatting van een afspraak voor de website en e-mails.
	 *
	 * @param object $appointment Afspraak.
	 * @return array
	 */
	public function summary( $appointment ) {
		$location = $this->locations->get( $appointment->location_id );
		$member   = $this->staff->get( $appointment->staff_id );
		$start    = new DateTimeImmutable( $appointment->start_at, wp_timezone() );
		$end      = new DateTimeImmutable( $appointment->end_at, wp_timezone() );
		$labels   = Chairit_Appointments::status_labels();
		$minutes  = (int) ( ( $end->getTimestamp() - $start->getTimestamp() ) / 60 );

		return array(
			'id'           => (int) $appointment->id,
			'status'       => $appointment->status,
			'status_label' => $labels[ $appointment->status ],
			'service'      => $appointment->service_name,
			'staff'        => $member ? $member->name : '',
			'staff_color'  => $member ? $member->color : '',
			'location'     => $location ? $location->name : '',
			'address'      => $location ? $location->address : '',
			'phone'        => $location ? $location->phone : '',
			'date'         => wp_date( get_option( 'date_format' ), $start->getTimestamp() ),
			'weekday'      => wp_date( 'l', $start->getTimestamp() ),
			'time'         => wp_date( get_option( 'time_format' ), $start->getTimestamp() ),
			'end_time'     => wp_date( get_option( 'time_format' ), $end->getTimestamp() ),
			'duration'     => Chairit_Format::duration( $minutes ),
			'price'        => Chairit_Format::price( $appointment->price, $appointment->price_type ),
			'start'        => $start->format( DATE_ATOM ),
			'end'          => $end->format( DATE_ATOM ),
			'name'         => $appointment->customer_name,
			'can_cancel'   => $this->can_cancel( $appointment ),
			'services'     => array_map(
				static function ( $row ) {
					return array(
						'name'     => $row->service_name,
						'duration' => Chairit_Format::duration( $row->duration ),
						'price'    => Chairit_Format::price( $row->price, $row->price_type ),
					);
				},
				$this->appointments->services( $appointment )
			),
		);
	}

	/**
	 * Neemt een databaseslot (voorkomt dubbele boekingen bij gelijktijdige aanvragen).
	 *
	 * @param string $name Naam.
	 * @return bool
	 */
	public function lock( $name ) {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Databaseslot.
	}

	/**
	 * Geeft een databaseslot vrij.
	 *
	 * @param string $name Naam.
	 */
	public function unlock( $name ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Databaseslot.
	}
}
