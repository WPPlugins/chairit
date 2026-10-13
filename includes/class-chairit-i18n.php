<?php
/**
 * Vertalingen.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Laadt de vertalingen van de plugin.
 */
class Chairit_I18n {

	/**
	 * Laadt het text domain uit /languages.
	 */
	public function load_plugin_textdomain() {
		load_plugin_textdomain(
			'chairit',
			false,
			dirname( plugin_basename( CHAIRIT_PLUGIN_FILE ) ) . '/languages/'
		);
	}
}
