<?php
/**
 * Register all hooks for the plugin.
 *
 * @package LearnKit\Core
 */

namespace LearnKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maintains and registers all hooks for the plugin.
 */
class Loader {

	/**
	 * Actions registered with WordPress.
	 *
	 * @var array
	 */
	protected $actions = [];

	/**
	 * Filters registered with WordPress.
	 *
	 * @var array
	 */
	protected $filters = [];

	/**
	 * Add a new action to the collection.
	 *
	 * @param string $hook          The name of the WordPress action.
	 * @param object $component     A reference to the instance of the object.
	 * @param string $callback      The name of the function definition on the $component.
	 * @param int    $priority      Priority at which the function should be fired.
	 * @param int    $accepted_args Number of arguments that should be passed to the callback.
	 */
	public function add_action( $hook, $component, $callback, $priority = 10, $accepted_args = 1 ) {
		$this->actions = $this->add( $this->actions, $hook, $component, $callback, $priority, $accepted_args );
	}

	/**
	 * Add a new filter to the collection.
	 *
	 * @param string $hook          The name of the WordPress filter.
	 * @param object $component     A reference to the instance of the object.
	 * @param string $callback      The name of the function definition on the $component.
	 * @param int    $priority      Priority at which the function should be fired.
	 * @param int    $accepted_args Number of arguments that should be passed to the callback.
	 */
	public function add_filter( $hook, $component, $callback, $priority = 10, $accepted_args = 1 ) {
		$this->filters = $this->add( $this->filters, $hook, $component, $callback, $priority, $accepted_args );
	}

	/**
	 * Register a shortcode. Shortcodes are registered immediately (not deferred).
	 */
	public function add_shortcode( $tag, $component, $callback ) {
		add_shortcode( $tag, [ $component, $callback ] );
	}

	/**
	 * Utility function for registering hooks.
	 */
	private function add( $hooks, $hook, $component, $callback, $priority, $accepted_args ) {
		$hooks[] = [
			'hook'          => $hook,
			'component'     => $component,
			'callback'      => $callback,
			'priority'      => $priority,
			'accepted_args' => $accepted_args,
		];
		return $hooks;
	}

	/**
	 * Register the filters and actions with WordPress.
	 */
	public function run() {
		foreach ( $this->filters as $hook ) {
			add_filter(
				$hook['hook'],
				[ $hook['component'], $hook['callback'] ],
				$hook['priority'],
				$hook['accepted_args']
			);
		}

		foreach ( $this->actions as $hook ) {
			add_action(
				$hook['hook'],
				[ $hook['component'], $hook['callback'] ],
				$hook['priority'],
				$hook['accepted_args']
			);
		}
	}
}