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

namespace MWPD\BasicScaffold\Infrastructure\Hook;

use Closure;
use MWPD\BasicScaffold\Exception\InvalidArgument;
use MWPD\BasicScaffold\Infrastructure\ExceptionBoundary;
use MWPD\BasicScaffold\Infrastructure\Failure\FailureSite;
use MWPD\BasicScaffold\Infrastructure\Failure\WordPressExceptionBoundary;
use MWPD\BasicScaffold\Infrastructure\Hooks;
use ReflectionFunction;

/**
 * WordPress-backed Hooks implementation that wraps callbacks in the plugin's
 * runtime exception boundary.
 *
 * Actions and filters share one key space per (hook, priority, callback
 * identity), matching WordPress's _wp_filter_build_unique_id(). Re-adding the
 * same callback reuses and updates its GuardedCallback wrapper in place so
 * WordPress keeps its position and repeated registration stays idempotent
 * (design principle 11).
 *
 * Because remove_*() and has_*() look up wrappers created by this instance,
 * the composition root must share Hooks across the plugin.
 */
final class GuardedHooks implements Hooks {

	/**
	 * Exception boundary applied when a wrapped callback throws.
	 */
	private ExceptionBoundary $exception_boundary;

	/**
	 * Registered wrappers keyed by hook name, priority and callback identity.
	 *
	 * @var array<string, array<int, array<string, GuardedCallback>>>
	 */
	private array $wrappers = [];

	/**
	 * Instantiate a GuardedHooks object.
	 *
	 * @param ExceptionBoundary|null $exception_boundary Optional. Exception boundary to use.
	 *                                                   Defaults to WordPressExceptionBoundary
	 *                                                   without a diagnostic action.
	 */
	public function __construct( ?ExceptionBoundary $exception_boundary = null ) {
		$this->exception_boundary = $exception_boundary ?? new WordPressExceptionBoundary( '' );
	}

	/**
	 * Register an action callback.
	 *
	 * @param string   $hook_name     WordPress action name.
	 * @param callable $callback      Callback to invoke when the action runs.
	 * @param int      $priority      Optional. Priority at which the callback runs.
	 *                                Defaults to 10.
	 * @param int      $accepted_args Optional. Number of arguments the callback accepts.
	 *                                Defaults to 1.
	 *
	 * @throws InvalidArgument If the callback declares a by-reference parameter.
	 */
	public function add_action(
		string $hook_name,
		callable $callback,
		int $priority = 10,
		int $accepted_args = 1
	): void {
		$this->add_hook( $hook_name, $callback, $priority, $accepted_args, false );
	}

	/**
	 * Register a filter callback.
	 *
	 * @param string   $hook_name     WordPress filter name.
	 * @param callable $callback      Callback to invoke when the filter runs.
	 * @param int      $priority      Optional. Priority at which the callback runs.
	 *                                Defaults to 10.
	 * @param int      $accepted_args Optional. Number of arguments the callback accepts.
	 *                                Defaults to 1.
	 *
	 * @throws InvalidArgument If the callback declares a by-reference parameter.
	 */
	public function add_filter(
		string $hook_name,
		callable $callback,
		int $priority = 10,
		int $accepted_args = 1
	): void {
		$this->add_hook( $hook_name, $callback, $priority, $accepted_args, true );
	}

	/**
	 * Remove a previously registered action callback.
	 *
	 * @param string   $hook_name WordPress action name.
	 * @param callable $callback  Callback originally registered through this instance.
	 * @param int      $priority  Optional. Priority the callback was registered at.
	 *                            Defaults to 10.
	 * @return bool Whether the callback existed and was removed.
	 */
	public function remove_action( string $hook_name, callable $callback, int $priority = 10 ): bool {
		return $this->remove_hook( $hook_name, $callback, $priority, false );
	}

