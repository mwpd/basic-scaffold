<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Failure;

use MWPD\BasicScaffold\Infrastructure\ExceptionBoundary;
use MWPD\BasicScaffold\Infrastructure\Registerable;
use MWPD\BasicScaffold\Infrastructure\Service;

/**
 * Service injecting the plugin's ExceptionBoundary.
 */
final class BoundaryReadingService implements Service, Registerable {

	public ExceptionBoundary $boundary;

	public function __construct( ExceptionBoundary $boundary ) {
		$this->boundary = $boundary;
	}

	public function register(): void {}
}
