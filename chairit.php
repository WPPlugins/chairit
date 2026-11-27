<?php

/**
 * Plugin Name:       ChairIt – Salon Booking & Appointment Scheduling
 * Plugin URI:        https://chair-it.nl
 * Description:       Online booking and appointment management for hair salons, barbershops and beauty, nail and lash studios.
 * Version:           1.1.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Ton Bogers
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       chairit
 * Domain Path:       /languages
 *
 * @package ChairIt
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( function_exists( 'chairit_fs' ) ) {
    // De gratis en de Pro-versie tegelijk actief: Freemius zet de andere uit.
    chairit_fs()->set_basename( false, __FILE__ );
} else {
    defined( 'CHAIRIT_VERSION' ) || define( 'CHAIRIT_VERSION', '1.1.2' );
    defined( 'CHAIRIT_PLUGIN_DIR' ) || define( 'CHAIRIT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
    defined( 'CHAIRIT_PLUGIN_URL' ) || define( 'CHAIRIT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
    defined( 'CHAIRIT_PLUGIN_FILE' ) || define( 'CHAIRIT_PLUGIN_FILE', __FILE__ );
    defined( 'CHAIRIT_TEXT_DOMAIN' ) || define( 'CHAIRIT_TEXT_DOMAIN', 'chairit' );
    // Deze if moet blijven: zonder wordt chairit_fs() vooraf gedeclareerd en klopt function_exists() hierboven niet.
    if ( !function_exists( 'chairit_fs' ) ) {
        /**
         * Freemius: licenties, updates en betalingen van ChairIt Pro. Er gaan geen gegevens naar
         * Freemius zonder toestemming van de gebruiker (opt-in).
         *
         * @return Freemius
         */
        function chairit_fs() {
            global $chairit_fs;
            if ( !isset( $chairit_fs ) ) {
                require_once CHAIRIT_PLUGIN_DIR . 'freemius/start.php';
                $chairit_fs = fs_dynamic_init( array(
                    'id'               => '40546',
                    'slug'             => 'chairit',
                    'premium_slug'     => 'chairit-pro',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_24ddc217425d793ac9f124cad71cb',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug'       => 'chairit',
                        'parent'     => array(
                            'slug' => 'chairit-agenda',
                        ),
                        'first-path' => 'admin.php?page=chairit-settings',
                        'pricing'    => false,
                        'contact'    => false,
                        'support'    => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            //end if
            return $chairit_fs;
        }

        chairit_fs();
        do_action( 'chairit_fs_loaded' );
    }
    //end if
    require_once CHAIRIT_PLUGIN_DIR . 'includes/chairit-functions.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-features.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-db.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-repository.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-opening-hours.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-locations.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-schedules.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-staff.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-format.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-settings.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-service-categories.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-services.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-appointments.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-time-blocks.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-booking.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-clients.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-privacy.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-mailer.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-booking-api.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-agenda.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-agenda-api.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-activator.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-deactivator.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-uninstaller.php';
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit-freemius.php';
    register_activation_hook( __FILE__, array('Chairit_Activator', 'activate') );
    register_deactivation_hook( __FILE__, array('Chairit_Deactivator', 'deactivate') );
    Chairit_Freemius::register( chairit_fs() );
    require_once CHAIRIT_PLUGIN_DIR . 'includes/class-chairit.php';
    chairit_run();
}
//end if