<?php
/**
 * Algemene functies van ChairIt.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Versie voor CSS/JS: pluginversie plus wijzigingstijd, zodat browsers na een wijziging het nieuwe bestand laden.
 *
 * @param string $path Pad binnen de plugin, bijv. 'blocks/booking/view.js'.
 * @return string
 */
function chairit_asset_version( $path ) {
	$file = CHAIRIT_PLUGIN_DIR . $path;
	return file_exists( $file ) ? CHAIRIT_VERSION . '.' . filemtime( $file ) : CHAIRIT_VERSION;
}

/**
 * Start de plugin.
 */
function chairit_run() {
	$plugin = new Chairit();
	$plugin->run();
}
