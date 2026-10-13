<?php
/**
 * Beheerpagina Vestigingen.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lijst en formulier voor vestigingen, inclusief openingstijden.
 */
class Chairit_Admin_Locations extends Chairit_Admin_Crud_Page {

	/**
	 * Paginatitel.
	 *
	 * @return string
	 */
	protected function title() {
		return __( 'Locations', 'chairit' );
	}

	/**
	 * Titel van het formulier.
	 *
	 * @param bool $is_new Nieuw item.
	 * @return string
	 */
	protected function form_title( $is_new ) {
		return $is_new ? __( 'Add location', 'chairit' ) : __( 'Edit location', 'chairit' );
	}

	/**
	 * Tekst van de knop "toevoegen".
	 *
	 * @return string
	 */
	protected function add_new_label() {
		return __( 'Add location', 'chairit' );
	}

	/**
	 * Formuliergegevens uit het verzoek.
	 *
	 * @return array
	 */
	protected function data_from_request() {
		// Alleen beheerders, en alleen met de nonce van dit formulier.
		if ( ! current_user_can( Chairit_Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'chairit' ), 403 );
		}
		check_admin_referer( $this->nonce_action( 'save', $this->item_id ) );

		return array(
			'name'          => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'address'       => isset( $_POST['address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['address'] ) ) : '',
			'phone'         => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
			'photo_id'      => isset( $_POST['photo_id'] ) ? absint( $_POST['photo_id'] ) : 0,
			'active'        => isset( $_POST['active'] ) ? 1 : 0,
			'sort_order'    => isset( $_POST['sort_order'] ) ? intval( wp_unslash( $_POST['sort_order'] ) ) : 0,
			'opening_hours' => isset( $_POST['opening_hours'] ) ? map_deep( wp_unslash( (array) $_POST['opening_hours'] ), 'sanitize_text_field' ) : array(),
			'exceptions'    => isset( $_POST['exceptions'] ) ? array_values( map_deep( wp_unslash( (array) $_POST['exceptions'] ), 'sanitize_text_field' ) ) : array(),
		);
	}

	/**
	 * Standaardwaarden; openingstijden krijgen een voorstel.
	 *
	 * @return array
	 */
	protected function defaults() {
		return array(
			'name'             => '',
			'address'          => '',
			'phone'            => '',
			'photo_id'         => 0,
			'active'           => 1,
			'sort_order'       => 0,
			'opening_hours'    => Chairit_Opening_Hours::weekly_to_form( Chairit_Opening_Hours::default_weekly() ),
			'exceptions'       => array(),
			'hours_configured' => true,
		);
	}

	/**
	 * Formulierwaarden voor een bestaande vestiging (alleen lopende en toekomstige uitzonderingen).
	 *
	 * @param object $item Rij.
	 * @return array
	 */
	protected function values_for_item( $item ) {
		$weekly = Chairit_Opening_Hours::decode_weekly( $item->opening_hours );

		return array(
			'name'             => $item->name,
			'address'          => $item->address,
			'phone'            => $item->phone,
			'photo_id'         => (int) $item->photo_id,
			'active'           => (int) $item->active,
			'sort_order'       => (int) $item->sort_order,
			'opening_hours'    => Chairit_Opening_Hours::weekly_to_form( null === $weekly ? Chairit_Opening_Hours::default_weekly() : $weekly ),
			'exceptions'       => Chairit_Opening_Hours::exceptions_to_form( $this->repository->hours()->get_exceptions( $item->id, wp_date( 'Y-m-d' ) ) ),
			'hours_configured' => null !== $weekly,
		);
	}

	/**
	 * Toont de tabel.
	 */
	protected function render_table() {
		$locations = $this->repository->all();
		$counts    = $this->repository->staff_counts();
		$today     = wp_date( 'Y-m-d' );

		echo '<table class="wp-list-table widefat fixed striped chairit-table"><thead><tr>';
		printf(
			'<th scope="col" class="column-primary">%1$s</th><th scope="col">%2$s</th><th scope="col">%3$s</th><th scope="col">%4$s</th><th scope="col">%5$s</th><th scope="col">%6$s</th>',
			esc_html__( 'Name', 'chairit' ),
			esc_html__( 'Address', 'chairit' ),
			esc_html__( 'Phone', 'chairit' ),
			esc_html__( 'Today', 'chairit' ),
			esc_html__( 'Staff', 'chairit' ),
			esc_html__( 'Status', 'chairit' )
		);
		echo '</tr></thead><tbody>';

		if ( empty( $locations ) ) {
			printf( '<tr class="no-items"><td colspan="6">%s</td></tr>', esc_html__( 'No locations yet.', 'chairit' ) );
		}

		foreach ( $locations as $location ) {
			$photo = Chairit_Locations::photo_url( $location );
			printf(
				'<tr data-id="%1$d" class="%2$s"><td class="column-primary"><span class="chairit-staff-name">%4$s<strong>%3$s</strong></span>',
				(int) $location->id,
				(int) $location->active ? 'active' : 'inactive',
				esc_html( $location->name ),
				'' === $photo ? '<span class="chairit-photo is-small is-location" aria-hidden="true"><span class="dashicons dashicons-store"></span></span>' : '<span class="chairit-photo is-small is-location" aria-hidden="true"><img src="' . esc_url( $photo ) . '" alt=""></span>'
			);
			$this->render_row_actions(
				$location,
				/* translators: %s: name of the location. */
				sprintf( __( 'Delete location "%s"?', 'chairit' ), $location->name )
			);
			printf(
				'</td><td>%1$s</td><td>%2$s</td><td class="chairit-today">%3$s</td><td>%4$d</td><td>%5$s</td></tr>',
				nl2br( esc_html( $location->address ) ),
				esc_html( $location->phone ),
				wp_kses_post( $this->today_label( $location, $today ) ),
				isset( $counts[ (int) $location->id ] ) ? (int) $counts[ (int) $location->id ] : 0,
				esc_html( $this->status_label( $location ) )
			);
		}//end foreach

		echo '</tbody></table>';
	}

	/**
	 * Openingstijden van vandaag, voor de lijst.
	 *
	 * @param object $location Vestiging.
	 * @param string $today    Datum (Y-m-d).
	 * @return string HTML.
	 */
	private function today_label( $location, $today ) {
		$day = $this->repository->hours()->for_date( $location->id, $today );

		if ( ! $day['configured'] ) {
			return '<em>' . esc_html__( 'Opening hours not set', 'chairit' ) . '</em>';
		}
		$text = empty( $day['ranges'] ) ? esc_html__( 'Closed', 'chairit' ) : esc_html( Chairit_Opening_Hours::format_ranges( $day['ranges'] ) );
		if ( $day['exception'] && '' !== $day['exception']->note ) {
			$text .= '<br><span class="description">' . esc_html( $day['exception']->note ) . '</span>';
		}
		return $text;
	}

	/**
	 * Toont de formuliervelden.
	 *
	 * @param array $values Waarden.
	 */
	protected function render_fields( array $values ) {
		printf(
			'<tr><th scope="row"><label for="chairit-name">%1$s</label></th><td><input type="text" name="name" id="chairit-name" class="regular-text" value="%2$s" required maxlength="191"></td></tr>',
			esc_html__( 'Name', 'chairit' ),
			esc_attr( $values['name'] )
		);
		printf(
			'<tr><th scope="row"><label for="chairit-address">%1$s</label></th><td><textarea name="address" id="chairit-address" class="regular-text" rows="3">%2$s</textarea></td></tr>',
			esc_html__( 'Address', 'chairit' ),
			esc_textarea( $values['address'] )
		);
		printf(
			'<tr><th scope="row"><label for="chairit-phone">%1$s</label></th><td><input type="tel" name="phone" id="chairit-phone" class="regular-text" value="%2$s" maxlength="50"></td></tr>',
			esc_html__( 'Phone', 'chairit' ),
			esc_attr( $values['phone'] )
		);

		$this->render_photo_row(
			(int) $values['photo_id'],
			'<span class="dashicons dashicons-store"></span>',
			'#6b7280',
			__( 'Optional. A photo of the salon or its entrance, shown in the Locations block. A landscape photo works best.', 'chairit' ),
			' is-location'
		);

		$this->render_active_field( $values, __( 'Clients can book at this location.', 'chairit' ) );
		$this->render_sort_order_field( $values );
	}

	/**
	 * Openingstijden en uitzonderingen als secties over de volle breedte.
	 *
	 * @param array $values Waarden.
	 */
	protected function render_sections( array $values ) {
		Chairit_Admin_Hours_Fields::render_week_section( $values['opening_hours'], ! isset( $values['hours_configured'] ) || $values['hours_configured'] );
		Chairit_Admin_Hours_Fields::render_exceptions_section( $values['exceptions'] );
	}
}
