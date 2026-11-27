<?php
/**
 * Afspraken.
 *
 * @package ChairIt
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- ChairIt gebruikt eigen tabellen; daar is geen WordPress-API voor.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Opslag van afspraken. Tijden (start_at, end_at) zijn in de tijdzone van de site.
 * De regels (beschikbaarheid, annuleren) staan in Chairit_Booking.
 */
class Chairit_Appointments {

	const STATUSES = array( 'awaiting_payment', 'pending', 'confirmed', 'cancelled', 'declined', 'no_show' );

	/**
	 * Statussen van een afspraak die doorgaat.
	 */
	const ACTIVE_STATUSES = array( 'pending', 'confirmed' );

	/**
	 * Statussen die een tijdvak bezet houden (ook tijdens het online betalen).
	 */
	const HOLD_STATUSES = array( 'awaiting_payment', 'pending', 'confirmed' );

	/**
	 * Volledige tabelnaam.
	 *
	 * @return string
	 */
	public function table() {
		return Chairit_DB::table( 'appointments' );
	}

	/**
	 * Namen van de statussen.
	 *
	 * @return string[]
	 */
	public static function status_labels() {
		return array(
			'awaiting_payment' => __( 'Awaiting payment', 'chairit' ),
			'pending'          => __( 'Awaiting confirmation', 'chairit' ),
			'confirmed'        => __( 'Confirmed', 'chairit' ),
			'cancelled'        => __( 'Cancelled', 'chairit' ),
			'declined'         => __( 'Declined', 'chairit' ),
			'no_show'          => __( 'No-show', 'chairit' ),
		);
	}

	/**
	 * Voegt een afspraak toe (gegevens zijn al gecontroleerd).
	 *
	 * @param array $row Kolommen.
	 * @return int|WP_Error Id.
	 */
	public function insert( array $row ) {
		global $wpdb;
		$now = Chairit_Booking::now()->format( 'Y-m-d H:i:s' );

		$row = array_merge(
			$row,
			array(
				'token'      => bin2hex( random_bytes( 16 ) ),
				'created_at' => $now,
				'updated_at' => $now,
			)
		);

		if ( false === $wpdb->insert( $this->table(), $row ) ) {
			return new WP_Error( 'chairit_db_error', __( 'The appointment could not be saved. Please try again.', 'chairit' ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Eén afspraak.
	 *
	 * @param int $id Id.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table(), $id ) );
	}

	// ==== Behandelingen van een afspraak ====

	/**
	 * Legt de behandelingen van een afspraak vast (vervangt wat er stond).
	 *
	 * @param int      $appointment_id Afspraak.
	 * @param object[] $services       Behandelingen in volgorde (id, name, duration, price, price_type).
	 */
	public function set_services( $appointment_id, array $services ) {
		global $wpdb;
		$table = Chairit_DB::table( 'appointment_services' );
		$wpdb->delete( $table, array( 'appointment_id' => (int) $appointment_id ), array( '%d' ) );
		foreach ( array_values( $services ) as $index => $service ) {
			$wpdb->insert(
				$table,
				array(
					'appointment_id' => (int) $appointment_id,
					'service_id'     => (int) $service->id,
					'service_name'   => mb_substr( (string) $service->name, 0, 191 ),
					'duration'       => (int) $service->duration,
					'price'          => null === $service->price || '' === $service->price ? null : $service->price,
					'price_type'     => $service->price_type,
					'sort_order'     => $index,
				)
			);
		}
	}

	/**
	 * Behandelingen van afspraken, in volgorde. Afspraken van vóór meerdere behandelingen
	 * (zonder eigen regels) krijgen één regel uit de afspraak zelf.
	 *
	 * @param object[] $appointments Afspraken.
	 * @return array appointment_id => object[] (service_id, service_name, duration, price, price_type).
	 */
	public function services_for( array $appointments ) {
		global $wpdb;
		$result = array();
		$ids    = implode( ',', array_filter( array_map( 'intval', wp_list_pluck( $appointments, 'id' ) ) ) );
		if ( '' !== $ids ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM %i WHERE FIND_IN_SET(appointment_id, %s) ORDER BY appointment_id, sort_order, id', Chairit_DB::table( 'appointment_services' ), $ids )
			);
			foreach ( $rows as $row ) {
				$result[ (int) $row->appointment_id ][] = $row;
			}
		}
		foreach ( $appointments as $appointment ) {
			if ( empty( $result[ (int) $appointment->id ] ) ) {
				$result[ (int) $appointment->id ] = array(
					(object) array(
						'service_id'   => (int) $appointment->service_id,
						'service_name' => $appointment->service_name,
						'duration'     => (int) ( ( strtotime( $appointment->end_at ) - strtotime( $appointment->start_at ) ) / 60 ),
						'price'        => $appointment->price,
						'price_type'   => $appointment->price_type,
					),
				);
			}
		}
		return $result;
	}

