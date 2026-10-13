<?php
/**
 * Gratis en Pro.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eén plek voor de vraag "mag deze installatie dit?".
 *
 * - Gratis functies zijn altijd beschikbaar.
 * - Pro-functies staan in de map pro__premium_only/. Freemius haalt die map uit de gratis
 *   versie (WordPress.org), dus daar bestaat de code niet eens (geen "trialware").
 * - In de Pro-versie hangt het van de licentie af: pro__premium_only/ koppelt het filter
 *   chairit_is_pro aan Freemius (tot die er is: altijd aan).
 *
 * Gratis code vraagt alleen Chairit_Features::can( 'naam' ) en verwijst nooit naar Pro-klassen.
 */
class Chairit_Features {

	/**
	 * Alle functies die tussen gratis en Pro verschillen.
	 *
	 * @return array[] naam => tier (free/pro), label.
	 */
	public static function all() {
		return array(
			'locations_block'   => array(
				'tier'  => 'pro',
				'label' => __( 'Locations block with photo, "open now", route and booking button', 'chairit' ),
			),
			'statistics'        => array(
				'tier'  => 'pro',
				'label' => __( 'Statistics: revenue, occupancy, busiest times, staff performance and CSV export', 'chairit' ),
			),
			'reminders'         => array(
				'tier'  => 'pro',
				'label' => __( 'Reminder emails with a cancel button', 'chairit' ),
			),
			'review_emails'     => array(
				'tier'  => 'pro',
				'label' => __( 'Thank-you email after the visit, with an invitation to leave a review', 'chairit' ),
			),
			'noshow_rule'       => array(
				'tier'  => 'pro',
				'label' => __( 'No-show rule: repeat no-shows can only request appointments, or cannot book online', 'chairit' ),
			),
			'newsletter_export' => array(
				'tier'  => 'pro',
				'label' => __( 'Export newsletter subscribers (CSV)', 'chairit' ),
			),
			'email_templates'   => array(
				'tier'  => 'pro',
				'label' => __( 'Your own email texts and logo, with a test email', 'chairit' ),
			),
			'sms'               => array(
				'tier'  => 'pro',
				'label' => __( 'Text messages (SMS) via Twilio: set your own triggers, such as a reminder 24 hours before', 'chairit' ),
			),
			'online_payments'   => array(
				'tier'  => 'pro',
				'label' => __( 'Online payments with Mollie when booking, with automatic refunds when clients cancel in time', 'chairit' ),
			),
		);
	}

	/**
	 * Is dit de Pro-versie met een geldige licentie?
	 *
	 * @return bool
	 */
	public static function is_pro() {
		/**
		 * Pro-versie actief (en gelicentieerd). Alleen pro__premium_only/ zet dit aan.
		 *
		 * @param bool $is_pro Standaard false.
		 */
		return (bool) apply_filters( 'chairit_is_pro', false );
	}

	/**
	 * Mag deze functie gebruikt worden?
	 *
	 * @param string $feature Naam uit all(); onbekende namen gelden als gratis.
	 * @return bool
	 */
	public static function can( $feature ) {
		$features = self::all();
		if ( ! isset( $features[ $feature ] ) || 'pro' !== $features[ $feature ]['tier'] ) {
			return true;
		}
		return self::is_pro();
	}

	/**
	 * Omschrijvingen van de Pro-functies (voor de pagina "ChairIt Pro").
	 *
	 * @return string[] naam => omschrijving.
	 */
	public static function pro_labels() {
		$labels = array();
		foreach ( self::all() as $name => $feature ) {
			if ( 'pro' === $feature['tier'] ) {
				$labels[ $name ] = $feature['label'];
			}
		}
		return $labels;
	}
}
