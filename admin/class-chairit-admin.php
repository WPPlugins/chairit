<?php
/**
 * Beheerkant.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Beheerkant: menu, instellingenpagina en admin-assets.
 */
class Chairit_Admin {

	const CAPABILITY        = 'manage_options';
	const MENU_SLUG         = 'chairit';
	const LOCATIONS_SLUG    = 'chairit-locations';
	const SERVICES_SLUG     = 'chairit-services';
	const CATEGORY_SLUG     = 'chairit-service-categories';
	const APPOINTMENTS_SLUG = 'chairit-appointments';
	const AGENDA_SLUG       = 'chairit-agenda';
	const MENU_PARENT       = self::AGENDA_SLUG;
	const CLIENTS_SLUG      = 'chairit-clients';
	const STATISTICS_SLUG   = 'chairit-statistics';
	const MESSAGES_SLUG     = 'chairit-messages';
	const GIFT_CARDS_SLUG   = 'chairit-gift-cards';
	const DISCOUNTS_SLUG    = 'chairit-discounts';
	const UPGRADE_SLUG      = 'chairit-pro';
	const SETTINGS_SLUG     = 'chairit-settings';
	const OPTION            = 'chairit_settings';

	/**
	 * Beheerpagina Behandelaren.
	 *
	 * @var Chairit_Admin_Staff
	 */
	private $staff_page;

	/**
	 * Beheerpagina Vestigingen.
	 *
	 * @var Chairit_Admin_Locations
	 */
	private $locations_page;

	/**
	 * Beheerpagina Behandelingen.
	 *
	 * @var Chairit_Admin_Services
	 */
	private $services_page;

	/**
	 * Beheerpagina Afspraken.
	 *
	 * @var Chairit_Admin_Appointments
	 */
	private $appointments_page;

	/**
	 * Beheerpagina Agenda.
	 *
	 * @var Chairit_Admin_Agenda
	 */
	private $agenda_page;

	/**
	 * Beheerpagina Klanten.
	 *
	 * @var Chairit_Admin_Clients
	 */
	private $clients_page;

	/**
	 * Pagina "ChairIt Pro" (alleen in de gratis versie).
	 *
	 * @var Chairit_Admin_Upgrade
	 */
	private $upgrade_page;

	/**
	 * Beheerpagina Categorieën.
	 *
	 * @var Chairit_Admin_Service_Categories
	 */
	private $categories_page;

