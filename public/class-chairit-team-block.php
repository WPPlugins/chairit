<?php
/**
 * Blok en shortcode Team.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stelt de behandelaren voor op de website: foto, naam, vestigingen en een kort verhaal.
 * Zonder foto verschijnt een tijdelijke afbeelding met de initialen in de kleur van de behandelaar.
 *
 * Blok: chairit/team. Shortcode (voor klassieke thema's):
 * [chairit_team location="1" columns="3" locations="yes" story="yes"]
 */
class Chairit_Team_Block {

	/**
	 * Behandelaren.
	 *
	 * @var Chairit_Staff
	 */
	private $staff;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Staff|null $staff Behandelaren.
	 */
	public function __construct( $staff = null ) {
		$this->staff = $staff instanceof Chairit_Staff ? $staff : new Chairit_Staff( new Chairit_Locations() );
	}

	/**
	 * Registreert script, stijl, blok en shortcode (op init).
	 */
	public function register() {
		$dir = CHAIRIT_PLUGIN_URL . 'blocks/team/';

		wp_register_script(
			'chairit-team-editor',
			$dir . 'index.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			chairit_asset_version( 'blocks/team/index.js' ),
			true
		);
		wp_set_script_translations( 'chairit-team-editor', 'chairit', CHAIRIT_PLUGIN_DIR . 'languages' );
		wp_register_style( 'chairit-team', $dir . 'style.css', array(), chairit_asset_version( 'blocks/team/style.css' ) );

		register_block_type(
			CHAIRIT_PLUGIN_DIR . 'blocks/team',
			array( 'render_callback' => array( $this, 'render_block' ) )
		);

		add_shortcode( 'chairit_team', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Geeft de editor de vestigingen mee.
	 */
	public function editor_data() {
		$locations = array_map(
			static function ( $location ) {
				return array(
					'id'   => (int) $location->id,
					'name' => $location->name,
				);
			},
			( new Chairit_Locations() )->all( true )
		);
		wp_add_inline_script( 'chairit-team-editor', 'window.chairitTeamEditor = ' . wp_json_encode( array( 'locations' => $locations ) ) . ';', 'before' );
	}

	/**
	 * Weergave van het blok.
	 *
	 * @param array $attributes Blokattributen.
	 * @return string
	 */
	public function render_block( $attributes ) {
		return $this->render( $attributes, get_block_wrapper_attributes( array( 'class' => 'chairit-team' ) ) );
	}

	/**
	 * Weergave van de shortcode.
	 *
	 * @param array|string $atts Shortcode-attributen.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'location'  => 0,
				'columns'   => 3,
				'locations' => 'yes',
				'story'     => 'yes',
			),
			$atts,
			'chairit_team'
		);

		wp_enqueue_style( 'chairit-team' );

		return $this->render(
			array(
				'locationId'    => absint( $atts['location'] ),
				'columns'       => absint( $atts['columns'] ),
				'showLocations' => 'yes' === $atts['locations'],
				'showStory'     => 'yes' === $atts['story'],
			),
			'class="wp-block-chairit-team chairit-team"'
		);
	}

	/**
	 * Bouwt de HTML.
	 *
	 * @param array  $attributes         Attributen (zie block.json).
	 * @param string $wrapper_attributes Attributen voor de buitenste div (al ge-escaped).
	 * @return string
	 */
	public function render( array $attributes, $wrapper_attributes ) {
		$attributes = wp_parse_args(
			$attributes,
			array(
				'locationId'    => 0,
				'columns'       => 3,
				'showLocations' => true,
				'showStory'     => true,
			)
		);
		$columns    = min( 4, max( 2, (int) $attributes['columns'] ) );
		$location   = (int) $attributes['locationId'];
		$members    = $location ? $this->staff->for_location( $location ) : $this->staff->all( true );

		if ( empty( $members ) ) {
			return $this->empty_message( $wrapper_attributes );
		}

		// Vestigingen alleen tonen als er meer zijn en niet al op één vestiging gefilterd is.
		$names = $attributes['showLocations'] && ! $location && ( new Chairit_Locations() )->count() > 1 ? $this->staff->location_names() : array();

		$html = sprintf( '<div %1$s style="--chairit-team-columns:%2$d"><ul class="chairit-team__grid">', $wrapper_attributes, $columns );
		foreach ( $members as $member ) {
			$html .= sprintf(
				'<li class="chairit-team__member" style="--chairit-member:%1$s">%2$s<div class="chairit-team__body"><h3 class="chairit-team__name">%3$s</h3>%4$s%5$s</div></li>',
				esc_attr( '' !== $member->color ? $member->color : Chairit_Staff::DEFAULT_COLOR ),
				$this->photo( $member ),
				esc_html( $member->name ),
				empty( $names[ (int) $member->id ] ) ? '' : '<p class="chairit-team__locations">' . esc_html( implode( ' · ', $names[ (int) $member->id ] ) ) . '</p>',
				$attributes['showStory'] && '' !== trim( $member->description ) ? '<p class="chairit-team__story">' . nl2br( esc_html( $member->description ) ) . '</p>' : ''
			);
		}
		return $html . '</ul></div>';
	}

	/**
	 * Foto, of een tijdelijke afbeelding met silhouet en initialen.
	 *
	 * @param object $member Behandelaar.
	 * @return string HTML.
	 */
	private function photo( $member ) {
		if ( ! empty( $member->photo_id ) && wp_attachment_is_image( (int) $member->photo_id ) ) {
			$image = wp_get_attachment_image(
				(int) $member->photo_id,
				'medium_large',
				false,
				array(
					'class'   => 'chairit-team__img',
					'alt'     => $member->name,
					'loading' => 'lazy',
					'sizes'   => '(max-width: 600px) 100vw, 360px',
				)
			);
			if ( '' !== $image ) {
				return '<figure class="chairit-team__photo">' . $image . '</figure>';
			}
		}

		return sprintf(
			'<div class="chairit-team__photo is-placeholder" aria-hidden="true">' .
			'<svg class="chairit-team__silhouette" viewBox="0 0 120 120" focusable="false"><circle cx="60" cy="46" r="22"/><path d="M18 120c3-26 20-40 42-40s39 14 42 40z"/></svg>' .
			'<span class="chairit-team__initials">%s</span></div>',
			esc_html( Chairit_Staff::initials( $member->name ) )
		);
	}

	/**
	 * Melding als er (nog) niemand te tonen is; alleen in de editor.
	 *
	 * @param string $wrapper_attributes Attributen voor de buitenste div.
	 * @return string
	 */
	private function empty_message( $wrapper_attributes ) {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST || ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return sprintf(
			'<div %1$s><p>%2$s</p></div>',
			$wrapper_attributes,
			esc_html__( 'No staff members to show yet. Add them under ChairIt > Staff.', 'chairit' )
		);
	}
}
