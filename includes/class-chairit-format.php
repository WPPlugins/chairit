<?php
/**
 * Weergave van bedragen en tijdsduur.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bedragen en tijdsduur in de taal en valuta van de site.
 */
class Chairit_Format {

	const DEFAULT_CURRENCY = 'EUR';

	/**
	 * Valuta's waaruit gekozen kan worden (ISO 4217).
	 *
	 * @return string[] Code => symbool.
	 */
	public static function currencies() {
		return array(
			'EUR' => '€',
			'USD' => '$',
			'GBP' => '£',
			'CHF' => 'CHF',
			'SEK' => 'kr',
			'NOK' => 'kr',
			'DKK' => 'kr',
			'PLN' => 'zł',
			'CZK' => 'Kč',
			'HUF' => 'Ft',
			'RON' => 'lei',
			'TRY' => '₺',
			'CAD' => '$',
			'AUD' => '$',
			'NZD' => '$',
			'ZAR' => 'R',
			'JPY' => '¥',
			'INR' => '₹',
			'BRL' => 'R$',
			'MXN' => '$',
		);
	}

	/**
	 * Ingestelde valuta.
	 *
	 * @return string ISO-code.
	 */
	public static function currency() {
		$settings = get_option( 'chairit_settings', array() );
		$currency = isset( $settings['currency'] ) ? $settings['currency'] : self::DEFAULT_CURRENCY;
		return array_key_exists( $currency, self::currencies() ) ? $currency : self::DEFAULT_CURRENCY;
	}

	/**
	 * Bedrag in de valuta en taal van de site; hele bedragen zonder decimalen ("€ 35", "€ 42,50").
	 *
	 * @param float       $amount   Bedrag.
	 * @param string|null $currency ISO-code, standaard de ingestelde valuta.
	 * @return string
	 */
	public static function money( $amount, $currency = null ) {
		$currency = null === $currency ? self::currency() : $currency;
		$amount   = (float) $amount;
		$decimals = abs( $amount - round( $amount ) ) < 0.005 ? 0 : 2;

		if ( class_exists( 'NumberFormatter' ) ) {
			$formatter = new NumberFormatter( determine_locale(), NumberFormatter::CURRENCY );
			$formatter->setAttribute( NumberFormatter::FRACTION_DIGITS, $decimals );
			$formatted = $formatter->formatCurrency( $amount, $currency );
			if ( false !== $formatted ) {
				return $formatted;
			}
		}

		$symbols = self::currencies();
		return $symbols[ $currency ] . ' ' . number_format_i18n( $amount, $decimals );
	}

	/**
	 * Prijs van een behandeling volgens de prijssoort.
	 *
	 * @param float|null $price      Bedrag.
	 * @param string     $price_type fixed, from of on_request.
	 * @return string
	 */
	public static function price( $price, $price_type ) {
		if ( 'on_request' === $price_type || null === $price || '' === $price ) {
			return __( 'On request', 'chairit' );
		}
		if ( 'from' === $price_type ) {
			/* translators: %s: price, e.g. "€ 35". */
			return sprintf( __( 'from %s', 'chairit' ), self::money( $price ) );
		}
		return self::money( $price );
	}

	/**
	 * Tijdsduur, bijv. "45 min" of "1 h 15 min".
	 *
	 * @param int $minutes Minuten.
	 * @return string
	 */
	public static function duration( $minutes ) {
		$minutes = max( 0, (int) $minutes );
		$hours   = intdiv( $minutes, 60 );
		$rest    = $minutes % 60;

		if ( 0 === $hours ) {
			/* translators: %d: number of minutes. */
			return sprintf( __( '%d min', 'chairit' ), $rest );
		}
		if ( 0 === $rest ) {
			/* translators: %d: number of hours. */
			return sprintf( __( '%d h', 'chairit' ), $hours );
		}
		/* translators: 1: number of hours, 2: number of minutes. */
		return sprintf( __( '%1$d h %2$d min', 'chairit' ), $hours, $rest );
	}
}
