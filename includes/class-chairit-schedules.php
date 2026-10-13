<?php
/**
 * Roosters en afwezigheid van behandelaren.
 *
 * @package ChairIt
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- ChairIt gebruikt eigen tabellen; daar is geen WordPress-API voor.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rooster per behandelaar per vestiging (weekpatroon) plus afwezigheid (vrij, ziek, korter werken) en pauze.
 *
 * Beschikbaar op een datum = rooster (of afwijkende uren bij afwezigheid) ∩ openingstijden van de vestiging,
 * min de pauze. De pauze staat in het rooster (bijv. 12:00, 30 minuten, elke werkdag) en kan in de agenda per dag
 * verschoven of overgeslagen worden (tabel staff_breaks). Formaten zijn gelijk aan die van Chairit_Opening_Hours.
 */
class Chairit_Schedules {

	/**
	 * Langste pauze in minuten.
	 */
	const MAX_BREAK = 240;

	/**
	 * Rijen uit de tabel schedules (staff|location => rij of null), binnen één verzoek.
	 *
	 * @var array
	 */
	private $rows = array();

	/**
	 * Openingstijden van vestigingen.
	 *
	 * @var Chairit_Opening_Hours
	 */
	private $opening;

	/**
	 * Afwezigheid (zelfde opslag als uitzonderingen, maar per behandelaar).
	 *
	 * @var Chairit_Opening_Hours
	 */
	private $absences;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Opening_Hours|null $opening Openingstijden van vestigingen.
	 */
	public function __construct( $opening = null ) {
		$this->opening  = $opening instanceof Chairit_Opening_Hours ? $opening : new Chairit_Opening_Hours();
		$this->absences = new Chairit_Opening_Hours( 'staff_exceptions', 'staff_id' );
	}

	/**
	 * Afwezigheid van behandelaren (get_exceptions, replace_upcoming_exceptions, sanitize_exceptions).
	 *
	 * @return Chairit_Opening_Hours
	 */
	public function absences() {
		return $this->absences;
	}

	/**
	 * Rooster van een behandelaar op een vestiging.
	 *
	 * @param int $staff_id    Behandelaar.
	 * @param int $location_id Vestiging.
	 * @return array|null Weekpatroon, of null als er (nog) geen rooster is.
	 */
	public function get_weekly( $staff_id, $location_id ) {
		$row = $this->row( $staff_id, $location_id );
		return Chairit_Opening_Hours::decode_weekly( $row ? $row->weekly : null );
	}

	/**
	 * Vaste pauze van een behandelaar op een vestiging.
	 *
	 * @param int $staff_id    Behandelaar.
	 * @param int $location_id Vestiging.
	 * @return array|null start (H:i) en minutes, of null (geen pauze).
	 */
	public function get_break( $staff_id, $location_id ) {
		$row = $this->row( $staff_id, $location_id );
		return $row ? self::break_from_row( $row ) : null;
	}

	/**
	 * Rij uit de tabel schedules.
	 *
	 * @param int $staff_id    Behandelaar.
	 * @param int $location_id Vestiging.
	 * @return object|null
	 */
	private function row( $staff_id, $location_id ) {
		global $wpdb;
		$key = (int) $staff_id . '|' . (int) $location_id;
		if ( ! array_key_exists( $key, $this->rows ) ) {
			$this->rows[ $key ] = $wpdb->get_row(
				$wpdb->prepare( 'SELECT weekly, break_start, break_minutes FROM %i WHERE staff_id = %d AND location_id = %d', Chairit_DB::table( 'schedules' ), $staff_id, $location_id )
			);
		}
		return $this->rows[ $key ];
	}

	/**
	 * Pauze uit een rij.
	 *
	 * @param object $row Rij (break_start, break_minutes).
	 * @return array|null
	 */
	private static function break_from_row( $row ) {
		$minutes = isset( $row->break_minutes ) ? (int) $row->break_minutes : 0;
		$start   = isset( $row->break_start ) ? (string) $row->break_start : '';
		if ( $minutes <= 0 || null === Chairit_Opening_Hours::minutes( $start ) ) {
			return null;
		}
		return array(
			'start'   => $start,
			'minutes' => $minutes,
		);
	}

	/**
	 * Vaste pauzes van een behandelaar.
	 *
	 * @param int $staff_id Behandelaar.
	 * @return array location_id => pauze (start, minutes) of null.
	 */
	public function all_breaks_for_staff( $staff_id ) {
		global $wpdb;
		$rows   = $wpdb->get_results(
			$wpdb->prepare( 'SELECT location_id, break_start, break_minutes FROM %i WHERE staff_id = %d', Chairit_DB::table( 'schedules' ), $staff_id )
		);
		$breaks = array();
		foreach ( $rows as $row ) {
			$breaks[ (int) $row->location_id ] = self::break_from_row( $row );
		}
		return $breaks;
	}

