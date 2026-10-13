<?php
/**
 * Basis voor beheerpagina's met een lijst en een formulier.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lijst + toevoegen/wijzigen + (de)activeren + verwijderen voor één repository.
 *
 * Acties worden afgehandeld in handle() (hook load-{pagina}), vóór er iets op het scherm staat,
 * zodat na opslaan kan worden doorgestuurd. Bij een fout blijft het formulier met de invoer staan.
 */
abstract class Chairit_Admin_Crud_Page {

	/**
	 * Opslag.
	 *
	 * @var Chairit_Repository
	 */
	protected $repository;

	/**
	 * Slug van de beheerpagina.
	 *
	 * @var string
	 */
	protected $slug;

	/**
	 * Huidige weergave: list, new of edit.
	 *
	 * @var string
	 */
	protected $view = 'list';

	/**
	 * Id van het item in het formulier.
	 *
	 * @var int
	 */
	protected $item_id = 0;

	/**
	 * Fout bij opslaan.
	 *
	 * @var WP_Error|null
	 */
	protected $error = null;

	/**
	 * Ingevoerde waarden na een mislukte opslag.
	 *
	 * @var array|null
	 */
	protected $submitted = null;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Repository $repository Opslag.
	 * @param string             $slug       Slug van de beheerpagina.
	 */
	public function __construct( Chairit_Repository $repository, $slug ) {
		$this->repository = $repository;
		$this->slug       = $slug;
	}

	/**
	 * Paginatitel.
	 *
	 * @return string
	 */
	abstract protected function title();

	/**
	 * Titel van het formulier.
	 *
	 * @param bool $is_new Nieuw item.
	 * @return string
	 */
	abstract protected function form_title( $is_new );

	/**
	 * Tekst van de knop "toevoegen".
	 *
	 * @return string
	 */
	abstract protected function add_new_label();

	/**
	 * Formuliergegevens uit het verzoek (nonce is al gecontroleerd).
	 *
	 * @return array
	 */
	abstract protected function data_from_request();

	/**
	 * Standaardwaarden voor een nieuw item.
	 *
	 * @return array
	 */
	abstract protected function defaults();

	/**
	 * Formulierwaarden voor een bestaand item.
	 *
	 * @param object $item Rij uit de database.
	 * @return array
	 */
	abstract protected function values_for_item( $item );

	/**
	 * Toont de tabel met items.
	 */
	abstract protected function render_table();

	/**
	 * Toont de formuliervelden (rijen van een form-table).
	 *
	 * @param array $values Waarden.
	 */
	abstract protected function render_fields( array $values );

