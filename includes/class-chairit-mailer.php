<?php
/**
 * E-mails bij afspraken.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verstuurt e-mails naar klant en salon als een afspraak wordt gemaakt of van status verandert.
 * Bij een bevestigde afspraak krijgt de klant een agendabestand (.ics) mee.
 * Elke e-mail heeft een sjabloon (templates()); Pro laat de salon de teksten en het logo aanpassen.
 */
class Chairit_Mailer {

	/**
	 * Boeken (voor samenvattingen en annuleerregels).
	 *
	 * @var Chairit_Booking
	 */
	private $booking;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Booking|null $booking Boeken.
	 */
	public function __construct( $booking = null ) {
		$this->booking = $booking instanceof Chairit_Booking ? $booking : new Chairit_Booking();
	}

	/**
	 * Koppelt de e-mails aan de hooks van Chairit_Booking.
	 */
	public function register() {
		add_action( 'chairit_appointment_created', array( $this, 'on_created' ), 10, 2 );
		add_action( 'chairit_appointment_status_changed', array( $this, 'on_status_changed' ), 10, 4 );
		add_action( 'chairit_appointment_rescheduled', array( $this, 'on_rescheduled' ), 10, 3 );
	}

	/**
	 * Standaardsjablonen van alle e-mails, met plaatshouders zoals {client_name} (zie placeholders()).
	 * De teksten zijn vertaalbaar; Pro laat de salon ze aanpassen (filter chairit_email_template).
	 *
	 * @return array[] sleutel => to (client/salon), label, subject, heading, body, ics (agendabestand mee),
	 *                  details (false = zonder de tabel met gegevens van de afspraak).
	 */
	public static function templates() {
		/* translators: %s: first name of the client. */
		$hi = sprintf( __( 'Hi %s,', 'chairit' ), '{client_name}' );

		$templates = array(
			'client_request'          => array(
				'to'      => 'client',
				'label'   => __( 'Request received', 'chairit' ),
				/* translators: %s: name of the site. */
				'subject' => sprintf( __( 'We have received your appointment request – %s', 'chairit' ), '{site_name}' ),
				'heading' => __( 'Thank you for your request', 'chairit' ),
				'body'    => $hi . "\n" . __( 'We will confirm your appointment as soon as possible. You will receive another email when it is confirmed.', 'chairit' ),
			),
			'client_confirmed'        => array(
				'to'      => 'client',
				'label'   => __( 'Appointment confirmed', 'chairit' ),
				/* translators: %s: name of the site. */
				'subject' => sprintf( __( 'Your appointment is confirmed – %s', 'chairit' ), '{site_name}' ),
				'heading' => __( 'See you soon!', 'chairit' ),
				'body'    => $hi . "\n" . __( 'Your appointment is confirmed. The details are below; the attachment adds it to your calendar.', 'chairit' ) . "\n{cancel_note}",
				'ics'     => true,
			),
			'client_rescheduled'      => array(
				'to'      => 'client',
				'label'   => __( 'Appointment changed', 'chairit' ),
				/* translators: %s: name of the site. */
				'subject' => sprintf( __( 'Your appointment has been changed – %s', 'chairit' ), '{site_name}' ),
				'heading' => __( 'Your appointment has been changed', 'chairit' ),
				'body'    => $hi . '
' . __( 'The salon has changed your appointment. The new details are below; the attachment updates your calendar.', 'chairit' ) . '
{cancel_note}',
				'ics'     => true,
			),
			'client_declined'         => array(
				'to'      => 'client',
				'label'   => __( 'Request declined', 'chairit' ),
				/* translators: %s: name of the site. */
				'subject' => sprintf( __( 'Your appointment request – %s', 'chairit' ), '{site_name}' ),
				'heading' => __( 'Unfortunately, this time is not possible', 'chairit' ),
				'body'    => $hi . "\n" . __( 'We are sorry, but we cannot confirm your appointment. Please choose another time or contact us.', 'chairit' ),
			),
			'client_cancelled_client' => array(
				'to'      => 'client',
				'label'   => __( 'Cancelled by the client', 'chairit' ),
				/* translators: %s: name of the site. */
				'subject' => sprintf( __( 'Your appointment has been cancelled – %s', 'chairit' ), '{site_name}' ),
				'heading' => __( 'Your appointment has been cancelled', 'chairit' ),
				'body'    => $hi . "\n" . __( 'You have cancelled this appointment. We hope to see you another time.', 'chairit' ),
			),
			'client_cancelled_salon'  => array(
				'to'      => 'client',
				'label'   => __( 'Cancelled by the salon', 'chairit' ),
				/* translators: %s: name of the site. */
				'subject' => sprintf( __( 'Your appointment has been cancelled – %s', 'chairit' ), '{site_name}' ),
				'heading' => __( 'Your appointment has been cancelled', 'chairit' ),
				'body'    => $hi . "\n" . __( 'The salon has cancelled this appointment. Please contact us to make a new one.', 'chairit' ),
			),
			'salon_request'           => array(
				'to'      => 'salon',
				'label'   => __( 'New appointment request', 'chairit' ),
				/* translators: 1: treatment, 2: client name. */
				'subject' => sprintf( __( 'New appointment request: %1$s – %2$s', 'chairit' ), '{service}', '{client_name}' ),
				'heading' => __( 'New appointment request', 'chairit' ),
				'body'    => __( 'Please confirm or decline this request.', 'chairit' ) . "\n{no_show_note}",
			),
			'salon_new'               => array(
				'to'      => 'salon',
				'label'   => __( 'New appointment', 'chairit' ),
				/* translators: 1: treatment, 2: client name. */
				'subject' => sprintf( __( 'New appointment: %1$s – %2$s', 'chairit' ), '{service}', '{client_name}' ),
				'heading' => __( 'New appointment', 'chairit' ),
				'body'    => __( 'A client has booked an appointment online.', 'chairit' ),
			),
			'salon_cancelled'         => array(
				'to'      => 'salon',
				'label'   => __( 'Appointment cancelled by the client', 'chairit' ),
				/* translators: 1: treatment, 2: client name. */
				'subject' => sprintf( __( 'Cancelled: %1$s – %2$s', 'chairit' ), '{service}', '{client_name}' ),
				'heading' => __( 'Appointment cancelled by the client', 'chairit' ),
				'body'    => __( 'This time is available again.', 'chairit' ),
			),
		);

		/**
		 * Sjablonen van de e-mails, aan te vullen door Pro (bijv. de herinnering).
		 *
		 * @param array[] $templates Sleutel => sjabloon.
		 */
		return (array) apply_filters( 'chairit_email_templates', $templates );
	}

