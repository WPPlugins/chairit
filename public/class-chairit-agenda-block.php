<?php
/**
 * Blok en shortcode Teamagenda.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * De teamagenda op een pagina van de website (bijv. een tablet aan de balie), alleen voor medewerkers.
 * Dezelfde app (blocks/agenda/view.js) staat ook in het beheer onder ChairIt > Agenda.
 *
 * Blok: chairit/agenda. Shortcode: [chairit_agenda location="1"].
 * Niet ingelogd: een knop om in te loggen. Ingelogd zonder recht: een melding. De pagina wordt nooit
 * gecachet of geïndexeerd.
 */
class Chairit_Agenda_Block {

	/**
	 * Agenda.
	 *
	 * @var Chairit_Agenda
	 */
	private $agenda;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Agenda|null $agenda Agenda.
	 */
	public function __construct( $agenda = null ) {
		$this->agenda = $agenda instanceof Chairit_Agenda ? $agenda : new Chairit_Agenda();
	}

	/**
	 * Registreert scripts, stijl, blok en shortcode (op init).
	 */
	public function register() {
		$dir = CHAIRIT_PLUGIN_URL . 'blocks/agenda/';

		wp_register_script(
			'chairit-agenda-editor',
			$dir . 'index.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			chairit_asset_version( 'blocks/agenda/index.js' ),
			true
		);
		wp_set_script_translations( 'chairit-agenda-editor', 'chairit', CHAIRIT_PLUGIN_DIR . 'languages' );

		wp_register_script( 'chairit-agenda-view', $dir . 'view.js', array(), chairit_asset_version( 'blocks/agenda/view.js' ), true );
		wp_register_style( 'chairit-agenda', $dir . 'style.css', array(), chairit_asset_version( 'blocks/agenda/style.css' ) );

		register_block_type(
			CHAIRIT_PLUGIN_DIR . 'blocks/agenda',
			array( 'render_callback' => array( $this, 'render_block' ) )
		);

		add_shortcode( 'chairit_agenda', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Geeft de editor de vestigingen mee.
	 */
	public function editor_data() {
		$locations = array_map(
			static function ( $location ) {
				return array(
					'id'   => (int) $location->id,
					'name' => $location->name,
				);
			},
			( new Chairit_Locations() )->all( true )
		);

		wp_add_inline_script(
			'chairit-agenda-editor',
			'window.chairitAgendaEditor = ' . wp_json_encode( array( 'locations' => $locations ) ) . ';',
			'before'
		);
	}

	/**
	 * Een pagina met de agenda: niet cachen en niet indexeren (op template_redirect).
	 */
	public function protect_page() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( ! $post || ! ( has_block( 'chairit/agenda', $post ) || has_shortcode( $post->post_content, 'chairit_agenda' ) ) ) {
			return;
		}
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Vaste naam voor cache-plugins.
		}
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
	}

	/**
	 * Weergave van het blok.
	 *
	 * @param array $attributes Blokattributen.
	 * @return string
	 */
	public function render_block( $attributes ) {
		$style = '';
		if ( ! empty( $attributes['accentColor'] ) && sanitize_hex_color( $attributes['accentColor'] ) ) {
			$style = '--chairit-accent:' . sanitize_hex_color( $attributes['accentColor'] ) . ';';
		}
		return $this->render(
			$attributes,
			get_block_wrapper_attributes(
				array(
					'class' => 'chairit-agenda',
					'style' => $style,
				)
			)
		);
	}

	/**
	 * Weergave van de shortcode.
	 *
	 * @param array|string $atts Shortcode-attributen.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'location' => 0 ), $atts, 'chairit_agenda' );

		wp_enqueue_style( 'chairit-agenda' );
		wp_enqueue_script( 'chairit-agenda-view' );

		return $this->render( array( 'locationId' => absint( $atts['location'] ) ), 'class="wp-block-chairit-agenda chairit-agenda"' );
	}

	/**
	 * Bouwt de HTML: inloggen, geen toegang, of de container voor view.js.
	 *
	 * @param array  $attributes         Attributen.
	 * @param string $wrapper_attributes Attributen voor de buitenste div (al ge-escaped).
	 * @return string
	 */
	public function render( array $attributes, $wrapper_attributes ) {
		// In de editor: alleen een voorbeeld, nooit echte afspraken.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return sprintf( '<div %1$s><p class="chairit-agenda__notice">%2$s</p></div>', $wrapper_attributes, esc_html__( 'The team agenda appears here for logged-in staff members.', 'chairit' ) );
		}