	/**
	 * Alle roosters van een behandelaar.
	 *
	 * @param int $staff_id Behandelaar.
	 * @return array location_id => weekpatroon.
	 */
	public function all_for_staff( $staff_id ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT location_id, weekly FROM %i WHERE staff_id = %d', Chairit_DB::table( 'schedules' ), $staff_id )
		);

		$schedules = array();
		foreach ( $rows as $row ) {
			$schedules[ (int) $row->location_id ] = Chairit_Opening_Hours::decode_weekly( $row->weekly );
		}
		return $schedules;
	}

	/**
	 * Slaat roosters op en verwijdert roosters van vestigingen waar de behandelaar niet meer werkt.
	 *
	 * @param int        $staff_id  Behandelaar.
	 * @param array      $schedules location_id => weekpatroon (gecontroleerd).
	 * @param array|null $breaks    location_id => pauze (start, minutes) of null (gecontroleerd); null = de pauzes laten staan.
	 */
	public function save_for_staff( $staff_id, array $schedules, $breaks = null ) {
		global $wpdb;
		$table = Chairit_DB::table( 'schedules' );
		$keep  = null === $breaks ? $this->all_breaks_for_staff( $staff_id ) : $breaks;

		$wpdb->delete( $table, array( 'staff_id' => $staff_id ), array( '%d' ) );
		foreach ( $schedules as $location_id => $weekly ) {
			$break = isset( $keep[ $location_id ] ) ? $keep[ $location_id ] : null;
			$wpdb->insert(
				$table,
				array(
					'staff_id'      => $staff_id,
					'location_id'   => $location_id,
					'weekly'        => Chairit_Opening_Hours::encode_weekly( $weekly ),
					'break_start'   => $break ? $break['start'] : '',
					'break_minutes' => $break ? (int) $break['minutes'] : 0,
				),
				array( '%d', '%d', '%s', '%s', '%d' )
			);
		}
		$this->rows = array();
	}

	/**
	 * Controleert de vaste pauzes in formulierformaat.
	 *
	 * @param mixed $input        location_id => [ start, minutes ].
	 * @param int[] $location_ids Vestigingen van de behandelaar.
	 * @return array|WP_Error location_id => pauze (start, minutes) of null.
	 */
	public function sanitize_breaks( $input, array $location_ids ) {
		$input  = is_array( $input ) ? $input : array();
		$breaks = array();
		foreach ( $location_ids as $location_id ) {
			$values  = isset( $input[ $location_id ] ) && is_array( $input[ $location_id ] ) ? $input[ $location_id ] : array();
			$minutes = isset( $values['minutes'] ) ? (int) $values['minutes'] : 0;
			$start   = isset( $values['start'] ) ? Chairit_Opening_Hours::minutes( (string) $values['start'] ) : null;
			if ( $minutes <= 0 ) {
				$breaks[ (int) $location_id ] = null;
				continue;
			}
			if ( null === $start || $minutes > self::MAX_BREAK || $start + $minutes > 24 * 60 - 1 ) {
				return new WP_Error(
					'chairit_invalid_break',
					/* translators: 1: name of the location, 2: maximum minutes. */
					sprintf( __( 'Break at %1$s: enter a start time and a length of at most %2$d minutes.', 'chairit' ), self::location_name( $location_id ), self::MAX_BREAK )
				);
			}
			$breaks[ (int) $location_id ] = array(
				'start'   => Chairit_Opening_Hours::time_from_minutes( $start ),
				'minutes' => $minutes,
			);
		}
		return $breaks;
	}

	// ==== Pauze per dag (agenda) ====

	/**
	 * Verschoven of overgeslagen pauze op een datum.
	 *
	 * @param int    $staff_id    Behandelaar.
	 * @param int    $location_id Vestiging.
	 * @param string $date        Datum (Y-m-d).
	 * @return object|null start_time en end_time ('' = geen pauze die dag).
	 */
	public function break_override( $staff_id, $location_id, $date ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT start_time, end_time FROM %i WHERE staff_id = %d AND location_id = %d AND date = %s', Chairit_DB::table( 'staff_breaks' ), $staff_id, $location_id, $date )
		);
	}

	/**
	 * Verschoven of overgeslagen pauzes in een periode.
	 *
	 * @param int    $staff_id Behandelaar.
	 * @param string $from     Eerste dag (Y-m-d).
	 * @param string $to       Laatste dag (Y-m-d).
	 * @return array location_id => [ datum => rij ].
	 */
	public function break_overrides( $staff_id, $from, $to ) {
		global $wpdb;
		$rows   = $wpdb->get_results(
			$wpdb->prepare( 'SELECT location_id, date, start_time, end_time FROM %i WHERE staff_id = %d AND date >= %s AND date <= %s', Chairit_DB::table( 'staff_breaks' ), $staff_id, $from, $to )
		);
		$result = array();
		foreach ( $rows as $row ) {
			$result[ (int) $row->location_id ][ $row->date ] = $row;
		}
		return $result;
	}

	/**
	 * Legt de pauze op één dag vast: verschoven (start en end) of overgeslagen ('' en '').
	 *
	 * @param int    $staff_id    Behandelaar.
	 * @param int    $location_id Vestiging.
	 * @param string $date        Datum (Y-m-d).
	 * @param string $start       Begin (H:i) of ''.
	 * @param string $end         Einde (H:i) of ''.
	 */
	public function set_break_override( $staff_id, $location_id, $date, $start, $end ) {
		global $wpdb;
		$wpdb->replace(
			Chairit_DB::table( 'staff_breaks' ),
			array(
				'staff_id'    => (int) $staff_id,
				'location_id' => (int) $location_id,
				'date'        => $date,
				'start_time'  => (string) $start,
				'end_time'    => (string) $end,
				'updated_at'  => Chairit_Booking::now()->format( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Terug naar de vaste pauze op een dag.
	 *
	 * @param int    $staff_id    Behandelaar.
	 * @param int    $location_id Vestiging.
	 * @param string $date        Datum (Y-m-d).
	 */
	public function reset_break( $staff_id, $location_id, $date ) {
		global $wpdb;
		$wpdb->delete(
			Chairit_DB::table( 'staff_breaks' ),
			array(
				'staff_id'    => (int) $staff_id,
				'location_id' => (int) $location_id,
				'date'        => $date,
			),
			array( '%d', '%d', '%s' )
		);
	}

	/**
	 * De pauze zoals hij op een dag geldt.
	 *
	 * Verschoven of overgeslagen in de agenda: zoals daar vastgelegd. Anders de vaste pauze, maar alleen voor
	 * zover die binnen de werktijden van die dag valt (wie die dag pas om 13:00 begint, heeft geen pauze om 12:00).
	 *
	 * @param array       $working  Werktijden van die dag (rooster ∩ openingstijden).
	 * @param array|null  $usual    Vaste pauze (start, minutes).
	 * @param object|null $override Verschoven of overgeslagen pauze (start_time, end_time).
	 * @return array|null [ begin, einde ] (H:i), of null.
	 */
	public static function effective_break( array $working, $usual, $override ) {
		if ( $override ) {
			return '' === (string) $override->start_time ? null : array( $override->start_time, $override->end_time );
		}
		if ( ! $usual || ! $working ) {
			return null;
		}
		$start  = Chairit_Opening_Hours::minutes( $usual['start'] );
		$pieces = Chairit_Opening_Hours::intersect_ranges( array( array( $usual['start'], Chairit_Opening_Hours::time_from_minutes( $start + (int) $usual['minutes'] ) ) ), $working );
		if ( ! $pieces ) {
			return null;
		}
		return array( $pieces[0][0], $pieces[ count( $pieces ) - 1 ][1] );
	}

	/**
	 * Verwijdert roosters en afwezigheid van een behandelaar.
	 *
	 * @param int $staff_id Behandelaar.
	 */
	public function delete_for_staff( $staff_id ) {
		global $wpdb;
		$wpdb->delete( Chairit_DB::table( 'schedules' ), array( 'staff_id' => $staff_id ), array( '%d' ) );
		$wpdb->delete( Chairit_DB::table( 'staff_breaks' ), array( 'staff_id' => $staff_id ), array( '%d' ) );
		$this->rows = array();
		$this->absences->delete_for_location( $staff_id );
	}

	/**
	 * Controleert roosters in formulierformaat voor de vestigingen van een behandelaar.
	 * Een behandelaar kan niet op hetzelfde moment op twee vestigingen werken.
	 *
	 * @param mixed $input        location_id => weekpatroon (formulierformaat).
	 * @param int[] $location_ids Vestigingen van de behandelaar.
	 * @return array|WP_Error location_id => weekpatroon.
	 */
	public function sanitize( $input, array $location_ids ) {
		$input     = is_array( $input ) ? $input : array();
		$schedules = array();

		foreach ( $location_ids as $location_id ) {
			$weekly = $this->opening->sanitize_weekly( isset( $input[ $location_id ] ) ? $input[ $location_id ] : array() );
			if ( is_wp_error( $weekly ) ) {
				return new WP_Error(
					$weekly->get_error_code(),
					/* translators: 1: name of the location, 2: error message. */
					sprintf( __( 'Schedule %1$s: %2$s', 'chairit' ), self::location_name( $location_id ), $weekly->get_error_message() )
				);
			}
			$schedules[ (int) $location_id ] = $weekly;
		}

		foreach ( range( 1, 7 ) as $day ) {
			$ranges = array();
			foreach ( $schedules as $weekly ) {
				foreach ( $weekly[ $day ] as $range ) {
					$ranges[] = array( Chairit_Opening_Hours::minutes( $range[0] ), Chairit_Opening_Hours::minutes( $range[1] ) );
				}
			}
			usort(
				$ranges,
				static function ( $a, $b ) {
					return $a[0] - $b[0];
				}
			);
			$count = count( $ranges );
			for ( $i = 1; $i < $count; $i++ ) {
				if ( $ranges[ $i ][0] < $ranges[ $i - 1 ][1] ) {
					return new WP_Error(
						'chairit_schedule_overlap',
						/* translators: %s: day of the week. */
						sprintf( __( '%s: the schedules of two locations overlap. A staff member cannot work at two locations at the same time.', 'chairit' ), Chairit_Opening_Hours::weekday_name( $day ) )
					);
				}
			}
		}//end foreach

		return $schedules;
	}

	/**
	 * Werktijden van een behandelaar op een vestiging op een datum.
	 *
	 * @param int    $staff_id    Behandelaar.
	 * @param int    $location_id Vestiging.
	 * @param string $date        Datum (Y-m-d).
	 * @return array ranges (beschikbaar: werktijden min de pauze), working (werktijden binnen openingstijden),
	 *               scheduled (volgens rooster/afwezigheid), absence (object|null), has_schedule (bool),
	 *               break ([ begin, einde ] of null), break_moved (verschoven of overgeslagen in de agenda).
	 */
	public function day( $staff_id, $location_id, $date ) {
		$weekly  = $this->get_weekly( $staff_id, $location_id );
		$weekday = (int) ( new DateTimeImmutable( $date, wp_timezone() ) )->format( 'N' );
		$planned = null === $weekly ? array() : $weekly[ $weekday ];

		$absence = null;
		foreach ( $this->absences->get_exceptions( $staff_id, $date, $date ) as $candidate ) {
			$absence = $candidate;
			// Bij overlap wint de laatst begonnen afwezigheid.
		}

		$scheduled = $planned;
		if ( $absence ) {
			// Hele dag vrij, of andere uren (alleen op vestigingen waar hij/zij die dag is ingeroosterd).
			$scheduled = (int) $absence->closed || empty( $planned ) ? array() : $absence->hours;
		}

		$opening  = $this->opening->for_date( $location_id, $date );
		$working  = Chairit_Opening_Hours::intersect_ranges( $scheduled, $opening['ranges'] );
		$override = $this->break_override( $staff_id, $location_id, $date );
		$break    = self::effective_break( $working, $this->get_break( $staff_id, $location_id ), $override );

		return array(
			'ranges'       => $break ? Chairit_Opening_Hours::subtract_ranges( $working, array( $break ) ) : $working,
			'working'      => $working,
			'scheduled'    => $scheduled,
			'absence'      => $absence,
			'has_schedule' => null !== $weekly,
			'break'        => $break,
			'break_moved'  => null !== $override,
		);
	}

	/**
	 * Korte samenvatting van een rooster, bijv. "di, wo, do, za".
	 *
	 * @param array|null $weekly Weekpatroon.
	 * @return string
	 */
	public static function summary( $weekly ) {
		global $wp_locale;
		if ( null === $weekly ) {
			return '';
		}
		$days = array();
		foreach ( Chairit_Opening_Hours::ordered_weekdays() as $day ) {
			if ( ! empty( $weekly[ $day ] ) ) {
				$days[] = $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $day % 7 ) );
			}
		}
		return implode( ', ', $days );
	}

	/**
	 * Naam van een vestiging, voor foutmeldingen.
	 *
	 * @param int $location_id Vestiging.
	 * @return string
	 */
	private static function location_name( $location_id ) {
		$location = ( new Chairit_Locations() )->get( $location_id );
		return $location ? $location->name : '#' . (int) $location_id;
	}
}
