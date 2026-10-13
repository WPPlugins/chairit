<?php
/**
 * Geblokkeerde tijd in de agenda.
 *
 * @package ChairIt
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- ChairIt gebruikt eigen tabellen; daar is geen WordPress-API voor.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tijd die niet geboekt kan worden, zonder klant: pauze, overleg, opleiding.
 *
 * Per behandelaar (geldt op alle vestigingen, want niemand werkt op twee plekken tegelijk),
 * of met staff_id 0 voor iedereen op één vestiging. Tijden in de tijdzone van de site.
 */
class Chairit_Time_Blocks {

	/**
	 * Maximale lengte van de omschrijving.
	 */
	const TITLE_LENGTH = 191;

	/**
	 * Maximaal aantal dagen van een blokkade van hele dagen (plus de eerste dag).
	 */
	const MAX_DAYS = 365;

	/**
	 * Volledige tabelnaam.
	 *
	 * @return string
	 */
	public function table() {
		return Chairit_DB::table( 'time_blocks' );
	}

	/**
	 * Eén blokkade.
	 *
	 * @param int $id Id.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table(), $id ) );
	}

	/**
	 * Controleert de invoer.
	 *
	 * @param array $input location_id, staff_id (0 = iedereen), date (Y-m-d), start (H:i), end (H:i), title,
	 *                     all_day (hele dag(en): start en end tellen niet) en end_date (laatste dag, bij all_day).
	 * @return array|WP_Error Kolommen. Hele dagen: van date 00:00 tot de dag na end_date 00:00.
	 */
	public function sanitize( array $input ) {
		$input = wp_parse_args(
			$input,
			array(
				'location_id' => 0,
				'staff_id'    => 0,
				'date'        => '',
				'start'       => '',
				'end'         => '',
				'title'       => '',
				'all_day'     => false,
				'end_date'    => '',
			)
		);

		$location = ( new Chairit_Locations() )->get( (int) $input['location_id'] );
		if ( ! $location ) {
			return new WP_Error( 'chairit_invalid_location', __( 'This location does not exist.', 'chairit' ) );
		}

		$staff_id = (int) $input['staff_id'];
		if ( $staff_id && ! in_array( (int) $location->id, ( new Chairit_Staff( new Chairit_Locations() ) )->location_ids( $staff_id ), true ) ) {
			return new WP_Error( 'chairit_invalid_staff', __( 'This staff member does not work at this location.', 'chairit' ) );
		}

		$date  = (string) $input['date'];
		$title = mb_substr( trim( sanitize_text_field( (string) $input['title'] ) ), 0, self::TITLE_LENGTH );

		if ( ! empty( $input['all_day'] ) ) {
			$last = '' !== (string) $input['end_date'] ? (string) $input['end_date'] : $date;
			if ( ! self::is_date( $date ) || ! self::is_date( $last ) ) {
				return new WP_Error( 'chairit_invalid_time', __( 'Choose a date and time.', 'chairit' ) );
			}
			if ( $last < $date ) {
				return new WP_Error( 'chairit_invalid_range', __( 'The last day must be on or after the first day.', 'chairit' ) );
			}
			$first = new DateTimeImmutable( $date );
			if ( $first->diff( new DateTimeImmutable( $last ) )->days > self::MAX_DAYS ) {
				return new WP_Error( 'chairit_invalid_range', __( 'Block at most a year at a time.', 'chairit' ) );
			}
			return array(
				'location_id' => (int) $location->id,
				'staff_id'    => $staff_id,
				'start_at'    => $date . ' 00:00:00',
				'end_at'      => ( new DateTimeImmutable( $last ) )->modify( '+1 day' )->format( 'Y-m-d' ) . ' 00:00:00',
				'title'       => $title,
			);
		}

		$start = Chairit_Opening_Hours::minutes( (string) $input['start'] );
		$end   = Chairit_Opening_Hours::minutes( (string) $input['end'] );
		if ( ! self::is_date( $date ) || null === $start || null === $end ) {
			return new WP_Error( 'chairit_invalid_time', __( 'Choose a date and time.', 'chairit' ) );
		}
		if ( $end <= $start ) {
			return new WP_Error( 'chairit_invalid_range', __( 'The end time must be after the start time.', 'chairit' ) );
		}

		return array(
			'location_id' => (int) $location->id,
			'staff_id'    => $staff_id,
			'start_at'    => $date . ' ' . Chairit_Opening_Hours::time_from_minutes( $start ) . ':00',
			'end_at'      => $date . ' ' . Chairit_Opening_Hours::time_from_minutes( $end ) . ':00',
			'title'       => $title,
		);
	}

