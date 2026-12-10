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

use MWPD\BasicScaffold\Infrastructure\Failure\FailureSite;
use Throwable;

/**
 * Policy applied when a failure reaches a WordPress runtime boundary.
 *
 * In debug mode, the boundary lets the failure surface unchanged so developers
 * see the original exception and stack trace immediately. In production, the
 * boundary reports the failure and returns so the caller can degrade gracefully
 * without taking down the rest of the page (design principle 10).
 */
interface ExceptionBoundary {

	/**
	 * Contain a failure at a WordPress runtime edge.
	 *
	 * @param Throwable   $failure Failure that was caught.
	 * @param FailureSite $site    Where in the plugin the failure occurred.
	 *
	 * @throws Throwable Rethrows $failure unchanged when debug mode is on, or
	 *                   propagates any exception thrown by a diagnostic listener.
	 */
	public function contain( Throwable $failure, FailureSite $site ): void;
}