	/**
	 * Plaatshouders in de sjablonen.
	 *
	 * @return string[] Plaatshouder => omschrijving.
	 */
	public static function placeholders() {
		return array(
			'{client_name}'  => __( 'Name of the client', 'chairit' ),
			'{service}'      => __( 'Treatment', 'chairit' ),
			'{date}'         => __( 'Day and date of the appointment', 'chairit' ),
			'{time}'         => __( 'Start time', 'chairit' ),
			'{staff}'        => __( 'Staff member', 'chairit' ),
			'{location}'     => __( 'Location', 'chairit' ),
			'{price}'        => __( 'Price', 'chairit' ),
			'{site_name}'    => __( 'Name of the salon (website)', 'chairit' ),
			'{cancel_note}'  => __( 'Sentence about cancelling (with the button, or by phone when it is too late)', 'chairit' ),
			'{no_show_note}' => __( 'Warning about earlier no-shows (only in emails to the salon)', 'chairit' ),
		);
	}

	/**
	 * Sjabloon zoals het verstuurd wordt (Pro: met de teksten van de salon).
	 *
	 * @param string $key Sleutel uit templates().
	 * @return array|null
	 */
	public static function template( $key ) {
		$templates = self::templates();
		if ( ! isset( $templates[ $key ] ) ) {
			return null;
		}

		/**
		 * Sjabloon van één e-mail (Pro: onderwerp, kop en tekst van de salon).
		 *
		 * @param array  $template Sjabloon (subject, heading, body, …).
		 * @param string $key      Sleutel.
		 */
		$filtered = (array) apply_filters( 'chairit_email_template', $templates[ $key ], $key );
		foreach ( array( 'subject', 'heading', 'body' ) as $field ) {
			if ( isset( $filtered[ $field ] ) && is_string( $filtered[ $field ] ) ) {
				$templates[ $key ][ $field ] = $filtered[ $field ];
			}
		}
		return $templates[ $key ];
	}

