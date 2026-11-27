<?php
/**
 * Privacy (AVG/GDPR).
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Koppelt ChairIt aan de privacytools van WordPress:
 * - Extra > Persoonsgegevens exporteren / wissen (op e-mailadres);
 * - een voorbeeldtekst voor de privacyverklaring;
 * - dagelijks opruimen na de bewaartermijn (WP-Cron).
 */
class Chairit_Privacy {

	const CRON_HOOK = 'chairit_daily_cleanup';

	/**
	 * Klanten.
	 *
	 * @var Chairit_Clients
	 */
	private $clients;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Clients|null $clients Klanten.
	 */
	public function __construct( $clients = null ) {
		$this->clients = $clients instanceof Chairit_Clients ? $clients : new Chairit_Clients();
	}

	/**
	 * Registreert de hooks.
	 */
	public function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'add_eraser' ) );
		add_action( 'admin_init', array( $this, 'add_policy_content' ) );
		add_action( self::CRON_HOOK, array( $this->clients, 'cleanup' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Plant het dagelijks opruimen (als dat nog niet gepland is).
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Haalt het dagelijks opruimen weg (bij deactiveren).
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Exporteur toevoegen.
	 *
	 * @param array $exporters Exporteurs.
	 * @return array
	 */
	public function add_exporter( $exporters ) {
		$exporters['chairit'] = array(
			'exporter_friendly_name' => __( 'ChairIt clients and appointments', 'chairit' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Wisser toevoegen.
	 *
	 * @param array $erasers Wissers.
	 * @return array
	 */
	public function add_eraser( $erasers ) {
		$erasers['chairit'] = array(
			'eraser_friendly_name' => __( 'ChairIt clients and appointments', 'chairit' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Alle gegevens bij een e-mailadres.
	 *
	 * @param string $email E-mailadres.
	 * @param int    $page  Pagina (alles past op één pagina).
	 * @return array
	 */
	public function export( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Vaste handtekening van WordPress.
		$client = $this->clients->get_by_email( $email );
		$items  = array();
		if ( ! $client ) {
			return array(
				'data' => $items,
				'done' => true,
			);
		}

		$items[] = array(
			'group_id'    => 'chairit-client',
			'group_label' => __( 'Salon client', 'chairit' ),
			'item_id'     => 'chairit-client-' . $client->id,
			'data'        => array(
				array(
					'name'  => __( 'Name', 'chairit' ),
					'value' => $client->name,
				),
				array(
					'name'  => __( 'Email', 'chairit' ),
					'value' => $client->email,
				),
				array(
					'name'  => __( 'Phone', 'chairit' ),
					'value' => $client->phone,
				),
				array(
					'name'  => __( 'Notes by the salon', 'chairit' ),
					'value' => $client->notes,
				),
				array(
					'name'  => __( 'Newsletter', 'chairit' ),
					'value' => (int) $client->newsletter ? sprintf(
						/* translators: %s: date and time of consent. */
						__( 'Yes, since %s', 'chairit' ),
						$client->newsletter_at
					) : __( 'No', 'chairit' ),
				),
			),
		);
		if ( ! empty( $client->birthday ) ) {
			$items[ count( $items ) - 1 ]['data'][] = array(
				'name'  => __( 'Birthday', 'chairit' ),
				'value' => wp_date( 'j F', ( new DateTimeImmutable( '2024-' . $client->birthday . ' 12:00', wp_timezone() ) )->getTimestamp() ),
			);
		}

		$labels = Chairit_Appointments::status_labels();
		foreach ( $this->clients->appointments( $client->id ) as $appointment ) {
			$items[] = array(
				'group_id'    => 'chairit-appointments',
				'group_label' => __( 'Salon appointments', 'chairit' ),
				'item_id'     => 'chairit-appointment-' . $appointment->id,
				'data'        => array(
					array(
						'name'  => __( 'Date and time', 'chairit' ),
						'value' => $appointment->start_at,
					),
					array(
						'name'  => __( 'Treatment', 'chairit' ),
						'value' => $appointment->service_name,
					),
					array(
						'name'  => __( 'Status', 'chairit' ),
						'value' => isset( $labels[ $appointment->status ] ) ? $labels[ $appointment->status ] : $appointment->status,
					),
					array(
						'name'  => __( 'Note', 'chairit' ),
						'value' => $appointment->notes,
					),
				),
			);
		}//end foreach

		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Wist alle gegevens bij een e-mailadres.
	 *
	 * @param string $email E-mailadres.
	 * @param int    $page  Pagina (alles in één keer).
	 * @return array
	 */
	public function erase( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Vaste handtekening van WordPress.
		$removed = 0;
		$client  = $this->clients->get_by_email( $email );
		if ( $client ) {
			$removed += 1 + max( 0, $this->clients->erase( $client->id ) );
		}
		// Ook afspraken met dit adres die (nog) niet aan een klant gekoppeld zijn.
		$removed += $this->clients->anonymize_appointments( 'customer_email', Chairit_Clients::normalize_email( $email ) );

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Voorbeeldtekst voor de privacyverklaring (Instellingen > Privacy).
	 */
	public function add_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$months = (int) Chairit_Settings::get( 'retention_months' );

		$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'ChairIt stores the details of clients who book an appointment. Adjust this text to your salon.', 'chairit' ) . '</p>';
		$text .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'chairit' ) . ' </strong>';
		$text .= esc_html__( 'When you book an appointment we store your name, email address, phone number (optional), your note and the details of the appointment. We use these to plan the appointment, to send you emails about it, and to help you well on your next visit.', 'chairit' ) . ' ';
		$text .= esc_html__( 'We only send you news and offers if you have given permission for this. You can withdraw that permission at any time.', 'chairit' ) . ' ';
		if ( $months > 0 ) {
			$text .= esc_html(
				sprintf(
					/* translators: %d: number of months. */
					_n( 'We delete your details %d month after your last visit.', 'We delete your details %d months after your last visit.', $months, 'chairit' ),
					$months
				)
			) . ' ';
		}
		$text .= esc_html__( 'You can ask us to see or delete your details at any time.', 'chairit' ) . '</p>';

		/**
		 * Voorbeeldtekst voor de privacyverklaring (Pro: online betalen).
		 *
		 * @param string $text HTML.
		 */
		wp_add_privacy_policy_content( 'ChairIt', wp_kses_post( apply_filters( 'chairit_privacy_policy_content', $text ) ) );
	}
}
