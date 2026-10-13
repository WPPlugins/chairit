<?php
/**
 * Publieke kant.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Publieke kant: assets en shortcode [chairit].
 */
class Chairit_Public {

	/**
	 * Registreert CSS en JS; de shortcode laadt ze pas als hij op de pagina staat.
	 */
	public function register_assets() {
		wp_register_style( 'chairit-public', CHAIRIT_PLUGIN_URL . 'public/css/chairit-public.css', array(), chairit_asset_version( 'public/css/chairit-public.css' ) );
		wp_register_script( 'chairit-public', CHAIRIT_PLUGIN_URL . 'public/js/chairit-public.js', array(), chairit_asset_version( 'public/js/chairit-public.js' ), true );
	}

	/**
	 * Registreert de shortcodes.
	 */
	public function register_shortcodes() {
		add_shortcode( 'chairit', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Toont de shortcode [chairit].
	 *
	 * @param array|string $atts Shortcode-attributen.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$settings = get_option( 'chairit_settings', array() );
		if ( empty( $settings['enabled'] ) ) {
			return '';
		}

		$atts = shortcode_atts( array(), $atts, 'chairit' );

		wp_enqueue_style( 'chairit-public' );
		wp_enqueue_script( 'chairit-public' );

		return '<div class="chairit">' . esc_html__( 'ChairIt will appear here.', 'chairit' ) . '</div>';
	}
}