	/**
	 * Zin over annuleren: via de knop (als dat nog kan) of telefonisch.
	 *
	 * @param array $summary Samenvatting van de afspraak.
	 * @return string
	 */
	public function cancel_note( array $summary ) {
		if ( $summary['can_cancel'] ) {
			return __( 'Can’t make it? Please cancel with the button below, so someone else can take your spot.', 'chairit' );
		}
		return __( 'Can’t make it? Please let us know as soon as possible, so someone else can take your spot.', 'chairit' );
	}

	/**
	 * Nieuwe afspraak: klant en salon.
	 * Ingepland door de salon (agenda): alleen de klant, en alleen als daarom gevraagd is.
	 *
	 * @param object $appointment Afspraak.
	 * @param array  $context     by (customer of salon) en notify.
	 */
	public function on_created( $appointment, $context = array() ) {
		// Pro: het berichtencentrum verstuurt deze berichten.
		if ( ! self::default_emails() ) {
			return;
		}
		// Eerst online betalen: de mails volgen als de betaling binnen is.
		if ( 'awaiting_payment' === $appointment->status ) {
			return;
		}

		if ( isset( $context['by'] ) && 'salon' === $context['by'] ) {
			if ( ! empty( $context['notify'] ) && 'confirmed' === $appointment->status ) {
				$this->send_template( 'client_confirmed', $appointment );
			}
			return;
		}

		if ( 'pending' === $appointment->status ) {
			$this->send_template( 'client_request', $appointment );
			$this->send_template( 'salon_request', $appointment );
			return;
		}

		$this->send_template( 'client_confirmed', $appointment );
		$this->send_template( 'salon_new', $appointment );
	}

	/**
	 * Status gewijzigd.
	 *
	 * @param object $appointment Afspraak.
	 * @param string $old         Oude status.
	 * @param string $by          salon, customer of system.
	 * @param array  $context     notify = false: de klant geen e-mail sturen (agenda).
	 */
	public function on_status_changed( $appointment, $old, $by = 'salon', $context = array() ) {
		// Pro: het berichtencentrum verstuurt deze berichten.
		if ( ! self::default_emails() ) {
			return;
		}
		if ( isset( $context['notify'] ) && ! $context['notify'] ) {
			return;
		}

		// Na het online betalen nu pas de mails van een nieuwe afspraak; niet betaald: geen mail.
		if ( 'awaiting_payment' === $old ) {
			if ( in_array( $appointment->status, Chairit_Appointments::ACTIVE_STATUSES, true ) ) {
				$this->on_created( $appointment );
			}
			return;
		}

		switch ( $appointment->status ) {
			case 'confirmed':
				// Alleen na een aanvraag; "no-show ongedaan maken" stuurt niets.
				if ( 'pending' === $old ) {
					$this->send_template( 'client_confirmed', $appointment );
				}
				break;

			case 'declined':
				$this->send_template( 'client_declined', $appointment );
				break;

			case 'cancelled':
				if ( 'customer' === $by ) {
					$this->send_template( 'client_cancelled_client', $appointment );
					$this->send_template( 'salon_cancelled', $appointment );
				} else {
					$this->send_template( 'client_cancelled_salon', $appointment );
				}
				break;
		}//end switch
	}

	/**
	 * Afspraak verplaatst of gewijzigd door de salon (agenda).
	 *
	 * @param object $appointment Afspraak (nieuw).
	 * @param object $old         Afspraak (zoals hij was).
	 * @param array  $context     notify: de klant mailen.
	 */
	public function on_rescheduled( $appointment, $old, $context = array() ) {
		// Pro: het berichtencentrum verstuurt deze berichten.
		if ( ! self::default_emails() ) {
			return;
		}
		if ( empty( $context['notify'] ) || 'confirmed' !== $appointment->status ) {
			return;
		}
		$this->send_template( 'client_rescheduled', $appointment );
	}

