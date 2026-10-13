<?php
/**
 * Beheerpagina Categorieën (van behandelingen).
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lijst en formulier voor categorieën; de volgorde bepaalt de volgorde in de prijslijst.
 */
class Chairit_Admin_Service_Categories extends Chairit_Admin_Crud_Page {

	/**
	 * Paginatitel.
	 *
	 * @return string
	 */
	protected function title() {
		return __( 'Categories', 'chairit' );
	}

	/**
	 * Titel van het formulier.
	 *
	 * @param bool $is_new Nieuw item.
	 * @return string
	 */
	protected function form_title( $is_new ) {
		return $is_new ? __( 'Add category', 'chairit' ) : __( 'Edit category', 'chairit' );
	}

	/**
	 * Tekst van de knop "toevoegen".
	 *
	 * @return string
	 */
	protected function add_new_label() {
		return __( 'Add category', 'chairit' );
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
			'name'        => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'description' => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
			'active'      => isset( $_POST['active'] ) ? 1 : 0,
			'sort_order'  => isset( $_POST['sort_order'] ) ? intval( wp_unslash( $_POST['sort_order'] ) ) : 0,
		);
	}

	/**
	 * Standaardwaarden.
	 *
	 * @return array
	 */
	protected function defaults() {
		return array(
			'name'        => '',
			'description' => '',
			'active'      => 1,
			'sort_order'  => 0,
		);
	}

	/**
	 * Formulierwaarden voor een bestaande categorie.
	 *
	 * @param object $item Rij.
	 * @return array
	 */
	protected function values_for_item( $item ) {
		return array(
			'name'        => $item->name,
			'description' => $item->description,
			'active'      => (int) $item->active,
			'sort_order'  => (int) $item->sort_order,
		);
	}

	/**
	 * Toont de tabel.
	 */
	protected function render_table() {
		$categories = $this->repository->all();
		$counts     = $this->repository->service_counts();

		printf( '<p class="chairit-intro">%s</p>', esc_html__( 'Categories are the headings of your price list, in this order.', 'chairit' ) );

		echo '<div class="chairit-panel"><table class="chairit-grid"><thead><tr>';
		printf(
			'<th scope="col">%1$s</th><th scope="col">%2$s</th><th scope="col" class="column-count">%3$s</th><th scope="col" class="column-order">%4$s</th><th scope="col" class="column-status">%5$s</th>',
			esc_html__( 'Name', 'chairit' ),
			esc_html__( 'Description', 'chairit' ),
			esc_html__( 'Treatments', 'chairit' ),
			esc_html__( 'Order', 'chairit' ),
			esc_html__( 'Status', 'chairit' )
		);
		echo '</tr></thead><tbody>';

		if ( empty( $categories ) ) {
			printf( '<tr class="chairit-empty"><td colspan="5">%s</td></tr>', esc_html__( 'No categories yet. You can also create one while adding a treatment.', 'chairit' ) );
		}

		foreach ( $categories as $category ) {
			printf( '<tr data-id="%1$d" class="%2$s"><td class="column-primary"><strong>%3$s</strong>', (int) $category->id, (int) $category->active ? 'active' : 'inactive', esc_html( $category->name ) );
			$this->render_row_actions(
				$category,
				/* translators: %s: name of the category. */
				sprintf( __( 'Delete category "%s"?', 'chairit' ), $category->name )
			);
			printf(
				'</td><td class="chairit-muted">%1$s</td><td class="column-count">%2$d</td><td class="column-order">%3$d</td><td class="column-status">%4$s</td></tr>',
				esc_html( $category->description ),
				isset( $counts[ (int) $category->id ] ) ? (int) $counts[ (int) $category->id ] : 0,
				(int) $category->sort_order,
				esc_html( $this->status_label( $category ) )
			);
		}

		echo '</tbody></table></div>';
	}

	/**
	 * Toont de formuliervelden.
	 *
	 * @param array $values Waarden.
	 */
	protected function render_fields( array $values ) {
		printf(
			'<tr><th scope="row"><label for="chairit-name">%1$s</label></th><td><input type="text" name="name" id="chairit-name" class="regular-text" value="%2$s" required maxlength="191" placeholder="%3$s"></td></tr>',
			esc_html__( 'Name', 'chairit' ),
			esc_attr( $values['name'] ),
			esc_attr__( 'For example: Colour, Nails or Massage', 'chairit' )
		);
		printf(
			'<tr><th scope="row"><label for="chairit-description">%1$s</label></th><td><textarea name="description" id="chairit-description" class="large-text" rows="2">%2$s</textarea><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Description', 'chairit' ),
			esc_textarea( $values['description'] ),
			esc_html__( 'Optional. Shown under the heading in the price list.', 'chairit' )
		);
		$this->render_active_field( $values, __( 'Show this category in the price list.', 'chairit' ) );
		$this->render_sort_order_field( $values );
	}
}
