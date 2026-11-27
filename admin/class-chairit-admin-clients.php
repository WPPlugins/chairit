<?php
/**
 * Beheerpagina Klanten.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Klantenoverzicht met zoeken, een klantkaart (historie, notities, nieuwsbrief),
 * en wissen van klantgegevens. Pro voegt acties toe via de hooks chairit_clients_handle,
 * chairit_clients_title_actions en chairit_client_notices.
 */
class Chairit_Admin_Clients {

	const PER_PAGE = 50;

	/**
	 * Klanten.
	 *
	 * @var Chairit_Clients
	 */
	private $clients;

	/**
	 * Behandelaren (voor namen en kleuren).
	 *
	 * @var Chairit_Staff
	 */
	private $staff;

	/**
	 * Slug van de beheerpagina.
	 *
	 * @var string
	 */
	private $slug;

	/**
	 * Fout bij opslaan (formulier opnieuw tonen).
	 *
	 * @var WP_Error|null
	 */
	private $error = null;

	/**
	 * Ingevoerde notities van het laatste (mislukte) opslaan, al gecontroleerd en opgeschoond.
	 *
	 * @var string|null
	 */
	private $submitted_notes = null;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Clients $clients Klanten.
	 * @param Chairit_Staff   $staff   Behandelaren.
	 * @param string          $slug    Slug van de beheerpagina.
	 */
	public function __construct( Chairit_Clients $clients, Chairit_Staff $staff, $slug ) {
		$this->clients = $clients;
		$this->staff   = $staff;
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
	 * Verwerkt opslaan en wissen (op load-{pagina}).
	 */
	public function handle() {
		/**
		 * Extra acties op de klantenpagina (Pro), vóór opslaan en wissen.
		 *
		 * @param Chairit_Admin_Clients $page Pagina.
		 */
		do_action( 'chairit_clients_handle', $this );

		// phpcs:disable WordPress.Security.NonceVerification -- Alleen routering; de nonce wordt per actie gecontroleerd.
		$action = '';
		if ( isset( $_POST['chairit_action'] ) ) {
			$action = sanitize_key( wp_unslash( $_POST['chairit_action'] ) );
		} elseif ( isset( $_GET['chairit_action'] ) ) {
			$action = sanitize_key( wp_unslash( $_GET['chairit_action'] ) );
		}
		$id = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;
		// phpcs:enable

		if ( ! in_array( $action, array( 'save', 'erase' ), true ) ) {
			return;
		}
		if ( ! current_user_can( Chairit_Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'chairit' ), 403 );
		}

		check_admin_referer( 'chairit-client-' . $action . '-' . $id );

		if ( 'erase' === $action ) {
			$result = $this->clients->erase( $id );
			$this->notice( $result < 0 ? 'error' : 'success', $result < 0 ? __( 'This client could not be found.', 'chairit' ) : __( 'The client details have been deleted. Past appointments remain, without personal details.', 'chairit' ) );
			wp_safe_redirect( $this->url() );
			exit;
		}

		// Bewaard voor het formulier, zodat de invoer bij een fout blijft staan.
		$this->submitted_notes = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';

		$result = $this->clients->update(
			$id,
			array(
				'notes'      => $this->submitted_notes,
				'newsletter' => ! empty( $_POST['newsletter'] ),
			)
		);
		if ( is_wp_error( $result ) ) {
			$this->error = $result;
			return;
		}

		/**
		 * Klantkaart opgeslagen (Pro: de verjaardag). De nonce is hierboven al gecontroleerd.
		 *
		 * @param int $id Klant.
		 */
		do_action( 'chairit_client_saved', $id );
		$this->notice( 'success', __( 'Client saved.', 'chairit' ) );
		wp_safe_redirect(
			$this->url(
				array(
					'view' => 'client',
					'id'   => $id,
				)
			)
		);
		exit;
	}