	/**
	 * Extra regel voor de salon als de klant eerder niet kwam opdagen.
	 *
	 * @param object $appointment Afspraak.
	 * @return string
	 */
	private function no_show_note( $appointment ) {
		$count = ! empty( $appointment->client_id ) ? ( new Chairit_Clients() )->no_shows( $appointment->client_id ) : 0;
		if ( ! $count ) {
			return '';
		}
		/* translators: %d: number of times. */
		return sprintf( _n( 'Note: this client did not show up %d time before.', 'Note: this client did not show up %d times before.', $count, 'chairit' ), $count );
	}

	/**
	 * Waarden van de plaatshouders voor een afspraak (ook voor sms in Pro).
	 *
	 * @param object     $appointment Afspraak.
	 * @param array|null $summary     Samenvatting (null = opzoeken).
	 * @return string[]
	 */
	public function values( $appointment, $summary = null ) {
		$summary = is_array( $summary ) ? $summary : $this->booking->summary( $appointment );
		return array(
			'{client_name}'  => $summary['name'],
			'{service}'      => $summary['service'],
			'{date}'         => $summary['weekday'] . ' ' . $summary['date'],
			'{time}'         => $summary['time'],
			'{staff}'        => $summary['staff'],
			'{location}'     => $summary['location'],
			'{price}'        => $summary['price'],
			'{site_name}'    => get_bloginfo( 'name' ),
			'{cancel_note}'  => $this->cancel_note( $summary ),
			'{no_show_note}' => $this->no_show_note( $appointment ),
		);
	}

	/**
	 * Verstuurt een e-mail volgens een sjabloon, aan de klant of aan de salon.
	 *
	 * @param string $key         Sleutel uit templates().
	 * @param object $appointment Afspraak.
	 * @param string $to          Ander adres ('' = de klant of de salon; Pro: testmail).
	 * @return bool
	 */
	public function send_template( $key, $appointment, $to = '' ) {
		$template = self::template( $key );
		if ( ! $template ) {
			return false;
		}
		$mail = $this->compose( $template, $appointment, $to, $key );
		return $mail ? $this->deliver( $mail ) : false;
	}

