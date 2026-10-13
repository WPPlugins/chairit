<?php
/**
 * Openingstijden van vestigingen.
 *
 * @package ChairIt
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- ChairIt gebruikt eigen tabellen; daar is geen WordPress-API voor.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Weekpatroon + uitzonderingen per vestiging, en het rekenen daarmee.
 *
 * Formaten:
 * - Weekpatroon (opgeslagen, JSON in chairit_locations.opening_hours): [ 1 => [ ['09:00','17:00'], ... ], ..., 7 => [] ]
 *   met ISO-weekdagen (1 = maandag, 7 = zondag). NULL = nog niet ingesteld.
 * - Formulierformaat (invoer): [ weekdag => [ 'open' => bool, 'ranges' => [ [ 'start' => '09:00', 'end' => '17:00' ], ... ] ] ]
 * - Uitzondering (invoer): [ 'start_date', 'end_date', 'closed' => bool, 'ranges' => [...], 'note' ]
 *
 * Een uitzondering gaat altijd voor op het weekpatroon. Tijden zijn in de tijdzone van de site.
 */
class Chairit_Opening_Hours {

	const MAX_RANGES = 4;

	/**
	 * Hoeveel dagen vooruit er naar de volgende opening wordt gezocht.
	 */
	const LOOKAHEAD_DAYS = 31;

	/**
	 * Tabel met uitzonderingen (korte naam).
	 *
	 * @var string
	 */
	private $exceptions_table;

	/**
	 * Kolom van de eigenaar van de uitzonderingen (location_id of staff_id).
	 *
	 * @var string
	 */
	private $owner_column;

	/**
	 * Constructor. Standaard: uitzonderingen van vestigingen; roosters gebruiken
	 * dezelfde opslag voor afwezigheid van behandelaren (staff_exceptions / staff_id).
	 *
	 * @param string $exceptions_table Tabel met uitzonderingen (korte naam).
	 * @param string $owner_column     Kolom van de eigenaar.
	 */
	public function __construct( $exceptions_table = 'opening_exceptions', $owner_column = 'location_id' ) {
		$this->exceptions_table = $exceptions_table;
		$this->owner_column     = $owner_column;
	}

	// ==== Weekpatroon ====

	/**
	 * Voorstel voor een vestiging zonder openingstijden: ma–vr 09:00–17:00.
	 *
	 * @return array Weekpatroon.
	 */
	public static function default_weekly() {
		$weekly = array();
		foreach ( range( 1, 7 ) as $day ) {
			$weekly[ $day ] = $day <= 5 ? array( array( '09:00', '17:00' ) ) : array();
		}
		return $weekly;
	}

	/**
	 * Weekpatroon uit de opgeslagen JSON.
	 *
	 * @param string|null $json Opgeslagen waarde.
	 * @return array|null Weekpatroon, of null als het niet is ingesteld.
	 */
	public static function decode_weekly( $json ) {
		if ( null === $json || '' === $json ) {
			return null;
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return null;
		}

		$weekly = array();
		foreach ( range( 1, 7 ) as $day ) {
			$weekly[ $day ] = array();
			$ranges         = isset( $data[ $day ] ) && is_array( $data[ $day ] ) ? $data[ $day ] : array();
			foreach ( $ranges as $range ) {
				if ( is_array( $range ) && 2 === count( $range ) ) {
					$weekly[ $day ][] = array( (string) $range[0], (string) $range[1] );
				}
			}
		}
		return $weekly;
	}

	/**
	 * Weekpatroon voor opslag.
	 *
	 * @param array $weekly Weekpatroon.
	 * @return string JSON.
	 */
	public static function encode_weekly( array $weekly ) {
		$data = array();
		foreach ( range( 1, 7 ) as $day ) {
			$data[ $day ] = isset( $weekly[ $day ] ) ? array_values( $weekly[ $day ] ) : array();
		}
		return wp_json_encode( $data );
	}

	/**
	 * Weekpatroon van een vestiging.
	 *
	 * @param int $location_id Vestiging.
	 * @return array|null Null als het niet is ingesteld.
	 */
	public function get_weekly( $location_id ) {
		global $wpdb;
		$json = $wpdb->get_var( $wpdb->prepare( 'SELECT opening_hours FROM %i WHERE id = %d', Chairit_DB::table( 'locations' ), $location_id ) );
		return self::decode_weekly( $json );
	}