	/**
	 * Hele dag(en)? Begint en eindigt om middernacht.
	 *
	 * @param object $block Blokkade.
	 * @return bool
	 */
	public static function is_all_day( $block ) {
		return '00:00:00' === substr( $block->start_at, 11 ) && '00:00:00' === substr( $block->end_at, 11 ) && $block->end_at > $block->start_at;
	}

	/**
	 * Is dit een geldige datum (Y-m-d)?
	 *
	 * @param string $date Datum.
	 * @return bool
	 */
	private static function is_date( $date ) {
		$moment = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $date );
		return $moment && $moment->format( 'Y-m-d' ) === $date;
	}

	/**
	 * Voegt een blokkade toe.
	 *
	 * @param array $input Zie sanitize().
	 * @return object|WP_Error
	 */
	public function create( array $input ) {
		global $wpdb;
		$row = $this->sanitize( $input );
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		$now = Chairit_Booking::now()->format( 'Y-m-d H:i:s' );
		$row = array_merge(
			$row,
			array(
				'created_by' => get_current_user_id() ? get_current_user_id() : null,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		if ( false === $wpdb->insert( $this->table(), $row ) ) {
			return new WP_Error( 'chairit_db_error', __( 'The changes could not be saved. Please try again.', 'chairit' ) );
		}
		return $this->get( (int) $wpdb->insert_id );
	}

	/**
	 * Wijzigt een blokkade.
	 *
	 * @param int   $id    Id.
	 * @param array $input Zie sanitize().
	 * @return object|WP_Error
	 */
	public function update( $id, array $input ) {
		global $wpdb;
		if ( ! $this->get( $id ) ) {
			return new WP_Error( 'chairit_not_found', __( 'This blocked time could not be found.', 'chairit' ) );
		}
		$row = $this->sanitize( $input );
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		$row['updated_at'] = Chairit_Booking::now()->format( 'Y-m-d H:i:s' );
		if ( false === $wpdb->update( $this->table(), $row, array( 'id' => (int) $id ) ) ) {
			return new WP_Error( 'chairit_db_error', __( 'The changes could not be saved. Please try again.', 'chairit' ) );
		}
		return $this->get( $id );
	}

	/**
	 * Verwijdert een blokkade.
	 *
	 * @param int $id Id.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( $this->table(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Blokkades op een vestiging in een periode: van de behandelaren daar én voor iedereen op die vestiging.
	 *
	 * @param int    $location_id Vestiging.
	 * @param int[]  $staff_ids   Behandelaren van de vestiging.
	 * @param string $from        Vanaf (Y-m-d H:i:s).
	 * @param string $to          Tot (Y-m-d H:i:s).
	 * @return object[]
	 */
	public function query( $location_id, array $staff_ids, $from, $to ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE start_at < %s AND end_at > %s AND ( ( staff_id = 0 AND location_id = %d ) OR FIND_IN_SET(staff_id, %s) ) ORDER BY start_at, id',
				$this->table(),
				$to,
				$from,
				$location_id,
				implode( ',', array_filter( array_map( 'intval', $staff_ids ) ) )
			)
		);
	}

	/**
	 * Geblokkeerde tijdvakken van een behandelaar op een datum en vestiging (voor de vrije tijden).
	 *
	 * @param int    $staff_id    Behandelaar.
	 * @param int    $location_id Vestiging (voor blokkades van iedereen).
	 * @param string $date        Datum (Y-m-d).
	 * @param int    $exclude_id  Blokkade die niet meetelt.
	 * @return array Tijdvakken [ [ '12:00', '12:30' ], ... ].
	 */
	public function busy( $staff_id, $location_id, $date, $exclude_id = 0 ) {
		global $wpdb;
		$day_start = $date . ' 00:00:00';
		$day_end   = gmdate( 'Y-m-d', strtotime( $date . ' +1 day' ) ) . ' 00:00:00';
		$rows      = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT start_at, end_at FROM %i WHERE start_at < %s AND end_at > %s AND ( staff_id = %d OR ( staff_id = 0 AND location_id = %d ) ) AND id <> %d ORDER BY start_at',
				$this->table(),
				$day_end,
				$day_start,
				$staff_id,
				$location_id,
				$exclude_id
			)
		);

		return array_map(
			static function ( $row ) use ( $day_start, $day_end ) {
				// Afkappen op deze dag (een blokkade kan over middernacht lopen).
				$start = $row->start_at < $day_start ? '00:00' : substr( $row->start_at, 11, 5 );
				$end   = $row->end_at >= $day_end ? '23:59' : substr( $row->end_at, 11, 5 );
				return array( $start, $end );
			},
			$rows
		);
	}
}
