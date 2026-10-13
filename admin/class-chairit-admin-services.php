<?php
/**
 * Beheerpagina Behandelingen.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prijslijst in het beheer: behandelingen per categorie, filter op doelgroep.
 */
class Chairit_Admin_Services extends Chairit_Admin_Crud_Page {

	/**
	 * Behandelaren, voor de keuze wie een behandeling uitvoert.
	 *
	 * @var Chairit_Staff
	 */
	private $staff;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Services $services Behandelingen.
	 * @param Chairit_Staff    $staff    Behandelaren.
	 * @param string           $slug     Slug van de beheerpagina.
	 */
	public function __construct( Chairit_Services $services, Chairit_Staff $staff, $slug ) {
		parent::__construct( $services, $slug );
		$this->staff = $staff;
	}

	/**
	 * Paginatitel.
	 *
	 * @return string
	 */
	protected function title() {
		return __( 'Treatments', 'chairit' );
	}

	/**
	 * Titel van het formulier.
	 *
	 * @param bool $is_new Nieuw item.
	 * @return string
	 */
	protected function form_title( $is_new ) {
		return $is_new ? __( 'Add treatment', 'chairit' ) : __( 'Edit treatment', 'chairit' );
	}

	/**
	 * Tekst van de knop "toevoegen".
	 *
	 * @return string
	 */
	protected function add_new_label() {
		return __( 'Add treatment', 'chairit' );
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

		$data = array(
			'name'               => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'category_id'        => isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0,
			'new_category'       => isset( $_POST['new_category'] ) ? sanitize_text_field( wp_unslash( $_POST['new_category'] ) ) : '',
			'audience'           => isset( $_POST['audience'] ) ? sanitize_key( wp_unslash( $_POST['audience'] ) ) : 'all',
			'description'        => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
			'duration'           => isset( $_POST['duration'] ) ? absint( $_POST['duration'] ) : 0,
			'processing_start'   => isset( $_POST['processing_start'] ) ? absint( $_POST['processing_start'] ) : 0,
			'processing_minutes' => isset( $_POST['processing_minutes'] ) ? absint( $_POST['processing_minutes'] ) : 0,
			'price'              => isset( $_POST['price'] ) ? sanitize_text_field( wp_unslash( $_POST['price'] ) ) : '',
			'price_type'         => isset( $_POST['price_type'] ) ? sanitize_key( wp_unslash( $_POST['price_type'] ) ) : 'fixed',
			'active'             => isset( $_POST['active'] ) ? 1 : 0,
			'sort_order'         => isset( $_POST['sort_order'] ) ? intval( wp_unslash( $_POST['sort_order'] ) ) : 0,
		);
		// Het veld "wie voert dit uit" staat altijd in het formulier; niets aangevinkt = niemand.
		if ( isset( $_POST['staff_ids_present'] ) ) {
			$data['staff_ids'] = isset( $_POST['staff_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['staff_ids'] ) ) : array();
		}
		return $data;
	}

	/**
	 * Standaardwaarden: iedereen voert een nieuwe behandeling uit.
	 *
	 * @return array
	 */
	protected function defaults() {
		return array(
			'name'               => '',
			'category_id'        => 0,
			'new_category'       => '',
			'audience'           => $this->current_audience() ? $this->current_audience() : 'all',
			'description'        => '',
			'duration'           => 30,
			'processing_start'   => 0,
			'processing_minutes' => 0,
			'price'              => '',
			'price_type'         => 'fixed',
			'staff_ids'          => array_map( 'intval', wp_list_pluck( $this->staff->all( true ), 'id' ) ),
			'active'             => 1,
			'sort_order'         => 0,
		);
	}

	/**
	 * Formulierwaarden voor een bestaande behandeling.
	 *
	 * @param object $item Rij.
	 * @return array
	 */
	protected function values_for_item( $item ) {
		return array(
			'name'               => $item->name,
			'category_id'        => (int) $item->category_id,
			'new_category'       => '',
			'audience'           => $item->audience,
			'description'        => $item->description,
			'duration'           => (int) $item->duration,
			'processing_start'   => (int) $item->processing_start,
			'processing_minutes' => (int) $item->processing_minutes,
			'price'              => null === $item->price ? '' : self::price_input( (float) $item->price ),
			'price_type'         => $item->price_type,
			'staff_ids'          => $this->repository->staff_ids( $item->id ),
			'active'             => (int) $item->active,
			'sort_order'         => (int) $item->sort_order,
		);
	}

	/**
	 * Bedrag voor het invoerveld: "35" of "42.50".
	 *
	 * @param float $price Bedrag.
	 * @return string
	 */
	private static function price_input( $price ) {
		return abs( $price - round( $price ) ) < 0.005 ? (string) (int) round( $price ) : number_format( $price, 2, '.', '' );
	}

	/**
	 * Gekozen doelgroepfilter in de lijst.
	 *
	 * @return string '' of een doelgroep.
	 */
	private function current_audience() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Alleen een filter.
		$audience = isset( $_GET['audience'] ) ? sanitize_key( wp_unslash( $_GET['audience'] ) ) : '';
		return in_array( $audience, Chairit_Services::AUDIENCES, true ) ? $audience : '';
	}

	/**
	 * Toont de prijslijst: filtertabs, dan per categorie een blok rijen.
	 */
	protected function render_table() {
		$audience = $this->current_audience();
		$counts   = $this->repository->audience_counts();
		$labels   = Chairit_Services::audience_labels();

		echo '<nav class="chairit-filter-tabs" aria-label="' . esc_attr__( 'Filter by audience', 'chairit' ) . '">';
		printf(
			'<a href="%1$s" class="%2$s"%3$s>%4$s <span class="chairit-count">%5$d</span></a>',
			esc_url( $this->url() ),
			'' === $audience ? 'is-current' : '',
			'' === $audience ? ' aria-current="page"' : '',
			esc_html__( 'All', 'chairit' ),
			(int) array_sum( $counts )
		);
		foreach ( $labels as $key => $label ) {
			printf(
				'<a href="%1$s" class="%2$s"%3$s>%4$s <span class="chairit-count">%5$d</span></a>',
				esc_url( $this->url( array( 'audience' => $key ) ) ),
				$key === $audience ? 'is-current' : '',
				$key === $audience ? ' aria-current="page"' : '',
				esc_html( $label ),
				(int) $counts[ $key ]
			);
		}
		echo '</nav>';

		$groups    = Chairit_Services::group_by_category( $this->repository->listing( array( 'audience' => $audience ) ) );
		$staff_map = $this->repository->staff_map();

		echo '<div class="chairit-panel"><table class="chairit-grid chairit-services-table"><thead><tr>';
		printf(
			'<th scope="col">%1$s</th><th scope="col" class="column-audience">%2$s</th><th scope="col" class="column-duration">%3$s</th><th scope="col" class="column-price">%4$s</th><th scope="col" class="column-staff">%5$s</th>',
			esc_html__( 'Treatment', 'chairit' ),
			esc_html__( 'For', 'chairit' ),
			esc_html__( 'Duration', 'chairit' ),
			esc_html__( 'Price', 'chairit' ),
			esc_html__( 'Staff', 'chairit' )
		);
		echo '</tr></thead>';

		if ( empty( $groups ) ) {
			printf(
				'<tbody><tr class="chairit-empty"><td colspan="5"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span><strong>%1$s</strong><br>%2$s <a href="%3$s">%4$s</a></td></tr></tbody>',
				esc_html__( 'No treatments yet', 'chairit' ),
				esc_html__( 'Build your price list: add treatments with a duration and a price.', 'chairit' ),
				esc_url( $this->url( array( 'view' => 'new' ) ) ),
				esc_html__( 'Add your first treatment', 'chairit' )
			);
		}

		foreach ( $groups as $group ) {
			echo '<tbody class="chairit-category-group">';
			printf( '<tr class="chairit-category-row"><th scope="rowgroup" colspan="5">%s</th></tr>', esc_html( $group['name'] ) );

			foreach ( $group['services'] as $service ) {
				printf(
					'<tr data-id="%1$d" class="%2$s"><td class="column-primary"><strong>%3$s</strong>%4$s',
					(int) $service->id,
					(int) $service->active ? 'active' : 'inactive',
					esc_html( $service->name ),
					'' === $service->description ? '' : '<span class="chairit-muted chairit-truncate">' . esc_html( $service->description ) . '</span>'
				);
				$this->render_row_actions(
					$service,
					/* translators: %s: name of the treatment. */
					sprintf( __( 'Delete treatment "%s"?', 'chairit' ), $service->name )
				);
				printf(
					'</td><td class="column-audience"><span class="chairit-badge is-%1$s">%2$s</span></td><td class="column-duration">%3$s</td><td class="column-price">%4$s</td><td class="column-staff">%5$s</td></tr>',
					esc_attr( $service->audience ),
					esc_html( $labels[ $service->audience ] ),
					esc_html( Chairit_Format::duration( $service->duration ) ) . ( (int) $service->processing_minutes ? '<br><span class="description">' . esc_html(
						/* translators: %s: duration, for example "35 min". */
						sprintf( __( 'incl. %s processing time', 'chairit' ), Chairit_Format::duration( $service->processing_minutes ) )
					) . '</span>' : '' ),
					esc_html( Chairit_Format::price( $service->price, $service->price_type ) ),
					self::avatars( isset( $staff_map[ (int) $service->id ] ) ? $staff_map[ (int) $service->id ] : array() ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Opgebouwd met esc_*.
				);
			}//end foreach
			echo '</tbody>';
		}//end foreach

		echo '</table></div>';
	}

	/**
	 * Rondjes met initialen van behandelaren (max. 5, daarna "+n").
	 *
	 * @param object[] $members Behandelaren (id, name, color).
	 * @return string HTML.
	 */
	private static function avatars( array $members ) {
		if ( empty( $members ) ) {
			return '<span class="chairit-muted">' . esc_html__( 'Nobody yet', 'chairit' ) . '</span>';
		}

		$html = '<span class="chairit-avatars">';
		foreach ( array_slice( $members, 0, 5 ) as $member ) {
			$html .= sprintf(
				'<span class="chairit-avatar" style="--chairit-avatar:%1$s" title="%2$s">%3$s</span>',
				esc_attr( $member->color ),
				esc_attr( $member->name ),
				esc_html( self::initials( $member->name ) )
			);
		}
		if ( count( $members ) > 5 ) {
			$html .= sprintf( '<span class="chairit-avatar is-more">+%d</span>', count( $members ) - 5 );
		}
		return $html . '</span>';
	}

	/**
	 * Initialen van een naam ("Sanne de Vries" → "SV").
	 *
	 * @param string $name Naam.
	 * @return string
	 */
	private static function initials( $name ) {
		$words = preg_split( '/\s+/', trim( $name ) );
		$first = mb_substr( $words[0], 0, 1 );
		$last  = count( $words ) > 1 ? mb_substr( end( $words ), 0, 1 ) : '';
		return mb_strtoupper( $first . $last );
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
			esc_attr__( 'For example: Haircut, Manicure or Lash lift', 'chairit' )
		);

		// Doelgroep als gesegmenteerde knoppen.
		echo '<tr><th scope="row">' . esc_html__( 'For', 'chairit' ) . '</th><td><fieldset class="chairit-segmented">';
		printf( '<legend class="screen-reader-text">%s</legend>', esc_html__( 'For', 'chairit' ) );
		foreach ( Chairit_Services::audience_labels() as $key => $label ) {
			printf(
				'<label><input type="radio" name="audience" value="%1$s" %2$s><span>%3$s</span></label>',
				esc_attr( $key ),
				checked( $values['audience'], $key, false ),
				esc_html( $label )
			);
		}
		printf( '</fieldset><p class="description">%s</p></td></tr>', esc_html__( '"Everyone" appears in every part of the price list.', 'chairit' ) );

		$this->render_category_field( $values );

		printf(
			'<tr><th scope="row"><label for="chairit-description">%1$s</label></th><td><textarea name="description" id="chairit-description" class="large-text" rows="2" placeholder="%3$s">%2$s</textarea></td></tr>',
			esc_html__( 'Description', 'chairit' ),
			esc_textarea( $values['description'] ),
			esc_attr__( 'Including advice and aftercare tips.', 'chairit' )
		);

		// Duur met snelknoppen.
		echo '<tr><th scope="row"><label for="chairit-duration">' . esc_html__( 'Duration', 'chairit' ) . '</label></th><td><div class="chairit-duration">';
		printf(
			'<span class="chairit-affix"><input type="number" name="duration" id="chairit-duration" min="%1$d" max="%2$d" step="5" value="%3$d" required><span class="chairit-affix__text">%4$s</span></span>',
			(int) Chairit_Services::MIN_DURATION,
			(int) Chairit_Services::MAX_DURATION,
			(int) $values['duration'],
			esc_html__( 'min', 'chairit' )
		);
		echo '<span class="chairit-chips" role="group" aria-label="' . esc_attr__( 'Quick choice', 'chairit' ) . '">';
		foreach ( array( 15, 30, 45, 60, 90, 120 ) as $minutes ) {
			printf( '<button type="button" class="chairit-chip" data-chairit-duration="%1$d">%2$s</button>', (int) $minutes, esc_html( Chairit_Format::duration( $minutes ) ) );
		}
		echo '</span></div></td></tr>';

		// Inwerktijd: de behandelaar is dan vrij voor een andere klant.
		$number = static function ( $name, $value ) {
			return sprintf(
				'<span class="chairit-affix"><input type="number" name="%1$s" id="chairit-%1$s" min="0" max="%2$d" step="5" value="%3$d"><span class="chairit-affix__text">%4$s</span></span>',
				esc_attr( $name ),
				(int) Chairit_Services::MAX_DURATION,
				(int) $value,
				esc_html__( 'min', 'chairit' )
			);
		};
		printf(
			'<tr><th scope="row"><label for="chairit-processing_minutes">%1$s</label></th><td><div class="chairit-processing">%2$s</div><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Processing time', 'chairit' ),
			sprintf(
				/* translators: 1: input for the minutes of processing time, 2: input for the minutes after the start. */
				esc_html__( '%1$s processing time, starting %2$s after the start', 'chairit' ),
				$number( 'processing_minutes', $values['processing_minutes'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Opgebouwd met esc_*.
				$number( 'processing_start', $values['processing_start'] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Opgebouwd met esc_*.
			),
			esc_html__( 'For example while colour or a lash lift develops: the staff member is free for another client in the meantime, and the time can be booked online. 0 = no processing time.', 'chairit' )
		);

		// Prijs met valutasymbool en prijssoort.
		$symbols = Chairit_Format::currencies();
		echo '<tr><th scope="row"><label for="chairit-price">' . esc_html__( 'Price', 'chairit' ) . '</label></th><td><div class="chairit-price">';
		printf(
			'<span class="chairit-affix is-prefix"><span class="chairit-affix__text">%1$s</span><input type="text" name="price" id="chairit-price" inputmode="decimal" value="%2$s" placeholder="35" autocomplete="off"></span>',
			esc_html( $symbols[ Chairit_Format::currency() ] ),
			esc_attr( $values['price'] )
		);
		echo '<select name="price_type" id="chairit-price-type" aria-label="' . esc_attr__( 'Price type', 'chairit' ) . '">';
		foreach ( Chairit_Services::price_type_labels() as $key => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $key ), selected( $values['price_type'], $key, false ), esc_html( $label ) );
		}
		printf( '</select></div><p class="description">%s</p></td></tr>', esc_html__( '"From" shows e.g. "from € 35", for treatments where the price can vary.', 'chairit' ) );

		$this->render_active_field( $values, __( 'Show in the price list and allow bookings.', 'chairit' ) );
		$this->render_sort_order_field( $values );
	}

	/**
	 * Veld: categorie kiezen of een nieuwe maken.
	 *
	 * @param array $values Waarden.
	 */
	private function render_category_field( array $values ) {
		$categories = $this->repository->categories()->all();
		$is_new     = '' !== $values['new_category'] || empty( $categories );

		echo '<tr><th scope="row"><label for="chairit-category">' . esc_html__( 'Category', 'chairit' ) . '</label></th><td><div class="chairit-category' . ( $is_new ? ' is-new' : '' ) . '">';
		echo '<select name="category_id" id="chairit-category">';
		printf( '<option value="0">%s</option>', esc_html__( '— No category —', 'chairit' ) );
		foreach ( $categories as $category ) {
			printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $category->id, selected( (int) $values['category_id'], (int) $category->id, false ), esc_html( $category->name ) );
		}
		echo '</select>';
		printf(
			'<button type="button" class="button-link chairit-new-category-toggle">%1$s</button><input type="text" name="new_category" class="chairit-new-category" value="%2$s" placeholder="%3$s" aria-label="%4$s" maxlength="191">',
			esc_html__( '+ New category', 'chairit' ),
			esc_attr( $values['new_category'] ),
			esc_attr__( 'For example: Colour, Nails or Massage', 'chairit' ),
			esc_attr__( 'New category', 'chairit' )
		);
		echo '</div></td></tr>';
	}

