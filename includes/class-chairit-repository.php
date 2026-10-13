<?php
/**
 * Basis voor opslag in eigen tabellen.
 *
 * @package ChairIt
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- ChairIt gebruikt eigen tabellen; daar is geen WordPress-API voor.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gemeenschappelijke CRUD voor een tabel met id, name, active, sort_order en tijdstempels.
 */
abstract class Chairit_Repository {

	/**
	 * Korte tabelnaam, bijv. 'locations'.
	 *
	 * @return string
	 */
	abstract protected function table_name();

	/**
	 * Kolommen die sanitize() teruggeeft en die in de tabel worden opgeslagen.
	 *
	 * @return string[]
	 */
	abstract protected function columns();

	/**
	 * Controleert en schoont invoer op.
	 *
	 * @param array $data Ruwe invoer.
	 * @param int   $id   Id bij wijzigen, 0 bij toevoegen.
	 * @return array|WP_Error Opgeschoonde gegevens of een fout.
	 */
	abstract public function sanitize( array $data, $id = 0 );

	/**
	 * Volledige tabelnaam.
	 *
	 * @return string
	 */
	public function table() {
		return Chairit_DB::table( $this->table_name() );
	}

	/**
	 * Haalt één rij op.
	 *
	 * @param int $id Id.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table(), $id ) );
	}

	/**
	 * Alle rijen, gesorteerd op volgorde en naam.
	 *
	 * @param bool $active_only Alleen actieve rijen.
	 * @return object[]
	 */
	public function all( $active_only = false ) {
		global $wpdb;
		if ( $active_only ) {
			return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE active = 1 ORDER BY sort_order, name, id', $this->table() ) );
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY sort_order, name, id', $this->table() ) );
	}

	/**
	 * Aantal rijen.
	 *
	 * @return int
	 */
	public function count() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $this->table() ) );
	}

	/**
	 * Voegt een rij toe.
	 *
	 * @param array $data Ruwe invoer.
	 * @return int|WP_Error Nieuw id of een fout.
	 */
	public function create( array $data ) {
		global $wpdb;

		$clean = $this->sanitize( $data );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		$now = current_time( 'mysql', true );
		$row = array_merge(
			$this->row( $clean ),
			array(
				'created_at' => $now,
				'updated_at' => $now,
			)
		);

		if ( false === $wpdb->insert( $this->table(), $row ) ) {
			return $this->db_error();
		}

		$id = (int) $wpdb->insert_id;
		$this->after_save( $id, $clean );
		return $id;
	}

	/**
	 * Wijzigt een rij.
	 *
	 * @param int   $id   Id.
	 * @param array $data Ruwe invoer.
	 * @return true|WP_Error
	 */
	public function update( $id, array $data ) {
		global $wpdb;

		if ( ! $this->get( $id ) ) {
			return $this->not_found();
		}

		$clean = $this->sanitize( $data, $id );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		$row = array_merge( $this->row( $clean ), array( 'updated_at' => current_time( 'mysql', true ) ) );

		if ( false === $wpdb->update( $this->table(), $row, array( 'id' => $id ) ) ) {
			return $this->db_error();
		}

		$this->after_save( (int) $id, $clean );
		return true;
	}

	/**
	 * Zet een rij actief of inactief.
	 *
	 * @param int  $id     Id.
	 * @param bool $active Actief.
	 * @return true|WP_Error
	 */
	public function set_active( $id, $active ) {
		global $wpdb;

		if ( ! $this->get( $id ) ) {
			return $this->not_found();
		}

		$wpdb->update(
			$this->table(),
			array(
				'active'     => $active ? 1 : 0,
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $id )
		);
		return true;
	}

	/**
	 * Verwijdert een rij.
	 *
	 * @param int $id Id.
	 * @return true|WP_Error
	 */
	public function delete( $id ) {
		global $wpdb;

		if ( ! $this->get( $id ) ) {
			return $this->not_found();
		}

		$allowed = $this->can_delete( $id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$this->before_delete( $id );
		$wpdb->delete( $this->table(), array( 'id' => $id ) );
		return true;
	}

	/**
	 * Mag deze rij verwijderd worden?
	 *
	 * @param int $id Id.
	 * @return true|WP_Error
	 */
	protected function can_delete( $id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Voor subklassen.
		return true;
	}

	/**
	 * Opruimen vlak voor verwijderen (bijv. koppelingen).
	 *
	 * @param int $id Id.
	 */
	protected function before_delete( $id ) {} // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Voor subklassen.

	/**
	 * Extra opslag na toevoegen of wijzigen (bijv. koppelingen).
	 *
	 * @param int   $id    Id.
	 * @param array $clean Opgeschoonde gegevens.
	 */
	protected function after_save( $id, array $clean ) {} // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Voor subklassen.

	/**
	 * Leest een verplichte naam uit de invoer.
	 *
	 * @param array $data Ruwe invoer.
	 * @return string|WP_Error
	 */
	protected function sanitize_name( array $data ) {
		$name = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'chairit_name_required', __( 'Please enter a name.', 'chairit' ) );
		}
		return mb_substr( $name, 0, 191 );
	}

	/**
	 * Actief-vlag; standaard actief als de sleutel ontbreekt.
	 *
	 * @param array $data Ruwe invoer.
	 * @return int
	 */
	protected function sanitize_active( array $data ) {
		if ( ! array_key_exists( 'active', $data ) ) {
			return 1;
		}
		return empty( $data['active'] ) ? 0 : 1;
	}

	/**
	 * Voegt de foto toe aan de opgeschoonde gegevens, als die is meegegeven.
	 * Alleen afbeeldingen uit de mediabibliotheek; 0 = geen foto.
	 *
	 * @param array $data  Ruwe invoer.
	 * @param array $clean Opgeschoonde gegevens tot nu toe.
	 * @return array|WP_Error
	 */
	protected function sanitize_photo( array $data, array $clean ) {
		if ( ! array_key_exists( 'photo_id', $data ) ) {
			return $clean;
		}
		$photo_id = absint( $data['photo_id'] );
		if ( $photo_id && ! wp_attachment_is_image( $photo_id ) ) {
			return new WP_Error( 'chairit_invalid_photo', __( 'Please choose an image as photo.', 'chairit' ) );
		}
		$clean['photo_id'] = $photo_id;
		return $clean;
	}

	/**
	 * Adres van de foto van een rij (behandelaar, vestiging), of '' zonder (geldige) foto.
	 *
	 * @param object $row  Rij met photo_id.
	 * @param string $size Afbeeldingsformaat.
	 * @return string
	 */
	public static function photo_url( $row, $size = 'thumbnail' ) {
		if ( empty( $row->photo_id ) ) {
			return '';
		}
		$url = wp_get_attachment_image_url( (int) $row->photo_id, $size );
		return $url ? $url : '';
	}

	/**
	 * Fout: rij bestaat niet.
	 *
	 * @return WP_Error
	 */
	protected function not_found() {
		return new WP_Error( 'chairit_not_found', __( 'This item no longer exists.', 'chairit' ) );
	}

	/**
	 * Fout: opslaan mislukt.
	 *
	 * @return WP_Error
	 */
	protected function db_error() {
		return new WP_Error( 'chairit_db_error', __( 'The changes could not be saved. Please try again.', 'chairit' ) );
	}

	/**
	 * Alleen de tabelkolommen uit de opgeschoonde gegevens.
	 *
	 * @param array $clean Opgeschoonde gegevens.
	 * @return array
	 */
	private function row( array $clean ) {
		return array_intersect_key( $clean, array_flip( $this->columns() ) );
	}
}
