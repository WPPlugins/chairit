<?php
/**
 * Beheerpagina Behandelaren.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lijst en formulier voor behandelaren.
 */
class Chairit_Admin_Staff extends Chairit_Admin_Crud_Page {

	/**
	 * Vestigingen, voor de keuzelijst.
	 *
	 * @var Chairit_Locations
	 */
	private $locations;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Staff     $staff     Behandelaren.
	 * @param Chairit_Locations $locations Vestigingen.
	 * @param string            $slug      Slug van de beheerpagina.
	 */
	public function __construct( Chairit_Staff $staff, Chairit_Locations $locations, $slug ) {
		parent::__construct( $staff, $slug );
		$this->locations = $locations;
	}

	/**
	 * Paginatitel.
	 *
	 * @return string
	 */
	protected function title() {
		return __( 'Staff', 'chairit' );
	}

	/**
	 * Titel van het formulier.
	 *
	 * @param bool $is_new Nieuw item.
	 * @return string
	 */
	protected function form_title( $is_new ) {
		return $is_new ? __( 'Add staff member', 'chairit' ) : __( 'Edit staff member', 'chairit' );
	}

	/**
	 * Tekst van de knop "toevoegen".
	 *
	 * @return string
	 */
	protected function add_new_label() {
		return __( 'Add staff member', 'chairit' );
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
			'name'         => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'description'  => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
			'color'        => isset( $_POST['color'] ) ? (string) sanitize_hex_color( wp_unslash( $_POST['color'] ) ) : '',
			'photo_id'     => isset( $_POST['photo_id'] ) ? absint( $_POST['photo_id'] ) : 0,
			'user_id'      => isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0,
			'location_ids' => isset( $_POST['location_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['location_ids'] ) ) : array(),
			'active'       => isset( $_POST['active'] ) ? 1 : 0,
			'sort_order'   => isset( $_POST['sort_order'] ) ? intval( wp_unslash( $_POST['sort_order'] ) ) : 0,
		);
		// Het veld "behandelingen" staat altijd in het formulier; niets aangevinkt = geen behandelingen.
		if ( isset( $_POST['service_ids_present'] ) ) {
			$data['service_ids'] = isset( $_POST['service_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['service_ids'] ) ) : array();
		}
		// Roosters en afwezigheid staan altijd in het formulier.
		if ( isset( $_POST['schedules_present'] ) ) {
			$data['schedules'] = isset( $_POST['schedules'] ) ? map_deep( wp_unslash( (array) $_POST['schedules'] ), 'sanitize_text_field' ) : array();
			$data['breaks']    = isset( $_POST['breaks'] ) ? map_deep( wp_unslash( (array) $_POST['breaks'] ), 'sanitize_text_field' ) : array();
			$data['absences']  = isset( $_POST['absences'] ) ? array_values( map_deep( wp_unslash( (array) $_POST['absences'] ), 'sanitize_text_field' ) ) : array();
		}
		return $data;
	}

	/**
	 * Standaardwaarden; met één vestiging staat die al aangevinkt.
	 *
	 * @return array
	 */
	protected function defaults() {
		$active_locations = $this->locations->all( true );

		return array(
			'name'         => '',
			'description'  => '',
			'color'        => Chairit_Staff::DEFAULT_COLOR,
			'photo_id'     => 0,
			'user_id'      => 0,
			'location_ids' => 1 === count( $active_locations ) ? array( (int) $active_locations[0]->id ) : array(),
			'service_ids'  => array_map( 'intval', wp_list_pluck( $this->repository->services()->all( true ), 'id' ) ),
			'schedules'    => array(),
			'breaks'       => array(),
			'absences'     => array(),
			'active'       => 1,
			'sort_order'   => 0,
		);
	}

	/**
	 * Formulierwaarden voor een bestaande behandelaar.
	 *
	 * @param object $item Rij.
	 * @return array
	 */
	protected function values_for_item( $item ) {
		return array(
			'name'         => $item->name,
			'description'  => $item->description,
			'color'        => $item->color,
			'photo_id'     => (int) $item->photo_id,
			'user_id'      => (int) $item->user_id,
			'location_ids' => $this->repository->location_ids( $item->id ),
			'service_ids'  => $this->repository->services()->ids_for_staff( $item->id ),
			'schedules'    => array_map(
				static function ( $weekly ) {
					return null === $weekly ? null : Chairit_Opening_Hours::weekly_to_form( $weekly );
				},
				$this->repository->schedules()->all_for_staff( $item->id )
			),
			'breaks'       => $this->repository->schedules()->all_breaks_for_staff( $item->id ),
			'absences'     => Chairit_Opening_Hours::exceptions_to_form( $this->repository->schedules()->absences()->get_exceptions( $item->id, wp_date( 'Y-m-d' ) ) ),
			'active'       => (int) $item->active,
			'sort_order'   => (int) $item->sort_order,
		);
	}

	/**
	 * Toont de tabel.
	 */
	protected function render_table() {
		$staff          = $this->repository->all();
		$location_names = array();
		foreach ( $this->locations->all() as $location ) {
			$location_names[ (int) $location->id ] = $location->name;
		}

		echo '<table class="wp-list-table widefat fixed striped chairit-table"><thead><tr>';
		printf(
			'<th scope="col" class="column-primary">%1$s</th><th scope="col">%2$s</th><th scope="col">%5$s</th><th scope="col">%3$s</th><th scope="col">%4$s</th>',
			esc_html__( 'Name', 'chairit' ),
			esc_html__( 'Locations', 'chairit' ),
			esc_html__( 'WordPress user', 'chairit' ),
			esc_html__( 'Status', 'chairit' ),
			esc_html__( 'Treatments', 'chairit' )
		);
		echo '</tr></thead><tbody>';

		if ( empty( $staff ) ) {
			printf( '<tr class="no-items"><td colspan="5">%s</td></tr>', esc_html__( 'No staff members yet.', 'chairit' ) );
		}

		foreach ( $staff as $member ) {
			$user = $member->user_id ? get_userdata( (int) $member->user_id ) : false;

			printf(
				'<tr data-id="%1$d" class="%2$s"><td class="column-primary"><span class="chairit-staff-name">%5$s<span class="chairit-swatch" style="background-color:%3$s"></span><strong>%4$s</strong></span>',
				(int) $member->id,
				(int) $member->active ? 'active' : 'inactive',
				esc_attr( $member->color ),
				esc_html( $member->name ),
				self::photo_html( $member ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- photo_html() escapet zelf.
			);
			$this->render_row_actions(
				$member,
				/* translators: %s: name of the staff member. */
				sprintf( __( 'Delete staff member "%s"?', 'chairit' ), $member->name )
			);
			printf(
				'</td><td>%1$s</td><td>%4$d</td><td>%2$s</td><td>%3$s</td></tr>',
				$this->schedule_summary( $member->id, $location_names ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Opgebouwd met esc_*.
				esc_html( $user ? $user->display_name : '—' ),
				esc_html( $this->status_label( $member ) ),
				count( $this->repository->services()->ids_for_staff( $member->id ) )
			);
		}//end foreach

		echo '</tbody></table>';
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

		$this->render_photo_field( $values );
		$this->render_locations_field( $values );
		$this->render_services_field( $values );

		printf(
			'<tr><th scope="row"><label for="chairit-description">%1$s</label></th><td><textarea name="description" id="chairit-description" class="large-text" rows="3">%2$s</textarea><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Introduction', 'chairit' ),
			esc_textarea( $values['description'] ),
			esc_html__( 'A short, personal story. Clients see it when choosing a staff member and in the Team block.', 'chairit' )
		);

		printf(
			'<tr><th scope="row"><label for="chairit-color">%1$s</label></th><td><input type="color" name="color" id="chairit-color" value="%2$s"><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Color', 'chairit' ),
			esc_attr( $values['color'] ),
			esc_html__( 'Used to recognise this staff member in the schedule.', 'chairit' )
		);

		echo '<tr><th scope="row"><label for="chairit-user">' . esc_html__( 'WordPress user', 'chairit' ) . '</label></th><td>';
		wp_dropdown_users(
			array(
				'name'              => 'user_id',
				'id'                => 'chairit-user',
				'selected'          => (int) $values['user_id'],
				'show_option_none'  => __( '— None —', 'chairit' ),
				'option_none_value' => 0,
			)
		);
		printf( '<p class="description">%s</p>', esc_html__( 'Optional. Link a WordPress user so this staff member can log in to the team agenda. Give the user the role "Salon staff" (or Administrator).', 'chairit' ) );
		$linked = $values['user_id'] ? get_userdata( (int) $values['user_id'] ) : false;
		if ( $linked && ! $linked->has_cap( Chairit_Agenda::CAPABILITY ) ) {
			printf(
				'<p class="chairit-field-warning">%1$s <a href="%2$s">%3$s</a></p>',
				esc_html__( 'This user cannot open the agenda yet.', 'chairit' ),
				esc_url( get_edit_user_link( $linked->ID ) ),
				esc_html__( 'Change the role', 'chairit' )
			);
		}
		echo '</td></tr>';

		$this->render_active_field( $values, __( 'Clients can book this staff member.', 'chairit' ) );
		$this->render_sort_order_field( $values );
	}

	/**
	 * Veld: foto uit de mediabibliotheek (met voorbeeld; zonder foto de initialen).
	 *
	 * @param array $values Waarden.
	 */
	private function render_photo_field( array $values ) {
		$this->render_photo_row(
			(int) $values['photo_id'],
			esc_html( Chairit_Staff::initials( '' !== $values['name'] ? $values['name'] : '?' ) ),
			$values['color'],
			__( 'Optional. A square photo works best. Without a photo, the initials are shown.', 'chairit' )
		);
	}

	/**
	 * Kleine foto (of initialen) voor de lijst.
	 *
	 * @param object $member Behandelaar.
	 * @return string HTML.
	 */
	private static function photo_html( $member ) {
		$url = Chairit_Staff::photo_url( $member );
		if ( '' === $url ) {
			return sprintf( '<span class="chairit-photo is-small" style="--chairit-avatar:%1$s" aria-hidden="true"><span class="chairit-photo__initials">%2$s</span></span>', esc_attr( $member->color ), esc_html( Chairit_Staff::initials( $member->name ) ) );
		}
		return sprintf( '<span class="chairit-photo is-small" aria-hidden="true"><img src="%s" alt=""></span>', esc_url( $url ) );
	}

	/**
	 * Veld: vestigingen (actieve vestigingen + al gekoppelde inactieve).
	 *
	 * @param array $values Waarden.
	 */
	private function render_locations_field( array $values ) {
		$selected = array_map( 'intval', (array) $values['location_ids'] );

		echo '<tr><th scope="row">' . esc_html__( 'Locations', 'chairit' ) . '</th><td><fieldset class="chairit-locations">';
		printf( '<legend class="screen-reader-text">%s</legend>', esc_html__( 'Locations', 'chairit' ) );

		foreach ( $this->locations->all() as $location ) {
			$is_selected = in_array( (int) $location->id, $selected, true );
			if ( ! (int) $location->active && ! $is_selected ) {
				continue;
			}

			printf(
				'<label><input type="checkbox" name="location_ids[]" value="%1$d" %2$s> %3$s%4$s</label><br>',
				(int) $location->id,
				checked( $is_selected, true, false ),
				esc_html( $location->name ),
				(int) $location->active ? '' : ' <em>(' . esc_html__( 'inactive', 'chairit' ) . ')</em>'
			);
		}

		printf( '<p class="description">%s</p></fieldset></td></tr>', esc_html__( 'Where this staff member works.', 'chairit' ) );
	}

	/**
	 * Vestigingen met werkdagen, bijv. "Centrum: di, wo, do".
	 *
	 * @param int      $staff_id       Behandelaar.
	 * @param string[] $location_names location_id => naam.
	 * @return string HTML.
	 */
	private function schedule_summary( $staff_id, array $location_names ) {
		$schedules = $this->repository->schedules()->all_for_staff( $staff_id );
		$lines     = array();
		foreach ( $this->repository->location_ids( $staff_id ) as $location_id ) {
			$days    = isset( $schedules[ $location_id ] ) ? Chairit_Schedules::summary( $schedules[ $location_id ] ) : '';
			$lines[] = sprintf(
				'%1$s<br><span class="chairit-muted">%2$s</span>',
				esc_html( isset( $location_names[ $location_id ] ) ? $location_names[ $location_id ] : '—' ),
				esc_html( '' !== $days ? $days : ( isset( $schedules[ $location_id ] ) ? __( 'No working days', 'chairit' ) : __( 'No schedule yet', 'chairit' ) ) )
			);
		}
		return empty( $lines ) ? '—' : implode( '<br>', $lines );
	}

	/**
	 * Secties: rooster per vestiging en afwezigheid.
	 *
	 * @param array $values Waarden.
	 */
	protected function render_sections( array $values ) {
		echo '<input type="hidden" name="schedules_present" value="1">';
		$schedules = isset( $values['schedules'] ) ? (array) $values['schedules'] : array();
		$breaks    = isset( $values['breaks'] ) ? (array) $values['breaks'] : array();
		$linked    = array_map( 'intval', isset( $values['location_ids'] ) ? (array) $values['location_ids'] : array() );
		$prefilled = false;

		foreach ( $this->locations->all() as $location ) {
			$opening = Chairit_Opening_Hours::decode_weekly( $location->opening_hours );
			$opening = null === $opening ? Chairit_Opening_Hours::default_weekly() : $opening;
			$week    = isset( $schedules[ (int) $location->id ] ) ? $schedules[ (int) $location->id ] : null;
			$not_set = __( 'No schedule yet. The opening hours of this location have been filled in; adjust them and save.', 'chairit' );

			if ( null === $week ) {
				$week = Chairit_Opening_Hours::weekly_to_form( $opening );
				// Werkt iemand op meerdere vestigingen, dan alleen de eerste volledig voorvullen; anders overlappen de roosters.
				if ( in_array( (int) $location->id, $linked, true ) ) {
					if ( $prefilled ) {
						foreach ( $week as $day => $day_values ) {
							$week[ $day ]['open'] = false;
						}
						$not_set = __( 'No schedule yet. Switch on the days this staff member works at this location.', 'chairit' );
					}
					$prefilled = true;
				}
				$configured = false;
			} else {
				$configured = true;
			}

			Chairit_Admin_Hours_Fields::render_week_section(
				$week,
				$configured,
				array(
					'name'          => 'schedules[' . (int) $location->id . ']',
					'id'            => 'chairit-week-' . (int) $location->id,
					/* translators: %s: name of the location. */
					'title'         => sprintf( __( 'Schedule at %s', 'chairit' ), $location->name ),
					'description'   => __( 'The regular working hours at this location. Clients can only book within these hours and the opening hours.', 'chairit' ),
					'not_set'       => $not_set,
					'open_header'   => __( 'Works', 'chairit' ),
					/* translators: %s: day of the week. */
					'toggle_label'  => __( 'Works on %s', 'chairit' ),
					'closed_label'  => __( 'Day off', 'chairit' ),
					// Voor het script: tekst als deze vestiging als tweede wordt aangevinkt (dan niet voorvullen).
					'section_attrs' => 'data-chairit-location="' . (int) $location->id . '" data-chairit-empty-text="' . esc_attr__( 'No schedule yet. Switch on the days this staff member works at this location.', 'chairit' ) . '"',
					'actions'       => sprintf(
						'<button type="button" class="chairit-ghost-button" data-chairit-hours="%1$s"><span class="dashicons dashicons-clock" aria-hidden="true"></span> %2$s</button>',
						esc_attr( Chairit_Opening_Hours::encode_weekly( $opening ) ),
						esc_html__( 'Use the opening hours', 'chairit' )
					),
					'footer'        => self::break_field( (int) $location->id, isset( $breaks[ (int) $location->id ] ) ? $breaks[ (int) $location->id ] : null, $configured ),
				)
			);
		}//end foreach

		Chairit_Admin_Hours_Fields::render_exceptions_section(
			isset( $values['absences'] ) ? (array) $values['absences'] : array(),
			array(
				'name'         => 'absences',
				'week'         => '',
				'title'        => __( 'Absence', 'chairit' ),
				'description'  => __( 'Days off, holidays or sick leave, or different working hours on a specific day. Clients cannot book during absence. Past absence is hidden.', 'chairit' ),
				'open_header'  => __( 'Works', 'chairit' ),
				'toggle_label' => __( 'Works on this date', 'chairit' ),
				'closed_label' => __( 'Day off', 'chairit' ),
				'add_label'    => __( 'Add absence', 'chairit' ),
				'empty'        => __( 'No absence planned.', 'chairit' ),
				'placeholder'  => __( 'Holiday', 'chairit' ),
			)
		);
	}

	/**
	 * Veld: vaste pauze op een vestiging. Een nieuw rooster begint met 12:00, 30 minuten.
	 *
	 * @param int        $location_id Vestiging.
	 * @param array|null $pause       start en minutes (opgeslagen of ingevuld), of null.
	 * @param bool       $configured  Het rooster is al eens opgeslagen.
	 * @return string HTML.
	 */
	private static function break_field( $location_id, $pause, $configured ) {
		$start   = is_array( $pause ) && ! empty( $pause['start'] ) ? (string) $pause['start'] : '12:00';
		$minutes = is_array( $pause ) && isset( $pause['minutes'] ) ? (int) $pause['minutes'] : ( $configured ? 0 : 30 );
		$id      = 'chairit-break-' . (int) $location_id;
		$name    = 'breaks[' . (int) $location_id . ']';

		return sprintf(
			'<div class="chairit-break-field"><span class="chairit-break-field__label">%1$s</span> %2$s<p class="description">%3$s</p></div>',
			esc_html__( 'Break', 'chairit' ),
			sprintf(
				/* translators: 1: input for the start time, 2: input for the length in minutes. */
				esc_html__( 'Every working day at %1$s for %2$s', 'chairit' ),
				sprintf( '<input type="time" id="%1$s-start" name="%2$s[start]" value="%3$s" step="300" aria-label="%4$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $start ), esc_attr__( 'Start of the break', 'chairit' ) ),
				sprintf(
					'<span class="chairit-affix"><input type="number" id="%1$s-minutes" name="%2$s[minutes]" value="%3$d" min="0" max="%4$d" step="5" aria-label="%5$s"><span class="chairit-affix__text">%6$s</span></span>',
					esc_attr( $id ),
					esc_attr( $name ),
					$minutes,
					(int) Chairit_Schedules::MAX_BREAK,
					esc_attr__( 'Length of the break', 'chairit' ),
					esc_html__( 'min', 'chairit' )
				)
			),
			esc_html__( 'Clients cannot book during the break. You can move it per day in the agenda, for example when an appointment runs late. 0 minutes = no break.', 'chairit' )
		);
	}

	/**
	 * Veld: behandelingen die deze behandelaar uitvoert, per categorie.
	 *
	 * @param array $values Waarden.
	 */
	private function render_services_field( array $values ) {
		$services = $this->repository->services();
		$groups   = Chairit_Services::group_by_category( $services->listing() );
		$selected = array_map( 'intval', isset( $values['service_ids'] ) ? (array) $values['service_ids'] : array() );
		$labels   = Chairit_Services::audience_labels();

		echo '<tr><th scope="row">' . esc_html__( 'Treatments', 'chairit' ) . '</th><td><input type="hidden" name="service_ids_present" value="1">';

		if ( empty( $groups ) ) {
			printf(
				'<p class="description">%1$s <a href="%2$s">%3$s</a></p></td></tr>',
				esc_html__( 'There are no treatments yet.', 'chairit' ),
				esc_url( admin_url( 'admin.php?page=' . Chairit_Admin::SERVICES_SLUG . '&view=new' ) ),
				esc_html__( 'Add a treatment', 'chairit' )
			);
			return;
		}

		echo '<div class="chairit-service-picker">';
		foreach ( $groups as $group ) {
			printf( '<fieldset><legend>%s</legend>', esc_html( $group['name'] ) );
			foreach ( $group['services'] as $service ) {
				printf(
					'<label><input type="checkbox" name="service_ids[]" value="%1$d" %2$s> %3$s <span class="chairit-badge is-%4$s">%5$s</span></label>',
					(int) $service->id,
					checked( in_array( (int) $service->id, $selected, true ), true, false ),
					esc_html( $service->name ),
					esc_attr( $service->audience ),
					esc_html( $labels[ $service->audience ] )
				);
			}
			echo '</fieldset>';
		}
		printf( '</div><p class="description">%s</p></td></tr>', esc_html__( 'Clients can only book these treatments with this staff member.', 'chairit' ) );
	}
}
