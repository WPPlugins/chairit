<?php
/**
 * Categorieën van behandelingen.
 *
 * @package ChairIt
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- ChairIt gebruikt eigen tabellen; daar is geen WordPress-API voor.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Opslag van categorieën (bijv. Knippen, Kleuren, Styling).
 */
class Chairit_Service_Categories extends Chairit_Repository {

	/**
	 * Korte tabelnaam.
	 *
	 * @return string
	 */
	protected function table_name() {
		return 'service_categories';
	}

	/**
	 * Opgeslagen kolommen.
	 *
	 * @return string[]
	 */
	protected function columns() {
		return array( 'name', 'description', 'active', 'sort_order' );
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

		return array(
			'name'        => $name,
			'description' => isset( $data['description'] ) ? sanitize_textarea_field( $data['description'] ) : '',
			'active'      => $this->sanitize_active( $data ),
			'sort_order'  => isset( $data['sort_order'] ) ? (int) $data['sort_order'] : 0,
		);
	}

	/**
	 * Bestaat deze categorie?
	 *
	 * @param int $id Id.
	 * @return bool
	 */
	public function exists( $id ) {
		return null !== $this->get( $id );
	}

	/**
	 * Categorie met deze naam (hoofdletterongevoelig), of een nieuwe achteraan.
	 *
	 * @param string $name Naam.
	 * @return int|WP_Error Id.
	 */
	public function find_or_create( $name ) {
		global $wpdb;
		$name = trim( sanitize_text_field( $name ) );

		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE LOWER(name) = LOWER(%s) LIMIT 1', $this->table(), $name ) );
		if ( $id ) {
			return (int) $id;
		}

		$last = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(sort_order) FROM %i', $this->table() ) );
		return $this->create(
			array(
				'name'       => $name,
				'sort_order' => $last + 1,
			)
		);
	}

	/**
	 * Aantal behandelingen per categorie.
	 *
	 * @return int[] category_id => aantal.
	 */
	public function service_counts() {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT category_id, COUNT(*) AS total FROM %i WHERE category_id IS NOT NULL GROUP BY category_id', Chairit_DB::table( 'services' ) )
		);

		$counts = array();
		foreach ( $rows as $row ) {
			$counts[ (int) $row->category_id ] = (int) $row->total;
		}
		return $counts;
	}

	/**
	 * Een categorie met behandelingen mag niet worden verwijderd.
	 *
	 * @param int $id Id.
	 * @return true|WP_Error
	 */
	protected function can_delete( $id ) {
		$counts = $this->service_counts();
		if ( ! empty( $counts[ (int) $id ] ) ) {
			return new WP_Error(
				'chairit_category_in_use',
				__( 'This category still contains treatments. Move them to another category first.', 'chairit' )
			);
		}
		return true;
	}
}