	/**
	 * Stelt een e-mail samen volgens een sjabloon (ook voor de berichten van Pro).
	 *
	 * @param array  $template    to (client/salon), subject, heading, body, ics, details; optioneel button
	 *                            ([ url, tekst ] of null; ontbreekt = de standaardknop), unsubscribe (URL van een afmeldlink)
	 *                            en html (true: body is opgemaakte tekst uit de editor, zie format_html()).
	 * @param object $appointment Afspraak.
	 * @param string $to          Ander adres ('' = de klant of de salon).
	 * @param string $key         Sleutel van het sjabloon (voor het filter chairit_email_button).
	 * @return array|null to, subject, html, ics; null als er geen adres is.
	 */
	public function compose( array $template, $appointment, $to = '', $key = '' ) {
		$template = array_merge(
			array(
				'to'      => 'client',
				'subject' => '',
				'heading' => '',
				'body'    => '',
			),
			$template
		);
		$summary  = $this->booking->summary( $appointment );
		$values   = $this->values( $appointment, $summary );
		$subject  = trim( (string) preg_replace( '/\s+/', ' ', strtr( $template['subject'], $values ) ) );
		$heading  = strtr( $template['heading'], $values );
		$is_html  = ! empty( $template['html'] );
		// In opgemaakte tekst worden de waarden ge-escaped ingevuld (een naam is nooit HTML).
		$body = strtr( $template['body'], $is_html ? array_map( 'esc_html', $values ) : $values );

		if ( 'salon' === $template['to'] ) {
			$rows = isset( $template['details'] ) && ! $template['details'] ? array() : $this->details( $summary, true, $appointment );
			$html = self::layout(
				$heading,
				$body,
				$rows,
				array( admin_url( 'admin.php?page=' . Chairit_Admin::APPOINTMENTS_SLUG ), __( 'Open appointments', 'chairit' ) ),
				'',
				'',
				$is_html
			);
			return array(
				'to'      => '' !== $to ? $to : Chairit_Settings::notify_email(),
				'subject' => $subject,
				'html'    => $html,
				'ics'     => '',
			);
		}

		// Afspraak zonder e-mailadres (bijv. telefonisch ingepland): niets te versturen.
		if ( '' === $to && '' === (string) $appointment->customer_email ) {
			return null;
		}

		if ( array_key_exists( 'button', $template ) ) {
			$button = $template['button'];
		} else {
			$button = null;
			if ( $summary['can_cancel'] ) {
				$button = array( self::manage_url( $appointment->token ), __( 'View or cancel appointment', 'chairit' ) );
			}

			/**
			 * Knop onder een e-mail aan de klant.
			 *
			 * @param array|null $button      [ url, tekst ], of null (geen knop).
			 * @param string     $key         Sleutel van het sjabloon.
			 * @param object     $appointment Afspraak.
			 */
			$button = apply_filters( 'chairit_email_button', $button, $key, $appointment );
		}
		$footer = '';
		if ( '' !== $summary['phone'] ) {
			/* translators: %s: phone number of the location. */
			$footer = sprintf( __( 'Questions? Call us at %s.', 'chairit' ), $summary['phone'] );
		}

		$rows = isset( $template['details'] ) && ! $template['details'] ? array() : $this->details( $summary, false, $appointment );
		$html = self::layout( $heading, $body, $rows, is_array( $button ) ? $button : null, $footer, isset( $template['unsubscribe'] ) ? (string) $template['unsubscribe'] : '', $is_html );
		return array(
			'to'      => '' !== $to ? $to : $appointment->customer_email,
			'subject' => $subject,
			'html'    => $html,
			'ics'     => ! empty( $template['ics'] ) ? $this->ics( $appointment, $summary ) : '',
		);
	}

	/**
	 * Verstuurt een samengestelde e-mail (zie compose()).
	 *
	 * @param array $mail to, subject, html, ics.
	 * @return bool
	 */
	public function deliver( array $mail ) {
		return $this->send( $mail['to'], $mail['subject'], $mail['html'], $mail['ics'] );
	}

	/**
	 * Mogen de vaste e-mails bij nieuwe, gewijzigde en geannuleerde afspraken uit? Pro schakelt ze uit als het
	 * berichtencentrum die berichten verstuurt.
	 *
	 * @return bool
	 */
	public static function default_emails() {
		/**
		 * Verstuurt ChairIt de vaste e-mails bij gebeurtenissen (false: een ander onderdeel doet het).
		 *
		 * @param bool $enabled Standaard true.
		 */
		return (bool) apply_filters( 'chairit_default_emails', true );
	}

	/**
	 * Toegestane opmaak in de tekst van een e-mail (de beperkte werkbalk van de editor): alinea's, een tussenkop,
	 * vet, cursief, lijsten en links. Alles wat e-mailprogramma's slecht tonen (afbeeldingen, tabellen, kleuren) valt weg.
	 *
	 * @return array Toegestane tags en attributen voor wp_kses().
	 */
	public static function allowed_html() {
		return array(
			'p'      => array(),
			'br'     => array(),
			'h3'     => array(),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'ul'     => array(),
			'ol'     => array(),
			'li'     => array(),
			'a'      => array( 'href' => true ),
		);
	}

	/**
	 * Inline-stijlen per tag: e-mailprogramma's negeren stylesheets.
	 */
	const STYLES = array(
		'p'  => 'margin:0 0 12px;font-size:15px;line-height:1.6;color:#374151',
		'h3' => 'margin:20px 0 8px;font-size:17px;line-height:1.4;color:#111827',
		'ul' => 'margin:0 0 12px;padding-left:22px;font-size:15px;line-height:1.6;color:#374151',
		'ol' => 'margin:0 0 12px;padding-left:22px;font-size:15px;line-height:1.6;color:#374151',
		'li' => 'margin:0 0 4px',
	);

