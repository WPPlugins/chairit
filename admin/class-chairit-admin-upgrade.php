<?php
/**
 * Beheerpagina ChairIt Pro (alleen in de gratis versie).
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rustige pagina met wat Pro extra biedt. Geen meldingen elders in het beheer
 * (richtlijnen van WordPress.org). De koop- en proeflinks komen van Freemius (Chairit_Freemius).
 */
class Chairit_Admin_Upgrade {

	/**
	 * Adres om Pro te kopen of te proberen, of '' als dat (nog) niet bestaat.
	 *
	 * @return string
	 */
	public static function upgrade_url() {
		/**
		 * Koop- of proefpagina van ChairIt Pro (bijv. van Freemius).
		 *
		 * @param string $url Standaard leeg.
		 */
		return (string) apply_filters( 'chairit_upgrade_url', '' );
	}

	/**
	 * Adres om de proefperiode van Pro te starten, of '' als die er niet is (of al gebruikt is).
	 *
	 * @return string
	 */
	public static function trial_url() {
		/**
		 * Proefperiode van ChairIt Pro (bijv. van Freemius).
		 *
		 * @param string $url Standaard leeg.
		 */
		return (string) apply_filters( 'chairit_trial_url', '' );
	}

	/**
	 * Toont de pagina.
	 */
	public function render() {
		if ( ! current_user_can( Chairit_Admin::CAPABILITY ) ) {
			return;
		}

		echo '<div class="wrap chairit-admin chairit-upgrade">';
		printf( '<h1>%s</h1>', esc_html__( 'ChairIt Pro', 'chairit' ) );
		printf( '<p class="chairit-intro">%s</p>', esc_html__( 'Everything in the free version stays free. ChairIt Pro adds tools for growing salons:', 'chairit' ) );

		echo '<ul class="chairit-upgrade__list">';
		foreach ( Chairit_Features::pro_labels() as $name => $label ) {
			printf(
				'<li data-feature="%1$s"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>%2$s</li>',
				esc_attr( $name ),
				esc_html( $label )
			);
		}
		echo '</ul>';

		$url   = self::upgrade_url();
		$trial = self::trial_url();
		if ( '' !== $url ) {
			echo '<p class="chairit-upgrade__actions">';
			if ( '' !== $trial ) {
				printf( '<a class="button button-primary button-hero" href="%1$s">%2$s</a> ', esc_url( $trial ), esc_html__( 'Start free trial', 'chairit' ) );
			}
			printf( '<a class="button button-hero%1$s" href="%2$s">%3$s</a>', esc_attr( '' !== $trial ? '' : ' button-primary' ), esc_url( $url ), esc_html__( 'Upgrade to ChairIt Pro', 'chairit' ) );
			echo '</p>';
		} else {
			printf( '<p class="description">%s</p>', esc_html__( 'ChairIt Pro will be available soon.', 'chairit' ) );
		}
		echo '</div>';
	}
}
