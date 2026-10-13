<?php
/**
 * Behandelaren.
 *
 * @package ChairIt
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- ChairIt gebruikt eigen tabellen; daar is geen WordPress-API voor.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Opslag van behandelaren en hun vestigingen.
 *
 * Een behandelaar is geen WordPress-gebruiker; een gebruiker koppelen is optioneel
 * (nodig om later het eigen rooster te kunnen bekijken).
 */
class Chairit_Staff extends Chairit_Repository {

	const DEFAULT_COLOR = '#2271b1';

	/**
	 * Vestigingen, voor controle van gekoppelde vestigingen.
	 *
	 * @var Chairit_Locations
	 */
	private $locations;

	/**
	 * Behandelingen (lui aangemaakt).
	 *
	 * @var Chairit_Services|null
	 */
	private $services = null;

	/**
	 * Roosters (lui aangemaakt).
	 *
	 * @var Chairit_Schedules|null
	 */
	private $schedules = null;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Locations $locations Vestigingen.
	 */
	public function __construct( Chairit_Locations $locations ) {
		$this->locations = $locations;
	}

	/**
	 * Korte tabelnaam.
	 *
	 * @return string
	 */
	protected function table_name() {
		return 'staff';
	}

	/**
	 * Opgeslagen kolommen (vestigingen staan in een koppeltabel).
	 *
	 * @return string[]
	 */
	protected function columns() {
		return array( 'name', 'description', 'color', 'photo_id', 'user_id', 'active', 'sort_order' );
	}