	/**
	 * Gewone tekst (één alinea per regel) als opgemaakte tekst.
	 *
	 * @param string $text Tekst.
	 * @return string HTML.
	 */
	public static function text_to_html( $text ) {
		$html = '';
		foreach ( explode( "\n", str_replace( "\r\n", "\n", (string) $text ) ) as $line ) {
			if ( '' !== trim( $line ) ) {
				$html .= '<p>' . esc_html( trim( $line ) ) . '</p>';
			}
		}
		return $html;
	}

	/**
	 * Is dit opgemaakte tekst (met HTML-tags) of gewone tekst?
	 *
	 * @param string $text Tekst.
	 * @return bool
	 */
	public static function is_html( $text ) {
		return (bool) preg_match( '/<(p|br|h3|strong|b|em|i|ul|ol|li|a)[\s>\/]/i', (string) $text );
	}

	/**
	 * Opgemaakte tekst klaar voor een e-mail: alleen de toegestane tags, lege alinea's weg (bijv. een plaatshouder
	 * zonder waarde) en inline-stijlen, met links in de hoofdkleur.
	 *
	 * @param string $html   Opgemaakte tekst.
	 * @param string $accent Hoofdkleur.
	 * @return string
	 */
	public static function format_html( $html, $accent ) {
		$html = wp_kses( (string) $html, self::allowed_html() );
		$html = (string) preg_replace( '#<(p|h3|li)>(\s|&nbsp;|<br\s*/?>)*</\1>#i', '', $html );
		foreach ( self::STYLES as $tag => $style ) {
			$html = (string) preg_replace( '#<' . $tag . '>#i', '<' . $tag . ' style="' . $style . '">', $html );
		}
		return (string) preg_replace( '#<a href=#i', '<a style="color:' . esc_attr( $accent ) . ';text-decoration:underline" href=', $html );
	}

	/**
	 * Opmaak van de e-mails: hoofdkleur (kop-lijn en knop), achtergrond, lettertype en een voettekst.
	 *
	 * @return array accent, background, font (sans of serif), footer.
	 */
	public static function design() {
		$default = array(
			'accent'     => '#111827',
			'background' => '#f3f4f6',
			'font'       => 'sans',
			'footer'     => '',
		);

		/**
		 * Opmaak van de e-mails (Pro: de huisstijl van de salon).
		 *
		 * @param array $design accent, background, font, footer.
		 */
		$design = (array) apply_filters( 'chairit_email_design', $default );
		foreach ( array( 'accent', 'background' ) as $color ) {
			$design[ $color ] = isset( $design[ $color ] ) && sanitize_hex_color( $design[ $color ] ) ? $design[ $color ] : $default[ $color ];
		}
		$design['font']   = isset( $design['font'] ) && 'serif' === $design['font'] ? 'serif' : 'sans';
		$design['footer'] = isset( $design['footer'] ) ? (string) $design['footer'] : '';
		return $design;
	}

	/**
	 * Logo boven de e-mails: standaard het logo van de site (Pro: een eigen logo).
	 *
	 * @return string URL, of '' (dan de naam van de salon).
	 */
	public static function logo_url() {
		$id  = (int) get_theme_mod( 'custom_logo' );
		$url = $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';

		/**
		 * Logo boven de e-mails.
		 *
		 * @param string $url URL ('' = de naam van de salon als tekst).
		 */
		return (string) apply_filters( 'chairit_email_logo', $url );
	}

	/**
	 * Verstuurt een HTML-e-mail, eventueel met agendabestand.
	 *
	 * @param string $to      Ontvanger.
	 * @param string $subject Onderwerp.
	 * @param string $html    Inhoud.
	 * @param string $ics     Agendabestand (leeg = geen).
	 * @return bool
	 */
	private function send( $to, $subject, $html, $ics ) {
		$attach = static function ( $phpmailer ) use ( $ics ) {
			$phpmailer->addStringAttachment( $ics, 'appointment.ics', 'base64', 'text/calendar' );
		};
		if ( '' !== $ics ) {
			add_action( 'phpmailer_init', $attach );
		}

		$sent = wp_mail( $to, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );

		if ( '' !== $ics ) {
			remove_action( 'phpmailer_init', $attach );
		}
		return $sent;
	}