	/**
	 * Remove a previously registered filter callback.
	 *
	 * @param string   $hook_name WordPress filter name.
	 * @param callable $callback  Callback originally registered through this instance.
	 * @param int      $priority  Optional. Priority the callback was registered at.
	 *                            Defaults to 10.
	 * @return bool Whether the callback existed and was removed.
	 */
	public function remove_filter( string $hook_name, callable $callback, int $priority = 10 ): bool {
		return $this->remove_hook( $hook_name, $callback, $priority, true );
	}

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
	public function has_action( string $hook_name, callable $callback, $priority = false ) {
		return $this->has_hook( $hook_name, $callback, $priority, false );
	}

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
	public function has_filter( string $hook_name, callable $callback, $priority = false ) {
		return $this->has_hook( $hook_name, $callback, $priority, true );
	}

	/**
	 * Register or update a wrapped action or filter callback.
	 *
	 * @param string   $hook_name     WordPress hook name.
	 * @param callable $callback      Callback to wrap.
	 * @param int      $priority      Hook priority.
	 * @param int      $accepted_args Number of arguments the callback accepts.
	 * @param bool     $is_filter     Whether the hook is a filter rather than an action.
	 *
	 * @throws InvalidArgument If the callback declares a by-reference parameter.
	 */
	private function add_hook(
		string $hook_name,
		callable $callback,
		int $priority,
		int $accepted_args,
		bool $is_filter
	): void {
		$this->assert_no_by_reference_parameters( $hook_name, $callback );

		$identity = self::callback_identity( $callback );
		$wrapper  = $this->wrappers[ $hook_name ][ $priority ][ $identity ] ?? null;

		if ( null !== $wrapper ) {
			$wrapper->update( $is_filter, $accepted_args );
		} else {
			$wrapper = new GuardedCallback(
				$callback,
				$is_filter,
				$accepted_args,
				$this->exception_boundary,
				FailureSite::for_hook( $hook_name, $priority, self::describe_callback( $callback ) )
			);

			$this->wrappers[ $hook_name ][ $priority ][ $identity ] = $wrapper;
		}

		// Always ask WordPress for at least one argument so a zero-argument
		// filter still receives its input value to fall back to on failure.
		$wp_accepted_args = \max( 1, $accepted_args );

		if ( $is_filter ) {
			/**
			 * GuardedHooks forwards arbitrary hook names from callers.
			 *
			 * @psalm-suppress HookNotFound
			 */
			\add_filter( $hook_name, $wrapper, $priority, $wp_accepted_args );

			return;
		}

		// GuardedCallback serves actions and filters alike to preserve identity; actions return null.
		/**
		 * GuardedHooks forwards arbitrary hook names and signatures; PsalmWordPress
		 * matches a bare variable against a zero-arg dynamic core action.
		 *
		 * @psalm-suppress HookInvalidArgs
		 * @psalm-suppress ArgumentTypeCoercion
		 * @psalm-suppress PossiblyInvalidArgument
		 * @psalm-suppress InvalidArgument
		 */
		/* @phpstan-ignore return.void (GuardedCallback serves both actions and filters) */
		\add_action( $hook_name, $wrapper, $priority, $wp_accepted_args );
	}

	/**
	 * Remove a previously wrapped hook callback.
	 *
	 * @param string   $hook_name WordPress hook name.
	 * @param callable $callback  Original callback.
	 * @param int      $priority  Registered priority.
	 * @param bool     $is_filter Whether to remove through remove_filter().
	 * @return bool Whether WordPress removed the callback.
	 */
	private function remove_hook( string $hook_name, callable $callback, int $priority, bool $is_filter ): bool {
		$identity = self::callback_identity( $callback );
		$wrapper  = $this->wrappers[ $hook_name ][ $priority ][ $identity ] ?? null;

		if ( null === $wrapper ) {
			return false;
		}

		unset( $this->wrappers[ $hook_name ][ $priority ][ $identity ] );

		if ( [] === $this->wrappers[ $hook_name ][ $priority ] ) {
			unset( $this->wrappers[ $hook_name ][ $priority ] );
		}

		if ( [] === $this->wrappers[ $hook_name ] ) {
			unset( $this->wrappers[ $hook_name ] );
		}

		if ( $is_filter ) {
			/**
			 * GuardedHooks forwards arbitrary hook names from callers.
			 *
			 * @psalm-suppress HookNotFound
			 */
			return \remove_filter( $hook_name, $wrapper, $priority );
		}

		return \remove_action( $hook_name, $wrapper, $priority );
	}

