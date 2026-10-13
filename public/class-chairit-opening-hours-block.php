<?php
/**
 * Blok en shortcode Openingstijden.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Toont de openingstijden van een vestiging op de website.
 *
 * Blok: chairit/opening-hours. Shortcode (voor klassieke thema's):
 * [chairit_opening_hours location="3" name="yes" status="yes" exceptions="yes"]
 */
class Chairit_Opening_Hours_Block {

	/**
	 * Hoeveel dagen vooruit uitzonderingen worden getoond.
	 */
	const EXCEPTIONS_DAYS = 60;

	/**
	 * Hoeveel komende uitzonderingen maximaal worden getoond.
	 */
	const EXCEPTIONS_MAX = 5;

	/**
	 * Hoeveel dagen aan tijdvakken het script meekrijgt.
	 */
	const SCRIPT_DAYS = 14;

	/**
	 * Vestigingen.
	 *
	 * @var Chairit_Locations
	 */
	private $locations;

	/**
	 * Constructor.
	 *
	 * @param Chairit_Locations|null $locations Vestigingen.
	 */
	public function __construct( $locations = null ) {
		$this->locations = $locations instanceof Chairit_Locations ? $locations : new Chairit_Locations();
	}

	/**
	 * Registreert scripts, stijl, blok en shortcode (op init).
	 */
	public function register() {
		$dir = CHAIRIT_PLUGIN_URL . 'blocks/opening-hours/';

		wp_register_script(
			'chairit-opening-hours-editor',
			$dir . 'index.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			chairit_asset_version( 'blocks/opening-hours/index.js' ),
			true
		);
		wp_set_script_translations( 'chairit-opening-hours-editor', 'chairit', CHAIRIT_PLUGIN_DIR . 'languages' );

		wp_register_script( 'chairit-opening-hours-view', $dir . 'view.js', array(), chairit_asset_version( 'blocks/opening-hours/view.js' ), true );
		wp_register_style( 'chairit-opening-hours', $dir . 'style.css', array(), chairit_asset_version( 'blocks/opening-hours/style.css' ) );

		register_block_type(
			CHAIRIT_PLUGIN_DIR . 'blocks/opening-hours',
			array( 'render_callback' => array( $this, 'render_block' ) )
		);

		add_shortcode( 'chairit_opening_hours', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Geeft de editor de lijst met vestigingen mee.
	 */
	public function editor_data() {
		$locations = array_map(
			static function ( $location ) {
				return array(
					'id'   => (int) $location->id,
					'name' => $location->name,
				);
			},
			$this->locations->all( true )
		);

		wp_add_inline_script(
			'chairit-opening-hours-editor',
			'window.chairitOpeningHoursEditor = ' . wp_json_encode( array( 'locations' => $locations ) ) . ';',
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
		return $this->render( $attributes, get_block_wrapper_attributes( array( 'class' => 'chairit-hours' ) ) );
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
				'location'   => 0,
				'name'       => 'no',
				'status'     => 'yes',
				'exceptions' => 'yes',
			),
			$atts,
			'chairit_opening_hours'
		);

		wp_enqueue_style( 'chairit-opening-hours' );
		wp_enqueue_script( 'chairit-opening-hours-view' );

		return $this->render(
			array(
				'locationId'       => absint( $atts['location'] ),
				'showLocationName' => 'yes' === $atts['name'],
				'showStatus'       => 'yes' === $atts['status'],
				'showExceptions'   => 'yes' === $atts['exceptions'],
			),
			'class="wp-block-chairit-opening-hours chairit-hours"'
		);
	}

	/**
	 * Bouwt de HTML.
	 *
	 * @param array  $attributes         Attributen (zie block.json).
	 * @param string $wrapper_attributes Attributen voor de buitenste div (al ge-escaped).
	 * @param int    $now                Tijdstip (voor tests), standaard nu.
	 * @return string
	 */
	public function render( array $attributes, $wrapper_attributes, $now = null ) {
		$attributes = wp_parse_args(
			$attributes,
			array(
				'locationId'       => 0,
				'showLocationName' => false,
				'showStatus'       => true,
				'showExceptions'   => true,
			)
		);

		$location = $this->location( (int) $attributes['locationId'] );
		if ( ! $location || null === $this->locations->hours()->get_weekly( $location->id ) ) {
			return $this->empty_message( $wrapper_attributes );
		}

		$now   = null === $now ? time() : (int) $now;
		$today = wp_date( 'Y-m-d', $now );

		$html = sprintf( '<div %1$s data-chairit-hours="%2$s">', $wrapper_attributes, esc_attr( wp_json_encode( $this->script_data( $location->id, $today ) ) ) );

		if ( $attributes['showLocationName'] ) {
			$html .= sprintf( '<p class="chairit-hours__name">%s</p>', esc_html( $location->name ) );
		}
		if ( $attributes['showStatus'] ) {
			$html .= $this->render_status( $location->id, $now );
		}
		$html .= $this->render_week( $location, $today );
		if ( $attributes['showExceptions'] ) {
			$html .= $this->render_exceptions( $location->id, $today );
		}

		return $html . '</div>';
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
			esc_html__( 'No opening hours to show yet. Set them under ChairIt > Locations.', 'chairit' )
		);
	}