	/**
	 * Controleert een weekpatroon in formulierformaat.
	 *
	 * @param mixed $input Formulierformaat.
	 * @return array|WP_Error Weekpatroon.
	 */
	public function sanitize_weekly( $input ) {
		$input  = is_array( $input ) ? $input : array();
		$weekly = array();

		foreach ( range( 1, 7 ) as $day ) {
			$day_input = isset( $input[ $day ] ) && is_array( $input[ $day ] ) ? $input[ $day ] : array();

			if ( empty( $day_input['open'] ) ) {
				$weekly[ $day ] = array();
				continue;
			}

			$ranges = $this->sanitize_ranges( isset( $day_input['ranges'] ) ? $day_input['ranges'] : array(), self::weekday_name( $day ) );
			if ( is_wp_error( $ranges ) ) {
				return $ranges;
			}
			$weekly[ $day ] = $ranges;
		}

		return $weekly;
	}

	/**
	 * Controleert tijdvakken: geldig, eind na begin, niet overlappend, gesorteerd.
	 * Aansluitende tijdvakken (09:00–12:00 en 12:00–17:00) worden samengevoegd.
	 *
	 * @param mixed  $input Tijdvakken als [ [ 'start' => , 'end' => ], ... ].
	 * @param string $label Dag of datum, voor foutmeldingen.
	 * @return array|WP_Error [ [ '09:00', '17:00' ], ... ]
	 */
	private function sanitize_ranges( $input, $label ) {
		$ranges = array();

		foreach ( is_array( $input ) ? $input : array() as $range ) {
			$start = isset( $range['start'] ) ? trim( (string) $range['start'] ) : '';
			$end   = isset( $range['end'] ) ? trim( (string) $range['end'] ) : '';
			if ( '' === $start && '' === $end ) {
				continue;
			}

			$start_minutes = self::to_minutes( $start );
			$end_minutes   = self::to_minutes( $end );
			if ( null === $start_minutes || null === $end_minutes ) {
				/* translators: %s: day of the week or date. */
				return new WP_Error( 'chairit_invalid_time', sprintf( __( '%s: enter a valid time.', 'chairit' ), $label ) );
			}
			if ( $end_minutes <= $start_minutes ) {
				/* translators: %s: day of the week or date. */
				return new WP_Error( 'chairit_time_order', sprintf( __( '%s: the closing time must be later than the opening time.', 'chairit' ), $label ) );
			}
			$ranges[] = array( $start_minutes, $end_minutes );
		}

		if ( empty( $ranges ) ) {
			/* translators: %s: day of the week or date. */
			return new WP_Error( 'chairit_ranges_required', sprintf( __( '%s: add a time slot or mark it as closed.', 'chairit' ), $label ) );
		}

		usort(
			$ranges,
			static function ( $a, $b ) {
				return $a[0] - $b[0];
			}
		);

		$merged = array();
		foreach ( $ranges as $range ) {
			$last = count( $merged ) - 1;
			if ( $last >= 0 && $range[0] < $merged[ $last ][1] ) {
				/* translators: %s: day of the week or date. */
				return new WP_Error( 'chairit_time_overlap', sprintf( __( '%s: the time slots overlap.', 'chairit' ), $label ) );
			}
			if ( $last >= 0 && $range[0] === $merged[ $last ][1] ) {
				$merged[ $last ][1] = $range[1];
				continue;
			}
			$merged[] = $range;
		}

		if ( count( $merged ) > self::MAX_RANGES ) {
			return new WP_Error(
				'chairit_too_many_ranges',
				/* translators: 1: day of the week or date, 2: maximum number of time slots. */
				sprintf( __( '%1$s: use at most %2$d time slots.', 'chairit' ), $label, self::MAX_RANGES )
			);
		}

		return array_map(
			static function ( $range ) {
				return array( self::from_minutes( $range[0] ), self::from_minutes( $range[1] ) );
			},
			$merged
		);
	}

	// ==== Uitzonderingen ====

