<?php
/**
 * Beheerpagina Afspraken.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Overzicht van afspraken per dag, met bevestigen, afwijzen en annuleren.
 */
class Chairit_Admin_Appointments {

	const VIEWS = array( 'upcoming', 'pending', 'past', 'cancelled' );

	/**
	 * Boeken.
	 *
	 * @var Chairit_Booking
	 */
	private $booking;

	/**
	 * Slug van de beheerpagina.
	 *
	 * @var string
	 */
	private $slug;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Booking $booking Boeken.
	 * @param string          $slug    Slug van de beheerpagina.
	 */
	public function __construct( Chairit_Booking $booking, $slug ) {
		$this->booking = $booking;
		$this->slug    = $slug;
	}

	/**
	 * URL van deze pagina.
	 *
	 * @param array $args Query-argumenten.
	 * @return string
	 */
	public function url( array $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . $this->slug ) );
	}

	/**
	 * Verwerkt bevestigen, afwijzen en annuleren (op load-{pagina}).
	 */
	public function handle() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Alleen routering; de nonce wordt hieronder gecontroleerd.
		$action = isset( $_GET['chairit_action'] ) ? sanitize_key( wp_unslash( $_GET['chairit_action'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$view   = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'upcoming';
		// phpcs:enable

		$statuses = array(
			'confirm'     => 'confirmed',
			'decline'     => 'declined',
			'cancel'      => 'cancelled',
			'noshow'      => 'no_show',
			'undo_noshow' => 'confirmed',
		);
		if ( ! isset( $statuses[ $action ] ) ) {
			return;
		}
		if ( ! current_user_can( Chairit_Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'chairit' ), 403 );
		}
		check_admin_referer( 'chairit-appointment-' . $action . '-' . $id );

		$appointment = $this->booking->appointments()->get( $id );
		$result      = $appointment ? $this->booking->change_status( $appointment, $statuses[ $action ] ) : new WP_Error( 'chairit_not_found', __( 'This appointment could not be found.', 'chairit' ) );

		$messages = array(
			'confirm'     => __( 'Appointment confirmed. The client has been emailed.', 'chairit' ),
			'decline'     => __( 'Request declined. The client has been emailed.', 'chairit' ),
			'cancel'      => __( 'Appointment cancelled. The client has been emailed.', 'chairit' ),
			'noshow'      => __( 'Marked as no-show.', 'chairit' ),
			'undo_noshow' => __( 'No-show undone.', 'chairit' ),
		);
		set_transient(
			'chairit_notice_' . get_current_user_id(),
			array(
				'type' => is_wp_error( $result ) ? 'error' : 'success',
				'text' => is_wp_error( $result ) ? $result->get_error_message() : $messages[ $action ],
			),
			MINUTE_IN_SECONDS
		);

		wp_safe_redirect( $this->url( array( 'view' => in_array( $view, self::VIEWS, true ) ? $view : 'upcoming' ) ) );
		exit;
	}

	/**
	 * Toont de pagina.
	 */
	public function render() {
		if ( ! current_user_can( Chairit_Admin::CAPABILITY ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Alleen filters.
		$view     = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'upcoming';
		$view     = in_array( $view, self::VIEWS, true ) ? $view : 'upcoming';
		$location = isset( $_GET['location'] ) ? absint( $_GET['location'] ) : 0;
		// phpcs:enable

		echo '<div class="wrap chairit-admin">';
		printf( '<h1 class="wp-heading-inline">%s</h1><hr class="wp-header-end">', esc_html__( 'Appointments', 'chairit' ) );
		$this->render_notice();
		$this->render_filters( $view, $location );

		$appointments = $this->booking->appointments()->query( $this->query_args( $view, $location ) );
		$this->render_table( $appointments, $view );
		echo '</div>';
	}

	/**
	 * Zoekopdracht per weergave.
	 *
	 * @param string $view     Weergave.
	 * @param int    $location Vestiging (0 = alle).
	 * @return array
	 */
	private function query_args( $view, $location ) {
		$now  = Chairit_Booking::now()->format( 'Y-m-d H:i:s' );
		$args = array( 'location_id' => $location );

		switch ( $view ) {
			case 'pending':
				return $args + array(
					'from'     => $now,
					'statuses' => array( 'pending' ),
				);
			case 'past':
				return $args + array(
					'to'       => $now,
					'statuses' => array( 'confirmed', 'pending', 'no_show' ),
					'order'    => 'DESC',
				);
			case 'cancelled':
				return $args + array(
					'statuses' => array( 'cancelled', 'declined' ),
					'order'    => 'DESC',
				);
			default:
				return $args + array(
					'from'     => Chairit_Booking::now()->format( 'Y-m-d 00:00:00' ),
					'statuses' => array( 'confirmed', 'pending' ),
				);
		}//end switch
	}

	/**
	 * Melding na een actie.
	 */
	private function render_notice() {
		$key    = 'chairit_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( $key );
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $notice['type'] ), esc_html( $notice['text'] ) );
	}

	/**
	 * Tabs en vestigingfilter.
	 *
	 * @param string $view     Weergave.
	 * @param int    $location Vestiging.
	 */
	private function render_filters( $view, $location ) {
		$labels  = array(
			'upcoming'  => __( 'Upcoming', 'chairit' ),
			'pending'   => __( 'Awaiting confirmation', 'chairit' ),
			'past'      => __( 'Past', 'chairit' ),
			'cancelled' => __( 'Cancelled', 'chairit' ),
		);
		$pending = $this->booking->appointments()->pending_count();

		echo '<div class="chairit-toolbar"><nav class="chairit-filter-tabs" aria-label="' . esc_attr__( 'Appointments', 'chairit' ) . '">';
		foreach ( $labels as $key => $label ) {
			printf(
				'<a href="%1$s" class="%2$s"%3$s>%4$s%5$s</a>',
				esc_url(
					$this->url(
						array(
							'view'     => $key,
							'location' => $location,
						)
					)
				),
				$key === $view ? 'is-current' : '',
				$key === $view ? ' aria-current="page"' : '',
				esc_html( $label ),
				'pending' === $key && $pending ? ' <span class="chairit-count is-attention">' . (int) $pending . '</span>' : ''
			);
		}
		echo '</nav>';

		$locations = ( new Chairit_Locations() )->all();
		if ( count( $locations ) > 1 ) {
			printf( '<form method="get" class="chairit-location-filter"><input type="hidden" name="page" value="%1$s"><input type="hidden" name="view" value="%2$s"><label class="screen-reader-text" for="chairit-location-filter">%3$s</label><select name="location" id="chairit-location-filter" onchange="this.form.submit()">', esc_attr( $this->slug ), esc_attr( $view ), esc_html__( 'Location', 'chairit' ) );
			printf( '<option value="0">%s</option>', esc_html__( 'All locations', 'chairit' ) );
			foreach ( $locations as $item ) {
				printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $item->id, selected( $location, (int) $item->id, false ), esc_html( $item->name ) );
			}
			printf( '</select><noscript><button class="button">%s</button></noscript></form>', esc_html__( 'Filter', 'chairit' ) );
		}
		echo '</div>';
	}

	/**
	 * Tabel met afspraken, per dag gegroepeerd.
	 *
	 * @param object[] $appointments Afspraken.
	 * @param string   $view         Weergave.
	 */
	private function render_table( array $appointments, $view ) {
		echo '<div class="chairit-panel"><table class="chairit-grid chairit-appointments"><thead><tr>';
		printf(
			'<th scope="col" class="column-time">%1$s</th><th scope="col">%2$s</th><th scope="col">%3$s</th><th scope="col" class="column-staff">%4$s</th><th scope="col">%5$s</th><th scope="col" class="column-status">%6$s</th><th scope="col" class="column-actions"><span class="screen-reader-text">%7$s</span></th>',
			esc_html__( 'Time', 'chairit' ),
			esc_html__( 'Client', 'chairit' ),
			esc_html__( 'Treatment', 'chairit' ),
			esc_html__( 'Staff member', 'chairit' ),
			esc_html__( 'Location', 'chairit' ),
			esc_html__( 'Status', 'chairit' ),
			esc_html__( 'Actions', 'chairit' )
		);
		echo '</tr></thead>';

		if ( empty( $appointments ) ) {
			printf(
				'<tbody><tr class="chairit-empty"><td colspan="7"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span><strong>%1$s</strong><br>%2$s</td></tr></tbody>',
				esc_html__( 'No appointments here', 'chairit' ),
				esc_html__( 'Appointments booked online appear here. Add the "Book an appointment" block to a page to get started.', 'chairit' )
			);
		}

		$no_shows    = $this->booking->appointments()->no_show_counts( wp_list_pluck( $appointments, 'client_id' ) );
		$current_day = '';
		foreach ( $appointments as $appointment ) {
			$summary = $this->booking->summary( $appointment );
			$day     = substr( $appointment->start_at, 0, 10 );

			if ( $day !== $current_day ) {
				if ( '' !== $current_day ) {
					echo '</tbody>';
				}
				$current_day = $day;
				printf( '<tbody class="chairit-category-group"><tr class="chairit-category-row"><th scope="rowgroup" colspan="7">%s</th></tr>', esc_html( $summary['weekday'] . ' ' . $summary['date'] ) );
			}

			printf(
				'<tr data-id="%1$d"><td class="column-time"><strong>%2$s</strong><br><span class="chairit-muted">%3$s</span></td>',
				(int) $appointment->id,
				esc_html( $summary['time'] ),
				esc_html( $summary['duration'] )
			);
			printf(
				'<td><strong>%1$s</strong>%6$s<br><a href="mailto:%2$s">%3$s</a>%4$s%5$s</td>',
				$appointment->client_id ? '<a href="' . esc_url( admin_url( 'admin.php?page=' . Chairit_Admin::CLIENTS_SLUG . '&view=client&id=' . (int) $appointment->client_id ) ) . '">' . esc_html( $appointment->customer_name ) . '</a>' : esc_html( $appointment->customer_name ),
				esc_attr( $appointment->customer_email ),
				esc_html( $appointment->customer_email ),
				'' === $appointment->customer_phone ? '' : '<br><a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $appointment->customer_phone ) ) . '">' . esc_html( $appointment->customer_phone ) . '</a>',
				'' === $appointment->notes ? '' : '<br><span class="chairit-muted chairit-note" title="' . esc_attr( $appointment->notes ) . '">“' . esc_html( wp_trim_words( $appointment->notes, 12 ) ) . '”</span>',
				empty( $no_shows[ (int) $appointment->client_id ] ) ? '' : ' ' . self::no_show_badge( $no_shows[ (int) $appointment->client_id ] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- no_show_badge() escapet zelf.
			);
			$price_lines = '';
			foreach ( Chairit_Appointments::price_lines( $appointment ) as $line ) {
				$price_lines .= sprintf( '<br><span class="chairit-price-line">%1$s: %2$s</span>', esc_html( $line['label'] ), esc_html( $line['value'] ) );
			}
			printf( '<td>%1$s<br><span class="chairit-muted">%2$s</span>%3$s</td>', esc_html( $summary['service'] ), esc_html( $summary['price'] ), $price_lines ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Opgebouwd met esc_html.
			printf(
				'<td class="column-staff"><span class="chairit-staff-chip"><span class="chairit-avatar" style="--chairit-avatar:%1$s" aria-hidden="true">%2$s</span>%3$s</span></td>',
				esc_attr( '' !== $summary['staff_color'] ? $summary['staff_color'] : '#9ca3af' ),
				esc_html( mb_strtoupper( mb_substr( $summary['staff'], 0, 1 ) ) ),
				esc_html( $summary['staff'] )
			);
			printf( '<td>%s</td>', esc_html( $summary['location'] ) );
			printf(
				'<td class="column-status"><span class="chairit-badge is-status-%1$s">%2$s</span>%3$s</td>',
				esc_attr( $appointment->status ),
				esc_html( $summary['status_label'] ),
				/**
				 * Extra bij de status in de lijst (Pro: de betaling).
				 *
				 * @param string $html        HTML, standaard leeg.
				 * @param object $appointment Afspraak.
				 */
				wp_kses_post( apply_filters( 'chairit_appointment_status_extra', '', $appointment ) )
			);
			echo '<td class="column-actions">' . $this->actions( $appointment, $view ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Opgebouwd met esc_*.
		}//end foreach

		if ( '' !== $current_day ) {
			echo '</tbody>';
		}
		echo '</table></div>';
	}

	/**
	 * Label met het aantal no-shows van een klant (ook gebruikt op de klantenpagina).
	 *
	 * @param int $count Aantal no-shows.
	 * @return string HTML.
	 */
	public static function no_show_badge( $count ) {
		return sprintf(
			'<span class="chairit-badge is-status-no_show">%s</span>',
			/* translators: %d: number of no-shows. */
			esc_html( sprintf( _n( '%d× no-show', '%d× no-show', (int) $count, 'chairit' ), (int) $count ) )
		);
	}

	/**
	 * Actieknoppen voor een afspraak.
	 *
	 * @param object $appointment Afspraak.
	 * @param string $view        Weergave (om na de actie terug te keren).
	 * @return string HTML.
	 */
	private function actions( $appointment, $view ) {
		$future  = $appointment->start_at >= Chairit_Booking::now()->format( 'Y-m-d H:i:s' );
		$actions = array();

		if ( 'pending' === $appointment->status && $future ) {
			$actions['confirm'] = array( __( 'Confirm', 'chairit' ), 'button button-primary button-small', '' );
			$actions['decline'] = array( __( 'Decline', 'chairit' ), 'button button-small', __( 'Decline this request? The client will be emailed.', 'chairit' ) );
		}
		if ( 'confirmed' === $appointment->status && $future ) {
			$actions['cancel'] = array( __( 'Cancel', 'chairit' ), 'chairit-ghost-button is-danger', __( 'Cancel this appointment? The client will be emailed.', 'chairit' ) );
		}
		// Na de starttijd: niet gekomen? De klant krijgt hier geen e-mail van.
		if ( 'confirmed' === $appointment->status && ! $future ) {
			$actions['noshow'] = array( __( 'No-show', 'chairit' ), 'chairit-ghost-button', '' );
		}
		if ( 'no_show' === $appointment->status ) {
			$actions['undo_noshow'] = array( __( 'Undo no-show', 'chairit' ), 'chairit-ghost-button', '' );
		}

		$html = '';
		foreach ( $actions as $action => $button ) {
			$html .= sprintf(
				'<a href="%1$s" class="%2$s"%3$s>%4$s</a> ',
				esc_url(
					wp_nonce_url(
						$this->url(
							array(
								'chairit_action' => $action,
								'id'             => (int) $appointment->id,
								'view'           => $view,
							)
						),
						'chairit-appointment-' . $action . '-' . (int) $appointment->id
					)
				),
				esc_attr( $button[1] ),
				'' === $button[2] ? '' : ' data-chairit-confirm="' . esc_attr( $button[2] ) . '"',
				esc_html( $button[0] )
			);
		}
		return $html;
	}
}
