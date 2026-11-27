<?php
/**
 * Kernklasse.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kernklasse: laadt afhankelijkheden en registreert admin- en publieke hooks.
 */
class Chairit {

	/**
	 * Verzamelt en registreert alle hooks.
	 *
	 * @var Chairit_Loader
	 */
	protected $loader;

	/**
	 * Zet de plugin op.
	 */
	public function __construct() {
		$this->load_dependencies();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();
	}

	/**
	 * Laadt de benodigde klassen.
	 */
	private function load_dependencies() {
		require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-loader.php';
		require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-i18n.php';
		require_once CHAIRIT_PLUGIN_DIR . 'admin/class-chairit-admin-crud-page.php';
		require_once CHAIRIT_PLUGIN_DIR . 'admin/class-chairit-admin-hours-fields.php';
		require_once CHAIRIT_PLUGIN_DIR . 'admin/class-chairit-admin-locations.php';
		require_once CHAIRIT_PLUGIN_DIR . 'admin/class-chairit-admin-staff.php';
		require_once CHAIRIT_PLUGIN_DIR . 'admin/class-chairit-admin-services.php';
		require_once CHAIRIT_PLUGIN_DIR . 'admin/class-chairit-admin-service-categories.php';
		require_once CHAIRIT_PLUGIN_DIR . 'admin/class-chairit-admin-appointments.php';
		require_once CHAIRIT_PLUGIN_DIR . 'admin/class-chairit-admin-agenda.php';
		require_once CHAIRIT_PLUGIN_DIR . 'admin/class-chairit-admin-clients.php';
		require_once CHAIRIT_PLUGIN_DIR . 'admin/class-chairit-admin-upgrade.php';
		require_once CHAIRIT_PLUGIN_DIR . 'admin/class-chairit-admin-pro-previews.php';
		require_once CHAIRIT_PLUGIN_DIR . 'admin/class-chairit-admin-review-notice.php';
		require_once CHAIRIT_PLUGIN_DIR . 'admin/class-chairit-admin.php';
		require_once CHAIRIT_PLUGIN_DIR . 'public/class-chairit-public.php';
		require_once CHAIRIT_PLUGIN_DIR . 'public/class-chairit-blocks.php';
		require_once CHAIRIT_PLUGIN_DIR . 'public/class-chairit-opening-hours-block.php';
		require_once CHAIRIT_PLUGIN_DIR . 'public/class-chairit-price-list-block.php';
		require_once CHAIRIT_PLUGIN_DIR . 'public/class-chairit-team-block.php';
		require_once CHAIRIT_PLUGIN_DIR . 'public/class-chairit-booking-block.php';
		require_once CHAIRIT_PLUGIN_DIR . 'public/class-chairit-agenda-block.php';

		$this->loader = new Chairit_Loader();
	}

	/**
	 * Registreert het laden van de vertalingen.
	 */
	private function set_locale() {
		$i18n = new Chairit_I18n();
		$this->loader->add_action( 'init', $i18n, 'load_plugin_textdomain' );

		// Tabellen bijwerken na een plugin-update (activatie draait dan niet opnieuw).
		$this->loader->add_action( 'plugins_loaded', 'Chairit_DB', 'maybe_upgrade' );
	}

	/**
	 * Registreert de hooks voor de beheerkant.
	 */
	private function define_admin_hooks() {
		$admin = new Chairit_Admin();
		$this->loader->add_action( 'admin_menu', $admin, 'add_menu' );
		$this->loader->add_action( 'admin_menu', $admin, 'tidy_menu', PHP_INT_MAX );
		$this->loader->add_action( 'admin_init', $admin, 'register_settings' );
		$this->loader->add_action( 'admin_enqueue_scripts', $admin, 'enqueue_assets' );
		$this->loader->add_filter( 'plugin_action_links_' . plugin_basename( CHAIRIT_PLUGIN_FILE ), $admin, 'action_links' );

		// Grijze voorproefjes van Pro-functies (alleen zonder Pro).
		$previews = new Chairit_Admin_Pro_Previews();
		$previews->register();

		// Eenmalige vraag om een review op WordPress.org (pas na echt gebruik).
		$review_notice = new Chairit_Admin_Review_Notice( $admin );
		$review_notice->register();
	}

	/**
	 * Registreert de hooks voor de publieke kant.
	 */
	private function define_public_hooks() {
		$public = new Chairit_Public();
		$this->loader->add_action( 'wp_enqueue_scripts', $public, 'register_assets' );
		$this->loader->add_action( 'init', $public, 'register_shortcodes' );

		$blocks = new Chairit_Blocks();
		$this->loader->add_filter( 'block_categories_all', $blocks, 'add_category' );

		$opening_hours = new Chairit_Opening_Hours_Block();
		$this->loader->add_action( 'init', $opening_hours, 'register' );
		$this->loader->add_action( 'enqueue_block_editor_assets', $opening_hours, 'editor_data' );

		$price_list = new Chairit_Price_List_Block();
		$this->loader->add_action( 'init', $price_list, 'register' );
		$this->loader->add_action( 'enqueue_block_editor_assets', $price_list, 'editor_data' );

		$team = new Chairit_Team_Block();
		$this->loader->add_action( 'init', $team, 'register' );
		$this->loader->add_action( 'enqueue_block_editor_assets', $team, 'editor_data' );

		// Online boeken: blok, REST-API en e-mails.
		$booking_block = new Chairit_Booking_Block();
		$this->loader->add_action( 'init', $booking_block, 'register' );
		$this->loader->add_action( 'enqueue_block_editor_assets', $booking_block, 'editor_data' );

		$booking_api = new Chairit_Booking_Api();
		$this->loader->add_action( 'rest_api_init', $booking_api, 'register_routes' );

		// Teamagenda voor medewerkers: rol en rechten, blok en REST-API.
		Chairit_Agenda::register();

		$agenda_block = new Chairit_Agenda_Block();
		$this->loader->add_action( 'init', $agenda_block, 'register' );
		$this->loader->add_action( 'enqueue_block_editor_assets', $agenda_block, 'editor_data' );
		$this->loader->add_action( 'template_redirect', $agenda_block, 'protect_page' );

		$agenda_api = new Chairit_Agenda_Api();
		$this->loader->add_action( 'rest_api_init', $agenda_api, 'register_routes' );

		$mailer = new Chairit_Mailer();
		$mailer->register();

		// Klanten: privacytools van WordPress en opruimen na de bewaartermijn.
		$privacy = new Chairit_Privacy();
		$privacy->register();
	}

	/**
	 * Registreert alle hooks bij WordPress.
	 */
	public function run() {
		$this->loader->run();
	}
}