	/**
	 * Tabel met de gegevens van de afspraak.
	 *
	 * @param array       $summary     Samenvatting.
	 * @param bool        $for_salon   Mail aan de salon (met klantgegevens).
	 * @param object|null $appointment Afspraak.
	 * @return array Label => waarde.
	 */
	private function details( array $summary, $for_salon, $appointment = null ) {
		$rows = array(
			__( 'Treatment', 'chairit' ) => $summary['service'],
			__( 'Date', 'chairit' )      => $summary['weekday'] . ' ' . $summary['date'],
			__( 'Time', 'chairit' )      => $summary['time'] . ' – ' . $summary['end_time'],
			__( 'With', 'chairit' )      => $summary['staff'],
			__( 'Location', 'chairit' )  => trim( $summary['location'] . "\n" . $summary['address'] ),
			__( 'Price', 'chairit' )     => $summary['price'],
			__( 'Status', 'chairit' )    => $summary['status_label'],
		);
		if ( $for_salon && $appointment ) {
			$rows[ __( 'Client', 'chairit' ) ] = trim( $appointment->customer_name . "\n" . $appointment->customer_email . "\n" . $appointment->customer_phone );
			if ( '' !== $appointment->notes ) {
				$rows[ __( 'Note', 'chairit' ) ] = $appointment->notes;
			}
		}
		if ( ! $appointment ) {
			return $rows;
		}

		/**
		 * Gegevens in e-mails (Pro: de betaling).
		 *
		 * @param array  $rows        Label => waarde.
		 * @param object $appointment Afspraak.
		 * @param bool   $for_salon   Mail aan de salon.
		 */
		return (array) apply_filters( 'chairit_email_details', $rows, $appointment, $for_salon );
	}

