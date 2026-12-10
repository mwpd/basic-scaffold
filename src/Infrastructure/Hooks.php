<?php
/**
 * MWPD Basic Plugin Scaffold.
 *
 * @package   MWPD\BasicScaffold
 * @author    Alain Schlesser <alain.schlesser@gmail.com>
 * @license   MIT
 * @link      https://www.mwpd.io/
 * @copyright 2019 Alain Schlesser
 */

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Infrastructure;

/**
 * Registers, queries and removes WordPress hook callbacks through the plugin's
 * runtime exception boundary.
 *
 * The interface is deliberately narrower than WordPress's procedural hook API:
 * - add_action() and add_filter() return nothing, because WordPress always
 *   returns true.
 * - has_action() and has_filter() always take a callback, because checking
 *   whether any callback is registered on a hook does not involve callback
 *   identity and can call WordPress directly.
 * - Callbacks are typed callable; callbacks with by-reference parameters are
 *   rejected rather than silently losing reference modifications.
 */
interface Hooks {

	/**
	 * Register an action callback.
	 *
	 * @param string   $hook_name     WordPress action name.
	 * @param callable $callback      Callback to invoke when the action runs.
	 * @param int      $priority      Optional. Priority at which the callback runs.
	 *                                Defaults to 10.
	 * @param int      $accepted_args Optional. Number of arguments the callback accepts.
	 *                                Defaults to 1.
	 */
	public function add_action(
		string $hook_name,
		callable $callback,
		int $priority = 10,
		int $accepted_args = 1
	): void;

	/**
	 * Register a filter callback.
	 *
	 * @param string   $hook_name     WordPress filter name.
	 * @param callable $callback      Callback to invoke when the filter runs.
	 * @param int      $priority      Optional. Priority at which the callback runs.
	 *                                Defaults to 10.
	 * @param int      $accepted_args Optional. Number of arguments the callback accepts.
	 *                                Defaults to 1.
	 */
	public function add_filter(
		string $hook_name,
		callable $callback,
		int $priority = 10,
		int $accepted_args = 1
	): void;

	/**
	 * Remove a previously registered action callback.
	 *
	 * @param string   $hook_name WordPress action name.
	 * @param callable $callback  Callback originally registered through this instance.
	 * @param int      $priority  Optional. Priority the callback was registered at.
	 *                            Defaults to 10.
	 * @return bool Whether the callback existed and was removed.
	 */
	public function remove_action( string $hook_name, callable $callback, int $priority = 10 ): bool;

	/**
	 * Remove a previously registered filter callback.
	 *
	 * @param string   $hook_name WordPress filter name.
	 * @param callable $callback  Callback originally registered through this instance.
	 * @param int      $priority  Optional. Priority the callback was registered at.
	 *                            Defaults to 10.
	 * @return bool Whether the callback existed and was removed.
	 */
	public function remove_filter( string $hook_name, callable $callback, int $priority = 10 ): bool;

	/**
	 * Check whether a callback is registered for an action.
	 *
	 * @param string    $hook_name WordPress action name.
	 * @param callable  $callback  Callback originally registered through this instance.
	 * @param int|false $priority  Optional. Specific priority to check, or false to find
	 *                             the lowest matching priority. Defaults to false.
	 * @return int|bool Priority if found when $priority is false, boolean when $priority
	 *                  is an integer, or false if not registered.
	 */
	public function has_action( string $hook_name, callable $callback, $priority = false );

	/**
	 * Check whether a callback is registered for a filter.
	 *
	 * @param string    $hook_name WordPress filter name.
	 * @param callable  $callback  Callback originally registered through this instance.
	 * @param int|false $priority  Optional. Specific priority to check, or false to find
	 *                             the lowest matching priority. Defaults to false.
	 * @return int|bool Priority if found when $priority is false, boolean when $priority
	 *                  is an integer, or false if not registered.
	 */
	public function has_filter( string $hook_name, callable $callback, $priority = false );
}
