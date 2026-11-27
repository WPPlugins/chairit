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
		if ( ! Chairit_Features::can( 'noshow_rule' ) ) {
			add_settings_section( 'chairit_noshow_preview', $this->title( __( 'No-shows', 'chairit' ) ), array( $this, 'render_noshow' ), Chairit_Admin::SETTINGS_SLUG );
		}
		if ( ! Chairit_Features::can( 'messages' ) ) {
			add_settings_section( 'chairit_messages_preview', $this->title( __( 'Message centre', 'chairit' ) ), array( $this, 'render_messages' ), Chairit_Admin::SETTINGS_SLUG );
		}
		if ( ! Chairit_Features::can( 'online_payments' ) ) {
			add_settings_section( 'chairit_payments_preview', $this->title( __( 'Online payments', 'chairit' ) ), array( $this, 'render_payments' ), Chairit_Admin::SETTINGS_SLUG );
		}
		if ( ! Chairit_Features::can( 'gift_cards' ) ) {
			add_settings_section( 'chairit_gift_cards_preview', $this->title( __( 'Gift cards', 'chairit' ) ), array( $this, 'render_gift_cards' ), Chairit_Admin::SETTINGS_SLUG );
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
	 * Voorproefje: de no-show-regel.
	 */
	public function render_noshow() {
		$this->open( __( 'Limit online booking for clients who did not show up before.', 'chairit' ) );
		$this->row( __( 'After', 'chairit' ), $this->number( 2 ) . ' ' . esc_html__( 'no-shows', 'chairit' ) );
		$this->row(
			__( 'Then the client', 'chairit' ),
			$this->radio( __( 'can only request appointments', 'chairit' ), true ) . $this->radio( __( 'cannot book online', 'chairit' ), false )
		);
		$this->close();
	}

	/**
	 * Voorproefje: online betalen.
	 */
	public function render_payments() {
		$this->open( __( 'Clients can pay for their treatment when booking. The money goes straight to your own Mollie or Stripe account. When a client cancels in time, or you cancel or decline an appointment, ChairIt refunds the payment. Treatments with a "from" price or a price on request are always paid at the salon.', 'chairit' ) );
		$this->row( __( 'Online payments', 'chairit' ), '<label><input type="checkbox" disabled> ' . esc_html__( 'Clients can pay online when booking', 'chairit' ) . '</label>' );
		$this->row( __( 'Payment provider', 'chairit' ), $this->radio( 'Mollie', true ) . $this->radio( 'Stripe', false ) );
		$this->row( __( 'Mollie API key', 'chairit' ), '<input type="text" class="regular-text" disabled placeholder="live_… / test_…">' );
		$this->row(
			__( 'Pay in advance', 'chairit' ),
			$this->radio( __( 'Nobody: clients choose', 'chairit' ), true ) . $this->radio( __( 'New clients', 'chairit' ), false ) . $this->radio( __( 'Clients who did not show up before', 'chairit' ), false ) . $this->radio( __( 'Everyone', 'chairit' ), false )
		);
		$this->close();
	}

	/**
	 * Voorproefje: het berichtencentrum (e-mail en sms op momenten die de salon kiest).
	 */
	public function render_messages() {
		$this->open( __( 'Send emails and text messages at moments you choose: when an appointment is confirmed or cancelled, a reminder 48 hours before, a thank-you with a review request after the visit, or an invitation to book again 60 days later. In your own words and your own email design, with a log of everything that was sent.', 'chairit' ) );
		$this->row( __( 'When', 'chairit' ), $this->number( 48 ) . ' ' . esc_html__( 'hours before the appointment', 'chairit' ) );
		$this->row( __( 'Send as', 'chairit' ), '<label><input type="checkbox" disabled checked> ' . esc_html__( 'Email', 'chairit' ) . '</label> &nbsp; <label><input type="checkbox" disabled> ' . esc_html__( 'SMS', 'chairit' ) . '</label>' );
		$this->row( __( 'Text', 'chairit' ), '<textarea class="large-text" rows="2" disabled>' . esc_textarea( __( 'Hi {client_name}, this is a reminder of your appointment at {site_name} on {date} at {time}. Can’t make it? {link}', 'chairit' ) ) . '</textarea>' );
		$this->row( '', '<button type="button" class="button" disabled>' . esc_html__( 'Add message', 'chairit' ) . '</button>' );
		$this->close();
	}

	/**
	 * Voorproefje: cadeaubonnen.
	 */
	public function render_gift_cards() {
		$this->open( __( 'Sell gift cards on your website with the Gift card block, or at the desk. Clients pay with a gift card when they book online; whatever is left on the card stays for next time.', 'chairit' ) );
		$this->row( __( 'Sell online', 'chairit' ), '<label><input type="checkbox" disabled> ' . esc_html__( 'Sell gift cards on your website', 'chairit' ) . '</label>' );
		$this->row( __( 'Amounts', 'chairit' ), '<input type="text" class="regular-text" disabled value="25, 50, 75, 100">' );
		$this->row( __( 'Valid for', 'chairit' ), $this->number( 12 ) . ' ' . esc_html__( 'months', 'chairit' ) );
		$this->row( __( 'Booking online', 'chairit' ), '<label><input type="checkbox" disabled checked> ' . esc_html__( 'Clients can pay with a gift card when they book online', 'chairit' ) . '</label>' );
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
