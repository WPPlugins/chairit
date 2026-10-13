<?php
/**
 * Activatie.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wordt uitgevoerd bij activatie van de plugin.
 */
class Chairit_Activator {

	/**
	 * Maakt de tabellen aan, zet standaardinstellingen en een eerste vestiging.
	 */
	public static function activate() {
		Chairit_DB::install();

		add_option( 'chairit_settings', array( 'enabled' => 1 ) );
		update_option( 'chairit_version', CHAIRIT_VERSION );

		self::create_default_location();
	}

	/**
	 * Een salon met één vestiging hoeft zo niet eerst een vestiging aan te maken.
	 */
	private static function create_default_location() {
		$locations = new Chairit_Locations();
		if ( $locations->count() > 0 ) {
			return;
		}

		$name = get_bloginfo( 'name' );
		if ( '' === trim( $name ) ) {
			$name = __( 'Main location', 'chairit' );
		}
		$locations->create( array( 'name' => $name ) );
	}
}