	/**
	 * Controleert uitzonderingen in formulierformaat.
	 *
	 * @param mixed $input Lijst van uitzonderingen.
	 * @return array|WP_Error Lijst van [ start_date, end_date, closed, hours, note ].
	 */
	public function sanitize_exceptions( $input ) {
		$exceptions = array();

		foreach ( is_array( $input ) ? $input : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$start = isset( $row['start_date'] ) ? trim( (string) $row['start_date'] ) : '';
			$end   = isset( $row['end_date'] ) ? trim( (string) $row['end_date'] ) : '';
			$note  = isset( $row['note'] ) ? mb_substr( sanitize_text_field( $row['note'] ), 0, 191 ) : '';

			if ( '' === $start && '' === $end && '' === $note ) {
				continue;
				// Lege rij.
			}
			if ( ! self::is_date( $start ) || ( '' !== $end && ! self::is_date( $end ) ) ) {
				return new WP_Error( 'chairit_invalid_date', __( 'Exception: enter a valid date.', 'chairit' ) );
			}
			if ( '' === $end ) {
				$end = $start;
			}
			$label = self::format_date( $start );
			if ( $end < $start ) {
				/* translators: %s: date. */
				return new WP_Error( 'chairit_date_order', sprintf( __( '%s: the end date must be on or after the start date.', 'chairit' ), $label ) );
			}

			$closed = ! isset( $row['closed'] ) || ! empty( $row['closed'] );
			// Standaard gesloten.
			$hours = array();
			if ( ! $closed ) {
				$hours = $this->sanitize_ranges( isset( $row['ranges'] ) ? $row['ranges'] : array(), $label );
				if ( is_wp_error( $hours ) ) {
					return $hours;
				}
			}

			$exceptions[] = array(
				'start_date' => $start,
				'end_date'   => $end,
				'closed'     => $closed ? 1 : 0,
				'hours'      => $hours,
				'note'       => $note,
			);
		}//end foreach

		usort(
			$exceptions,
			static function ( $a, $b ) {
				return strcmp( $a['start_date'], $b['start_date'] );
			}
		);

		$count = count( $exceptions );
		for ( $i = 1; $i < $count; $i++ ) {
			if ( $exceptions[ $i ]['start_date'] <= $exceptions[ $i - 1 ]['end_date'] ) {
				return new WP_Error(
					'chairit_exception_overlap',
					sprintf(
						/* translators: 1: date, 2: date. */
						__( 'The exceptions starting on %1$s and %2$s overlap.', 'chairit' ),
						self::format_date( $exceptions[ $i - 1 ]['start_date'] ),
						self::format_date( $exceptions[ $i ]['start_date'] )
					)
				);
			}
		}

		return $exceptions;
	}