	/**
	 * Gekozen vestiging, of de eerste actieve.
	 *
	 * @param int $location_id Vestiging (0 = eerste actieve).
	 * @return object|null
	 */
	private function location( $location_id ) {
		if ( $location_id ) {
			$location = $this->locations->get( $location_id );
			return $location && (int) $location->active ? $location : null;
		}
		$active = $this->locations->all( true );
		return empty( $active ) ? null : $active[0];
	}

	/**
	 * "Nu open · sluit om 18:00" (het script werkt dit bij).
	 *
	 * @param int $location_id Vestiging.
	 * @param int $now         Tijdstip.
	 * @return string
	 */
	private function render_status( $location_id, $now ) {
		$status = $this->status_line( $location_id, $now );

		return sprintf(
			'<p class="chairit-hours__status %1$s" role="status">%2$s</p>',
			$status['open'] ? 'is-open' : 'is-closed',
			esc_html( $status['text'] )
		);
	}

	/**
	 * Is de vestiging open, als zin: "Nu open · sluit om 18:00" (ook gebruikt door het blok Vestigingen).
	 *
	 * @param int $location_id Vestiging.
	 * @param int $now         Tijdstip (timestamp).
	 * @return array open (bool), text (string).
	 */
	public function status_line( $location_id, $now ) {
		$status = $this->locations->hours()->status( $location_id, new DateTimeImmutable( '@' . $now ) );
		$texts  = $this->status_texts();

		if ( $status['open'] ) {
			$text = sprintf( $texts['open'], $this->time( $status['until'] ) );
		} elseif ( $status['next'] ) {
			$next_date = $status['next']->format( 'Y-m-d' );
			$today     = wp_date( 'Y-m-d', $now );
			$tomorrow  = wp_date( 'Y-m-d', $now + DAY_IN_SECONDS );
			if ( $next_date === $today ) {
				$text = sprintf( $texts['today'], $this->time( $status['next'] ) );
			} elseif ( $next_date === $tomorrow ) {
				$text = sprintf( $texts['tomorrow'], $this->time( $status['next'] ) );
			} else {
				$text = sprintf( $texts['on'], Chairit_Opening_Hours::weekday_name( (int) $status['next']->format( 'N' ) ), $this->time( $status['next'] ) );
			}
		} else {
			$text = $texts['closed'];
		}

		return array(
			'open' => $status['open'],
			'text' => $text,
		);
	}

	/**
	 * Het vaste weekpatroon; vandaag gemarkeerd.
	 *
	 * @param object $location Vestiging.
	 * @param string $today    Datum (Y-m-d).
	 * @return string
	 */
	private function render_week( $location, $today ) {
		$weekly        = $this->locations->hours()->get_weekly( $location->id );
		$today_weekday = (int) ( new DateTimeImmutable( $today, wp_timezone() ) )->format( 'N' );

		/* translators: %s: name of the location. */
		$html = sprintf( '<table class="chairit-hours__week"><caption class="chairit-visually-hidden">%s</caption><tbody>', esc_html( sprintf( __( 'Opening hours of %s', 'chairit' ), $location->name ) ) );

		foreach ( Chairit_Opening_Hours::ordered_weekdays() as $day ) {
			$ranges = $weekly[ $day ];
			$html  .= sprintf(
				'<tr data-weekday="%1$d"%2$s><th scope="row">%3$s</th><td>%4$s</td></tr>',
				(int) $day,
				$day === $today_weekday ? ' class="is-today"' : '',
				esc_html( Chairit_Opening_Hours::weekday_name( $day ) ),
				empty( $ranges )
					? '<span class="chairit-hours__closed">' . esc_html__( 'Closed', 'chairit' ) . '</span>'
					: esc_html( Chairit_Opening_Hours::format_ranges( $ranges ) )
			);
		}

		return $html . '</tbody></table>';
	}

