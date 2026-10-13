<?php
/**
 * Voorproefjes van Pro-functies in het beheer (gratis versie).
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Toont op de eigen pagina's van ChairIt welke Pro-functies er zijn: grijs, met een label Pro en een link
 * naar de pagina "ChairIt Pro". Alleen weergave: de velden hebben geen name en staan uit, er wordt niets
 * opgeslagen of verwerkt (geen "trialware"). Met Pro verdwijnen ze en toont Pro de echte instellingen.
 */
class Chairit_Admin_Pro_Previews {

	/**
	 * Koppelt de voorproefjes aan de instellingen en de klantenpagina.
	 */
	public function register() {
		// Na Pro (prioriteit 10), zodat een voorproefje alleen verschijnt als Pro de sectie niet toont.
		add_action( 'chairit_register_settings', array( $this, 'settings' ), 20 );
		add_action( 'chairit_clients_title_actions', array( $this, 'export_button' ), 20 );
	}

	/**
	 * Grijze secties in de instellingen.
	 */
	public function settings() {
		if ( ! Chairit_Features::can( 'reminders' ) && ! Chairit_Features::can( 'noshow_rule' ) ) {
			add_settings_section( 'chairit_noshow_preview', $this->title( __( 'No-shows', 'chairit' ) ), array( $this, 'render_noshow' ), Chairit_Admin::SETTINGS_SLUG );
		}
		if ( ! Chairit_Features::can( 'review_emails' ) ) {
			add_settings_section( 'chairit_reviews_preview', $this->title( __( 'Thank-you email and reviews', 'chairit' ) ), array( $this, 'render_reviews' ), Chairit_Admin::SETTINGS_SLUG );
		}
		if ( ! Chairit_Features::can( 'online_payments' ) ) {
			add_settings_section( 'chairit_payments_preview', $this->title( __( 'Online payments', 'chairit' ) ), array( $this, 'render_payments' ), Chairit_Admin::SETTINGS_SLUG );
		}
		if ( ! Chairit_Features::can( 'sms' ) ) {
			add_settings_section( 'chairit_sms_preview', $this->title( __( 'SMS', 'chairit' ) ), array( $this, 'render_sms' ), Chairit_Admin::SETTINGS_SLUG );
		}
		if ( ! Chairit_Features::can( 'email_templates' ) ) {
			add_settings_section( 'chairit_emails_preview', $this->title( __( 'Emails', 'chairit' ) ), array( $this, 'render_emails' ), Chairit_Admin::SETTINGS_SLUG );
		}
	}

	/**
	 * Titel van een sectie met het label Pro.
	 *
	 * @param string $title Titel.
	 * @return string HTML.
	 */
	private function title( $title ) {
		return esc_html( $title ) . ' <span class="chairit-pro-badge">' . esc_html__( 'Pro', 'chairit' ) . '</span>';
	}

	/**
	 * Voorproefje: no-shows (herinneringen en de no-show-regel).
	 */
	public function render_noshow() {
		$this->open( __( 'Fewer empty chairs: remind clients of their appointment, and limit online booking for clients who did not show up before.', 'chairit' ) );
		$this->row( __( 'Reminder', 'chairit' ), $this->number( 48 ) . ' ' . esc_html__( 'hours before the appointment', 'chairit' ) );
		$this->row( __( 'After', 'chairit' ), $this->number( 2 ) . ' ' . esc_html__( 'no-shows', 'chairit' ) );
		$this->row(
			__( 'Then the client', 'chairit' ),
			$this->radio( __( 'can only request appointments', 'chairit' ), true ) . $this->radio( __( 'cannot book online', 'chairit' ), false )
		);
		$this->close();
	}

	/**
	 * Voorproefje: bedankmail met reviewverzoek.
	 */
	public function render_reviews() {
		$this->open( __( 'After the appointment, clients receive a short thank-you with a button to leave a review. Regular clients receive it at most once every 30 days. You can change the text under Emails.', 'chairit' ) );
		$this->row( __( 'Send', 'chairit' ), $this->number( 3 ) . ' ' . esc_html__( 'hours after the appointment', 'chairit' ) );
		$this->row( __( 'Review link', 'chairit' ), '<input type="url" class="regular-text" disabled placeholder="https://g.page/r/…/review">' );
		$this->close();
	}

	/**
	 * Voorproefje: online betalen.
	 */
	public function render_payments() {
		$this->open( __( 'Clients can pay for their treatment when booking: with iDEAL, Bancontact, card and other methods you enable in Mollie. The money goes straight to your own Mollie account. When a client cancels in time, or you cancel or decline an appointment, ChairIt refunds the payment. Treatments with a "from" price or a price on request are always paid at the salon.', 'chairit' ) );
		$this->row( __( 'Online payments', 'chairit' ), '<label><input type="checkbox" disabled> ' . esc_html__( 'Clients can pay online when booking', 'chairit' ) . '</label>' );
		$this->row( __( 'Mollie API key', 'chairit' ), '<input type="text" class="regular-text" disabled placeholder="live_… / test_…">' );
		$this->row(
			__( 'Pay in advance', 'chairit' ),
			$this->radio( __( 'Nobody: clients choose', 'chairit' ), true ) . $this->radio( __( 'New clients', 'chairit' ), false ) . $this->radio( __( 'Clients who did not show up before', 'chairit' ), false ) . $this->radio( __( 'Everyone', 'chairit' ), false )
		);
		$this->close();
	}

