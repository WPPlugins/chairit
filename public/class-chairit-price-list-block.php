<?php
/**
 * Blok en shortcode Prijslijst.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Toont de behandelingen als prijslijst op de website.
 *
 * Blok: chairit/price-list. Shortcode (voor klassieke thema's):
 * [chairit_price_list audience="women" category="3" location="1" duration="yes" description="yes"]
 */
class Chairit_Price_List_Block {

	/**
	 * Behandelingen.
	 *
	 * @var Chairit_Services
	 */
	private $services;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Services|null $services Behandelingen.
	 */
	public function __construct( $services = null ) {
		$this->services = $services instanceof Chairit_Services ? $services : new Chairit_Services();
	}

	/**
	 * Registreert scripts, stijl, blok en shortcode (op init).
	 */
	public function register() {
		$dir = CHAIRIT_PLUGIN_URL . 'blocks/price-list/';

		wp_register_script(
			'chairit-price-list-editor',
			$dir . 'index.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			chairit_asset_version( 'blocks/price-list/index.js' ),
			true
		);
		wp_set_script_translations( 'chairit-price-list-editor', 'chairit', CHAIRIT_PLUGIN_DIR . 'languages' );

		wp_register_script( 'chairit-price-list-view', $dir . 'view.js', array(), chairit_asset_version( 'blocks/price-list/view.js' ), true );
		wp_register_style( 'chairit-price-list', $dir . 'style.css', array(), chairit_asset_version( 'blocks/price-list/style.css' ) );

		register_block_type(
			CHAIRIT_PLUGIN_DIR . 'blocks/price-list',
			array( 'render_callback' => array( $this, 'render_block' ) )
		);

		add_shortcode( 'chairit_price_list', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Geeft de editor de categorieën en vestigingen mee.
	 */
	public function editor_data() {
		$map = static function ( $item ) {
			return array(
				'id'   => (int) $item->id,
				'name' => $item->name,
			);
		};

		wp_add_inline_script(
			'chairit-price-list-editor',
			'window.chairitPriceListEditor = ' . wp_json_encode(
				array(
					'categories' => array_map( $map, $this->services->categories()->all( true ) ),
					'locations'  => array_map( $map, ( new Chairit_Locations() )->all( true ) ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Weergave van het blok.
	 *
	 * @param array $attributes Blokattributen.
	 * @return string
	 */
	public function render_block( $attributes ) {
		return $this->render( $attributes, get_block_wrapper_attributes( array( 'class' => 'chairit-prices' ) ) );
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
				'audience'    => '',
				'category'    => 0,
				'location'    => 0,
				'duration'    => 'yes',
				'description' => 'yes',
			),
			$atts,
			'chairit_price_list'
		);

		wp_enqueue_style( 'chairit-price-list' );
		wp_enqueue_script( 'chairit-price-list-view' );

		return $this->render(
			array(
				'audience'        => sanitize_key( $atts['audience'] ),
				'categoryId'      => absint( $atts['category'] ),
				'locationId'      => absint( $atts['location'] ),
				'showDuration'    => 'yes' === $atts['duration'],
				'showDescription' => 'yes' === $atts['description'],
			),
			'class="wp-block-chairit-price-list chairit-prices"'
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
				'audience'        => '',
				'categoryId'      => 0,
				'locationId'      => 0,
				'showDuration'    => true,
				'showDescription' => true,
			)
		);
		$audience   = in_array( $attributes['audience'], array( 'women', 'men', 'children' ), true ) ? $attributes['audience'] : '';

		$services = $this->services->listing(
			array(
				'active_only' => true,
				'audience'    => $audience,
				'category_id' => (int) $attributes['categoryId'],
				'location_id' => (int) $attributes['locationId'],
			)
		);
		if ( empty( $services ) ) {
			return $this->empty_message( $wrapper_attributes );
		}

		$panels = $this->panels( $services, $audience );
		$uid    = wp_unique_id( 'chairit-prices-' );
		$html   = '<div ' . $wrapper_attributes . '>';

		if ( count( $panels ) > 1 ) {
			// Knoppen worden door view.js zichtbaar en toegankelijk gemaakt; zonder script staan de doelgroepen onder elkaar.
			$html .= '<div class="chairit-prices__tabs" hidden>';
			foreach ( array_keys( $panels ) as $index => $key ) {
				$html .= sprintf(
					'<button type="button" id="%1$s-tab-%2$s" aria-controls="%1$s-%2$s" aria-selected="%3$s">%4$s</button>',
					esc_attr( $uid ),
					esc_attr( $key ),
					0 === $index ? 'true' : 'false',
					esc_html( $panels[ $key ]['label'] )
				);
			}
			$html .= '</div>';
		}

		foreach ( $panels as $key => $panel ) {
			$html .= sprintf( '<div class="chairit-prices__panel" id="%1$s-%2$s" data-audience="%2$s">', esc_attr( $uid ), esc_attr( $key ) );
			if ( count( $panels ) > 1 ) {
				$html .= sprintf( '<h2 class="chairit-prices__panel-title">%s</h2>', esc_html( $panel['label'] ) );
			}
			foreach ( Chairit_Services::group_by_category( $panel['services'] ) as $group ) {
				$html .= $this->render_category( $group, $attributes );
			}
			$html .= '</div>';
		}

		return $html . '</div>';
	}

	/**
	 * Verdeelt de behandelingen over tabbladen per doelgroep ("Iedereen" staat in elk tabblad).
	 * Zonder specifieke doelgroepen (of met een vaste doelgroep) is er één lijst.
	 *
	 * @param object[] $services Behandelingen.
	 * @param string   $audience Vaste doelgroep, of ''.
	 * @return array[] key => label, services.
	 */
	private function panels( array $services, $audience ) {
		$labels   = Chairit_Services::audience_labels();
		$specific = array_values( array_intersect( array( 'women', 'men', 'children' ), array_unique( wp_list_pluck( $services, 'audience' ) ) ) );

		if ( '' !== $audience || count( $specific ) < 2 ) {
			return array(
				'all' => array(
					'label'    => '' !== $audience ? $labels[ $audience ] : $labels['all'],
					'services' => $services,
				),
			);
		}

		$panels = array();
		foreach ( $specific as $key ) {
			$panels[ $key ] = array(
				'label'    => $labels[ $key ],
				'services' => array_values(
					array_filter(
						$services,
						static function ( $service ) use ( $key ) {
							return $service->audience === $key || 'all' === $service->audience;
						}
					)
				),
			);
		}
		return $panels;
	}

	/**
	 * Eén categorie met behandelingen.
	 *
	 * @param array $group      Categorie (zie Chairit_Services::group_by_category()).
	 * @param array $attributes Attributen.
	 * @return string
	 */
	private function render_category( array $group, array $attributes ) {
		$html  = '<section class="chairit-prices__category">';
		$html .= sprintf( '<h3 class="chairit-prices__category-title">%s</h3>', esc_html( $group['name'] ) );
		if ( '' !== $group['description'] ) {
			$html .= sprintf( '<p class="chairit-prices__category-description">%s</p>', esc_html( $group['description'] ) );
		}

		$html .= '<ul class="chairit-prices__list">';
		foreach ( $group['services'] as $service ) {
			$meta = '';
			if ( $attributes['showDuration'] ) {
				$meta .= sprintf( '<span class="chairit-prices__duration">%s</span>', esc_html( Chairit_Format::duration( $service->duration ) ) );
			}
			if ( $attributes['showDescription'] && '' !== $service->description ) {
				$meta .= sprintf( '<span class="chairit-prices__description">%s</span>', esc_html( $service->description ) );
			}

			$html .= sprintf(
				'<li class="chairit-prices__item"><div class="chairit-prices__line"><span class="chairit-prices__name">%1$s</span><span class="chairit-prices__dots" aria-hidden="true"></span><span class="chairit-prices__price">%2$s</span></div>%3$s</li>',
				esc_html( $service->name ),
				esc_html( Chairit_Format::price( $service->price, $service->price_type ) ),
				'' === $meta ? '' : '<div class="chairit-prices__meta">' . $meta . '</div>'
			);
		}

		return $html . '</ul></section>';
	}

	/**
	 * Niets te tonen: bezoekers zien niets, in de blok-editor staat een hint.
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
			esc_html__( 'No treatments to show yet. Add them under ChairIt > Treatments.', 'chairit' )
		);
	}
}