	/**
	 * Komende uitzonderingen.
	 *
	 * @param int    $location_id Vestiging.
	 * @param string $today       Datum (Y-m-d).
	 * @return string
	 */
	private function render_exceptions( $location_id, $today ) {
		$until      = ( new DateTimeImmutable( $today, wp_timezone() ) )->modify( '+' . self::EXCEPTIONS_DAYS . ' days' )->format( 'Y-m-d' );
		$exceptions = array_slice( $this->locations->hours()->get_exceptions( $location_id, $today, $until ), 0, self::EXCEPTIONS_MAX );
		if ( empty( $exceptions ) ) {
			return '';
		}

		$html = sprintf( '<div class="chairit-hours__exceptions"><p class="chairit-hours__exceptions-title">%s</p><ul>', esc_html__( 'Upcoming changes', 'chairit' ) );

		foreach ( $exceptions as $exception ) {
			$dates = Chairit_Opening_Hours::format_date( $exception->start_date );
			if ( $exception->end_date !== $exception->start_date ) {
				/* translators: 1: start date, 2: end date. */
				$dates = sprintf( _x( '%1$s – %2$s', 'date range', 'chairit' ), $dates, Chairit_Opening_Hours::format_date( $exception->end_date ) );
			}
			$hours = (int) $exception->closed ? __( 'Closed', 'chairit' ) : Chairit_Opening_Hours::format_ranges( $exception->hours );

			$html .= sprintf(
				'<li><span class="chairit-hours__date">%1$s</span>: <span class="chairit-hours__range">%2$s</span>%3$s</li>',
				esc_html( $dates ),
				esc_html( $hours ),
				'' === $exception->note ? '' : ' <span class="chairit-hours__note">(' . esc_html( $exception->note ) . ')</span>'
			);
		}

		return $html . '</ul></div>';
	}

	/**
	 * Gegevens voor het script: dagen en tijdvakken als tijdstempels, plus vertaalde teksten.
	 *
	 * @param int    $location_id Vestiging.
	 * @param string $today       Datum (Y-m-d).
	 * @return array
	 */
	private function script_data( $location_id, $today ) {
		$hours = $this->locations->hours();
		$start = new DateTimeImmutable( $today, wp_timezone() );
		$days  = array();

		for ( $i = 0; $i < self::SCRIPT_DAYS; $i++ ) {
			$day    = $start->modify( "+$i days" );
			$days[] = array(
				'from'    => $day->getTimestamp(),
				'to'      => $day->modify( '+1 day' )->getTimestamp(),
				'weekday' => (int) $day->format( 'N' ),
				'label'   => Chairit_Opening_Hours::weekday_name( (int) $day->format( 'N' ) ),
			);
		}

		$slots = array_map(
			function ( $slot ) {
				return array(
					's'  => $slot['start']->getTimestamp(),
					'e'  => $slot['end']->getTimestamp(),
					'sl' => $this->time( $slot['start'] ),
					'el' => $this->time( $slot['end'] ),
				);
			},
			$hours->slots( $location_id, $today, self::SCRIPT_DAYS )
		);

		return array(
			'days'  => $days,
			'slots' => $slots,
			't'     => $this->status_texts(),
		);
	}

	/**
	 * Vertaalde statusteksten (ook gebruikt door het script).
	 *
	 * @return string[]
	 */
	private function status_texts() {
		return array(
			/* translators: %s: closing time. */
			'open'     => __( 'Open now · closes at %s', 'chairit' ),
			/* translators: %s: opening time. */
			'today'    => __( 'Closed now · opens today at %s', 'chairit' ),
			/* translators: %s: opening time. */
			'tomorrow' => __( 'Closed · opens tomorrow at %s', 'chairit' ),
			/* translators: 1: day of the week, 2: opening time. */
			'on'       => __( 'Closed · opens on %1$s at %2$s', 'chairit' ),
			'closed'   => __( 'Closed', 'chairit' ),
		);
	}

	/**
	 * Tijdstip in de tijdnotatie van de site.
	 *
	 * @param DateTimeInterface $moment Tijdstip.
	 * @return string
	 */
	private function time( DateTimeInterface $moment ) {
		return wp_date( get_option( 'time_format' ), $moment->getTimestamp() );
	}
}
