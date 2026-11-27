<?php
/**
 * Vraag om een review op WordPress.org.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Vraagt beheerders eenmalig om een review op WordPress.org, pas als ChairIt echt gebruikt wordt:
 * minstens MIN_APPOINTMENTS afgeronde afspraken en de eerste afspraak minstens MIN_DAYS dagen oud.
 * Alleen op de eigen pagina's van ChairIt (richtlijn 11 van WordPress.org: geen meldingen elders).
 * "Later" stelt de vraag LATER_DAYS dagen uit; "Review schrijven" en "Niet meer vragen" zetten hem voorgoed uit.
 */
class Chairit_Admin_Review_Notice {

	const OPTION           = 'chairit_review_notice';
	const ACTION           = 'chairit_review_notice';
	const MIN_APPOINTMENTS = 10;
	const MIN_DAYS         = 14;
	const LATER_DAYS       = 30;
	const REVIEW_URL       = 'https://wordpress.org/support/plugin/chairit/reviews/#new-post';

	/**
	 * Beheer (voor de hook-suffixen van de ChairIt-pagina's).
	 *
	 * @var Chairit_Admin
	 */
	private $admin;

	/**
	 * Afspraken.
	 *
	 * @var Chairit_Appointments
	 */
	private $appointments;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Admin             $admin        Beheer.
	 * @param Chairit_Appointments|null $appointments Afspraken.
	 */
	public function __construct( Chairit_Admin $admin, $appointments = null ) {
		$this->admin        = $admin;
		$this->appointments = $appointments ? $appointments : new Chairit_Appointments();
	}

	/**
	 * Meldt de hooks aan.
	 */
	public function register() {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Moet de vraag nu verschijnen (los van gebruiker en pagina)?
	 *
	 * @return bool
	 */
	public function is_due() {
		$state = get_option( self::OPTION, array() );
		$now   = Chairit_Booking::now()->getTimestamp();

		if ( ! empty( $state['done'] ) || ( ! empty( $state['later'] ) && $now < (int) $state['later'] ) ) {
			return false;
		}

		$first = $this->appointments->first_created_at();
		$used  = null !== $first
			&& $now - ( new DateTimeImmutable( $first, wp_timezone() ) )->getTimestamp() >= self::MIN_DAYS * DAY_IN_SECONDS
			&& $this->appointments->completed_count() >= self::MIN_APPOINTMENTS;

		/**
		 * Wordt ChairIt genoeg gebruikt om om een review te vragen? Return false om de vraag nooit te tonen.
		 * Een keuze van de beheerder ("later", "niet meer vragen") gaat altijd voor.
		 *
		 * @param bool $used Minstens MIN_APPOINTMENTS afgeronde afspraken en de eerste minstens MIN_DAYS dagen oud.
		 */
		return (bool) apply_filters( 'chairit_review_notice_due', $used );
	}

	/**
	 * Legt de keuze van de beheerder vast.
	 *
	 * @param string $choice review, later of never.
	 */
	public function choose( $choice ) {
		if ( 'later' === $choice ) {
			$state = array( 'later' => Chairit_Booking::now()->getTimestamp() + self::LATER_DAYS * DAY_IN_SECONDS );
		} elseif ( in_array( $choice, array( 'review', 'never' ), true ) ) {
			$state = array( 'done' => $choice );
		} else {
			return;
		}
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Toont de vraag bovenaan de ChairIt-pagina's.
	 */
	public function render() {
		if ( ! current_user_can( Chairit_Admin::CAPABILITY ) || ! $this->on_chairit_page() || ! $this->is_due() ) {
			return;
		}

		$count = $this->appointments->completed_count();
		?>
		<div class="notice notice-info chairit-review-notice">
			<p><strong>
				<?php
				/* translators: %s: number of completed appointments */
				echo esc_html( sprintf( _n( 'Your salon has already completed %s appointment with ChairIt.', 'Your salon has already completed %s appointments with ChairIt.', $count, 'chairit' ), number_format_i18n( $count ) ) );
				?>
			</strong></p>
			<p><?php esc_html_e( 'Are you happy with it? A short review on WordPress.org takes a minute and helps other salons find ChairIt.', 'chairit' ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $this->choice_url( 'review' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Write a review', 'chairit' ); ?></a>
				<a class="button" href="<?php echo esc_url( $this->choice_url( 'later' ) ); ?>"><?php esc_html_e( 'Maybe later', 'chairit' ); ?></a>
				<a class="button-link" href="<?php echo esc_url( $this->choice_url( 'never' ) ); ?>"><?php esc_html_e( "Don't ask again", 'chairit' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Verwerkt een keuze (admin-post.php) en stuurt door: naar WordPress.org of terug naar de pagina.
	 */
	public function handle() {
		if ( ! current_user_can( Chairit_Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'chairit' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( $_GET['choice'] ) ) : '';
		$this->choose( $choice );

		if ( 'review' === $choice ) {
			// Vaste URL van WordPress.org; wp_safe_redirect laat alleen eigen hosts toe.
			add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_wordpress_org' ) );
			wp_safe_redirect( self::REVIEW_URL );
			exit;
		}

		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=' . Chairit_Admin::MENU_SLUG ) );
		exit;
	}

	/**
	 * Filter allowed_redirect_hosts: wordpress.org toestaan (alleen tijdens handle()).
	 *
	 * @param string[] $hosts Toegestane hosts.
	 * @return string[]
	 */
	public static function allow_wordpress_org( $hosts ) {
		$hosts[] = 'wordpress.org';
		return $hosts;
	}

	/**
	 * Link voor een keuze, met nonce.
	 *
	 * @param string $choice review, later of never.
	 * @return string
	 */
	public function choice_url( $choice ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'choice' => $choice,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION
		);
	}

	/**
	 * Staat de beheerder op een pagina van ChairIt?
	 *
	 * @return bool
	 */
	private function on_chairit_page() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && in_array( $screen->id, $this->admin->get_page_hooks(), true );
	}
}