	/**
	 * Sectie: wie voert deze behandeling uit.
	 *
	 * @param array $values Waarden.
	 */
	protected function render_sections( array $values ) {
		$staff    = $this->staff->all();
		$selected = array_map( 'intval', (array) $values['staff_ids'] );

		echo '<section class="chairit-section"><div class="chairit-section__header">';
		printf( '<h2>%1$s</h2><p>%2$s</p></div>', esc_html__( 'Who performs this treatment?', 'chairit' ), esc_html__( 'Clients can only book this treatment with the selected staff members.', 'chairit' ) );

		echo '<div class="chairit-panel"><input type="hidden" name="staff_ids_present" value="1">';
		if ( empty( $staff ) ) {
			printf(
				'<p class="chairit-panel__empty">%1$s <a href="%2$s">%3$s</a></p>',
				esc_html__( 'There are no staff members yet.', 'chairit' ),
				esc_url( admin_url( 'admin.php?page=' . Chairit_Admin::MENU_SLUG . '&view=new' ) ),
				esc_html__( 'Add a staff member', 'chairit' )
			);
		} else {
			echo '<div class="chairit-staff-picker">';
			foreach ( $staff as $member ) {
				printf(
					'<label class="chairit-staff-option%1$s"><input type="checkbox" name="staff_ids[]" value="%2$d" %3$s><span class="chairit-avatar" style="--chairit-avatar:%4$s" aria-hidden="true">%5$s</span><span class="chairit-staff-option__name">%6$s</span>%7$s</label>',
					(int) $member->active ? '' : ' is-inactive',
					(int) $member->id,
					checked( in_array( (int) $member->id, $selected, true ), true, false ),
					esc_attr( $member->color ),
					esc_html( self::initials( $member->name ) ),
					esc_html( $member->name ),
					(int) $member->active ? '' : ' <span class="chairit-muted">(' . esc_html__( 'inactive', 'chairit' ) . ')</span>'
				);
			}
			echo '</div>';
			printf(
				'<div class="chairit-panel__footer"><button type="button" class="chairit-ghost-button" data-chairit-check="all">%1$s</button><button type="button" class="chairit-ghost-button" data-chairit-check="none">%2$s</button></div>',
				esc_html__( 'Select all', 'chairit' ),
				esc_html__( 'Select none', 'chairit' )
			);
		}//end if
		echo '</div></section>';
	}
}
