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

namespace MWPD\BasicScaffold\Infrastructure\Failure;

use MWPD\BasicScaffold\Infrastructure\ExceptionBoundary;
use MWPD\BasicScaffold\Infrastructure\Service\DebugMode;
use MWPD\BasicScaffold\Infrastructure\Service\WordPressDebugMode;
use Throwable;

/**
 * WordPress-backed exception boundary.
 *
 * When debug mode is enabled, failures are rethrown unchanged so exception
 * types and stack traces stay intact for developers and tests. When debug mode
 * is disabled, the boundary fires a prefixed diagnostic action so observability
 * tools (such as loggers or Query Monitor) can record the failure, and returns
 * so the caller can degrade gracefully.
 *
 * Exceptions thrown by listeners on the diagnostic action propagate unchanged;
 * a re-entrancy guard prevents a listener that triggers another contained
 * failure from recursing infinitely into the diagnostic action.
 */
final class WordPressExceptionBoundary implements ExceptionBoundary {

	/**
	 * Prefixed action fired when a failure is contained in production.
	 */
	private string $diagnostic_action;

	/**
	 * Debug mode checked before containing a failure.
	 */
	private DebugMode $debug_mode;

	/**
	 * Re-entrancy guard while the diagnostic action is firing.
	 */
	private bool $reporting = false;

	/**
	 * Instantiate a WordPressExceptionBoundary object.
	 *
	 * @param string         $diagnostic_action Prefixed WordPress action fired in
	 *                                          production, or empty string to skip
	 *                                          firing an action.
	 * @param DebugMode|null $debug_mode        Optional. Debug mode to check.
	 *                                          Defaults to WordPressDebugMode.
	 */
	public function __construct( string $diagnostic_action, ?DebugMode $debug_mode = null ) {
		$this->diagnostic_action = $diagnostic_action;
		$this->debug_mode        = $debug_mode ?? new WordPressDebugMode();
	}

	/**
	 * Return a copy of this boundary using a different DebugMode.
	 *
	 * @param DebugMode $debug_mode Debug mode to use.
	 * @return self Copy configured with the given debug mode.
	 */
	public function with_debug_mode( DebugMode $debug_mode ): self {
		$copy             = clone $this;
		$copy->debug_mode = $debug_mode;
		$copy->reporting  = false;

		return $copy;
	}

	/**
	 * Contain a failure at a WordPress runtime edge.
	 *
	 * @param Throwable   $failure Failure that was caught.
	 * @param FailureSite $site    Where in the plugin the failure occurred.
	 *
	 * @throws Throwable Rethrows $failure unchanged when debug mode is on, or
	 *                   propagates any exception thrown by a diagnostic listener.
	 */
	public function contain( Throwable $failure, FailureSite $site ): void {
		if ( $this->debug_mode->is_debug_mode() ) {
			throw $failure;
		}

		if ( '' === $this->diagnostic_action || $this->reporting ) {
			return;
		}

		$this->reporting = true;

		try {
			/**
			 * Fires when the plugin contains a runtime failure outside debug mode.
			 *
			 * @param Throwable   $failure The contained failure.
			 * @param FailureSite $site    Where in the plugin the failure occurred.
			 */
			\do_action( $this->diagnostic_action, $failure, $site );
		} finally {
			$this->reporting = false;
		}
	}
}
