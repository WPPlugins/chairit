<?php
/**
 * Instellingen van ChairIt.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Leest de instellingen (optie chairit_settings) met standaardwaarden.
 */
class Chairit_Settings {

	const OPTION = 'chairit_settings';

	const CONFIRMATION_MODES = array( 'auto', 'manual' );
	const SLOT_INTERVALS     = array( 5, 10, 15, 20, 30, 60 );

	/**
	 * Standaardwaarden.
	 *
	 * @return array
	 */
	public static function defaults() {
		/**
		 * Standaardwaarden, aan te vullen door Pro.
		 *
		 * @param array $defaults Standaardwaarden.
		 */
		return apply_filters(
			'chairit_settings_defaults',
			array(
				'enabled'          => 1,
				'currency'         => Chairit_Format::DEFAULT_CURRENCY,
				'confirmation'     => 'auto',
				'cancel_hours'     => 24,
				'min_notice_hours' => 2,
				'booking_days'     => 60,
				'slot_interval'    => 15,
				'notify_email'     => '',
				'phone_required'   => 0,
				'newsletter_optin' => 1,
				'retention_months' => 24,
			)
		);
	}

	/**
	 * Alle instellingen, aangevuld met standaardwaarden.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Eén instelling.
	 *
	 * @param string $key Sleutel.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * E-mailadres voor meldingen aan de salon (standaard het beheerdersadres).
	 *
	 * @return string
	 */
	public static function notify_email() {
		$email = (string) self::get( 'notify_email' );
		return is_email( $email ) ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * Moet de salon afspraken eerst goedkeuren?
	 *
	 * @return bool
	 */
	public static function needs_approval() {
		return 'manual' === self::get( 'confirmation' );
	}

	/**
	 * Controleert en schoont de instellingen op; onbekende sleutels vervallen.
	 *
	 * @param mixed $input Ruwe invoer.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$currency = isset( $input['currency'] ) ? strtoupper( sanitize_key( $input['currency'] ) ) : '';
		$interval = isset( $input['slot_interval'] ) ? (int) $input['slot_interval'] : $defaults['slot_interval'];
		$email    = isset( $input['notify_email'] ) ? sanitize_email( $input['notify_email'] ) : '';

		$clean = array(
			'enabled'          => empty( $input['enabled'] ) ? 0 : 1,
			'currency'         => array_key_exists( $currency, Chairit_Format::currencies() ) ? $currency : $defaults['currency'],
			'confirmation'     => isset( $input['confirmation'] ) && in_array( $input['confirmation'], self::CONFIRMATION_MODES, true ) ? $input['confirmation'] : $defaults['confirmation'],
			'cancel_hours'     => isset( $input['cancel_hours'] ) ? min( 720, max( 0, (int) $input['cancel_hours'] ) ) : $defaults['cancel_hours'],
			'min_notice_hours' => isset( $input['min_notice_hours'] ) ? min( 720, max( 0, (int) $input['min_notice_hours'] ) ) : $defaults['min_notice_hours'],
			'booking_days'     => isset( $input['booking_days'] ) ? min( 365, max( 1, (int) $input['booking_days'] ) ) : $defaults['booking_days'],
			'slot_interval'    => in_array( $interval, self::SLOT_INTERVALS, true ) ? $interval : $defaults['slot_interval'],
			'notify_email'     => is_email( $email ) ? $email : '',
			'phone_required'   => empty( $input['phone_required'] ) ? 0 : 1,
			'newsletter_optin' => empty( $input['newsletter_optin'] ) ? 0 : 1,
			'retention_months' => isset( $input['retention_months'] ) ? min( 120, max( 0, (int) $input['retention_months'] ) ) : $defaults['retention_months'],
		);

		/**
		 * Opgeschoonde instellingen, aan te vullen door Pro (onbekende sleutels vervallen).
		 *
		 * @param array $clean    Opgeschoonde instellingen.
		 * @param array $input    Ruwe invoer.
		 * @param array $defaults Standaardwaarden.
		 */
		return apply_filters( 'chairit_sanitize_settings', $clean, $input, $defaults );
	}
}
