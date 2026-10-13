<?php
/**
 * Klanten.
 *
 * @package ChairIt
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- ChairIt gebruikt eigen tabellen; daar is geen WordPress-API voor.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Klantenbestand: één klant per e-mailadres, gekoppeld aan de afspraken.
 *
 * Een klant ontstaat vanzelf bij de eerste boeking. De salon kan notities toevoegen.
 * Toestemming voor de nieuwsbrief wordt apart vastgelegd (met datum) en nooit door een
 * boeking ingetrokken. Wissen = de klant verwijderen en de persoonsgegevens in de
 * afspraken anonimiseren (de afspraak zelf blijft, voor de agenda en omzet).
 * Tijden zijn in de tijdzone van de site, net als bij afspraken.
 */
class Chairit_Clients {

	/**
	 * Afspraakstatussen die als bezoek tellen.
	 */
	const VISIT_STATUSES = array( 'pending', 'confirmed' );

	/**
	 * Volledige tabelnaam.
	 *
	 * @return string
	 */
	public function table() {
		return Chairit_DB::table( 'clients' );
	}

	/**
	 * Tabel met afspraken.
	 *
	 * @return string
	 */
	private function appointments_table() {
		return Chairit_DB::table( 'appointments' );
	}

	/**
	 * Het huidige moment als databasewaarde.
	 *
	 * @return string
	 */
	private static function now() {
		return Chairit_Booking::now()->format( 'Y-m-d H:i:s' );
	}

	/**
	 * E-mailadres zoals het wordt opgeslagen (kleine letters, zonder spaties).
	 *
	 * @param string $email E-mailadres.
	 * @return string
	 */
	public static function normalize_email( $email ) {
		return strtolower( trim( sanitize_email( (string) $email ) ) );
	}