	/**
	 * Behandelingen van één afspraak (zie services_for()).
	 *
	 * @param object $appointment Afspraak.
	 * @return object[]
	 */
	public function services( $appointment ) {
		$all = $this->services_for( array( $appointment ) );
		return $all[ (int) $appointment->id ];
	}

	/**
	 * Afspraak via de geheime code uit de e-mail.
	 *
	 * @param string $token Code (32 hexadecimale tekens).
	 * @return object|null
	 */
	public function get_by_token( $token ) {
		global $wpdb;
		if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token = %s', $this->table(), $token ) );
	}

	/**
	 * Wijzigt de status.
	 *
	 * @param int    $id     Id.
	 * @param string $status Nieuwe status.
	 * @return bool
	 */
	public function set_status( $id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return false;
		}
		return false !== $wpdb->update(
			$this->table(),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Wijzigt kolommen van een afspraak (gegevens zijn al gecontroleerd).
	 *
	 * @param int   $id  Id.
	 * @param array $row Kolommen.
	 * @return bool
	 */
	public function update( $id, array $row ) {
		global $wpdb;
		$row['updated_at'] = Chairit_Booking::now()->format( 'Y-m-d H:i:s' );
		return false !== $wpdb->update( $this->table(), $row, array( 'id' => (int) $id ) );
	}

	/**
	 * Bezette tijdvakken van een behandelaar op een datum (alle vestigingen), zonder de inwerktijd.
	 *
	 * @param int    $staff_id   Behandelaar.
	 * @param string $date       Datum (Y-m-d).
	 * @param int    $exclude_id Afspraak die niet meetelt.
	 * @return array Tijdvakken [ [ '09:00', '09:45' ], ... ].
	 */
	public function busy( $staff_id, $date, $exclude_id = 0 ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT start_at, end_at, processing FROM %i WHERE staff_id = %d AND start_at >= %s AND start_at < %s AND FIND_IN_SET(status, %s) AND id <> %d ORDER BY start_at',
				$this->table(),
				$staff_id,
				$date . ' 00:00:00',
				gmdate( 'Y-m-d', strtotime( $date . ' +1 day' ) ) . ' 00:00:00',
				implode( ',', self::HOLD_STATUSES ),
				$exclude_id
			)
		);

