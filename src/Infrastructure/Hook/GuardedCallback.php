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

use MWPD\BasicScaffold\Infrastructure\ExceptionBoundary;
use MWPD\BasicScaffold\Infrastructure\Failure\FailureSite;
use Throwable;

/**
 * Invokable wrapper passed to WordPress for a callback registered through
 * GuardedHooks.
 *
 * Slices incoming arguments to the callback's declared accepted_args, routes
 * any Throwable through the plugin's ExceptionBoundary, and degrades a failing
 * filter back to its unmodified first argument (or null for an action).
 *
 * Intentionally does not open an output buffer so callbacks that deliberately
 * start output buffering (for example at template_redirect) keep working; view
 * rendering already buffers its own template output.
 */
final class GuardedCallback {

	/**
	 * Original callback registered by the caller.
	 *
	 * @var callable
	 */
	private $callback;

	/**
	 * Whether this entry behaves as a filter (returns a value / falls back to $args[0]).
	 */
	private bool $is_filter;

	/**
	 * Number of arguments to pass to the wrapped callback (0 or greater).
	 */
	private int $accepted_args;

	/**
	 * Exception boundary applied when the callback throws.
	 */
	private ExceptionBoundary $boundary;

	/**
	 * Failure site identifying this hook callback.
	 */
	private FailureSite $site;

	/**
	 * Instantiate a GuardedCallback object.
	 *
	 * @param callable          $callback      Callback to invoke.
	 * @param bool              $is_filter     Whether the hook is a filter rather than an action.
	 * @param int               $accepted_args Number of arguments to pass to the callback.
	 * @param ExceptionBoundary $boundary      Exception boundary for containment.
	 * @param FailureSite       $site          Failure site metadata for diagnostics.
	 */
	public function __construct(
		callable $callback,
		bool $is_filter,
		int $accepted_args,
		ExceptionBoundary $boundary,
		FailureSite $site
	) {
		$this->callback      = $callback;
		$this->is_filter     = $is_filter;
		$this->accepted_args = \max( 0, $accepted_args );
		$this->boundary      = $boundary;
		$this->site          = $site;
	}

	/**
	 * Update how this entry runs when re-registered at the same hook, priority
	 * and callback identity.
	 *
	 * Keeping the same object lets WordPress replace the hook entry in place,
	 * preserving its execution order and keeping repeated registration idempotent.
	 *
	 * @param bool $is_filter     Whether the hook is a filter rather than an action.
	 * @param int  $accepted_args Number of arguments to pass to the callback.
	 */
	public function update( bool $is_filter, int $accepted_args ): void {
		$this->is_filter     = $is_filter;
		$this->accepted_args = \max( 0, $accepted_args );
	}

	/**
	 * Invoke the wrapped callback inside the exception boundary.
	 *
	 * @param mixed ...$args Arguments passed by WordPress.
	 * @return mixed Callback return value for filters, the unmodified first argument
	 *               when a filter failure is contained, or null for actions.
	 *
	 * @throws Throwable Rethrown by the boundary when debug mode is on, or if
	 *                   a diagnostic listener throws.
	 */
	public function __invoke( ...$args ) {
		$passed_args = 0 === $this->accepted_args
			? []
			: \array_slice( $args, 0, $this->accepted_args );

		try {
			$result = ( $this->callback )( ...$passed_args );
		} catch ( Throwable $failure ) {
			$this->boundary->contain( $failure, $this->site );

			return $this->is_filter ? ( $args[0] ?? null ) : null;
		}

		return $this->is_filter ? $result : null;
	}
}
