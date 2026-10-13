<?php
/**
 * Behandelingen.
 *
 * @package ChairIt
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- ChairIt gebruikt eigen tabellen; daar is geen WordPress-API voor.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Opslag van behandelingen: categorie, doelgroep, duur, prijs en wie ze uitvoert.
 */
class Chairit_Services extends Chairit_Repository {

	const AUDIENCES   = array( 'women', 'men', 'children', 'all' );
	const PRICE_TYPES = array( 'fixed', 'from', 'on_request' );

	const MIN_DURATION = 5;
	const MAX_DURATION = 720;

	/**
	 * Categorieën.
	 *
	 * @var Chairit_Service_Categories
	 */
	private $categories;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Service_Categories|null $categories Categorieën.
	 */
	public function __construct( $categories = null ) {
		$this->categories = $categories instanceof Chairit_Service_Categories ? $categories : new Chairit_Service_Categories();
	}

	/**
	 * Categorieën.
	 *
	 * @return Chairit_Service_Categories
	 */
	public function categories() {
		return $this->categories;
	}

	/**
	 * Namen van de doelgroepen in de taal van de site.
	 *
	 * @return string[] audience => naam.
	 */
	public static function audience_labels() {
		return array(
			'women'    => __( 'Women', 'chairit' ),
			'men'      => __( 'Men', 'chairit' ),
			'children' => __( 'Kids', 'chairit' ),
			'all'      => __( 'Everyone', 'chairit' ),
		);
	}

	/**
	 * Namen van de prijssoorten.
	 *
	 * @return string[] price_type => naam.
	 */
	public static function price_type_labels() {
		return array(
			'fixed'      => __( 'Fixed price', 'chairit' ),
			'from'       => __( 'From', 'chairit' ),
			'on_request' => __( 'On request', 'chairit' ),
		);
	}

	/**
	 * Korte tabelnaam.
	 *
	 * @return string
	 */
	protected function table_name() {
		return 'services';
	}

	/**
	 * Opgeslagen kolommen (behandelaren staan in een koppeltabel).
	 *
	 * @return string[]
	 */
	protected function columns() {
		return array( 'category_id', 'name', 'description', 'audience', 'duration', 'processing_start', 'processing_minutes', 'price', 'price_type', 'active', 'sort_order' );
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

		$duration = isset( $data['duration'] ) ? (int) $data['duration'] : 0;
		if ( $duration < self::MIN_DURATION || $duration > self::MAX_DURATION ) {
			return new WP_Error(
				'chairit_invalid_duration',
				/* translators: 1: minimum minutes, 2: maximum minutes. */
				sprintf( __( 'Enter a duration between %1$d and %2$d minutes.', 'chairit' ), self::MIN_DURATION, self::MAX_DURATION )
			);
		}

		$processing = self::sanitize_processing( $data, $duration );
		if ( is_wp_error( $processing ) ) {
			return $processing;
		}

		$price_type = isset( $data['price_type'] ) && in_array( $data['price_type'], self::PRICE_TYPES, true ) ? $data['price_type'] : 'fixed';
		$price      = self::parse_price( isset( $data['price'] ) ? $data['price'] : '' );
		if ( false === $price ) {
			return new WP_Error( 'chairit_invalid_price', __( 'Enter a valid price, for example 35 or 42.50.', 'chairit' ) );
		}
		if ( 'on_request' !== $price_type && null === $price ) {
			return new WP_Error( 'chairit_price_required', __( 'Enter a price, or choose "On request".', 'chairit' ) );
		}

		$category_id = $this->sanitize_category( $data );
		if ( is_wp_error( $category_id ) ) {
			return $category_id;
		}

		$clean = array(
			'category_id'        => $category_id,
			'name'               => $name,
			'description'        => isset( $data['description'] ) ? sanitize_textarea_field( $data['description'] ) : '',
			'audience'           => isset( $data['audience'] ) && in_array( $data['audience'], self::AUDIENCES, true ) ? $data['audience'] : 'all',
			'duration'           => $duration,
			'price'              => 'on_request' === $price_type ? null : $price,
			'processing_start'   => $processing[0],
			'processing_minutes' => $processing[1],
			'price_type'         => $price_type,
			'active'             => $this->sanitize_active( $data ),
			'sort_order'         => isset( $data['sort_order'] ) ? (int) $data['sort_order'] : 0,
		);

		if ( array_key_exists( 'staff_ids', $data ) ) {
			$staff_ids = self::ids( $data['staff_ids'] );
			if ( ! self::all_exist( Chairit_DB::table( 'staff' ), $staff_ids ) ) {
				return new WP_Error( 'chairit_invalid_staff', __( 'One of the selected staff members does not exist.', 'chairit' ) );
			}
			$clean['staff_ids'] = $staff_ids;
		}

		return $clean;
	}