	/**
	 * Query WordPress for a previously wrapped hook callback.
	 *
	 * @param string    $hook_name WordPress hook name.
	 * @param callable  $callback  Original callback.
	 * @param int|false $priority  Specific priority to check, or false for lowest priority.
	 * @param bool      $is_filter Whether to query through has_filter().
	 * @return int|bool Priority if found when $priority is false, boolean when $priority
	 *                  is an integer, or false if not registered.
	 */
	private function has_hook( string $hook_name, callable $callback, $priority, bool $is_filter ) {
		$identity = self::callback_identity( $callback );

		if ( false !== $priority ) {
			$wrapper = $this->wrappers[ $hook_name ][ $priority ][ $identity ] ?? null;

			if ( null === $wrapper ) {
				return false;
			}

			if ( $is_filter ) {
				/**
				 * GuardedHooks forwards arbitrary hook names from callers.
				 *
				 * @psalm-suppress HookNotFound
				 */
				$found = \has_filter( $hook_name, $wrapper );
			} else {
				$found = \has_action( $hook_name, $wrapper );
			}

			return false !== $found;
		}

		$priorities = \array_keys( $this->wrappers[ $hook_name ] ?? [] );
		\sort( $priorities, \SORT_NUMERIC );

		foreach ( $priorities as $registered_priority ) {
			$wrapper = $this->wrappers[ $hook_name ][ $registered_priority ][ $identity ] ?? null;

			if ( null === $wrapper ) {
				continue;
			}

			if ( $is_filter ) {
				/**
				 * GuardedHooks forwards arbitrary hook names from callers.
				 *
				 * @psalm-suppress HookNotFound
				 */
				$found = \has_filter( $hook_name, $wrapper );
			} else {
				$found = \has_action( $hook_name, $wrapper );
			}

			if ( false !== $found ) {
				return $registered_priority;
			}
		}

		return false;
	}

	/**
	 * Reject callbacks declaring by-reference parameters.
	 *
	 * A variadic wrapper passes arguments by value, which would silently discard
	 * writes through a by-reference parameter instead of propagating them to
	 * WordPress.
	 *
	 * @param string   $hook_name Hook name being registered.
	 * @param callable $callback  Callback being registered.
	 *
	 * @throws InvalidArgument If any parameter is passed by reference.
	 */
	private function assert_no_by_reference_parameters( string $hook_name, callable $callback ): void {
		$reflection = new ReflectionFunction( Closure::fromCallable( $callback ) );

		foreach ( $reflection->getParameters() as $parameter ) {
			if ( $parameter->isPassedByReference() ) {
				throw InvalidArgument::from_by_reference_hook_callback(
					$hook_name,
					self::describe_callback( $callback ),
					$parameter->getName()
				);
			}
		}
	}

	/**
	 * Build a unique callback identity matching WordPress's
	 * _wp_filter_build_unique_id().
	 *
	 * @param callable $callback Callback to identify.
	 * @return string Stable identity string for the callback.
	 */
	private static function callback_identity( callable $callback ): string {
		if ( \is_array( $callback ) ) {
			if ( \is_object( $callback[0] ) ) {
				return \spl_object_hash( $callback[0] ) . $callback[1];
			}

			return $callback[0] . '::' . $callback[1];
		}

		if ( \is_string( $callback ) ) {
			return $callback;
		}

		/**
		 * Every callable that is neither an array nor a string is an object.
		 *
		 * @var callable-object $callback
		 */
		return \spl_object_hash( $callback );
	}

	/**
	 * Build a readable callback label for diagnostics and error messages.
	 *
	 * @param callable $callback Callback to describe.
	 * @return string Human-readable callback description.
	 */
	private static function describe_callback( callable $callback ): string {
		if ( \is_array( $callback ) ) {
			if ( \is_object( $callback[0] ) ) {
				return \get_class( $callback[0] ) . '::' . $callback[1];
			}

			return $callback[0] . '::' . $callback[1];
		}

		if ( \is_string( $callback ) ) {
			return $callback;
		}

		if ( $callback instanceof Closure ) {
			return 'Closure';
		}

		/**
		 * Every remaining callable is an invokable object.
		 *
		 * @var callable-object $callback
		 */
		return \get_class( $callback ) . '::__invoke';
	}
}
