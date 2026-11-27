<?php
/**
 * Deactivatie.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wordt uitgevoerd bij deactivatie van de plugin.
 * Data blijft bewaard; opruimen gebeurt in Chairit_Uninstaller.
 */
class Chairit_Deactivator {

	/**
	 * Ruimt geplande cron-events op.
	 */
	public static function deactivate() {
		Chairit_Privacy::unschedule();
		// Herinneringen, bedankmails, betalingen en sms (Pro); ook opruimen als de Pro-code er niet (meer) is.
		wp_clear_scheduled_hook( 'chairit_send_reminders' );
		wp_clear_scheduled_hook( 'chairit_send_review_emails' );
		wp_clear_scheduled_hook( 'chairit_check_payments' );
		wp_clear_scheduled_hook( 'chairit_send_sms' );
		wp_clear_scheduled_hook( 'chairit_send_messages' );
	}
}
