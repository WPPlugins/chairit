<?php
/**
 * Loader voor actions en filters.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verzamelt alle actions en filters van de plugin en registreert ze in één keer.
 */
class Chairit_Loader {

	/**
	 * Geregistreerde actions.
	 *
	 * @var array
	 */
	protected $actions = array();

	/**
	 * Geregistreerde filters.
	 *
	 * @var array
	 */
	protected $filters = array();

	/**
	 * Voegt een action toe aan de lijst.
	 *
	 * @param string $hook          Naam van de WordPress-hook.
	 * @param object $component     Object met de callback.
	 * @param string $callback      Methodenaam op het object.
	 * @param int    $priority      Prioriteit.
	 * @param int    $accepted_args Aantal argumenten.
	 */
	public function add_action( $hook, $component, $callback, $priority = 10, $accepted_args = 1 ) {
		$this->actions[] = $this->hook( $hook, $component, $callback, $priority, $accepted_args );
	}

	/**
	 * Voegt een filter toe aan de lijst.
	 *
	 * @param string $hook          Naam van de WordPress-hook.
	 * @param object $component     Object met de callback.
	 * @param string $callback      Methodenaam op het object.
	 * @param int    $priority      Prioriteit.
	 * @param int    $accepted_args Aantal argumenten.
	 */
	public function add_filter( $hook, $component, $callback, $priority = 10, $accepted_args = 1 ) {
		$this->filters[] = $this->hook( $hook, $component, $callback, $priority, $accepted_args );
	}

	/**
	 * Bundelt de gegevens van één hook.
	 *
	 * @param string $hook          Naam van de WordPress-hook.
	 * @param object $component     Object met de callback.
	 * @param string $callback      Methodenaam op het object.
	 * @param int    $priority      Prioriteit.
	 * @param int    $accepted_args Aantal argumenten.
	 * @return array
	 */
	private function hook( $hook, $component, $callback, $priority, $accepted_args ) {
		return array(
			'hook'          => $hook,
			'component'     => $component,
			'callback'      => $callback,
			'priority'      => $priority,
			'accepted_args' => $accepted_args,
		);
	}

	/**
	 * Registreert alle verzamelde hooks bij WordPress.
	 */
	public function run() {
		foreach ( $this->filters as $h ) {
			add_filter( $h['hook'], array( $h['component'], $h['callback'] ), $h['priority'], $h['accepted_args'] );
		}
		foreach ( $this->actions as $h ) {
			add_action( $h['hook'], array( $h['component'], $h['callback'] ), $h['priority'], $h['accepted_args'] );
		}
	}
}