	/**
	 * Inwerktijd: na hoeveel minuten en hoe lang de behandelaar vrij is (bijv. terwijl de kleur inwerkt).
	 * Er moet ervoor en erna gewerkt worden; 0 minuten = geen inwerktijd.
	 *
	 * @param array $data     Invoer (processing_start, processing_minutes).
	 * @param int   $duration Duur van de behandeling.
	 * @return int[]|WP_Error [ na, minuten ].
	 */
	private static function sanitize_processing( array $data, $duration ) {
		$minutes = isset( $data['processing_minutes'] ) ? (int) $data['processing_minutes'] : 0;
		$start   = isset( $data['processing_start'] ) ? (int) $data['processing_start'] : 0;
		if ( $minutes <= 0 ) {
			return array( 0, 0 );
		}
		if ( $start < self::MIN_DURATION || $minutes < self::MIN_DURATION || $start + $minutes > $duration - self::MIN_DURATION ) {
			return new WP_Error( 'chairit_invalid_processing', __( 'The processing time must start after the treatment begins and end at least 5 minutes before it is finished.', 'chairit' ) );
		}
		return array( $start, $minutes );
	}

	/**
	 * Bedrag uit invoer: accepteert "35", "42.50" en "42,50".
	 *
	 * @param mixed $input Invoer.
	 * @return float|null|false Bedrag, null als leeg, false als ongeldig.
	 */
	public static function parse_price( $input ) {
		$input = trim( str_replace( array( ' ', ',' ), array( '', '.' ), (string) $input ) );
		if ( '' === $input ) {
			return null;
		}
		if ( ! preg_match( '/^\d{1,8}(\.\d{1,2})?$/', $input ) ) {
			return false;
		}
		return round( (float) $input, 2 );
	}

	/**
	 * Bestaande categorie, of een nieuwe op naam (new_category).
	 *
	 * @param array $data Ruwe invoer.
	 * @return int|null|WP_Error
	 */
	private function sanitize_category( array $data ) {
		$new = isset( $data['new_category'] ) ? trim( sanitize_text_field( $data['new_category'] ) ) : '';
		if ( '' !== $new ) {
			return $this->categories->find_or_create( $new );
		}

		$category_id = isset( $data['category_id'] ) ? absint( $data['category_id'] ) : 0;
		if ( 0 === $category_id ) {
			return null;
		}
		if ( ! $this->categories->exists( $category_id ) ) {
			return new WP_Error( 'chairit_invalid_category', __( 'The selected category does not exist.', 'chairit' ) );
		}
		return $category_id;
	}

	/**
	 * Slaat de behandelaren op na toevoegen of wijzigen.
	 *
	 * @param int   $id    Id.
	 * @param array $clean Opgeschoonde gegevens.
	 */
	protected function after_save( $id, array $clean ) {
		if ( isset( $clean['staff_ids'] ) ) {
			self::replace_links( 'service_id', $id, 'staff_id', $clean['staff_ids'] );
		}
	}

	/**
	 * Verwijdert de koppelingen met behandelaren.
	 *
	 * @param int $id Id.
	 */
	protected function before_delete( $id ) {
		global $wpdb;
		$wpdb->delete( Chairit_DB::table( 'staff_services' ), array( 'service_id' => $id ), array( '%d' ) );
	}