	/**
	 * HTML-opmaak van een e-mail (inline stijlen voor e-mailprogramma's).
	 *
	 * @param string     $heading Kop.
	 * @param string     $intro   Inleiding (nieuwe regels worden alinea's).
	 * @param array      $rows    Gegevens.
	 * @param array|null $button      [ url, tekst ].
	 * @param string     $footer      Voettekst.
	 * @param string     $unsubscribe URL van een afmeldlink ('' = geen).
	 * @param bool       $is_html     $intro is opgemaakte tekst (alinea's, vet, lijsten, links) in plaats van gewone regels.
	 * @return string
	 */
	public static function layout( $heading, $intro, array $rows, $button, $footer, $unsubscribe = '', $is_html = false ) {
		$design = self::design();
		$font   = 'serif' === $design['font'] ? 'Georgia,Cambria,\'Times New Roman\',serif' : '-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif';

		$paragraphs = '';
		if ( $is_html ) {
			$paragraphs = self::format_html( $intro, $design['accent'] );
		} else {
			foreach ( explode( "\n", $intro ) as $line ) {
				// Lege regels overslaan (bijv. een plaatshouder zonder waarde).
				if ( '' === trim( $line ) ) {
					continue;
				}
				$paragraphs .= '<p style="' . self::STYLES['p'] . '">' . esc_html( $line ) . '</p>';
			}
		}

		// Onderaan: telefoonnummer, de voettekst van de salon en eventueel de afmeldlink.
		$bottom = '';
		foreach ( array_filter( array( $footer, $design['footer'] ) ) as $text ) {
			$bottom .= '<p style="margin:12px 0 0;font-size:13px;line-height:1.5;color:#6b7280">' . nl2br( esc_html( $text ) ) . '</p>';
		}
		if ( '' !== $unsubscribe ) {
			$bottom .= sprintf(
				'<p style="margin:12px 0 0;font-size:12px;color:#9ca3af"><a href="%1$s" style="color:#9ca3af">%2$s</a></p>',
				esc_url( $unsubscribe ),
				esc_html__( 'Unsubscribe from offers and invitations', 'chairit' )
			);
		}

		// Bovenaan het logo, of anders de naam van de salon.
		$logo = self::logo_url();
		$top  = '' !== $logo
			? sprintf( '<p style="margin:0 0 24px"><img src="%1$s" alt="%2$s" style="display:block;max-width:200px;max-height:80px;width:auto;height:auto;border:0"></p>', esc_url( $logo ), esc_attr( get_bloginfo( 'name' ) ) )
			: '<p style="margin:0 0 24px;font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:#6b7280">' . esc_html( get_bloginfo( 'name' ) ) . '</p>';

		$table = '';
		foreach ( $rows as $label => $value ) {
			$table .= sprintf(
				'<tr><td style="padding:10px 0;border-top:1px solid #e5e7eb;font-size:13px;color:#6b7280;width:120px;vertical-align:top">%1$s</td><td style="padding:10px 0;border-top:1px solid #e5e7eb;font-size:14px;color:#111827">%2$s</td></tr>',
				esc_html( $label ),
				nl2br( esc_html( $value ) )
			);
		}

		$cta = '';
		if ( $button ) {
			$cta = sprintf(
				'<p style="margin:24px 0 0"><a href="%1$s" style="display:inline-block;padding:12px 20px;border-radius:8px;background:%3$s;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none">%2$s</a></p>',
				esc_url( $button[0] ),
				esc_html( $button[1] ),
				esc_attr( $design['accent'] )
			);
		}

		return sprintf(
			'<!doctype html><html><body style="margin:0;padding:24px;background:%7$s;font-family:%8$s"><table role="presentation" width="100%%" cellpadding="0" cellspacing="0"><tr><td align="center"><table role="presentation" width="100%%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;border-top:4px solid %9$s;padding:32px"><tr><td>%1$s<h1 style="margin:0 0 16px;font-size:22px;color:#111827">%2$s</h1>%3$s<table role="presentation" width="100%%" cellpadding="0" cellspacing="0" style="margin-top:16px">%4$s</table>%5$s%6$s</td></tr></table></td></tr></table></body></html>',
			$top,
			esc_html( $heading ),
			$paragraphs,
			$table,
			$cta,
			'' === $bottom ? '' : '<div style="margin-top:24px">' . $bottom . '</div>',
			esc_attr( $design['background'] ),
			esc_attr( $font ),
			esc_attr( $design['accent'] )
		);
	}

	/**
	 * Agendabestand (iCalendar) voor een afspraak.
	 *
	 * @param object $appointment Afspraak.
	 * @param array  $summary     Samenvatting.
	 * @return string
	 */
	public function ics( $appointment, array $summary ) {
		$escape = static function ( $text ) {
			return str_replace( array( '\\', ';', ',', "\r\n", "\n" ), array( '\\\\', '\;', '\,', '\n', '\n' ), (string) $text );
		};
		$utc    = static function ( $datetime ) {
			return ( new DateTimeImmutable( $datetime, wp_timezone() ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
		};

		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//ChairIt//Appointments//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'BEGIN:VEVENT',
			'UID:chairit-' . (int) $appointment->id . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			'DTSTART:' . $utc( $appointment->start_at ),
			'DTEND:' . $utc( $appointment->end_at ),
			'SUMMARY:' . $escape( $summary['service'] . ' – ' . get_bloginfo( 'name' ) ),
			'LOCATION:' . $escape( trim( $summary['location'] . ', ' . str_replace( "\n", ', ', $summary['address'] ), ', ' ) ),
			/* translators: %s: name of the staff member. */
			'DESCRIPTION:' . $escape( sprintf( __( 'With %s', 'chairit' ), $summary['staff'] ) ),
			'END:VEVENT',
			'END:VCALENDAR',
		);
		return implode( "\r\n", $lines ) . "\r\n";
	}

	/**
	 * Link naar de pagina om de afspraak te bekijken of te annuleren.
	 *
	 * @param string $token Code.
	 * @return string
	 */
	public static function manage_url( $token ) {
		$page = get_option( 'chairit_booking_url', '' );
		return add_query_arg( 'chairit_appointment', $token, '' !== $page ? $page : home_url( '/' ) );
	}
}