	/**
	 * Eén klant.
	 *
	 * @param int $id Id.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table(), $id ) );
	}

	/**
	 * Klant op e-mailadres.
	 *
	 * @param string $email E-mailadres.
	 * @return object|null
	 */
	public function get_by_email( $email ) {
		global $wpdb;
		$email = self::normalize_email( $email );
		if ( '' === $email ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', $this->table(), $email ) );
	}

	/**
	 * Legt een boeking vast: maakt de klant aan of werkt naam en telefoon bij.
	 *
	 * @param string $name       Naam.
	 * @param string $email      E-mailadres (al gecontroleerd).
	 * @param string $phone      Telefoon (mag leeg zijn; dan blijft het bekende nummer staan).
	 * @param bool   $newsletter Of de klant nu toestemming gaf voor de nieuwsbrief.
	 * @return int Id van de klant (0 bij een fout).
	 */
	public function record_booking( $name, $email, $phone = '', $newsletter = false ) {
		global $wpdb;
		$email  = self::normalize_email( $email );
		$now    = self::now();
		$client = $this->get_by_email( $email );

		if ( ! $client ) {
			$inserted = $wpdb->insert(
				$this->table(),
				array(
					'email'         => $email,
					'name'          => $name,
					'phone'         => $phone,
					'notes'         => '',
					'newsletter'    => $newsletter ? 1 : 0,
					'newsletter_at' => $newsletter ? $now : null,
					'created_at'    => $now,
					'updated_at'    => $now,
				)
			);
			return $inserted ? (int) $wpdb->insert_id : 0;
		}

		$row = array(
			'name'       => $name,
			'updated_at' => $now,
		);
		if ( '' !== $phone ) {
			$row['phone'] = $phone;
		}
		// Toestemming alleen toevoegen, nooit intrekken: niet aanvinken is geen afmelding.
		if ( $newsletter && ! (int) $client->newsletter ) {
			$row['newsletter']    = 1;
			$row['newsletter_at'] = $now;
		}
		$wpdb->update( $this->table(), $row, array( 'id' => $client->id ) );
		return (int) $client->id;
	}

	/**
	 * Wijzigingen door de salon: notities en nieuwsbrief.
	 *
	 * @param int   $id   Id.
	 * @param array $data notes, newsletter.
	 * @return true|WP_Error
	 */
	public function update( $id, array $data ) {
		global $wpdb;
		$client = $this->get( $id );
		if ( ! $client ) {
			return new WP_Error( 'chairit_not_found', __( 'This client could not be found.', 'chairit' ) );
		}

		$newsletter = ! empty( $data['newsletter'] );
		$row        = array(
			'notes'      => mb_substr( sanitize_textarea_field( isset( $data['notes'] ) ? (string) $data['notes'] : '' ), 0, 5000 ),
			'newsletter' => $newsletter ? 1 : 0,
			'updated_at' => self::now(),
		);
		if ( $newsletter && ! (int) $client->newsletter ) {
			$row['newsletter_at'] = self::now();
		} elseif ( ! $newsletter ) {
			$row['newsletter_at'] = null;
		}

		if ( false === $wpdb->update( $this->table(), $row, array( 'id' => $client->id ) ) ) {
			return new WP_Error( 'chairit_db_error', __( 'The changes could not be saved. Please try again.', 'chairit' ) );
		}
		return true;
	}

	/**
	 * Klanten zoeken, met het aantal bezoeken, laatste bezoek en volgende afspraak.
	 *
	 * @param array $args search, newsletter (bool), limit, offset.
	 * @return object[]
	 */
	public function search( array $args = array() ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'search'     => '',
				'newsletter' => false,
				'limit'      => 50,
				'offset'     => 0,
			)
		);
		$like = '%' . $wpdb->esc_like( trim( (string) $args['search'] ) ) . '%';
		$now  = self::now();

		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT c.*,
					SUM( CASE WHEN a.start_at < %s THEN 1 ELSE 0 END ) AS visits,
					MAX( CASE WHEN a.start_at < %s THEN a.start_at END ) AS last_visit,
					MIN( CASE WHEN a.start_at >= %s THEN a.start_at END ) AS next_visit
				FROM %i c
				LEFT JOIN %i a ON a.client_id = c.id AND a.status IN (%s, %s)
				WHERE ( c.name LIKE %s OR c.email LIKE %s OR c.phone LIKE %s ) AND ( %d = 0 OR c.newsletter = 1 )
				GROUP BY c.id
				ORDER BY COALESCE( MAX( a.start_at ), c.created_at ) DESC, c.id DESC
				LIMIT %d OFFSET %d',
				$now,
				$now,
				$now,
				$this->table(),
				$this->appointments_table(),
				'pending',
				'confirmed',
				$like,
				$like,
				$like,
				$args['newsletter'] ? 1 : 0,
				max( 1, (int) $args['limit'] ),
				max( 0, (int) $args['offset'] )
			)
		);
	}

	/**
	 * Aantal klanten voor dezelfde zoekopdracht.
	 *
	 * @param string $search     Zoektekst.
	 * @param bool   $newsletter Alleen met toestemming voor de nieuwsbrief.
	 * @return int
	 */
	public function count( $search = '', $newsletter = false ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( trim( (string) $search ) ) . '%';
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE ( name LIKE %s OR email LIKE %s OR phone LIKE %s ) AND ( %d = 0 OR newsletter = 1 )',
				$this->table(),
				$like,
				$like,
				$like,
				$newsletter ? 1 : 0
			)
		);
	}

	/**
	 * Alle afspraken van een klant, nieuwste eerst.
	 *
	 * @param int $id Klant.
	 * @return object[]
	 */
	public function appointments( $id ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE client_id = %d ORDER BY start_at DESC, id DESC', $this->appointments_table(), $id )
		);
	}

	/**
	 * Kerncijfers van een klant: bezoeken, eerste/laatste bezoek, volgende afspraak,
	 * vaste behandeling en vaste behandelaar (het vaakst gekozen).
	 *
	 * @param int $id Klant.
	 * @return array
	 */
	public function stats( $id ) {
		$now      = self::now();
		$stats    = array(
			'visits'     => 0,
			'first'      => null,
			'last'       => null,
			'next'       => null,
			'service'    => '',
			'staff_id'   => 0,
			'cancelled'  => 0,
			'no_shows'   => 0,
			'service_id' => 0,
		);
		$services = array();
		$staff    = array();
		$names    = array();

		foreach ( array_reverse( $this->appointments( $id ) ) as $appointment ) {
			if ( 'no_show' === $appointment->status ) {
				++$stats['no_shows'];
				continue;
			}
			if ( ! in_array( $appointment->status, self::VISIT_STATUSES, true ) ) {
				++$stats['cancelled'];
				continue;
			}
			if ( $appointment->start_at >= $now ) {
				$stats['next'] = null === $stats['next'] ? $appointment->start_at : min( $stats['next'], $appointment->start_at );
				continue;
			}
			++$stats['visits'];
			$stats['first'] = null === $stats['first'] ? $appointment->start_at : $stats['first'];
			$stats['last']  = $appointment->start_at;

			$service_id              = (int) $appointment->service_id;
			$services[ $service_id ] = ( isset( $services[ $service_id ] ) ? $services[ $service_id ] : 0 ) + 1;
			$names[ $service_id ]    = $appointment->service_name;
			$staff_id                = (int) $appointment->staff_id;
			$staff[ $staff_id ]      = ( isset( $staff[ $staff_id ] ) ? $staff[ $staff_id ] : 0 ) + 1;
		}//end foreach

		if ( $services ) {
			arsort( $services );
			$stats['service_id'] = (int) key( $services );
			$stats['service']    = $names[ $stats['service_id'] ];
		}
		if ( $staff ) {
			arsort( $staff );
			$stats['staff_id'] = (int) key( $staff );
		}
		return $stats;
	}

	/**
	 * Aantal keer dat de klant niet is komen opdagen.
	 *
	 * @param int $id Klant.
	 * @return int
	 */
	public function no_shows( $id ) {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE client_id = %d AND status = %s', $this->appointments_table(), $id, 'no_show' )
		);
	}

	/**
	 * Wist een klant: verwijdert het klantrecord en anonimiseert de afspraken.
	 *
	 * @param int $id Klant.
	 * @return int Aantal geanonimiseerde afspraken, of -1 als de klant niet bestaat.
	 */
	public function erase( $id ) {
		global $wpdb;
		$client = $this->get( $id );
		if ( ! $client ) {
			return -1;
		}

		$count = $this->anonymize_appointments( 'client_id', (int) $client->id );
		$wpdb->delete( $this->table(), array( 'id' => $client->id ), array( '%d' ) );

		/**
		 * Na het wissen van een klant (bijv. om gekoppelde gegevens elders op te ruimen).
		 *
		 * @param object $client De gewiste klant.
		 */
		do_action( 'chairit_client_erased', $client );
		return $count;
	}

	/**
	 * Anonimiseert de persoonsgegevens in afspraken.
	 *
	 * @param string     $column client_id of customer_email.
	 * @param int|string $value  Waarde.
	 * @return int Aantal afspraken.
	 */
	public function anonymize_appointments( $column, $value ) {
		global $wpdb;
		$where = 'customer_email' === $column ? array( 'customer_email' => (string) $value ) : array( 'client_id' => (int) $value );
		$count = $wpdb->update(
			$this->appointments_table(),
			array(
				'client_id'      => null,
				'customer_name'  => __( 'Deleted client', 'chairit' ),
				'customer_email' => '',
				'customer_phone' => '',
				'notes'          => '',
				'updated_at'     => self::now(),
			),
			$where
		);
		return (int) $count;
	}

	/**
	 * Klanten die langer dan de bewaartermijn niet zijn geweest (en geen afspraak meer hebben).
	 * Klanten met toestemming voor de nieuwsbrief blijven bewaard tot ze zich afmelden.
	 *
	 * @param int $months Bewaartermijn in maanden.
	 * @return int[]
	 */
	public function expired( $months ) {
		global $wpdb;
		$months = (int) $months;
		if ( $months < 1 ) {
			return array();
		}
		$cutoff = Chairit_Booking::now()->modify( "-$months months" )->format( 'Y-m-d H:i:s' );

		return array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					'SELECT c.id FROM %i c LEFT JOIN %i a ON a.client_id = c.id
					WHERE c.newsletter = 0
					GROUP BY c.id
					HAVING GREATEST( COALESCE( MAX( a.end_at ), MAX( c.updated_at ) ), MAX( c.updated_at ) ) < %s',
					$this->table(),
					$this->appointments_table(),
					$cutoff
				)
			)
		);
	}

	/**
	 * Wist klanten na de bewaartermijn uit de instellingen (dagelijks via WP-Cron).
	 *
	 * @return int Aantal gewiste klanten.
	 */
	public function cleanup() {
		$months = (int) Chairit_Settings::get( 'retention_months' );
		$ids    = $this->expired( $months );
		foreach ( $ids as $id ) {
			$this->erase( $id );
		}
		$this->anonymize_orphans( $months );
		return count( $ids );
	}

	/**
	 * Anonimiseert afspraken zonder klantkaart (ingepland zonder e-mailadres) na de bewaartermijn.
	 *
	 * @param int $months Bewaartermijn in maanden (0 = bewaren).
	 * @return int Aantal afspraken.
	 */
	public function anonymize_orphans( $months ) {
		global $wpdb;
		$months = (int) $months;
		if ( $months < 1 ) {
			return 0;
		}
		$cutoff = Chairit_Booking::now()->modify( "-$months months" )->format( 'Y-m-d H:i:s' );
		$label  = __( 'Deleted client', 'chairit' );

		return (int) $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET customer_name = %s, customer_phone = %s, notes = %s, updated_at = %s WHERE client_id IS NULL AND customer_email = %s AND end_at < %s AND ( customer_name <> %s OR customer_phone <> %s OR notes <> %s )',
				$this->appointments_table(),
				$label,
				'',
				'',
				self::now(),
				'',
				$cutoff,
				$label,
				'',
				''
			)
		);
	}

	/**
	 * Koppelt afspraken zonder klant aan een klant (bijv. afspraken van voor het klantenbestand).
	 *
	 * @return int Aantal gekoppelde afspraken.
	 */
	public function link_orphans() {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, customer_name, customer_email, customer_phone FROM %i WHERE client_id IS NULL AND customer_email <> %s ORDER BY start_at ASC, id ASC',
				$this->appointments_table(),
				''
			)
		);

		foreach ( $rows as $row ) {
			$client_id = $this->record_booking( $row->customer_name, $row->customer_email, $row->customer_phone );
			if ( $client_id ) {
				$wpdb->update( $this->appointments_table(), array( 'client_id' => $client_id ), array( 'id' => $row->id ), array( '%d' ), array( '%d' ) );
			}
		}
		return count( $rows );
	}

	/**
	 * Eén regel CSV, veilig voor spreadsheets (geen formules uit invoer van klanten).
	 *
	 * @param array $values Waarden.
	 * @return string
	 */
	public static function csv_line( array $values ) {
		$cells = array();
		foreach ( $values as $value ) {
			$value = (string) $value;
			if ( '' !== $value && false !== strpos( '=+-@', $value[0] ) ) {
				$value = "'" . $value;
			}
			$cells[] = '"' . str_replace( '"', '""', $value ) . '"';
		}
		return implode( ',', $cells ) . "\r\n";
	}
}