	/**
	 * Behandelaren die een behandeling uitvoeren.
	 *
	 * @param int $service_id Behandeling.
	 * @return int[]
	 */
	public function staff_ids( $service_id ) {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col( $wpdb->prepare( 'SELECT staff_id FROM %i WHERE service_id = %d ORDER BY staff_id', Chairit_DB::table( 'staff_services' ), $service_id ) )
		);
	}

	/**
	 * Behandelaren per behandeling, voor overzichten.
	 *
	 * @return array service_id => object[] (id, name, color).
	 */
	public function staff_map() {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT ss.service_id, s.id, s.name, s.color FROM %i ss INNER JOIN %i s ON s.id = ss.staff_id WHERE s.active = 1 ORDER BY s.sort_order, s.name',
				Chairit_DB::table( 'staff_services' ),
				Chairit_DB::table( 'staff' )
			)
		);

		$map = array();
		foreach ( $rows as $row ) {
			$map[ (int) $row->service_id ][] = $row;
		}
		return $map;
	}

	/**
	 * Behandelingen die een behandelaar uitvoert.
	 *
	 * @param int $staff_id Behandelaar.
	 * @return int[]
	 */
	public function ids_for_staff( $staff_id ) {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col( $wpdb->prepare( 'SELECT service_id FROM %i WHERE staff_id = %d ORDER BY service_id', Chairit_DB::table( 'staff_services' ), $staff_id ) )
		);
	}

	/**
	 * Vervangt de behandelingen van een behandelaar.
	 *
	 * @param int   $staff_id    Behandelaar.
	 * @param int[] $service_ids Behandelingen.
	 * @return true|WP_Error
	 */
	public function set_for_staff( $staff_id, array $service_ids ) {
		$service_ids = self::ids( $service_ids );
		if ( ! self::all_exist( $this->table(), $service_ids ) ) {
			return new WP_Error( 'chairit_invalid_service', __( 'One of the selected treatments does not exist.', 'chairit' ) );
		}
		self::replace_links( 'staff_id', $staff_id, 'service_id', $service_ids );
		return true;
	}

	/**
	 * Alle behandelingen, gesorteerd zoals in de prijslijst: categorievolgorde, dan behandelingvolgorde.
	 *
	 * @param array $args active_only (bool), audience ('' of doelgroep), category_id (int), location_id (int).
	 * @return object[] Met category_name en category_description.
	 */
	public function listing( array $args = array() ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'active_only' => false,
				'audience'    => '',
				'category_id' => 0,
				'location_id' => 0,
			)
		);

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.*, c.name AS category_name, c.description AS category_description, c.sort_order AS category_order, c.active AS category_active
				FROM %i s LEFT JOIN %i c ON c.id = s.category_id
				ORDER BY c.id IS NULL, c.sort_order, c.name, s.sort_order, s.name, s.id',
				$this->table(),
				$this->categories->table()
			)
		);

		$at_location = null;
		if ( $args['location_id'] ) {
			$at_location = array_map(
				'intval',
				$wpdb->get_col(
					$wpdb->prepare(
						'SELECT DISTINCT ss.service_id FROM %i ss INNER JOIN %i sl ON sl.staff_id = ss.staff_id INNER JOIN %i st ON st.id = ss.staff_id WHERE sl.location_id = %d AND st.active = 1',
						Chairit_DB::table( 'staff_services' ),
						Chairit_DB::table( 'staff_locations' ),
						Chairit_DB::table( 'staff' ),
						$args['location_id']
					)
				)
			);
		}

		return array_values(
			array_filter(
				$rows,
				static function ( $row ) use ( $args, $at_location ) {
					if ( $args['active_only'] && ( ! (int) $row->active || ( null !== $row->category_active && ! (int) $row->category_active ) ) ) {
						return false;
					}
					if ( '' !== $args['audience'] && $row->audience !== $args['audience'] && 'all' !== $row->audience ) {
						return false;
					}
					if ( $args['category_id'] && (int) $row->category_id !== (int) $args['category_id'] ) {
						return false;
					}
					return null === $at_location || in_array( (int) $row->id, $at_location, true );
				}
			)
		);
	}

	/**
	 * Groepeert een lijst per categorie (volgorde blijft behouden).
	 *
	 * @param object[] $services Uit listing().
	 * @return array[] Per categorie: id, name, description, services.
	 */
	public static function group_by_category( array $services ) {
		$groups = array();
		foreach ( $services as $service ) {
			$key = null === $service->category_id ? 0 : (int) $service->category_id;
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'id'          => $key,
					'name'        => $key ? $service->category_name : __( 'Other', 'chairit' ),
					'description' => $key ? (string) $service->category_description : '',
					'services'    => array(),
				);
			}
			$groups[ $key ]['services'][] = $service;
		}
		return array_values( $groups );
	}

	/**
	 * Aantal behandelingen per doelgroep.
	 *
	 * @return int[] audience => aantal.
	 */
	public function audience_counts() {
		global $wpdb;
		$counts = array_fill_keys( self::AUDIENCES, 0 );
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT audience, COUNT(*) AS total FROM %i GROUP BY audience', $this->table() ) );
		foreach ( $rows as $row ) {
			if ( isset( $counts[ $row->audience ] ) ) {
				$counts[ $row->audience ] = (int) $row->total;
			}
		}
		return $counts;
	}

	/**
	 * Bestaan al deze behandelingen?
	 *
	 * @param int[] $ids Id's.
	 * @return bool
	 */
	public function exist( array $ids ) {
		return self::all_exist( $this->table(), self::ids( $ids ) );
	}

	/**
	 * Unieke, positieve id's.
	 *
	 * @param mixed $ids Invoer.
	 * @return int[]
	 */
	private static function ids( $ids ) {
		return array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
	}

	/**
	 * Bestaan al deze id's in de tabel?
	 *
	 * @param string $table Tabel.
	 * @param int[]  $ids   Id's.
	 * @return bool
	 */
	private static function all_exist( $table, array $ids ) {
		global $wpdb;
		if ( empty( $ids ) ) {
			return true;
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$found        = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE id IN ($placeholders)", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Alleen %d-placeholders.
				array_merge( array( $table ), $ids )
			)
		);
		return count( $ids ) === $found;
	}

	/**
	 * Vervangt koppelingen in chairit_staff_services vanaf één kant.
	 *
	 * @param string $own_column   Kolom van deze kant (staff_id of service_id).
	 * @param int    $own_id       Id van deze kant.
	 * @param string $other_column Kolom van de andere kant.
	 * @param int[]  $other_ids    Id's van de andere kant.
	 */
	private static function replace_links( $own_column, $own_id, $other_column, array $other_ids ) {
		global $wpdb;
		$table = Chairit_DB::table( 'staff_services' );

		$wpdb->delete( $table, array( $own_column => $own_id ), array( '%d' ) );
		foreach ( $other_ids as $other_id ) {
			$wpdb->insert(
				$table,
				array(
					$own_column   => $own_id,
					$other_column => $other_id,
				),
				array( '%d', '%d' )
			);
		}
	}
}
