<?php
/**
 * Formuliervelden voor openingstijden en roosters.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Weekpatroon- en uitzonderingen-editor, gebruikt voor openingstijden (vestiging)
 * en voor rooster en afwezigheid (behandelaar).
 *
 * Twee panelen met een compacte tabel. Werkt zonder JavaScript (vaste invoervelden);
 * admin/js/chairit-admin.js voegt tijdvakken/uitzonderingen toe, verbergt velden van
 * gesloten dagen, kopieert dagen en vult bij een open uitzondering de gewone tijden voor.
 */
class Chairit_Admin_Hours_Fields {

	/**
	 * Is het sjabloon voor een tijdvak al op de pagina gezet?
	 *
	 * @var bool
	 */
	private static $range_template_done = false;

	/**
	 * Sectie met een weekpatroon.
	 *
	 * @param array $week Formulierformaat.
	 * @param bool  $configured Of de tijden al eens zijn opgeslagen.
	 * @param array $args Zie de standaardwaarden hieronder.
	 */
	public static function render_week_section( array $week, $configured, array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'name'          => 'opening_hours',
				'id'            => 'chairit-week',
				'title'         => __( 'Opening hours', 'chairit' ),
				'description'   => __( 'Your regular weekly schedule. Use several time slots only if the salon really closes in between; breaks of your staff are set in their schedule.', 'chairit' ),
				'not_set'       => __( 'The opening hours have not been set yet. A suggestion has been filled in; adjust it and save.', 'chairit' ),
				'open_header'   => __( 'Open', 'chairit' ),
				/* translators: %s: day of the week. */
				'toggle_label'  => __( 'Open on %s', 'chairit' ),
				'closed_label'  => __( 'Closed', 'chairit' ),
				'section_attrs' => '',
				'actions'       => '',
				'footer'        => '',
			)
		);

		self::open_section( $args['title'], $args['description'], $args['section_attrs'] );

		if ( ! $configured ) {
			printf( '<div class="notice notice-info inline"><p>%s</p></div>', esc_html( $args['not_set'] ) );
		}
		if ( '' !== $args['actions'] ) {
			echo '<div class="chairit-section__actions">' . $args['actions'] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Door de aanroeper opgebouwd met esc_*.
		}

		printf( '<div class="chairit-panel"><table class="chairit-grid chairit-week" id="%s"><thead><tr>', esc_attr( $args['id'] ) );
		printf(
			'<th scope="col" class="column-day">%1$s</th><th scope="col" class="column-open">%2$s</th><th scope="col">%3$s</th><th scope="col" class="column-actions"><span class="screen-reader-text">%4$s</span></th>',
			esc_html__( 'Day', 'chairit' ),
			esc_html( $args['open_header'] ),
			esc_html__( 'Hours', 'chairit' ),
			esc_html__( 'Actions', 'chairit' )
		);
		echo '</tr></thead><tbody>';

		foreach ( Chairit_Opening_Hours::ordered_weekdays() as $day ) {
			$values = isset( $week[ $day ] ) ? $week[ $day ] : array(
				'open'   => false,
				'ranges' => array(),
			);
			$open   = ! empty( $values['open'] );
			$name   = $args['name'] . '[' . $day . ']';
			$label  = Chairit_Opening_Hours::weekday_name( $day );

			printf( '<tr class="chairit-day%1$s" data-weekday="%2$d">', $open ? '' : ' is-closed', (int) $day );
			printf( '<th scope="row" class="column-day">%s</th>', esc_html( $label ) );
			printf(
				'<td class="column-open"><label class="chairit-switch"><input type="checkbox" class="chairit-open-toggle" name="%1$s[open]" value="1" %2$s aria-label="%3$s"><span class="chairit-switch__track" aria-hidden="true"></span></label></td>',
				esc_attr( $name ),
				checked( $open, true, false ),
				esc_attr( sprintf( $args['toggle_label'], $label ) )
			);
			echo '<td class="chairit-day__hours"><div class="chairit-inline">';
			self::render_ranges( $name . '[ranges]', isset( $values['ranges'] ) ? $values['ranges'] : array(), $open );
			printf( '<span class="chairit-badge chairit-closed-label">%s</span>', esc_html( $args['closed_label'] ) );
			echo '</div></td>';
			printf(
				'<td class="column-actions"><button type="button" class="chairit-ghost-button chairit-copy-day" title="%1$s"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span><span class="chairit-copy-day__text">%2$s</span></button></td>',
				esc_attr__( 'Copy these hours to all days', 'chairit' ),
				esc_html__( 'Copy to all days', 'chairit' )
			);
			echo '</tr>';
		}//end foreach

		echo '</tbody></table></div>';
		if ( '' !== $args['footer'] ) {
			echo $args['footer']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Door de aanroeper opgebouwd met esc_*.
		}
		self::render_range_template();
		self::close_section();
	}

	/**
	 * Sectie met uitzonderingen (per datum of periode).
	 *
	 * @param array $exceptions Formulierformaat.
	 * @param array $args       Zie de standaardwaarden hieronder.
	 */
	public static function render_exceptions_section( array $exceptions, array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'name'         => 'exceptions',
				'week'         => 'chairit-week',
				'title'        => __( 'Exceptions', 'chairit' ),
				'description'  => __( 'Closed on a public holiday, or open at different times (for example closing an hour earlier)? Add an exception. It always takes precedence over the weekly schedule. Past exceptions are hidden.', 'chairit' ),
				'open_header'  => __( 'Open', 'chairit' ),
				'toggle_label' => __( 'Open on this date', 'chairit' ),
				'closed_label' => __( 'Closed all day', 'chairit' ),
				'add_label'    => __( 'Add exception', 'chairit' ),
				'empty'        => __( 'No exceptions yet.', 'chairit' ),
				'placeholder'  => __( 'Public holiday', 'chairit' ),
			)
		);

		self::open_section( $args['title'], $args['description'] );

		printf( '<div class="chairit-panel"><table class="chairit-grid chairit-exceptions-table" data-chairit-week="%s"><thead><tr>', esc_attr( $args['week'] ) );
		printf(
			'<th scope="col" class="column-date">%1$s</th><th scope="col" class="column-date">%2$s</th><th scope="col" class="column-open">%3$s</th><th scope="col">%4$s</th><th scope="col" class="column-note">%5$s</th><th scope="col" class="column-actions"><span class="screen-reader-text">%6$s</span></th>',
			esc_html__( 'Date', 'chairit' ),
			esc_html__( 'Until (optional)', 'chairit' ),
			esc_html( $args['open_header'] ),
			esc_html__( 'Hours', 'chairit' ),
			esc_html__( 'Note', 'chairit' ),
			esc_html__( 'Actions', 'chairit' )
		);
		echo '</tr></thead><tbody class="chairit-exceptions">';

		foreach ( array_values( $exceptions ) as $index => $exception ) {
			self::render_exception( (string) $index, $exception, $args );
		}

		printf( '<tr class="chairit-exceptions-empty"><td colspan="6">%s</td></tr>', esc_html( $args['empty'] ) );
		echo '</tbody></table>';

		printf(
			'<div class="chairit-panel__footer"><button type="button" class="button chairit-add-exception"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> %s</button></div>',
			esc_html( $args['add_label'] )
		);
		echo '</div>';

		echo '<template id="chairit-exception-template">';
		self::render_exception( '__INDEX__', array( 'closed' => true ), $args );
		echo '</template>';

		self::render_range_template();
		self::close_section();
	}

	/**
	 * Begin van een sectie met kop en uitleg.
	 *
	 * @param string $title       Kop.
	 * @param string $description Uitleg.
	 * @param string $attributes  Extra (al ge-escapete) attributen.
	 */
	private static function open_section( $title, $description, $attributes = '' ) {
		printf(
			'<section class="chairit-section"%3$s><div class="chairit-section__header"><h2>%1$s</h2><p>%2$s</p></div>',
			esc_html( $title ),
			esc_html( $description ),
			'' === $attributes ? '' : ' ' . $attributes // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Door de aanroeper ge-escaped.
		);
	}

	/**
	 * Einde van een sectie.
	 */
	private static function close_section() {
		echo '</section>';
	}

	/**
	 * Eén uitzondering (tabelrij).
	 *
	 * @param string $index     Index in de naam (of __INDEX__ in het sjabloon).
	 * @param array  $exception Formulierformaat.
	 * @param array  $args      Instellingen van de sectie.
	 */
	private static function render_exception( $index, array $exception, array $args ) {
		$name   = $args['name'] . '[' . $index . ']';
		$closed = ! isset( $exception['closed'] ) || ! empty( $exception['closed'] );
		$ranges = isset( $exception['ranges'] ) && ! empty( $exception['ranges'] ) ? $exception['ranges'] : array(
			array(
				'start' => '',
				'end'   => '',
			),
		);

		printf( '<tr class="chairit-exception%s">', $closed ? ' is-closed' : '' );

		printf(
			'<td class="column-date"><input type="date" class="chairit-input chairit-exception-start" name="%1$s[start_date]" value="%2$s" aria-label="%3$s"></td>',
			esc_attr( $name ),
			esc_attr( isset( $exception['start_date'] ) ? $exception['start_date'] : '' ),
			esc_attr__( 'Date', 'chairit' )
		);
		printf(
			'<td class="column-date"><input type="date" class="chairit-input" name="%1$s[end_date]" value="%2$s" aria-label="%3$s"></td>',
			esc_attr( $name ),
			esc_attr( isset( $exception['end_date'] ) ? $exception['end_date'] : '' ),
			esc_attr__( 'Until (optional)', 'chairit' )
		);

		// Schakelaar zoals in het weekpatroon. Verborgen veld "1" (dicht/vrij) wordt overschreven door de checkbox "0" (open/werkt).
		printf(
			'<td class="column-open"><input type="hidden" name="%1$s[closed]" value="1"><label class="chairit-switch"><input type="checkbox" class="chairit-exception-open" name="%1$s[closed]" value="0" %2$s aria-label="%3$s"><span class="chairit-switch__track" aria-hidden="true"></span></label></td>',
			esc_attr( $name ),
			checked( $closed, false, false ),
			esc_attr( $args['toggle_label'] )
		);

		echo '<td class="chairit-exception__cell"><div class="chairit-inline chairit-exception__hours">';
		self::render_ranges( $name . '[ranges]', $ranges, true );
		printf( '<span class="chairit-badge chairit-closed-label">%s</span>', esc_html( $args['closed_label'] ) );
		echo '</div></td>';

		printf(
			'<td class="column-note"><input type="text" class="chairit-input" name="%1$s[note]" value="%2$s" maxlength="191" placeholder="%3$s" aria-label="%4$s"></td>',
			esc_attr( $name ),
			esc_attr( isset( $exception['note'] ) ? $exception['note'] : '' ),
			esc_attr( $args['placeholder'] ),
			esc_attr__( 'Note', 'chairit' )
		);
		printf(
			'<td class="column-actions"><button type="button" class="chairit-ghost-button is-danger chairit-remove-exception" aria-label="%s"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></td>',
			esc_attr__( 'Remove', 'chairit' )
		);

		echo '</tr>';
	}

	/**
	 * Tijdvakken naast elkaar, met knop om er een toe te voegen.
	 *
	 * @param string $name   Basisnaam, bijv. opening_hours[1][ranges].
	 * @param array  $ranges Formulierformaat.
	 * @param bool   $open   Dag is open (anders een voorstel tonen voor als hij open gaat).
	 */
	private static function render_ranges( $name, array $ranges, $open ) {
		if ( empty( $ranges ) ) {
			$ranges = array(
				array(
					'start' => $open ? '' : '09:00',
					'end'   => $open ? '' : '17:00',
				),
			);
		}

		printf( '<div class="chairit-ranges" data-name="%s">', esc_attr( $name ) );
		foreach ( array_values( $ranges ) as $index => $range ) {
			self::render_range( $name . '[' . $index . ']', $range );
		}
		echo '</div>';
		printf(
			'<button type="button" class="chairit-ghost-button chairit-add-range" title="%1$s"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><span class="screen-reader-text">%1$s</span></button>',
			esc_attr__( 'Add time slot', 'chairit' )
		);
	}

	/**
	 * Eén tijdvak.
	 *
	 * @param string $name  Naam, bijv. opening_hours[1][ranges][0].
	 * @param array  $range start en end.
	 */
	private static function render_range( $name, array $range ) {
		printf(
			'<span class="chairit-range"><input type="time" class="chairit-input" name="%1$s[start]" value="%2$s" aria-label="%3$s"><span class="chairit-range__sep" aria-hidden="true">–</span><input type="time" class="chairit-input" name="%1$s[end]" value="%4$s" aria-label="%5$s"><button type="button" class="chairit-range__remove chairit-remove-range" aria-label="%6$s">&times;</button></span>',
			esc_attr( $name ),
			esc_attr( isset( $range['start'] ) ? $range['start'] : '' ),
			esc_attr__( 'Start time', 'chairit' ),
			esc_attr( isset( $range['end'] ) ? $range['end'] : '' ),
			esc_attr__( 'End time', 'chairit' ),
			esc_attr__( 'Remove time slot', 'chairit' )
		);
	}

	/**
	 * Sjabloon voor een nieuw tijdvak (eenmaal per pagina).
	 */
	private static function render_range_template() {
		if ( self::$range_template_done ) {
			return;
		}
		self::$range_template_done = true;

		echo '<template id="chairit-range-template">';
		self::render_range(
			'__NAME__',
			array(
				'start' => '09:00',
				'end'   => '17:00',
			)
		);
		echo '</template>';
	}
}