	/**
	 * Uitzonderingen van een vestiging die (deels) in een periode vallen.
	 *
	 * @param int         $location_id Vestiging.
	 * @param string|null $from        Vanaf (Y-m-d), null = alles.
	 * @param string|null $to          Tot en met (Y-m-d), null = geen einde.
	 * @return object[] Met hours als array.
	 */
	public function get_exceptions( $location_id, $from = null, $to = null ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE %i = %d AND end_date >= %s AND start_date <= %s ORDER BY start_date, id',
				Chairit_DB::table( $this->exceptions_table ),
				$this->owner_column,
				$location_id,
				null === $from ? '0000-01-01' : $from,
				null === $to ? '9999-12-31' : $to
			)
		);

		foreach ( $rows as $row ) {
			$hours      = json_decode( $row->hours, true );
			$row->hours = is_array( $hours ) ? $hours : array();
		}
		return $rows;
	}

	/**
	 * Vervangt de lopende en toekomstige uitzonderingen; verleden uitzonderingen blijven bewaard.
	 *
	 * @param int         $location_id Vestiging.
	 * @param array       $exceptions  Gecontroleerde uitzonderingen (zie sanitize_exceptions()).
	 * @param string|null $today       Vandaag (Y-m-d), standaard in de tijdzone van de site.
	 */
	public function replace_upcoming_exceptions( $location_id, array $exceptions, $today = null ) {
		global $wpdb;
		$table = Chairit_DB::table( $this->exceptions_table );
		$today = null === $today ? wp_date( 'Y-m-d' ) : $today;

		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE %i = %d AND end_date >= %s', $table, $this->owner_column, $location_id, $today ) );

		foreach ( $exceptions as $exception ) {
			$wpdb->insert(
				$table,
				array(
					$this->owner_column => $location_id,
					'start_date'        => $exception['start_date'],
					'end_date'          => $exception['end_date'],
					'closed'            => $exception['closed'],
					'hours'             => wp_json_encode( $exception['hours'] ),
					'note'              => $exception['note'],
				),
				array( '%d', '%s', '%s', '%d', '%s', '%s' )
			);
		}
	}

	/**
	 * Verwijdert alle uitzonderingen van een vestiging.
	 *
	 * @param int $location_id Vestiging.
	 */
	public function delete_for_location( $location_id ) {
		global $wpdb;
		$wpdb->delete( Chairit_DB::table( $this->exceptions_table ), array( $this->owner_column => $location_id ), array( '%d' ) );
	}

	// ==== Rekenen ====

	/**
	 * Openingstijden per dag voor een periode, met uitzonderingen verwerkt.
	 *
	 * @param int    $location_id Vestiging.
	 * @param string $from        Eerste dag (Y-m-d).
	 * @param int    $days        Aantal dagen.
	 * @return array[] Per dag: date, weekday, ranges, exception (object|null), configured (bool).
	 */
	public function schedule( $location_id, $from, $days ) {
		$weekly     = $this->get_weekly( $location_id );
		$start      = new DateTimeImmutable( $from, wp_timezone() );
		$to         = $start->modify( '+' . ( max( 1, (int) $days ) - 1 ) . ' days' )->format( 'Y-m-d' );
		$exceptions = $this->get_exceptions( $location_id, $from, $to );

		$schedule = array();
		for ( $i = 0; $i < $days; $i++ ) {
			$day     = $start->modify( "+$i days" );
			$date    = $day->format( 'Y-m-d' );
			$weekday = (int) $day->format( 'N' );

			$exception = null;
			foreach ( $exceptions as $candidate ) {
				if ( $candidate->start_date <= $date && $candidate->end_date >= $date ) {
					$exception = $candidate;
					// Bij overlap wint de laatst begonnen uitzondering.
				}
			}

			if ( $exception ) {
				$ranges = (int) $exception->closed ? array() : $exception->hours;
			} else {
				$ranges = null === $weekly ? array() : $weekly[ $weekday ];
			}

			$schedule[] = array(
				'date'       => $date,
				'weekday'    => $weekday,
				'ranges'     => $ranges,
				'exception'  => $exception,
				'configured' => null !== $weekly,
			);
		}//end for
		return $schedule;
	}

	/**
	 * Openingstijden op één datum.
	 *
	 * @param int    $location_id Vestiging.
	 * @param string $date        Datum (Y-m-d).
	 * @return array Zie schedule().
	 */
	public function for_date( $location_id, $date ) {
		$schedule = $this->schedule( $location_id, $date, 1 );
		return $schedule[0];
	}

	/**
	 * Tijdvakken als tijdstippen, voor een periode.
	 *
	 * @param int    $location_id Vestiging.
	 * @param string $from        Eerste dag (Y-m-d).
	 * @param int    $days        Aantal dagen.
	 * @return array[] Per tijdvak: start en end (DateTimeImmutable), date.
	 */
	public function slots( $location_id, $from, $days ) {
		$slots = array();
		foreach ( $this->schedule( $location_id, $from, $days ) as $day ) {
			foreach ( $day['ranges'] as $range ) {
				$slots[] = array(
					'date'  => $day['date'],
					'start' => new DateTimeImmutable( $day['date'] . ' ' . $range[0], wp_timezone() ),
					'end'   => new DateTimeImmutable( $day['date'] . ' ' . $range[1], wp_timezone() ),
				);
			}
		}
		return $slots;
	}

	/**
	 * Is de vestiging nu open, tot wanneer, en wanneer gaat hij weer open?
	 *
	 * @param int               $location_id Vestiging.
	 * @param DateTimeInterface $now         Tijdstip.
	 * @return array open (bool), until (DateTimeImmutable|null), next (DateTimeImmutable|null).
	 */
	public function status( $location_id, DateTimeInterface $now ) {
		$today  = ( new DateTimeImmutable( '@' . $now->getTimestamp() ) )->setTimezone( wp_timezone() )->format( 'Y-m-d' );
		$result = array(
			'open'  => false,
			'until' => null,
			'next'  => null,
		);

		foreach ( $this->slots( $location_id, $today, self::LOOKAHEAD_DAYS ) as $slot ) {
			if ( $slot['start'] <= $now && $now < $slot['end'] ) {
				$result['open']  = true;
				$result['until'] = $slot['end'];
				return $result;
			}
			if ( $slot['start'] > $now ) {
				$result['next'] = $slot['start'];
				return $result;
			}
		}
		return $result;
	}

	// ==== Formulierformaat ====

	/**
	 * Weekpatroon naar formulierformaat.
	 *
	 * @param array $weekly Weekpatroon.
	 * @return array
	 */
	public static function weekly_to_form( array $weekly ) {
		$form = array();
		foreach ( range( 1, 7 ) as $day ) {
			$ranges       = isset( $weekly[ $day ] ) ? $weekly[ $day ] : array();
			$form[ $day ] = array(
				'open'   => ! empty( $ranges ),
				'ranges' => self::ranges_to_form( $ranges ),
			);
		}
		return $form;
	}

	/**
	 * Uitzonderingen (uit de database) naar formulierformaat.
	 *
	 * @param object[] $exceptions Uitzonderingen.
	 * @return array
	 */
	public static function exceptions_to_form( array $exceptions ) {
		return array_map(
			static function ( $exception ) {
				return array(
					'start_date' => $exception->start_date,
					'end_date'   => $exception->start_date === $exception->end_date ? '' : $exception->end_date,
					'closed'     => (bool) (int) $exception->closed,
					'ranges'     => self::ranges_to_form( $exception->hours ),
					'note'       => $exception->note,
				);
			},
			$exceptions
		);
	}

	/**
	 * Tijdvakken naar formulierformaat.
	 *
	 * @param array $ranges [ [ '09:00', '17:00' ], ... ].
	 * @return array [ [ 'start' => '09:00', 'end' => '17:00' ], ... ]
	 */
	private static function ranges_to_form( array $ranges ) {
		return array_map(
			static function ( $range ) {
				return array(
					'start' => $range[0],
					'end'   => $range[1],
				);
			},
			$ranges
		);
	}

	// ==== Hulpfuncties ====

	/**
	 * Weekdagen in de volgorde van de site-instelling "Week begint op".
	 *
	 * @return int[] ISO-weekdagen.
	 */
	public static function ordered_weekdays() {
		$start = (int) get_option( 'start_of_week', 1 );
		// 0 = zondag.
		$days = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$day    = ( $start + $i ) % 7;
			$days[] = 0 === $day ? 7 : $day;
		}
		return $days;
	}

	/**
	 * Naam van een weekdag in de taal van de site.
	 *
	 * @param int $weekday ISO-weekdag.
	 * @return string
	 */
	public static function weekday_name( $weekday ) {
		global $wp_locale;
		return $wp_locale->get_weekday( (int) $weekday % 7 );
	}

	/**
	 * Tijd (H:i) in de tijdnotatie van de site.
	 *
	 * @param string $time Tijd, bijv. '09:00'.
	 * @return string
	 */
	public static function format_time( $time ) {
		$moment = DateTimeImmutable::createFromFormat( '!H:i', $time, new DateTimeZone( 'UTC' ) );
		return $moment ? wp_date( get_option( 'time_format' ), $moment->getTimestamp(), new DateTimeZone( 'UTC' ) ) : $time;
	}

	/**
	 * Tijdvakken als leesbare tekst, bijv. "09:00 – 12:30, 13:30 – 18:00".
	 *
	 * @param array $ranges Tijdvakken.
	 * @return string
	 */
	public static function format_ranges( array $ranges ) {
		return implode(
			', ',
			array_map(
				static function ( $range ) {
					/* translators: 1: opening time, 2: closing time. */
					return sprintf( __( '%1$s – %2$s', 'chairit' ), self::format_time( $range[0] ), self::format_time( $range[1] ) );
				},
				$ranges
			)
		);
	}

	/**
	 * Datum (Y-m-d) in de datumnotatie van de site.
	 *
	 * @param string $date Datum.
	 * @return string
	 */
	public static function format_date( $date ) {
		$moment = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new DateTimeZone( 'UTC' ) );
		return $moment ? wp_date( get_option( 'date_format' ), $moment->getTimestamp(), new DateTimeZone( 'UTC' ) ) : $date;
	}

	/**
	 * Overlap van twee lijsten tijdvakken, bijv. rooster ∩ openingstijden.
	 *
	 * @param array $a Tijdvakken [ [ '09:00', '17:00' ], ... ].
	 * @param array $b Tijdvakken.
	 * @return array Tijdvakken, gesorteerd.
	 */
	public static function intersect_ranges( array $a, array $b ) {
		$result = array();
		foreach ( $a as $x ) {
			foreach ( $b as $y ) {
				$start = max( self::to_minutes( $x[0] ), self::to_minutes( $y[0] ) );
				$end   = min( self::to_minutes( $x[1] ), self::to_minutes( $y[1] ) );
				if ( $start < $end ) {
					$result[] = array( $start, $end );
				}
			}
		}
		return self::ranges_from_minutes( $result );
	}

	/**
	 * Tijdvakken min bezette tijdvakken, bijv. beschikbaar − afspraken.
	 *
	 * @param array $ranges Tijdvakken.
	 * @param array $busy   Bezette tijdvakken.
	 * @return array Tijdvakken, gesorteerd.
	 */
	public static function subtract_ranges( array $ranges, array $busy ) {
		$free = array();
		foreach ( $ranges as $range ) {
			$free[] = array( self::to_minutes( $range[0] ), self::to_minutes( $range[1] ) );
		}
		foreach ( $busy as $block ) {
			$b_start = self::to_minutes( $block[0] );
			$b_end   = self::to_minutes( $block[1] );
			$next    = array();
			foreach ( $free as $range ) {
				if ( $b_end <= $range[0] || $b_start >= $range[1] ) {
					$next[] = $range;
					continue;
				}
				if ( $b_start > $range[0] ) {
					$next[] = array( $range[0], $b_start );
				}
				if ( $b_end < $range[1] ) {
					$next[] = array( $b_end, $range[1] );
				}
			}
			$free = $next;
		}
		return self::ranges_from_minutes( $free );
	}

	/**
	 * Minuten sinds middernacht, of null bij een ongeldige tijd.
	 *
	 * @param string $time Tijd (H:i).
	 * @return int|null
	 */
	public static function minutes( $time ) {
		return self::to_minutes( (string) $time );
	}

	/**
	 * Minuten sinds middernacht naar H:i.
	 *
	 * @param int $minutes Minuten.
	 * @return string
	 */
	public static function time_from_minutes( $minutes ) {
		return self::from_minutes( (int) $minutes );
	}

	/**
	 * Gesorteerde tijdvakken in H:i uit paren minuten.
	 *
	 * @param array $pairs [ [ start, end ], ... ] in minuten.
	 * @return array
	 */
	private static function ranges_from_minutes( array $pairs ) {
		usort(
			$pairs,
			static function ( $a, $b ) {
				return $a[0] - $b[0];
			}
		);
		return array_map(
			static function ( $pair ) {
				return array( self::from_minutes( $pair[0] ), self::from_minutes( $pair[1] ) );
			},
			$pairs
		);
	}

	/**
	 * Tijd naar minuten sinds middernacht.
	 *
	 * @param string $time Tijd (H:i of H:i:s).
	 * @return int|null Null als ongeldig.
	 */
	private static function to_minutes( $time ) {
		if ( ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', $time, $m ) ) {
			return null;
		}
		return (int) $m[1] * 60 + (int) $m[2];
	}

	/**
	 * Minuten sinds middernacht naar H:i.
	 *
	 * @param int $minutes Minuten.
	 * @return string
	 */
	private static function from_minutes( $minutes ) {
		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * Is dit een geldige datum (Y-m-d)?
	 *
	 * @param string $date Datum.
	 * @return bool
	 */
	private static function is_date( $date ) {
		$moment = DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		return $moment && $moment->format( 'Y-m-d' ) === $date;
	}
}