		if ( ! is_user_logged_in() ) {
			return sprintf(
				'<div %1$s><div class="chairit-agenda__notice"><p>%2$s</p><p><a class="chairit-agenda__button is-primary" href="%3$s">%4$s</a></p></div></div>',
				$wrapper_attributes,
				esc_html__( 'This agenda is only for staff members of the salon.', 'chairit' ),
				esc_url( wp_login_url( (string) get_permalink() ) ),
				esc_html__( 'Log in', 'chairit' )
			);
		}

		if ( ! Chairit_Agenda::can_use() ) {
			return sprintf( '<div %1$s><p class="chairit-agenda__notice">%2$s</p></div>', $wrapper_attributes, esc_html__( 'You do not have access to the team agenda. Ask the salon owner to give your account the role "Salon staff".', 'chairit' ) );
		}

		return self::container( $this->data( $attributes ), $wrapper_attributes );
	}

	/**
	 * Container met de gegevens voor view.js (ook gebruikt door de beheerpagina).
	 *
	 * @param array  $data               Gegevens.
	 * @param string $wrapper_attributes Attributen (al ge-escaped).
	 * @return string
	 */
	public static function container( array $data, $wrapper_attributes ) {
		return sprintf(
			'<div %1$s data-chairit-agenda="%2$s"><div class="chairit-agenda__loading" aria-hidden="true"><span></span><span></span><span></span></div><noscript><p>%3$s</p></noscript></div>',
			$wrapper_attributes,
			esc_attr( wp_json_encode( $data ) ),
			esc_html__( 'The agenda requires JavaScript.', 'chairit' )
		);
	}

	/**
	 * De eerste vestiging waar een actieve behandelaar werkt (een nieuwe, nog lege vestiging geeft een lege agenda);
	 * is er geen, dan de eerste vestiging.
	 *
	 * @param array $locations Vestigingen (id, name).
	 * @param array $staff     Actieve behandelaren met hun vestigingen (locations).
	 * @return int 0 als er geen vestigingen zijn.
	 */
	private static function first_staffed( array $locations, array $staff ) {
		$staffed = array();
		foreach ( $staff as $member ) {
			$staffed = array_merge( $staffed, array_map( 'intval', $member['locations'] ) );
		}
		foreach ( $locations as $location ) {
			if ( in_array( $location['id'], $staffed, true ) ) {
				return $location['id'];
			}
		}
		return $locations ? $locations[0]['id'] : 0;
	}

	/**
	 * Gegevens voor de agenda-app.
	 *
	 * @param array $attributes locationId (0 = de eerste waar iemand werkt, of die van de eigen behandelaar).
	 * @return array
	 */
	public function data( array $attributes = array() ) {
		$staff_repo = $this->agenda->booking()->staff();
		$own        = $this->agenda->own_staff_id();

		$locations = array();
		foreach ( ( new Chairit_Locations() )->all( true ) as $location ) {
			$locations[] = array(
				'id'   => (int) $location->id,
				'name' => $location->name,
			);
		}

		$staff = array();
		foreach ( $staff_repo->all( true ) as $member ) {
			$staff[] = array_merge(
				$this->agenda->staff_payload( $member ),
				array( 'locations' => $staff_repo->location_ids( $member->id ) )
			);
		}

		$services = array();
		$map      = $staff_repo->services()->staff_map();
		foreach ( $staff_repo->services()->listing( array( 'active_only' => true ) ) as $service ) {
			$services[] = array(
				'id'       => (int) $service->id,
				'name'     => $service->name,
				'category' => null === $service->category_id ? __( 'Other', 'chairit' ) : $service->category_name,
				'duration' => (int) $service->duration,
				'price'    => Chairit_Format::price( $service->price, $service->price_type ),
				'staff'    => isset( $map[ (int) $service->id ] ) ? array_map( 'intval', wp_list_pluck( $map[ (int) $service->id ], 'id' ) ) : array(),
			);
		}

		// Vestiging: uit het blok, anders die van de eigen behandelaar, anders de eerste waar iemand werkt.
		$location_id = isset( $attributes['locationId'] ) ? (int) $attributes['locationId'] : 0;
		if ( ! $location_id && $own ) {
			$own_locations = $staff_repo->location_ids( $own );
			$location_id   = $own_locations ? $own_locations[0] : 0;
		}
		if ( ! $location_id || ! in_array( $location_id, wp_list_pluck( $locations, 'id' ), true ) ) {
			$location_id = self::first_staffed( $locations, $staff );
		}

		$time_format = (string) get_option( 'time_format' );

		return array(
			'rest'        => esc_url_raw( rest_url( Chairit_Booking_Api::NAMESPACE_V1 . '/agenda' ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'locations'   => $locations,
			'location'    => $location_id,
			'staff'       => $staff,
			'services'    => $services,
			'own'         => $own,
			'today'       => Chairit_Booking::now()->format( 'Y-m-d' ),
			'locale'      => str_replace( '_', '-', get_user_locale() ),
			'hour12'      => (bool) preg_match( '/[aAgh]/', $time_format ),
			'weekStart'   => (int) get_option( 'start_of_week', 1 ),
			'interval'    => max( 5, (int) Chairit_Settings::get( 'slot_interval' ) ),
			'maxServices' => Chairit_Booking::MAX_SERVICES,
			'clientsUrl'  => current_user_can( Chairit_Admin::CAPABILITY ) ? admin_url( 'admin.php?page=' . Chairit_Admin::CLIENTS_SLUG . '&view=client&id=' ) : '',
			'texts'       => $this->texts(),
		);
	}

	/**
	 * Vertaalde teksten voor view.js.
	 *
	 * @return string[]
	 */
	private function texts() {
		return array(
			'today'             => __( 'Today', 'chairit' ),
			'previous'          => __( 'Previous', 'chairit' ),
			'next'              => __( 'Next', 'chairit' ),
			'day'               => __( 'Day', 'chairit' ),
			'week'              => __( 'Week', 'chairit' ),
			'location'          => __( 'Location', 'chairit' ),
			'staffMember'       => __( 'Staff member', 'chairit' ),
			'everyone'          => __( 'Everyone', 'chairit' ),
			'showAll'           => __( 'Also show staff who are off', 'chairit' ),
			'newAppointment'    => __( 'New appointment', 'chairit' ),
			'blockTime'         => __( 'Block time', 'chairit' ),
			'noStaff'           => __( 'No staff members work at this location yet.', 'chairit' ),
			'processing'        => __( 'Processing time', 'chairit' ),
			'breakLabel'        => __( 'Break', 'chairit' ),
			'breakMoved'        => __( 'moved', 'chairit' ),
			'breakHere'         => __( 'Break here', 'chairit' ),
			'breakHint'         => __( 'Drag to move the break for this day only; drag the bottom edge to make it longer or shorter.', 'chairit' ),
			'noBreakToday'      => __( 'No break today', 'chairit' ),
			'usualBreak'        => __( 'Back to the usual time', 'chairit' ),
			'processingHint'    => __( 'Processing time: free for another client. Click to plan.', 'chairit' ),
			'nobodyWorking'     => __( 'Nobody is scheduled on this day.', 'chairit' ),
			'off'               => __( 'Off', 'chairit' ),
			'elsewhere'         => __( 'Elsewhere', 'chairit' ),
			'blocked'           => __( 'Blocked', 'chairit' ),
			'you'               => __( 'You', 'chairit' ),
			'client'            => __( 'Client', 'chairit' ),
			'searchClient'      => __( 'Search by name, email or phone', 'chairit' ),
			'otherClient'       => __( 'Other client', 'chairit' ),
			'visits'            => __( 'visits', 'chairit' ),
			'noShows'           => __( 'no-shows', 'chairit' ),
			'noResults'         => __( 'No clients found. Fill in the details below for a new client.', 'chairit' ),
			'name'              => __( 'Name', 'chairit' ),
			'email'             => __( 'Email', 'chairit' ),
			'phone'             => __( 'Phone', 'chairit' ),
			'emailHelp'         => __( 'Optional. Without an email address the client receives no emails.', 'chairit' ),
			'treatment'         => __( 'Treatment', 'chairit' ),
			'addTreatment'      => __( '+ Add another treatment', 'chairit' ),
			'chooseTreatment'   => __( 'Choose a treatment', 'chairit' ),
			'remove'            => __( 'Remove', 'chairit' ),
			'date'              => __( 'Date', 'chairit' ),
			'time'              => __( 'Time', 'chairit' ),
			'start'             => _x( 'From', 'start time', 'chairit' ),
			'end'               => _x( 'Until', 'end time', 'chairit' ),
			'wholeDay'          => __( 'Whole day', 'chairit' ),
			'wholeDayLabel'     => __( 'Whole day or several days', 'chairit' ),
			'firstDay'          => __( 'First day', 'chairit' ),
			'lastDay'           => __( 'Until', 'chairit' ),
			'duration'          => __( 'Duration', 'chairit' ),
			'minutes'           => __( 'min', 'chairit' ),
			'note'              => __( 'Note', 'chairit' ),
			'description'       => __( 'Description', 'chairit' ),
			'blockPlaceholder'  => __( 'e.g. Lunch, meeting, training', 'chairit' ),
			'forWhom'           => __( 'For', 'chairit' ),
			'wholeTeam'         => __( 'Everyone at this location', 'chairit' ),
			'notifyNew'         => __( 'Send the client a confirmation email', 'chairit' ),
			'notifyChange'      => __( 'Email the client about this change', 'chairit' ),
			'save'              => __( 'Save', 'chairit' ),
			'plan'              => __( 'Plan appointment', 'chairit' ),
			'cancel'            => __( 'Cancel', 'chairit' ),
			'close'             => __( 'Close', 'chairit' ),
			'delete'            => __( 'Delete', 'chairit' ),
			'deleteBlock'       => __( 'Delete this blocked time?', 'chairit' ),
			'conflictTitle'     => __( 'Are you sure?', 'chairit' ),
			'planAnyway'        => __( 'Plan anyway', 'chairit' ),
			'moveTitle'         => __( 'Move appointment', 'chairit' ),
			/* translators: 1: client name, 2: date and time, 3: staff member. */
			'moveText'          => __( 'Move %1$s to %2$s with %3$s?', 'chairit' ),
			'move'              => __( 'Move', 'chairit' ),
			'confirm'           => __( 'Confirm', 'chairit' ),
			'decline'           => __( 'Decline', 'chairit' ),
			'cancelAppointment' => __( 'Cancel appointment', 'chairit' ),
			'cancelSure'        => __( 'Cancel this appointment?', 'chairit' ),
			'declineSure'       => __( 'Decline this request?', 'chairit' ),
			'noShow'            => __( 'No-show', 'chairit' ),
			'undoNoShow'        => __( 'Undo no-show', 'chairit' ),
			'bookedOnline'      => __( 'Booked online', 'chairit' ),
			/* translators: %s: name of the person who planned the appointment. */
			'plannedBy'         => __( 'Planned by %s', 'chairit' ),
			'plannedBySalon'    => __( 'Planned by the salon', 'chairit' ),
			'openClient'        => __( 'Client card', 'chairit' ),
			'saved'             => __( 'Saved.', 'chairit' ),
			'error'             => __( 'Something went wrong. Please try again.', 'chairit' ),
			'sessionExpired'    => __( 'Your session has expired. Reload the page and log in again.', 'chairit' ),
			'required'          => __( 'Please fill in this field.', 'chairit' ),
			'chooseClient'      => __( 'Choose a client or enter a name.', 'chairit' ),
			'readOnly'          => __( 'This appointment can no longer be changed.', 'chairit' ),
			'dragHint'          => __( 'Tip: drag an appointment to move it, or drag its bottom edge to change the duration.', 'chairit' ),
			'emptyHint'         => __( 'Click an empty spot to plan an appointment or block the time.', 'chairit' ),
			'chooseDate'        => __( 'Choose a date', 'chairit' ),
			'current'           => __( 'current', 'chairit' ),
		);
	}
}
