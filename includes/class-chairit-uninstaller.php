<?php
/**
 * Opruimen bij het verwijderen van de plugin.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verwijdert alle data van ChairIt. Freemius roept dit aan via after_uninstall
 * (een uninstall.php zou hun afmeldmoment en feedbackvraag overslaan).
 */
class Chairit_Uninstaller {

	/**
	 * Verwijdert tabellen, opties en de rol Salon staff.
	 */
	public static function uninstall() {
		Chairit_DB::drop_tables();

		delete_option( 'chairit_settings' );
		delete_option( 'chairit_version' );
		delete_option( 'chairit_booking_url' );
		delete_option( 'chairit_email_templates' );
		delete_option( 'chairit_messages' );
		delete_option( 'chairit_email_design' );
		delete_option( 'chairit_sms' );
		delete_option( 'chairit_review_notice' );

		// Rol en recht van de teamagenda.
		remove_role( 'chairit_staff' );
		foreach ( wp_roles()->role_objects as $role ) {
			$role->remove_cap( 'chairit_agenda' );
		}
	}
}