	/**
	 * URL van deze beheerpagina.
	 *
	 * @param array $args Extra query-argumenten.
	 * @return string
	 */
	public function url( array $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . $this->slug ) );
	}

	/**
	 * URL voor een actie op een item, met nonce.
	 *
	 * @param string $action activate, deactivate of delete.
	 * @param int    $id     Id.
	 * @return string
	 */
	public function action_url( $action, $id ) {
		return wp_nonce_url(
			$this->url(
				array(
					'chairit_action' => $action,
					'id'             => $id,
				)
			),
			$this->nonce_action( $action, $id )
		);
	}

	/**
	 * Nonce-actie voor een actie op een item.
	 *
	 * @param string $action Actie.
	 * @param int    $id     Id.
	 * @return string
	 */
	protected function nonce_action( $action, $id ) {
		return $this->slug . '-' . $action . '-' . (int) $id;
	}

	/**
	 * Verwerkt acties; draait vóór de pagina wordt getoond.
	 */
	public function handle() {
		// phpcs:disable WordPress.Security.NonceVerification -- Alleen routering; acties controleren hieronder de nonce.
		$view          = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$action        = isset( $_REQUEST['chairit_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['chairit_action'] ) ) : '';
		$this->item_id = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;
		// phpcs:enable

		if ( 'edit' === $view && $this->item_id && $this->repository->get( $this->item_id ) ) {
			$this->view = 'edit';
		} elseif ( 'new' === $view ) {
			$this->view    = 'new';
			$this->item_id = 0;
		}

		if ( '' === $action ) {
			return;
		}

		if ( ! current_user_can( Chairit_Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'chairit' ), 403 );
		}
		check_admin_referer( $this->nonce_action( $action, $this->item_id ) );

		switch ( $action ) {
			case 'save':
				$this->save();
				break;

			case 'activate':
			case 'deactivate':
				$this->finish( $this->repository->set_active( $this->item_id, 'activate' === $action ), 'activate' === $action ? __( 'Activated.', 'chairit' ) : __( 'Deactivated.', 'chairit' ) );
				break;

			case 'delete':
				$this->finish( $this->repository->delete( $this->item_id ), __( 'Deleted.', 'chairit' ) );
				break;
		}
	}

	/**
	 * Slaat het formulier op. Bij een fout blijft het formulier met de invoer staan.
	 */
	private function save() {
		$data   = $this->data_from_request();
		$result = $this->item_id ? $this->repository->update( $this->item_id, $data ) : $this->repository->create( $data );

		if ( is_wp_error( $result ) ) {
			$this->error     = $result;
			$this->submitted = $data;
			$this->view      = $this->item_id ? 'edit' : 'new';
			return;
		}

		$this->finish( true, __( 'Saved.', 'chairit' ) );
	}

	/**
	 * Toont een melding na de doorverwijzing en stuurt terug naar de lijst.
	 *
	 * @param true|WP_Error $result  Resultaat.
	 * @param string        $success Melding bij succes.
	 */
	private function finish( $result, $success ) {
		if ( is_wp_error( $result ) ) {
			$this->flash( 'error', $result->get_error_message() );
		} else {
			$this->flash( 'success', $success );
		}
		$this->redirect( $this->url() );
	}

	/**
	 * Stuurt door en stopt.
	 *
	 * @param string $url Adres.
	 */
	protected function redirect( $url ) {
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Bewaart een melding voor de volgende pagina.
	 *
	 * @param string $type success of error.
	 * @param string $text Tekst.
	 */
	protected function flash( $type, $text ) {
		set_transient(
			$this->flash_key(),
			array(
				'type' => 'error' === $type ? 'error' : 'success',
				'text' => $text,
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Sleutel voor de melding van de huidige gebruiker.
	 *
	 * @return string
	 */
	private function flash_key() {
		return 'chairit_notice_' . get_current_user_id();
	}

	/**
	 * Toont en wist de bewaarde melding.
	 */
	private function render_flash() {
		$notice = get_transient( $this->flash_key() );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( $this->flash_key() );
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $notice['type'] ),
			esc_html( $notice['text'] )
		);
	}

	/**
	 * Toont de pagina.
	 */
	public function render() {
		if ( ! current_user_can( Chairit_Admin::CAPABILITY ) ) {
			return;
		}

		echo '<div class="wrap chairit-admin">';
		if ( 'list' === $this->view ) {
			$this->render_list();
		} else {
			$this->render_form();
		}
		echo '</div>';
	}

	/**
	 * Toont de lijst.
	 */
	private function render_list() {
		printf( '<h1 class="wp-heading-inline">%s</h1>', esc_html( $this->title() ) );
		printf( ' <a href="%1$s" class="page-title-action">%2$s</a>', esc_url( $this->url( array( 'view' => 'new' ) ) ), esc_html( $this->add_new_label() ) );
		echo '<hr class="wp-header-end">';
		$this->render_flash();
		$this->render_table();
	}

	/**
	 * Toont het formulier.
	 */
	private function render_form() {
		$is_new = 'new' === $this->view;

		if ( null !== $this->submitted ) {
			$values = array_merge( $this->defaults(), $this->submitted );
		} elseif ( $is_new ) {
			$values = $this->defaults();
		} else {
			$values = $this->values_for_item( $this->repository->get( $this->item_id ) );
		}

		$form_args = $is_new ? array( 'view' => 'new' ) : array(
			'view' => 'edit',
			'id'   => $this->item_id,
		);

		printf( '<h1>%s</h1>', esc_html( $this->form_title( $is_new ) ) );

		if ( $this->error ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $this->error->get_error_message() ) );
		}

		printf( '<form method="post" action="%s" class="chairit-form">', esc_url( $this->url( $form_args ) ) );
		wp_nonce_field( $this->nonce_action( 'save', $this->item_id ) );
		echo '<input type="hidden" name="chairit_action" value="save">';
		printf( '<input type="hidden" name="id" value="%d">', (int) $this->item_id );

		echo '<table class="form-table" role="presentation"><tbody>';
		$this->render_fields( $values );
		echo '</tbody></table>';
		$this->render_sections( $values );

		echo '<p class="submit">';
		submit_button( $is_new ? $this->add_new_label() : __( 'Save changes', 'chairit' ), 'primary', 'submit', false );
		printf( ' <a href="%1$s" class="button">%2$s</a>', esc_url( $this->url() ), esc_html__( 'Cancel', 'chairit' ) );
		echo '</p></form>';
	}

	/**
	 * Extra secties over de volle breedte, onder de gewone velden.
	 *
	 * @param array $values Waarden.
	 */
	protected function render_sections( array $values ) {} // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Voor subklassen.

	/**
	 * Acties onder de naam in een tabelrij.
	 *
	 * @param object $item          Rij.
	 * @param string $confirm_text  Bevestigingsvraag bij verwijderen.
	 */
	protected function render_row_actions( $item, $confirm_text ) {
		$actions   = array();
		$actions[] = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url(
				$this->url(
					array(
						'view' => 'edit',
						'id'   => $item->id,
					)
				)
			),
			esc_html__( 'Edit', 'chairit' )
		);

		if ( (int) $item->active ) {
			$actions[] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( $this->action_url( 'deactivate', $item->id ) ), esc_html__( 'Deactivate', 'chairit' ) );
		} else {
			$actions[] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( $this->action_url( 'activate', $item->id ) ), esc_html__( 'Activate', 'chairit' ) );
		}

		$actions[] = sprintf(
			'<a href="%1$s" class="submitdelete" data-chairit-confirm="%2$s">%3$s</a>',
			esc_url( $this->action_url( 'delete', $item->id ) ),
			esc_attr( $confirm_text ),
			esc_html__( 'Delete', 'chairit' )
		);

		echo '<div class="row-actions visible">' . implode( ' | ', $actions ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Onderdelen zijn hierboven ge-escaped.
	}

	/**
	 * Tekst voor de status.
	 *
	 * @param object $item Rij.
	 * @return string
	 */
	protected function status_label( $item ) {
		return (int) $item->active ? __( 'Active', 'chairit' ) : __( 'Inactive', 'chairit' );
	}

	/**
	 * Veld: actief.
	 *
	 * @param array  $values Waarden.
	 * @param string $help   Uitleg.
	 */
	protected function render_active_field( array $values, $help ) {
		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="active" id="chairit-active" value="1" %2$s> %3$s</label></td></tr>',
			esc_html__( 'Active', 'chairit' ),
			checked( ! empty( $values['active'] ), true, false ),
			esc_html( $help )
		);
	}

	/**
	 * Veld: foto uit de mediabibliotheek, met voorbeeld (zonder foto de tijdelijke inhoud).
	 *
	 * @param int    $photo_id    Bijlage-id (0 = geen).
	 * @param string $placeholder HTML zonder foto (al ge-escaped), bijv. initialen of een icoon.
	 * @param string $color       Kleur van de tijdelijke inhoud.
	 * @param string $help        Uitleg onder het veld.
	 * @param string $modifier    Extra class, bijv. ' is-location' (rechthoekig).
	 */
	protected function render_photo_row( $photo_id, $placeholder, $color, $help, $modifier = '' ) {
		$url = $photo_id ? (string) wp_get_attachment_image_url( $photo_id, 'thumbnail' ) : '';

		printf(
			'<tr><th scope="row">%1$s</th><td><div class="chairit-photo-field" data-chairit-photo data-title="%2$s" data-button="%3$s">' .
			'<input type="hidden" name="photo_id" value="%4$d">' .
			'<span class="chairit-photo%14$s" style="--chairit-avatar:%5$s"><img src="%6$s" alt=""%7$s><span class="chairit-photo__initials"%8$s>%9$s</span></span>' .
			'<span class="chairit-photo-field__actions"><button type="button" class="button" data-chairit-photo-choose>%10$s</button> ' .
			'<button type="button" class="button-link chairit-photo-field__remove" data-chairit-photo-remove%11$s>%12$s</button></span>' .
			'</div><p class="description">%13$s</p></td></tr>',
			esc_html__( 'Photo', 'chairit' ),
			esc_attr__( 'Choose a photo', 'chairit' ),
			esc_attr__( 'Use this photo', 'chairit' ),
			'' !== $url ? (int) $photo_id : 0,
			esc_attr( $color ),
			esc_url( $url ),
			'' !== $url ? '' : ' hidden',
			'' !== $url ? ' hidden' : '',
			$placeholder, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Door de aanroeper ge-escaped.
			esc_html__( 'Choose photo', 'chairit' ),
			'' !== $url ? '' : ' hidden',
			esc_html__( 'Remove photo', 'chairit' ),
			esc_html( $help ),
			esc_attr( $modifier )
		);
	}

	/**
	 * Veld: volgorde.
	 *
	 * @param array $values Waarden.
	 */
	protected function render_sort_order_field( array $values ) {
		printf(
			'<tr><th scope="row"><label for="chairit-sort-order">%1$s</label></th><td><input type="number" name="sort_order" id="chairit-sort-order" class="small-text" value="%2$d"><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Order', 'chairit' ),
			(int) $values['sort_order'],
			esc_html__( 'Lower numbers are shown first.', 'chairit' )
		);
	}
}