	/**
	 * Hook-suffixen van de ChairIt-pagina's.
	 *
	 * @var string[]
	 */
	private $page_hooks = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		$locations               = new Chairit_Locations();
		$staff                   = new Chairit_Staff( $locations );
		$services                = $staff->services();
		$this->staff_page        = new Chairit_Admin_Staff( $staff, $locations, self::MENU_SLUG );
		$this->locations_page    = new Chairit_Admin_Locations( $locations, self::LOCATIONS_SLUG );
		$this->services_page     = new Chairit_Admin_Services( $services, $staff, self::SERVICES_SLUG );
		$this->categories_page   = new Chairit_Admin_Service_Categories( $services->categories(), self::CATEGORY_SLUG );
		$this->appointments_page = new Chairit_Admin_Appointments( new Chairit_Booking( $staff ), self::APPOINTMENTS_SLUG );
		$this->agenda_page       = new Chairit_Admin_Agenda();
		$this->clients_page      = new Chairit_Admin_Clients( new Chairit_Clients(), $staff, self::CLIENTS_SLUG );
		$this->upgrade_page      = new Chairit_Admin_Upgrade();
	}

	/**
	 * Voegt het ChairIt-menu toe, op volgorde van gebruik:
	 * - dagelijks: Agenda (ook de pagina achter "ChairIt"), Afspraken, Klanten;
	 * - Pro (actie chairit_admin_menu): Berichten, Cadeaubonnen, Kortingscodes, Statistieken;
	 * - inrichting: Behandelingen, Categorieën, Behandelaren, Vestigingen;
	 * - Instellingen, en in de gratis versie "ChairIt Pro".
	 * Het hoofdmenu is de agenda (MENU_PARENT); Behandelaren houdt zijn adres page=chairit (MENU_SLUG, ook de
	 * menuslug van Freemius). Medewerkers (rol "Salon staff") zien alleen de Agenda.
	 */
	public function add_menu() {
		// Teller met aanvragen die op bevestiging wachten (zoals bij reacties).
		$pending = ( new Chairit_Appointments() )->pending_count();
		$bubble  = $pending ? sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count">%1$d</span></span>', $pending ) : '';

		add_menu_page(
			__( 'ChairIt', 'chairit' ),
			__( 'ChairIt', 'chairit' ) . $bubble,
			Chairit_Agenda::CAPABILITY,
			self::MENU_PARENT,
			array( $this->agenda_page, 'render' ),
			'dashicons-groups',
			30
		);

		$daily = array(
			array( self::AGENDA_SLUG, __( 'Agenda', 'chairit' ), array( $this->agenda_page, 'render' ), array( $this->agenda_page, 'handle' ), Chairit_Agenda::CAPABILITY ),
			array( self::APPOINTMENTS_SLUG, __( 'Appointments', 'chairit' ) . $bubble, array( $this->appointments_page, 'render' ), array( $this->appointments_page, 'handle' ) ),
			array( self::CLIENTS_SLUG, __( 'Clients', 'chairit' ), array( $this->clients_page, 'render' ), array( $this->clients_page, 'handle' ) ),
		);
		$setup = array(
			array( self::SERVICES_SLUG, __( 'Treatments', 'chairit' ), array( $this->services_page, 'render' ), array( $this->services_page, 'handle' ) ),
			array( self::CATEGORY_SLUG, __( 'Categories', 'chairit' ), array( $this->categories_page, 'render' ), array( $this->categories_page, 'handle' ) ),
			array( self::MENU_SLUG, __( 'Staff', 'chairit' ), array( $this->staff_page, 'render' ), array( $this->staff_page, 'handle' ) ),
			array( self::LOCATIONS_SLUG, __( 'Locations', 'chairit' ), array( $this->locations_page, 'render' ), array( $this->locations_page, 'handle' ) ),
			array( self::SETTINGS_SLUG, __( 'Settings', 'chairit' ), array( $this, 'render_settings_page' ), null ),
		);

		foreach ( $daily as $page ) {
			$this->add_page( $page[0], $page[1], $page[2], $page[3], null, isset( $page[4] ) ? $page[4] : self::CAPABILITY );
		}

		/**
		 * Extra pagina's (Pro), via Chairit_Admin::add_page(), tussen de dagelijkse pagina's en de inrichting.
		 * Volgorde via de prioriteit: Berichten 10, Cadeaubonnen 20, Kortingscodes 30, Statistieken 40.
		 *
		 * @param Chairit_Admin $admin Beheer.
		 */
		do_action( 'chairit_admin_menu', $this );

		foreach ( $setup as $page ) {
			$this->add_page( $page[0], $page[1], $page[2], $page[3] );
		}

		if ( ! Chairit_Features::is_pro() ) {
			$this->add_page( self::UPGRADE_SLUG, __( 'ChairIt Pro', 'chairit' ), array( $this->upgrade_page, 'render' ), null );
		}
	}

	/**
	 * Ruimt de items van Freemius (Account, Contact, ...) op, na Freemius zelf. Omdat de Agenda het hoofdmenu is, ziet
	 * Freemius ChairIt als submenu: het zet zijn items direct onder Behandelaren (de menuslug) en geeft ze de klasse
	 * fs-sub, met een pijltje "↳" ervoor. Hier gaan ze zonder pijltje naar onderen.
	 */
	public function tidy_menu() {
		global $submenu;
		if ( empty( $submenu[ self::MENU_PARENT ] ) || ! is_array( $submenu[ self::MENU_PARENT ] ) ) {
			return;
		}
		$own      = array();
		$freemius = array();
		foreach ( $submenu[ self::MENU_PARENT ] as $item ) {
			if ( isset( $item[0] ) && false !== strpos( (string) $item[0], 'fs-submenu-item' ) ) {
				$item[0]    = str_replace( ' fs-sub ', ' ', (string) $item[0] );
				$freemius[] = $item;
			} else {
				$own[] = $item;
			}
		}
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Alleen de volgorde van het eigen submenu.
		$submenu[ self::MENU_PARENT ] = array_merge( $own, $freemius );
	}

	/**
	 * Voegt een ChairIt-pagina toe aan het menu (ook voor Pro).
	 *
	 * @param string        $slug     Slug.
	 * @param string        $title    Titel.
	 * @param callable      $render   Weergave.
	 * @param callable|null $handle     Verwerking op load-{pagina}.
	 * @param int|null      $position   Plek in het submenu.
	 * @param string        $capability Benodigde capability (standaard beheerders).
	 */
	public function add_page( $slug, $title, $render, $handle, $position = null, $capability = self::CAPABILITY ) {
		$hook = add_submenu_page( self::MENU_PARENT, $title, $title, $capability, $slug, $render, $position );
		if ( ! $hook ) {
			return;
		}
		$this->page_hooks[ $slug ] = $hook;
		if ( $handle ) {
			add_action( 'load-' . $hook, $handle );
		}
	}

	/**
	 * Hook-suffixen van de ChairIt-pagina's.
	 *
	 * @return string[]
	 */
	public function get_page_hooks() {
		return $this->page_hooks;
	}

	/**
	 * Registreert de instellingen, secties en velden.
	 */
	public function register_settings() {
		register_setting(
			'chairit_settings_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => Chairit_Settings::defaults(),
			)
		);

		add_settings_section(
			'chairit_general',
			__( 'General', 'chairit' ),
			'__return_false',
			self::SETTINGS_SLUG
		);

		add_settings_field(
			'chairit_enabled',
			__( 'Enabled', 'chairit' ),
			array( $this, 'render_field_enabled' ),
			self::SETTINGS_SLUG,
			'chairit_general'
		);

		add_settings_field(
			'chairit_currency',
			__( 'Currency', 'chairit' ),
			array( $this, 'render_field_currency' ),
			self::SETTINGS_SLUG,
			'chairit_general',
			array( 'label_for' => 'chairit-currency' )
		);

		add_settings_section(
			'chairit_booking',
			__( 'Online booking', 'chairit' ),
			'__return_false',
			self::SETTINGS_SLUG
		);

		add_settings_field( 'chairit_confirmation', __( 'Confirmation', 'chairit' ), array( $this, 'render_field_confirmation' ), self::SETTINGS_SLUG, 'chairit_booking' );
		add_settings_field( 'chairit_phone_required', __( 'Phone number', 'chairit' ), array( $this, 'render_field_phone_required' ), self::SETTINGS_SLUG, 'chairit_booking' );

		$fields = array(
			'cancel_hours'     => array( __( 'Cancel online', 'chairit' ), 'number', 0, 720, __( 'hours before the appointment', 'chairit' ), __( 'Clients can cancel via the link in their email until this many hours before the appointment. 0 = not online.', 'chairit' ) ),
			'min_notice_hours' => array( __( 'Book at least', 'chairit' ), 'number', 0, 720, __( 'hours in advance', 'chairit' ), '' ),
			'booking_days'     => array( __( 'Book up to', 'chairit' ), 'number', 1, 365, __( 'days ahead', 'chairit' ), '' ),
			'notify_email'     => array( __( 'Notifications to', 'chairit' ), 'email', null, null, '', __( 'New bookings and cancellations are sent here. Empty = the site admin email address.', 'chairit' ) ),
		);
		foreach ( $fields as $key => $field ) {
			$args = array(
				'key'       => $key,
				'type'      => $field[1],
				'suffix'    => $field[4],
				'help'      => $field[5],
				'label_for' => 'chairit-' . $key,
			);
			if ( null !== $field[2] ) {
				$args['min'] = $field[2];
				$args['max'] = $field[3];
			}
			add_settings_field( 'chairit_' . $key, $field[0], array( $this, 'render_field_input' ), self::SETTINGS_SLUG, 'chairit_booking', $args );
		}

		/**
		 * Extra instellingen (Pro), met de callbacks van deze klasse (bijv. render_field_input).
		 *
		 * @param Chairit_Admin $admin Beheer.
		 */
		do_action( 'chairit_register_settings', $this );

		add_settings_section(
			'chairit_clients',
			__( 'Clients and privacy', 'chairit' ),
			'__return_false',
			self::SETTINGS_SLUG
		);
		add_settings_field( 'chairit_newsletter_optin', __( 'Newsletter', 'chairit' ), array( $this, 'render_field_newsletter_optin' ), self::SETTINGS_SLUG, 'chairit_clients' );
		add_settings_field(
			'chairit_retention_months',
			__( 'Keep client details', 'chairit' ),
			array( $this, 'render_field_input' ),
			self::SETTINGS_SLUG,
			'chairit_clients',
			array(
				'key'       => 'retention_months',
				'type'      => 'number',
				'min'       => 0,
				'max'       => 120,
				'suffix'    => __( 'months after the last visit', 'chairit' ),
				'help'      => __( 'After this, name, email address, phone number and notes are deleted automatically; appointments remain without personal details. Clients subscribed to the newsletter are kept until they unsubscribe. 0 = keep.', 'chairit' ),
				'label_for' => 'chairit-retention_months',
			)
		);

		add_settings_field(
			'chairit_slot_interval',
			__( 'Time steps', 'chairit' ),
			array( $this, 'render_field_slot_interval' ),
			self::SETTINGS_SLUG,
			'chairit_booking',
			array( 'label_for' => 'chairit-slot_interval' )
		);
	}

	/**
	 * Schoont de ingevoerde instellingen op; onbekende sleutels vervallen.
	 *
	 * @param mixed $input Ruwe invoer uit het formulier.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		return Chairit_Settings::sanitize( $input );
	}

	/**
	 * Veld: soort invoer met naam, waarde en uitleg.
	 *
	 * @param array $args key, type (number/email), min, max, suffix, help.
	 */
	public function render_field_input( array $args ) {
		$value = Chairit_Settings::get( $args['key'] );
		printf(
			'<input type="%1$s" name="%2$s[%3$s]" id="chairit-%3$s" value="%4$s" class="%5$s"%6$s> %7$s',
			esc_attr( $args['type'] ),
			esc_attr( self::OPTION ),
			esc_attr( $args['key'] ),
			esc_attr( $value ),
			'number' === $args['type'] ? 'small-text' : 'regular-text',
			isset( $args['min'] ) ? sprintf( ' min="%1$d" max="%2$d"', (int) $args['min'], (int) $args['max'] ) : '',
			isset( $args['suffix'] ) ? esc_html( $args['suffix'] ) : ''
		);
		if ( ! empty( $args['help'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( $args['help'] ) );
		}
	}

	/**
	 * Veld: direct bevestigen of eerst goedkeuren.
	 */
	public function render_field_confirmation() {
		$current = Chairit_Settings::get( 'confirmation' );
		$options = array(
			'auto'   => array( __( 'Confirm immediately', 'chairit' ), __( 'The appointment is fixed as soon as the client books. Client and salon receive an email.', 'chairit' ) ),
			'manual' => array( __( 'Salon approves', 'chairit' ), __( 'The client sends a request; you confirm or decline it under ChairIt > Appointments.', 'chairit' ) ),
		);
		echo '<fieldset>';
		foreach ( $options as $key => $option ) {
			printf(
				'<label style="display:block;margin-bottom:8px"><input type="radio" name="%1$s[confirmation]" value="%2$s" %3$s> <strong>%4$s</strong><br><span class="description" style="margin-left:24px">%5$s</span></label>',
				esc_attr( self::OPTION ),
				esc_attr( $key ),
				checked( $current, $key, false ),
				esc_html( $option[0] ),
				esc_html( $option[1] )
			);
		}
		echo '</fieldset>';
	}

	/**
	 * Veld: telefoonnummer verplicht bij het boeken.
	 */
	public function render_field_phone_required() {
		printf(
			'<label><input type="checkbox" name="%1$s[phone_required]" value="1" %2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			checked( (int) Chairit_Settings::get( 'phone_required' ), 1, false ),
			esc_html__( 'Clients must enter a phone number when booking', 'chairit' ),
			esc_html__( 'Useful if you call clients, or send text messages about their appointment.', 'chairit' )
		);
	}

	/**
	 * Veld: toestemming voor de nieuwsbrief vragen.
	 */
	public function render_field_newsletter_optin() {
		printf(
			'<label><input type="checkbox" name="%1$s[newsletter_optin]" value="1" %2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			checked( (int) Chairit_Settings::get( 'newsletter_optin' ), 1, false ),
			esc_html__( 'Ask clients for permission to send them news and offers', 'chairit' ),
			esc_html__( 'Adds an unticked checkbox to the booking form. You can export the addresses under ChairIt > Clients.', 'chairit' )
		);
	}

	/**
	 * Veld: tijdstappen voor de tijdknoppen.
	 */
	public function render_field_slot_interval() {
		printf( '<select name="%s[slot_interval]" id="chairit-slot_interval">', esc_attr( self::OPTION ) );
		foreach ( Chairit_Settings::SLOT_INTERVALS as $minutes ) {
			printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $minutes, selected( (int) Chairit_Settings::get( 'slot_interval' ), $minutes, false ), esc_html( Chairit_Format::duration( $minutes ) ) );
		}
		printf( '</select><p class="description">%s</p>', esc_html__( 'Clients can start an appointment every … minutes, e.g. 09:00, 09:15, 09:30.', 'chairit' ) );
	}

	/**
	 * Toont het veld "Ingeschakeld".
	 */
	public function render_field_enabled() {
		$settings = get_option( self::OPTION, array() );
		printf(
			'<label><input type="checkbox" name="%1$s[enabled]" value="1" %2$s> %3$s</label>',
			esc_attr( self::OPTION ),
			checked( ! empty( $settings['enabled'] ), true, false ),
			esc_html__( 'ChairIt is active on the website', 'chairit' )
		);
	}

	/**
	 * Toont het veld "Valuta".
	 */
	public function render_field_currency() {
		$current = Chairit_Format::currency();
		printf( '<select name="%1$s[currency]" id="chairit-currency">', esc_attr( self::OPTION ) );
		foreach ( Chairit_Format::currencies() as $code => $symbol ) {
			printf( '<option value="%1$s"%2$s>%1$s (%3$s)</option>', esc_attr( $code ), selected( $current, $code, false ), esc_html( $symbol ) );
		}
		printf( '</select><p class="description">%s</p>', esc_html__( 'Used for the prices of treatments.', 'chairit' ) );
	}

	/**
	 * Tabbladen van de instellingen.
	 *
	 * @return string[] Sleutel => naam.
	 */
	public static function settings_tabs() {
		return array(
			'general'    => __( 'General', 'chairit' ),
			'booking'    => __( 'Online booking', 'chairit' ),
			'noshows'    => __( 'No-shows', 'chairit' ),
			'payments'   => __( 'Online payments', 'chairit' ),
			'gift_cards' => __( 'Gift cards', 'chairit' ),
		);
	}

	/**
	 * Op welk tabblad een sectie staat (ook de secties van Pro en de voorproefjes).
	 *
	 * @param string $section Id van de sectie.
	 * @return string Sleutel van het tabblad.
	 */
	public static function settings_tab_of( $section ) {
		$map = array(
			'chairit_booking'            => 'booking',
			'chairit_noshow'             => 'noshows',
			'chairit_noshow_preview'     => 'noshows',
			'chairit_messages_preview'   => 'booking',
			'chairit_payments'           => 'payments',
			'chairit_payments_preview'   => 'payments',
			'chairit_gift_cards'         => 'gift_cards',
			'chairit_gift_cards_preview' => 'gift_cards',
		);

		/**
		 * Tabblad van een sectie in de instellingen (onbekende secties: Algemeen).
		 *
		 * @param string $tab     Sleutel van het tabblad.
		 * @param string $section Id van de sectie.
		 */
		$tab = (string) apply_filters( 'chairit_settings_section_tab', isset( $map[ $section ] ) ? $map[ $section ] : 'general', $section );
		return array_key_exists( $tab, self::settings_tabs() ) ? $tab : 'general';
	}

	/**
	 * De secties van de instellingen, per tabblad. Alle tabbladen staan in hetzelfde formulier (elk onderdeel krijgt bij
	 * het opslaan zijn velden), alleen het gekozen tabblad is zichtbaar. De tabbladen zijn gewone links (&tab=…), zodat
	 * ze ook zonder JavaScript werken; chairit-admin.js wisselt zonder te herladen en onthoudt het tabblad na opslaan.
	 */
	public function render_settings_tabs() {
		global $wp_settings_sections;
		$sections = isset( $wp_settings_sections[ self::SETTINGS_SLUG ] ) ? (array) $wp_settings_sections[ self::SETTINGS_SLUG ] : array();
		$groups   = array();
		foreach ( $sections as $section ) {
			$groups[ self::settings_tab_of( $section['id'] ) ][] = $section;
		}
		$tabs = array_intersect_key( self::settings_tabs(), $groups );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Alleen het zichtbare tabblad.
		$active = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		$active = isset( $tabs[ $active ] ) ? $active : (string) key( $tabs );

		echo '<nav class="nav-tab-wrapper chairit-settings__tabs" data-chairit-settings-tabs>';
		foreach ( $tabs as $key => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s" data-tab="%3$s"%4$s>%5$s</a>',
				esc_url( add_query_arg( 'tab', $key, admin_url( 'admin.php?page=' . self::SETTINGS_SLUG ) ) ),
				$key === $active ? ' nav-tab-active' : '',
				esc_attr( $key ),
				$key === $active ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		foreach ( $tabs as $key => $label ) {
			printf( '<div class="chairit-settings__panel" data-chairit-settings-panel="%1$s"%2$s>', esc_attr( $key ), $key === $active ? '' : ' hidden' );
			foreach ( $groups[ $key ] as $section ) {
				// Zoals do_settings_sections(), met een id per sectie (voor links als #chairit_gift_cards).
				printf( '<div class="chairit-settings__section" id="%s">', esc_attr( $section['id'] ) );
				if ( $section['title'] ) {
					echo '<h2>' . wp_kses_post( $section['title'] ) . '</h2>';
				}
				if ( $section['callback'] ) {
					call_user_func( $section['callback'], $section );
				}
				echo '<table class="form-table" role="presentation">';
				do_settings_fields( self::SETTINGS_SLUG, $section['id'] );
				echo '</table></div>';
			}
			echo '</div>';
		}
	}

	/**
	 * Toont de instellingenpagina.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		require CHAIRIT_PLUGIN_DIR . 'admin/partials/chairit-admin-display.php';
	}

	/**
	 * Laadt CSS en JS, alleen op de ChairIt-pagina's.
	 *
	 * @param string $hook Hook-suffix van de huidige beheerpagina.
	 */
	public function enqueue_assets( $hook ) {
		if ( ! in_array( $hook, $this->page_hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'chairit-admin', CHAIRIT_PLUGIN_URL . 'admin/css/chairit-admin.css', array(), chairit_asset_version( 'admin/css/chairit-admin.css' ) );
		wp_enqueue_script( 'chairit-admin', CHAIRIT_PLUGIN_URL . 'admin/js/chairit-admin.js', array(), chairit_asset_version( 'admin/js/chairit-admin.js' ), true );

		// Mediabibliotheek voor foto's en het logo (alleen op de pagina's Behandelaren, Vestigingen en E-mails).
		$with_photos = array_intersect_key( $this->page_hooks, array_flip( array( self::MENU_SLUG, self::LOCATIONS_SLUG, self::MESSAGES_SLUG ) ) );
		if ( in_array( $hook, $with_photos, true ) && current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}
	}

	/**
	 * Voegt een link "Instellingen" toe in de pluginlijst.
	 *
	 * @param string[] $links Bestaande links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		$url = admin_url( 'admin.php?page=' . self::SETTINGS_SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'chairit' ) . '</a>' );
		return $links;
	}
}
