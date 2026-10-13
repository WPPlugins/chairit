<?php
/**
 * Vestigingen.
 *
 * @package ChairIt
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- ChairIt gebruikt eigen tabellen; daar is geen WordPress-API voor.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Opslag van vestigingen.
 */
class Chairit_Locations extends Chairit_Repository {

	/**
	 * Openingstijden.
	 *
	 * @var Chairit_Opening_Hours
	 */
	private $hours;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Opening_Hours|null $hours Openingstijden.
	 */
	public function __construct( $hours = null ) {
		$this->hours = $hours instanceof Chairit_Opening_Hours ? $hours : new Chairit_Opening_Hours();
	}

	/**
	 * Openingstijden van de vestigingen.
	 *
	 * @return Chairit_Opening_Hours
	 */
	public function hours() {
		return $this->hours;
	}

	/**
	 * Korte tabelnaam.
	 *
	 * @return string
	 */
	protected function table_name() {
		return 'locations';
	}

	/**
	 * Opgeslagen kolommen.
	 *
	 * @return string[]
	 */
	protected function columns() {
		return array( 'name', 'address', 'phone', 'opening_hours', 'photo_id', 'active', 'sort_order' );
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

		$clean = array(
			'name'       => $name,
			'address'    => isset( $data['address'] ) ? sanitize_textarea_field( $data['address'] ) : '',
			'phone'      => isset( $data['phone'] ) ? mb_substr( sanitize_text_field( $data['phone'] ), 0, 50 ) : '',
			'active'     => $this->sanitize_active( $data ),
			'sort_order' => isset( $data['sort_order'] ) ? (int) $data['sort_order'] : 0,
		);

		$clean = $this->sanitize_photo( $data, $clean );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		// Openingstijden en uitzonderingen alleen aanpassen als ze zijn meegegeven.
		if ( array_key_exists( 'opening_hours', $data ) ) {
			$weekly = $this->hours->sanitize_weekly( $data['opening_hours'] );
			if ( is_wp_error( $weekly ) ) {
				return $weekly;
			}
			$clean['opening_hours'] = Chairit_Opening_Hours::encode_weekly( $weekly );
		}

		if ( array_key_exists( 'exceptions', $data ) ) {
			$exceptions = $this->hours->sanitize_exceptions( $data['exceptions'] );
			if ( is_wp_error( $exceptions ) ) {
				return $exceptions;
			}
			$clean['exceptions'] = $exceptions;
		}

		return $clean;
	}

	/**
	 * Slaat de uitzonderingen op na toevoegen of wijzigen.
	 *
	 * @param int   $id    Id.
	 * @param array $clean Opgeschoonde gegevens.
	 */
	protected function after_save( $id, array $clean ) {
		if ( isset( $clean['exceptions'] ) ) {
			$this->hours->replace_upcoming_exceptions( $id, $clean['exceptions'] );
		}
	}

	/**
	 * Verwijdert de uitzonderingen van de vestiging.
	 *
	 * @param int $id Id.
	 */
	protected function before_delete( $id ) {
		$this->hours->delete_for_location( $id );

		global $wpdb;
		$wpdb->delete( Chairit_DB::table( 'schedules' ), array( 'location_id' => $id ), array( '%d' ) );
	}

	/**
	 * Bestaan al deze vestigingen?
	 *
	 * @param int[] $ids Id's.
	 * @return bool
	 */
	public function exist( array $ids ) {
		global $wpdb;
		if ( empty( $ids ) ) {
			return true;
		}
		$ids          = array_values( array_unique( array_map( 'intval', $ids ) ) );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$found        = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE id IN ($placeholders)", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Alleen %d-placeholders.
				array_merge( array( $this->table() ), $ids )
			)
		);
		return count( $ids ) === $found;
	}

	/**
	 * Aantal behandelaren per vestiging.
	 *
	 * @return int[] location_id => aantal.
	 */
	public function staff_counts() {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT location_id, COUNT(*) AS total FROM %i GROUP BY location_id', Chairit_DB::table( 'staff_locations' ) )
		);

		$counts = array();
		foreach ( $rows as $row ) {
			$counts[ (int) $row->location_id ] = (int) $row->total;
		}
		return $counts;
	}

	/**
	 * Een vestiging met behandelaren mag niet worden verwijderd.
	 *
	 * @param int $id Id.
	 * @return true|WP_Error
	 */
	protected function can_delete( $id ) {
		$counts = $this->staff_counts();
		if ( ! empty( $counts[ (int) $id ] ) ) {
			return new WP_Error(
				'chairit_location_in_use',
				__( 'This location still has staff members. Remove them from this location first.', 'chairit' )
			);
		}
		return true;
	}
}