	/**
	 * Voorproefje: sms met eigen triggers.
	 */
	public function render_sms() {
		$this->open( __( 'Send text messages at moments you choose, such as a reminder 24 hours before the appointment, a thank-you after the visit, or a message when an appointment is confirmed or cancelled. With your own text, via your own account at Twilio.', 'chairit' ) );
		$this->row( __( 'When', 'chairit' ), $this->number( 24 ) . ' ' . esc_html__( 'hours before the appointment', 'chairit' ) );
		$this->row( __( 'Text', 'chairit' ), '<textarea class="large-text" rows="2" disabled>' . esc_textarea( __( 'Hi {client_name}, this is a reminder of your appointment at {site_name} on {date} at {time}. Can’t make it? {link}', 'chairit' ) ) . '</textarea>' );
		$this->row( '', '<button type="button" class="button" disabled>' . esc_html__( 'Add trigger', 'chairit' ) . '</button>' );
		$this->close();
	}

	/**
	 * Voorproefje: eigen e-mailteksten en logo.
	 */
	public function render_emails() {
		$template = Chairit_Mailer::templates()['client_confirmed'];
		$this->open( __( 'Write the emails in your own words: change the subject, heading and text of every email to clients and to the salon, put your logo above them, and send yourself a test email.', 'chairit' ) );
		$this->row( __( 'Logo above the emails', 'chairit' ), '<button type="button" class="button" disabled>' . esc_html__( 'Choose logo', 'chairit' ) . '</button>' );
		$this->row( __( 'Subject', 'chairit' ), '<input type="text" class="large-text" disabled value="' . esc_attr( $template['subject'] ) . '">' );
		$this->row( __( 'Text', 'chairit' ), '<textarea class="large-text" rows="3" disabled>' . esc_textarea( $template['body'] ) . '</textarea>' );
		$this->row( '', '<button type="button" class="button" disabled>' . esc_html__( 'Save and send test email', 'chairit' ) . '</button>' );
		$this->close();
	}

	/**
	 * Uitgeschakelde knop "Nieuwsbrief exporteren" op de klantenpagina.
	 */
	public function export_button() {
		if ( Chairit_Features::can( 'newsletter_export' ) ) {
			return;
		}
		printf(
			' <a href="%1$s" class="page-title-action chairit-pro-preview-action" title="%2$s">%3$s <span class="chairit-pro-badge">%4$s</span></a>',
			esc_url( self::upgrade_url() ),
			esc_attr__( 'Available in ChairIt Pro', 'chairit' ),
			esc_html__( 'Export newsletter list (CSV)', 'chairit' ),
			esc_html__( 'Pro', 'chairit' )
		);
	}

	/**
	 * Pagina "ChairIt Pro".
	 *
	 * @return string
	 */
	private static function upgrade_url() {
		return admin_url( 'admin.php?page=' . Chairit_Admin::UPGRADE_SLUG );
	}

	/**
	 * Begin van een voorproefje: uitleg en een link naar Pro.
	 *
	 * @param string $intro Uitleg.
	 */
	private function open( $intro ) {
		printf(
			'<div class="chairit-pro-preview"><p>%1$s</p><p class="chairit-pro-preview__cta"><a href="%2$s">%3$s</a></p><table class="form-table chairit-pro-preview__fields" role="presentation" aria-hidden="true"><tbody>',
			esc_html( $intro ),
			esc_url( self::upgrade_url() ),
			esc_html__( 'Available in ChairIt Pro', 'chairit' )
		);
	}

	/**
	 * Einde van een voorproefje.
	 */
	private function close() {
		echo '</tbody></table></div>';
	}

	/**
	 * Rij met een label en (uitgeschakelde) velden.
	 *
	 * @param string $label Label.
	 * @param string $html  Velden (al ge-escaped).
	 */
	private function row( $label, $html ) {
		printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( $label ), $html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Opgebouwd met esc_*.
	}

	/**
	 * Uitgeschakeld getalveld.
	 *
	 * @param int $value Voorbeeldwaarde.
	 * @return string
	 */
	private function number( $value ) {
		return sprintf( '<input type="number" class="small-text" value="%d" disabled>', (int) $value );
	}

	/**
	 * Uitgeschakelde keuze.
	 *
	 * @param string $label   Label.
	 * @param bool   $checked Gekozen.
	 * @return string
	 */
	private function radio( $label, $checked ) {
		return sprintf( '<label style="display:block;margin-bottom:6px"><input type="radio" disabled%1$s> %2$s</label>', $checked ? ' checked' : '', esc_html( $label ) );
	}
}