	/**
	 * Bewaart een melding voor na de doorverwijzing.
	 *
	 * @param string $type success of error.
	 * @param string $text Tekst.
	 */
	private function notice( $type, $text ) {
		set_transient(
			'chairit_notice_' . get_current_user_id(),
			array(
				'type' => $type,
				'text' => $text,
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Toont een bewaarde melding.
	 */
	private function render_notice() {
		$key    = 'chairit_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( is_array( $notice ) ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $notice['type'] ), esc_html( $notice['text'] ) );
		}
		if ( $this->error ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $this->error->get_error_message() ) );
		}
	}

	/**
	 * Toont de pagina.
	 */
	public function render() {
		if ( ! current_user_can( Chairit_Admin::CAPABILITY ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Alleen weergave en filters.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		// phpcs:enable

		echo '<div class="wrap chairit-admin">';
		if ( 'client' === $view && $this->clients->get( $id ) ) {
			$this->render_client( $this->clients->get( $id ) );
		} else {
			$this->render_list();
		}
		echo '</div>';
	}

	/**
	 * Lijst met klanten.
	 */
	private function render_list() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Alleen filters.
		$search     = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$newsletter = isset( $_GET['filter'] ) && 'newsletter' === sanitize_key( wp_unslash( $_GET['filter'] ) );
		$paged      = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable

		$total       = $this->clients->count( $search, $newsletter );
		$subscribers = $this->clients->count( '', true );
		$clients     = $this->clients->search(
			array(
				'search'     => $search,
				'newsletter' => $newsletter,
				'limit'      => self::PER_PAGE,
				'offset'     => ( $paged - 1 ) * self::PER_PAGE,
			)
		);

		printf( '<h1 class="wp-heading-inline">%s</h1>', esc_html__( 'Clients', 'chairit' ) );
		/**
		 * Knoppen naast de titel (Pro: nieuwsbrief exporteren).
		 *
		 * @param Chairit_Admin_Clients $page        Pagina.
		 * @param int                   $subscribers Aantal klanten met nieuwsbrief.
		 */
		do_action( 'chairit_clients_title_actions', $this, $subscribers );
		echo '<hr class="wp-header-end">';
		$this->render_notice();
		printf( '<p class="chairit-intro">%s</p>', esc_html__( 'Every client who books online appears here automatically, with their history. Add notes, such as the products you used or what the client prefers, to help them well next time.', 'chairit' ) );

		// Tabs en zoeken.
		echo '<div class="chairit-toolbar"><nav class="chairit-filter-tabs" aria-label="' . esc_attr__( 'Clients', 'chairit' ) . '">';
		$tabs = array(
			''           => array( __( 'All', 'chairit' ), $this->clients->count() ),
			'newsletter' => array( __( 'Newsletter', 'chairit' ), $subscribers ),
		);
		foreach ( $tabs as $key => $tab ) {
			$current = ( 'newsletter' === $key ) === $newsletter;
			printf(
				'<a href="%1$s" class="%2$s"%3$s>%4$s <span class="chairit-count">%5$d</span></a>',
				esc_url( $this->url( '' === $key ? array() : array( 'filter' => $key ) ) ),
				$current ? 'is-current' : '',
				$current ? ' aria-current="page"' : '',
				esc_html( $tab[0] ),
				(int) $tab[1]
			);
		}
		echo '</nav>';
		printf(
			'<form method="get" class="chairit-search"><input type="hidden" name="page" value="%1$s">%2$s<label class="screen-reader-text" for="chairit-client-search">%3$s</label><input type="search" id="chairit-client-search" name="s" value="%4$s" placeholder="%5$s"> <button class="button">%3$s</button></form>',
			esc_attr( $this->slug ),
			$newsletter ? '<input type="hidden" name="filter" value="newsletter">' : '',
			esc_html__( 'Search clients', 'chairit' ),
			esc_attr( $search ),
			esc_attr__( 'Name, email or phone', 'chairit' )
		);
		echo '</div>';

		echo '<div class="chairit-panel"><table class="chairit-grid chairit-clients"><thead><tr>';
		printf(
			'<th scope="col">%1$s</th><th scope="col" class="column-number">%2$s</th><th scope="col">%3$s</th><th scope="col">%4$s</th><th scope="col">%5$s</th>',
			esc_html__( 'Client', 'chairit' ),
			esc_html__( 'Visits', 'chairit' ),
			esc_html__( 'Last visit', 'chairit' ),
			esc_html__( 'Next appointment', 'chairit' ),
			esc_html__( 'Newsletter', 'chairit' )
		);
		echo '</tr></thead><tbody>';

		if ( empty( $clients ) ) {
			printf(
				'<tr class="chairit-empty"><td colspan="5"><span class="dashicons dashicons-id" aria-hidden="true"></span><strong>%1$s</strong><br>%2$s</td></tr>',
				'' !== $search ? esc_html__( 'No clients found', 'chairit' ) : esc_html__( 'No clients yet', 'chairit' ),
				'' !== $search ? esc_html__( 'Try another name, email address or phone number.', 'chairit' ) : esc_html__( 'Clients appear here automatically after their first online booking.', 'chairit' )
			);
		}

		$no_shows = ( new Chairit_Appointments() )->no_show_counts( wp_list_pluck( $clients, 'id' ) );
		foreach ( $clients as $client ) {
			$url = $this->url(
				array(
					'view' => 'client',
					'id'   => (int) $client->id,
				)
			);
			printf(
				'<tr data-id="%1$d"><td><span class="chairit-client"><span class="chairit-avatar" style="--chairit-avatar:#6b7280" aria-hidden="true">%2$s</span><span><a href="%3$s" class="row-title"><strong>%4$s</strong></a>%7$s<br><span class="chairit-muted">%5$s%6$s</span></span></span></td>',
				(int) $client->id,
				esc_html( self::initials( $client->name ) ),
				esc_url( $url ),
				esc_html( $client->name ),
				esc_html( $client->email ),
				'' === $client->phone ? '' : ' · ' . esc_html( $client->phone ),
				empty( $no_shows[ (int) $client->id ] ) ? '' : ' ' . Chairit_Admin_Appointments::no_show_badge( $no_shows[ (int) $client->id ] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- no_show_badge() escapet zelf.
			);
			printf( '<td class="column-number">%d</td>', (int) $client->visits );
			printf( '<td>%s</td>', $client->last_visit ? esc_html( self::date( $client->last_visit ) ) : '<span class="chairit-muted">—</span>' );
			printf( '<td>%s</td>', $client->next_visit ? esc_html( self::date( $client->next_visit, true ) ) : '<span class="chairit-muted">—</span>' );
			printf( '<td>%s</td></tr>', (int) $client->newsletter ? '<span class="chairit-badge is-status-confirmed">' . esc_html__( 'Subscribed', 'chairit' ) . '</span>' : '<span class="chairit-muted">—</span>' );
		}//end foreach
		echo '</tbody></table>';

		// Bladeren.
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages > 1 ) {
			echo '<div class="chairit-panel__footer">';
			if ( $paged > 1 ) {
				printf( '<a class="button" href="%1$s">%2$s</a> ', esc_url( add_query_arg( 'paged', $paged - 1 ) ), esc_html__( 'Previous', 'chairit' ) );
			}
			/* translators: 1: current page, 2: number of pages. */
			printf( '<span class="chairit-muted">%s</span>', esc_html( sprintf( __( 'Page %1$d of %2$d', 'chairit' ), $paged, $pages ) ) );
			if ( $paged < $pages ) {
				printf( ' <a class="button" href="%1$s">%2$s</a>', esc_url( add_query_arg( 'paged', $paged + 1 ) ), esc_html__( 'Next', 'chairit' ) );
			}
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * Klantkaart: gegevens, kerncijfers, notities, nieuwsbrief en historie.
	 *
	 * @param object $client Klant.
	 */
	private function render_client( $client ) {
		$stats  = $this->clients->stats( $client->id );
		$member = $stats['staff_id'] ? $this->staff->get( $stats['staff_id'] ) : null;

		printf( '<p><a href="%1$s">← %2$s</a></p>', esc_url( $this->url() ), esc_html__( 'All clients', 'chairit' ) );
		printf(
			'<h1 class="chairit-client-title"><span class="chairit-avatar" style="--chairit-avatar:#6b7280" aria-hidden="true">%1$s</span>%2$s</h1>',
			esc_html( self::initials( $client->name ) ),
			esc_html( $client->name )
		);
		$this->render_notice();

		/**
		 * Meldingen op de klantkaart (Pro: gevolg van de no-show-regel).
		 *
		 * @param object $client Klant.
		 * @param array  $stats  Kerncijfers (zie Chairit_Clients::stats()).
		 */
		do_action( 'chairit_client_notices', $client, $stats );

		// Contact en kerncijfers.
		echo '<div class="chairit-client-facts">';
		self::fact( __( 'Email', 'chairit' ), '<a href="mailto:' . esc_attr( $client->email ) . '">' . esc_html( $client->email ) . '</a>' );
		self::fact( __( 'Phone', 'chairit' ), '' === $client->phone ? '—' : '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $client->phone ) ) . '">' . esc_html( $client->phone ) . '</a>' );
		self::fact( __( 'Visits', 'chairit' ), (string) (int) $stats['visits'] . ( $stats['cancelled'] ? ' <span class="chairit-muted">(' . esc_html( sprintf( /* translators: %d: number of cancelled appointments. */ _n( '%d cancelled', '%d cancelled', $stats['cancelled'], 'chairit' ), $stats['cancelled'] ) ) . ')</span>' : '' ) );
		self::fact( __( 'No-shows', 'chairit' ), $stats['no_shows'] ? Chairit_Admin_Appointments::no_show_badge( $stats['no_shows'] ) : '0' );
		self::fact( __( 'Last visit', 'chairit' ), $stats['last'] ? esc_html( self::date( $stats['last'] ) ) : '—' );
		self::fact( __( 'Next appointment', 'chairit' ), $stats['next'] ? esc_html( self::date( $stats['next'], true ) ) : '—' );
		self::fact( __( 'Usual treatment', 'chairit' ), '' !== $stats['service'] ? esc_html( $stats['service'] ) : '—' );
		self::fact( __( 'Usual staff member', 'chairit' ), $member ? esc_html( $member->name ) : '—' );
		self::fact( __( 'Client since', 'chairit' ), esc_html( self::date( $stats['first'] ? min( $stats['first'], $client->created_at ) : $client->created_at ) ) );
		echo '</div>';

		// Notities en nieuwsbrief.
		$notes = $this->error && null !== $this->submitted_notes ? $this->submitted_notes : $client->notes;
		printf( '<form method="post" action="%s" class="chairit-panel chairit-client-form">', esc_url( $this->url( array( 'view' => 'client' ) ) ) );
		wp_nonce_field( 'chairit-client-save-' . (int) $client->id );
		printf( '<input type="hidden" name="chairit_action" value="save"><input type="hidden" name="id" value="%d">', (int) $client->id );
		printf(
			'<p><label for="chairit-notes"><strong>%1$s</strong></label><br><textarea id="chairit-notes" name="notes" rows="5" class="large-text" placeholder="%2$s">%3$s</textarea><span class="description">%4$s</span></p>',
			esc_html__( 'Notes', 'chairit' ),
			esc_attr__( 'E.g. products and settings used, and what the client prefers.', 'chairit' ),
			esc_textarea( $notes ),
			esc_html__( 'Only visible to the salon. Do not write down health information (such as allergies) without the client’s explicit permission.', 'chairit' )
		);
		printf(
			'<p><label><input type="checkbox" name="newsletter" value="1"%1$s> %2$s</label>%3$s</p>',
			checked( (int) $client->newsletter, 1, false ),
			esc_html__( 'Has given permission to receive the newsletter', 'chairit' ),
			(int) $client->newsletter && $client->newsletter_at ? '<br><span class="description">' . esc_html( sprintf( /* translators: %s: date. */ __( 'Permission given on %s.', 'chairit' ), self::date( $client->newsletter_at, true ) ) ) . '</span>' : ''
		);
		/**
		 * Extra velden op de klantkaart, in het formulier (Pro: de verjaardag).
		 *
		 * @param object $client Klant.
		 */
		do_action( 'chairit_client_fields', $client );
		printf( '<p class="submit">%s</p></form>', get_submit_button( __( 'Save', 'chairit' ), 'primary', 'submit', false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Knop van WordPress.

		$this->render_history( $client );

		// Wissen.
		printf(
			'<div class="chairit-danger"><h2>%1$s</h2><p>%2$s</p><a href="%3$s" class="button chairit-button-danger" data-chairit-confirm="%4$s">%5$s</a></div>',
			esc_html__( 'Delete client details', 'chairit' ),
			esc_html__( 'Deletes the name, email address, phone number and notes of this client, for example at their request. Appointments remain in the agenda without personal details.', 'chairit' ),
			esc_url(
				wp_nonce_url(
					$this->url(
						array(
							'chairit_action' => 'erase',
							'id'             => (int) $client->id,
						)
					),
					'chairit-client-erase-' . (int) $client->id
				)
			),
			esc_attr__( 'Delete all details of this client? This cannot be undone.', 'chairit' ),
			esc_html__( 'Delete client details', 'chairit' )
		);
	}

	/**
	 * Afspraken van de klant.
	 *
	 * @param object $client Klant.
	 */
	private function render_history( $client ) {
		$appointments = $this->clients->appointments( $client->id );
		$labels       = Chairit_Appointments::status_labels();
		$locations    = new Chairit_Locations();

		printf( '<h2>%s</h2>', esc_html__( 'Appointments', 'chairit' ) );
		echo '<div class="chairit-panel"><table class="chairit-grid"><thead><tr>';
		printf(
			'<th scope="col">%1$s</th><th scope="col">%2$s</th><th scope="col">%3$s</th><th scope="col">%4$s</th><th scope="col">%5$s</th>',
			esc_html__( 'Date and time', 'chairit' ),
			esc_html__( 'Treatment', 'chairit' ),
			esc_html__( 'Staff member', 'chairit' ),
			esc_html__( 'Location', 'chairit' ),
			esc_html__( 'Status', 'chairit' )
		);
		echo '</tr></thead><tbody>';
		foreach ( $appointments as $appointment ) {
			$member   = $this->staff->get( $appointment->staff_id );
			$location = $locations->get( $appointment->location_id );
			printf(
				'<tr><td>%1$s</td><td>%2$s%3$s</td><td>%4$s</td><td>%5$s</td><td><span class="chairit-badge is-status-%6$s">%7$s</span></td></tr>',
				esc_html( self::date( $appointment->start_at, true ) ),
				esc_html( $appointment->service_name ),
				'' === $appointment->notes ? '' : '<br><span class="chairit-muted chairit-note">“' . esc_html( $appointment->notes ) . '”</span>',
				esc_html( $member ? $member->name : '—' ),
				esc_html( $location ? $location->name : '—' ),
				esc_attr( $appointment->status ),
				esc_html( isset( $labels[ $appointment->status ] ) ? $labels[ $appointment->status ] : $appointment->status )
			);
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Eén gegeven op de klantkaart.
	 *
	 * @param string $label Label.
	 * @param string $html  Waarde (al ge-escaped).
	 */
	private static function fact( $label, $html ) {
		printf( '<div class="chairit-fact"><span class="chairit-fact__label">%1$s</span><span class="chairit-fact__value">%2$s</span></div>', esc_html( $label ), $html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Waarde is door de aanroeper ge-escaped.
	}

	/**
	 * Datum (en eventueel tijd) in de notatie van de site.
	 *
	 * @param string $datetime Databasewaarde (tijdzone van de site).
	 * @param bool   $time     Met tijd.
	 * @return string
	 */
	private static function date( $datetime, $time = false ) {
		$timestamp = ( new DateTimeImmutable( $datetime, wp_timezone() ) )->getTimestamp();
		return wp_date( get_option( 'date_format' ) . ( $time ? ' ' . get_option( 'time_format' ) : '' ), $timestamp );
	}

	/**
	 * Initialen voor het rondje.
	 *
	 * @param string $name Naam.
	 * @return string
	 */
	private static function initials( $name ) {
		$parts    = preg_split( '/\s+/', trim( $name ) );
		$initials = mb_substr( $parts[0], 0, 1 );
		if ( count( $parts ) > 1 ) {
			$initials .= mb_substr( end( $parts ), 0, 1 );
		}
		return mb_strtoupper( $initials );
	}
}
