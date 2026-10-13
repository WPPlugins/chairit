<?php
/**
 * Koppeling met Freemius.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sluit Freemius aan op de hooks van ChairIt: opruimen bij verwijderen en de koop- en proeflinks
 * op de pagina "ChairIt Pro". De licentie zelf controleert de Pro-code.
 */
class Chairit_Freemius {

	/**
	 * Of ChairIt Pro te koop is: in het Freemius-dashboard staat een zichtbaar betaald plan met prijzen
	 * ("Release plans to users" aan) en de Pro-versie is uitgerold. Zonder zo'n plan crasht de prijspagina
	 * van Freemius (lege pagina); zet dit dan op false om de koopknoppen te verbergen.
	 * Overschrijven kan met de constante CHAIRIT_PRO_FOR_SALE (wp-config.php) of het filter chairit_pro_for_sale.
	 */
	const PRO_FOR_SALE = true;

	/**
	 * Freemius-object (of een vervanger in tests).
	 *
	 * @var Freemius|object
	 */
	private static $fs;

	/**
	 * Meldt de koppelingen aan.
	 *
	 * @param Freemius|object $fs Freemius-object van chairit_fs().
	 */
	public static function register( $fs ) {
		self::$fs = $fs;

		// Freemius registreert zelf de uninstall-hook (daarom geen uninstall.php).
		$fs->add_action( 'after_uninstall', array( 'Chairit_Uninstaller', 'uninstall' ) );

		// Geen "Upgrade"-menuknop en -link bij de plugin zolang er niets te koop is.
		$fs->add_filter( 'is_pricing_page_visible', array( __CLASS__, 'pricing_page_visible' ) );

		// Prijs per jaar tonen (€ 69 / year) in plaats van het jaarbedrag omgerekend naar per maand.
		$fs->add_filter( 'pricing/show_annual_in_monthly', '__return_false' );

		add_filter( 'chairit_upgrade_url', array( __CLASS__, 'upgrade_url' ) );
		add_filter( 'chairit_trial_url', array( __CLASS__, 'trial_url' ) );
	}

	/**
	 * Is ChairIt Pro te koop (is er een betaald plan met prijzen in Freemius)?
	 *
	 * @return bool
	 */
	public static function pro_for_sale() {
		$for_sale = defined( 'CHAIRIT_PRO_FOR_SALE' ) ? (bool) CHAIRIT_PRO_FOR_SALE : self::PRO_FOR_SALE;

		/**
		 * Of ChairIt Pro te koop is (en de Freemius-prijspagina dus gebruikt kan worden).
		 *
		 * @param bool $for_sale Standaard Chairit_Freemius::PRO_FOR_SALE.
		 */
		return (bool) apply_filters( 'chairit_pro_for_sale', $for_sale );
	}

	/**
	 * Freemius-filter: toon de prijspagina (menuknop "Upgrade" en link bij de plugin) alleen als Pro te koop is.
	 *
	 * @param bool $visible Waarde van Freemius.
	 * @return bool
	 */
	public static function pricing_page_visible( $visible ) {
		return $visible && self::pro_for_sale();
	}

	/**
	 * Prijspagina van Freemius (kopen), of $url als Pro nog niet te koop is.
	 *
	 * @param string $url Huidige waarde.
	 * @return string
	 */
	public static function upgrade_url( $url ) {
		if ( ! self::$fs || ! self::pro_for_sale() ) {
			return $url;
		}
		return (string) self::$fs->get_upgrade_url();
	}

	/**
	 * Proefperiode starten, alleen als Pro te koop is en er in Freemius een proefperiode is ingesteld.
	 *
	 * @param string $url Huidige waarde.
	 * @return string
	 */
	public static function trial_url( $url ) {
		if ( ! self::$fs || ! self::pro_for_sale() || ! self::$fs->has_trial_plan() || self::$fs->is_trial_utilized() ) {
			return $url;
		}
		return (string) self::$fs->get_trial_url();
	}
}