		// Tijdens de inwerktijd is de behandelaar vrij: alleen de delen ervoor en erna zijn bezet.
		$busy = array();
		foreach ( $rows as $row ) {
			$start = Chairit_Opening_Hours::minutes( substr( $row->start_at, 11, 5 ) );
			foreach ( self::active_parts( self::minutes_of( $row ), self::decode_processing( $row->processing ) ) as $part ) {
				$busy[] = array( Chairit_Opening_Hours::time_from_minutes( $start + $part[0] ), Chairit_Opening_Hours::time_from_minutes( $start + $part[1] ) );
			}
		}
		return $busy;
	}

	/**
	 * Regels onder de prijs voor de salon (agenda, lijst met afspraken), elk met label en value.
	 * Pro vult ze: een cadeaubon of kortingscode en wat er nog te betalen is.
	 *
	 * @param object $appointment Afspraak.
	 * @return array[]
	 */
	public static function price_lines( $appointment ) {
		/**
		 * Regels onder de prijs van een afspraak.
		 *
		 * @param array[] $lines       Elk array( 'label' => …, 'value' => … ), standaard leeg.
		 * @param object  $appointment Afspraak.
		 */
		$lines = apply_filters( 'chairit_appointment_price_lines', array(), $appointment );
		return is_array( $lines ) ? array_values( $lines ) : array();
	}

	/**
	 * Duur van een afspraak in minuten.
	 *
	 * @param object $appointment Afspraak (start_at, end_at).
	 * @return int
	 */
	public static function minutes_of( $appointment ) {
		return max( 0, (int) ( ( strtotime( $appointment->end_at ) - strtotime( $appointment->start_at ) ) / 60 ) );
	}

	/**
	 * Inwerktijd zoals hij in de afspraak staat: "30-65,150-170" (minuten na het begin).
	 *
	 * @param int[][] $gaps [ begin, eind ] per inwerktijd.
	 * @return string
	 */
	public static function encode_processing( array $gaps ) {
		$parts = array();
		foreach ( $gaps as $gap ) {
			$parts[] = (int) $gap[0] . '-' . (int) $gap[1];
		}
		return implode( ',', $parts );
	}

	/**
	 * Inwerktijd uit de afspraak.
	 *
	 * @param string $text Zoals encode_processing().
	 * @return int[][] [ begin, eind ] in minuten na het begin, op volgorde.
	 */
	public static function decode_processing( $text ) {
		$gaps = array();
		foreach ( array_filter( explode( ',', (string) $text ) ) as $part ) {
			$pair = array_map( 'intval', explode( '-', $part ) );
			if ( 2 === count( $pair ) && $pair[0] >= 0 && $pair[1] > $pair[0] ) {
				$gaps[] = $pair;
			}
		}
		usort(
			$gaps,
			static function ( $a, $b ) {
				return $a[0] - $b[0];
			}
		);
		return $gaps;
	}

	/**
	 * Inwerktijd binnen de duur (de salon kan een afspraak in de agenda korter maken).
	 *
	 * @param int     $duration Duur in minuten.
	 * @param int[][] $gaps     Inwerktijd.
	 * @return int[][]
	 */
	public static function clip_processing( $duration, array $gaps ) {
		$clipped = array();
		foreach ( $gaps as $gap ) {
			$end = min( (int) $duration, $gap[1] );
			if ( $end > $gap[0] ) {
				$clipped[] = array( $gap[0], $end );
			}
		}
		return $clipped;
	}

	/**
	 * Delen waarin de behandelaar bezig is: de hele afspraak min de inwerktijd.
	 *
	 * @param int     $duration Duur in minuten.
	 * @param int[][] $gaps     Inwerktijd (op volgorde).
	 * @return int[][] [ begin, eind ] in minuten na het begin.
	 */
	public static function active_parts( $duration, array $gaps ) {
		$parts  = array();
		$cursor = 0;
		foreach ( self::clip_processing( $duration, $gaps ) as $gap ) {
			$start = max( $cursor, $gap[0] );
			if ( $start > $cursor ) {
				$parts[] = array( $cursor, $start );
			}
			$cursor = max( $cursor, $gap[1] );
		}
		if ( $cursor < $duration ) {
			$parts[] = array( $cursor, (int) $duration );
		}
		return $parts;
	}

	/**
	 * Aantal actieve afspraken van een behandelaar op een datum.
	 *
	 * @param int    $staff_id Behandelaar.
	 * @param string $date     Datum (Y-m-d).
	 * @return int
	 */
	public function count_on( $staff_id, $date ) {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE staff_id = %d AND start_at >= %s AND start_at < %s AND FIND_IN_SET(status, %s)',
				$this->table(),
				$staff_id,
				$date . ' 00:00:00',
				gmdate( 'Y-m-d', strtotime( $date . ' +1 day' ) ) . ' 00:00:00',
				implode( ',', self::HOLD_STATUSES )
			)
		);
	}

	/**
	 * Afspraken zoeken.
	 *
	 * @param array $args from, to (Y-m-d H:i:s), statuses (array), location_id, staff_id, order (ASC/DESC), limit.
	 * @return object[]
	 */
	public function query( array $args = array() ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'from'        => '0000-01-01 00:00:00',
				'to'          => '9999-12-31 23:59:59',
				'statuses'    => self::STATUSES,
				'location_id' => 0,
				'staff_id'    => 0,
				'order'       => 'ASC',
				'limit'       => 200,
			)
		);

		// Statussen komen uit een vaste lijst; FIND_IN_SET houdt de SQL vast (geen samengestelde query).
		$statuses = implode( ',', array_intersect( (array) $args['statuses'], self::STATUSES ) );
		$location = (int) $args['location_id'];
		$staff    = (int) $args['staff_id'];
		$limit    = (int) $args['limit'];

		if ( 'DESC' === strtoupper( $args['order'] ) ) {
			return $wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM %i WHERE start_at >= %s AND start_at <= %s AND FIND_IN_SET(status, %s) AND ( %d = 0 OR location_id = %d ) AND ( %d = 0 OR staff_id = %d ) ORDER BY start_at DESC, id DESC LIMIT %d', $this->table(), $args['from'], $args['to'], $statuses, $location, $location, $staff, $staff, $limit )
			);
		}
		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE start_at >= %s AND start_at <= %s AND FIND_IN_SET(status, %s) AND ( %d = 0 OR location_id = %d ) AND ( %d = 0 OR staff_id = %d ) ORDER BY start_at ASC, id ASC LIMIT %d', $this->table(), $args['from'], $args['to'], $statuses, $location, $location, $staff, $staff, $limit )
		);
	}

	/**
	 * Aantal no-shows per klant.
	 *
	 * @param int[] $client_ids Klanten.
	 * @return int[] client_id => aantal (alleen klanten met no-shows).
	 */
	public function no_show_counts( array $client_ids ) {
		global $wpdb;
		$ids = implode( ',', array_filter( array_map( 'intval', $client_ids ) ) );
		if ( '' === $ids ) {
			return array();
		}
		$rows   = $wpdb->get_results(
			$wpdb->prepare( 'SELECT client_id, COUNT(*) AS total FROM %i WHERE status = %s AND FIND_IN_SET(client_id, %s) GROUP BY client_id', $this->table(), 'no_show', $ids )
		);
		$counts = array();
		foreach ( $rows as $row ) {
			$counts[ (int) $row->client_id ] = (int) $row->total;
		}
		return $counts;
	}

	/**
	 * Aantal afspraken dat op bevestiging wacht (vanaf nu).
	 *
	 * @return int
	 */
	public function pending_count() {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s AND start_at >= %s', $this->table(), 'pending', Chairit_Booking::now()->format( 'Y-m-d H:i:s' ) )
		);
	}

	/**
	 * Aantal bevestigde afspraken die al voorbij zijn.
	 *
	 * @return int
	 */
	public function completed_count() {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s AND end_at <= %s', $this->table(), 'confirmed', Chairit_Booking::now()->format( 'Y-m-d H:i:s' ) )
		);
	}

	/**
	 * Moment waarop de eerste afspraak is aangemaakt.
	 *
	 * @return string|null Y-m-d H:i:s, of null als er nog geen afspraken zijn.
	 */
	public function first_created_at() {
		global $wpdb;
		$first = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(created_at) FROM %i', $this->table() ) );
		return $first ? (string) $first : null;
	}
}