	/**
	 * Controleert en schoont invoer op.
	 *
	 * @param array $data Ruwe invoer.
	 * @param int   $id   Id bij wijzigen.
	 * @return array|WP_Error
	 */
	public function sanitize( array $data, $id = 0 ) {
		$name = $this->sanitize_name( $data );
		if ( is_wp_error( $name ) ) {
			return $name;
		}

		$user_id = $this->sanitize_user_id( $data, $id );
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		$location_ids = $this->sanitize_location_ids( $data );
		if ( is_wp_error( $location_ids ) ) {
			return $location_ids;
		}

		$color = isset( $data['color'] ) ? sanitize_hex_color( $data['color'] ) : '';

		$clean = array(
			'name'         => $name,
			'description'  => isset( $data['description'] ) ? sanitize_textarea_field( $data['description'] ) : '',
			'color'        => $color ? strtolower( $color ) : self::DEFAULT_COLOR,
			'user_id'      => $user_id,
			'active'       => $this->sanitize_active( $data ),
			'sort_order'   => isset( $data['sort_order'] ) ? (int) $data['sort_order'] : 0,
			'location_ids' => $location_ids,
		);

		$clean = $this->sanitize_photo( $data, $clean );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		// Behandelingen alleen aanpassen als ze zijn meegegeven.
		if ( array_key_exists( 'service_ids', $data ) ) {
			$service_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $data['service_ids'] ) ) ) );
			if ( ! $this->services()->exist( $service_ids ) ) {
				return new WP_Error( 'chairit_invalid_service', __( 'One of the selected treatments does not exist.', 'chairit' ) );
			}
			$clean['service_ids'] = $service_ids;
		}

		// Roosters (per vestiging) en afwezigheid alleen aanpassen als ze zijn meegegeven.
		if ( array_key_exists( 'schedules', $data ) ) {
			$schedules = $this->schedules()->sanitize( $data['schedules'], $location_ids );
			if ( is_wp_error( $schedules ) ) {
				return $schedules;
			}
			$clean['schedules'] = $schedules;
		}
		if ( array_key_exists( 'breaks', $data ) ) {
			$breaks = $this->schedules()->sanitize_breaks( $data['breaks'], $location_ids );
			if ( is_wp_error( $breaks ) ) {
				return $breaks;
			}
			$clean['breaks'] = $breaks;
		}
		if ( array_key_exists( 'absences', $data ) ) {
			$absences = $this->schedules()->absences()->sanitize_exceptions( $data['absences'] );
			if ( is_wp_error( $absences ) ) {
				return $absences;
			}
			$clean['absences'] = $absences;
		}

		return $clean;
	}

	/**
	 * Roosters en afwezigheid.
	 *
	 * @return Chairit_Schedules
	 */
	public function schedules() {
		if ( null === $this->schedules ) {
			$this->schedules = new Chairit_Schedules();
		}
		return $this->schedules;
	}

	/**
	 * Behandelingen (voor de koppeling behandelaar ↔ behandeling).
	 *
	 * @return Chairit_Services
	 */
	public function services() {
		if ( null === $this->services ) {
			$this->services = new Chairit_Services();
		}
		return $this->services;
	}

	/**
	 * Optionele gekoppelde WordPress-gebruiker; één gebruiker per behandelaar.
	 *
	 * @param array $data Ruwe invoer.
	 * @param int   $id   Id van deze behandelaar.
	 * @return int|null|WP_Error
	 */
	private function sanitize_user_id( array $data, $id ) {
		$user_id = isset( $data['user_id'] ) ? absint( $data['user_id'] ) : 0;
		if ( 0 === $user_id ) {
			return null;
		}

		if ( ! get_userdata( $user_id ) ) {
			return new WP_Error( 'chairit_invalid_user', __( 'The selected WordPress user does not exist.', 'chairit' ) );
		}

		$linked = $this->get_by_user( $user_id );
		if ( $linked && (int) $linked->id !== (int) $id ) {
			return new WP_Error(
				'chairit_user_taken',
				__( 'This WordPress user is already linked to another staff member.', 'chairit' )
			);
		}

		return $user_id;
	}

	/**
	 * Minstens één bestaande vestiging.
	 *
	 * @param array $data Ruwe invoer.
	 * @return int[]|WP_Error
	 */
	private function sanitize_location_ids( array $data ) {
		$ids = isset( $data['location_ids'] ) ? (array) $data['location_ids'] : array();
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );

		if ( empty( $ids ) ) {
			return new WP_Error( 'chairit_location_required', __( 'Choose at least one location.', 'chairit' ) );
		}
		if ( ! $this->locations->exist( $ids ) ) {
			return new WP_Error( 'chairit_invalid_location', __( 'One of the selected locations does not exist.', 'chairit' ) );
		}
		return $ids;
	}

	/**
	 * Slaat de vestigingen op na toevoegen of wijzigen.
	 *
	 * @param int   $id    Id.
	 * @param array $clean Opgeschoonde gegevens.
	 */
	protected function after_save( $id, array $clean ) {
		$this->set_locations( $id, $clean['location_ids'] );
		if ( isset( $clean['service_ids'] ) ) {
			$this->services()->set_for_staff( $id, $clean['service_ids'] );
		}
		if ( isset( $clean['schedules'] ) ) {
			$this->schedules()->save_for_staff( $id, $clean['schedules'], isset( $clean['breaks'] ) ? $clean['breaks'] : null );
		}
		if ( isset( $clean['absences'] ) ) {
			$this->schedules()->absences()->replace_upcoming_exceptions( $id, $clean['absences'] );
		}
	}

	/**
	 * Verwijdert de koppelingen met vestigingen.
	 *
	 * @param int $id Id.
	 */
	protected function before_delete( $id ) {
		global $wpdb;
		$wpdb->delete( Chairit_DB::table( 'staff_locations' ), array( 'staff_id' => $id ) );
		$wpdb->delete( Chairit_DB::table( 'staff_services' ), array( 'staff_id' => $id ) );
		$this->schedules()->delete_for_staff( $id );
	}

	/**
	 * Vervangt de vestigingen van een behandelaar.
	 *
	 * @param int   $staff_id     Id van de behandelaar.
	 * @param int[] $location_ids Vestigingen.
	 */
	private function set_locations( $staff_id, array $location_ids ) {
		global $wpdb;
		$table = Chairit_DB::table( 'staff_locations' );

		$wpdb->delete( $table, array( 'staff_id' => $staff_id ) );
		foreach ( $location_ids as $location_id ) {
			$wpdb->insert(
				$table,
				array(
					'staff_id'    => $staff_id,
					'location_id' => $location_id,
				),
				array( '%d', '%d' )
			);
		}
	}

	/**
	 * Initialen van een naam (bijv. "Sanne de Vries" → "SV").
	 *
	 * @param string $name Naam.
	 * @return string
	 */
	public static function initials( $name ) {
		$words = preg_split( '/\s+/', trim( (string) $name ) );
		$last  = count( $words ) > 1 ? mb_substr( end( $words ), 0, 1 ) : '';
		return mb_strtoupper( mb_substr( $words[0], 0, 1 ) . $last );
	}

	/**
	 * Vestigingen van een behandelaar.
	 *
	 * @param int $staff_id Id van de behandelaar.
	 * @return int[]
	 */
	public function location_ids( $staff_id ) {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare( 'SELECT location_id FROM %i WHERE staff_id = %d ORDER BY location_id', Chairit_DB::table( 'staff_locations' ), $staff_id )
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * Namen van de vestigingen per behandelaar, voor overzichten.
	 *
	 * @return array staff_id => string[] namen.
	 */
	public function location_names() {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT sl.staff_id, l.name FROM %i sl INNER JOIN %i l ON l.id = sl.location_id ORDER BY l.sort_order, l.name',
				Chairit_DB::table( 'staff_locations' ),
				Chairit_DB::table( 'locations' )
			)
		);

		$names = array();
		foreach ( $rows as $row ) {
			$names[ (int) $row->staff_id ][] = $row->name;
		}
		return $names;
	}

	/**
	 * Behandelaren van een vestiging.
	 *
	 * @param int  $location_id Id van de vestiging.
	 * @param bool $active_only Alleen actieve behandelaren.
	 * @return object[]
	 */
	public function for_location( $location_id, $active_only = true ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.* FROM %i s INNER JOIN %i sl ON sl.staff_id = s.id WHERE sl.location_id = %d AND ( %d = 0 OR s.active = 1 ) ORDER BY s.sort_order, s.name, s.id',
				$this->table(),
				Chairit_DB::table( 'staff_locations' ),
				$location_id,
				$active_only ? 1 : 0
			)
		);
	}

	/**
	 * Behandelaar die aan een WordPress-gebruiker gekoppeld is.
	 *
	 * @param int $user_id WordPress-gebruiker.
	 * @return object|null
	 */
	public function get_by_user( $user_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d', $this->table(), $user_id ) );
	}
}
