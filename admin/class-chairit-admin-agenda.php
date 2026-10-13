<?php
/**
 * Beheerpagina Agenda.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * De teamagenda in het beheer (ChairIt > Agenda), voor beheerders en medewerkers (rol "Salon staff").
 * Dezelfde app als het blok Teamagenda (blocks/agenda/view.js).
 */
class Chairit_Admin_Agenda {

	/**
	 * Blok Teamagenda (gegevens en teksten voor de app).
	 *
	 * @var Chairit_Agenda_Block
	 */
	private $block;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Agenda_Block|null $block Blok Teamagenda.
	 */
	public function __construct( $block = null ) {
		$this->block = $block instanceof Chairit_Agenda_Block ? $block : new Chairit_Agenda_Block();
	}

	/**
	 * Laadt de app (op load-{pagina}).
	 */
	public function handle() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Script en stijl van de app.
	 */
	public function enqueue() {
		wp_enqueue_style( 'chairit-agenda', CHAIRIT_PLUGIN_URL . 'blocks/agenda/style.css', array(), chairit_asset_version( 'blocks/agenda/style.css' ) );
		wp_enqueue_script( 'chairit-agenda-view', CHAIRIT_PLUGIN_URL . 'blocks/agenda/view.js', array(), chairit_asset_version( 'blocks/agenda/view.js' ), true );
	}

	/**
	 * Toont de pagina.
	 */
	public function render() {
		if ( ! Chairit_Agenda::can_use() ) {
			return;
		}

		echo '<div class="wrap chairit-admin chairit-admin-agenda">';
		printf( '<h1 class="wp-heading-inline">%s</h1><hr class="wp-header-end">', esc_html__( 'Agenda', 'chairit' ) );
		echo Chairit_Agenda_Block::container( $this->block->data(), 'class="chairit-agenda is-admin"' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- container() escapet zelf.
		echo '</div>';
	}
}
