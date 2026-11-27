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
			'messages'          => array(
				'tier'  => 'pro',
				'label' => __( 'Message centre: your own emails and text messages at moments you choose, such as a reminder 48 hours before or an invitation 60 days after the visit, with your own email design and a log', 'chairit' ),
			),
			'noshow_rule'       => array(
				'tier'  => 'pro',
				'label' => __( 'No-show rule: repeat no-shows can only request appointments, or cannot book online', 'chairit' ),
			),
			'newsletter_export' => array(
				'tier'  => 'pro',
				'label' => __( 'Export newsletter subscribers (CSV)', 'chairit' ),
			),
			'sms'               => array(
				'tier'  => 'pro',
				'label' => __( 'Text messages (SMS) via Twilio, sent from the message centre', 'chairit' ),
			),
			'online_payments'   => array(
				'tier'  => 'pro',
				'label' => __( 'Online payments with Mollie or Stripe when booking, with automatic refunds when clients cancel in time', 'chairit' ),
			),
			'gift_cards'        => array(
				'tier'  => 'pro',
				'label' => __( 'Gift cards: sell them on your website or at the desk, and let clients pay with them when booking online', 'chairit' ),
			),
			'discount_codes'    => array(
				'tier'  => 'pro',
				'label' => __( 'Discount codes with your own rules, and personal codes in birthday, anniversary, comeback and campaign messages', 'chairit' ),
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
