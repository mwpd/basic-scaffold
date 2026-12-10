<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Failure;

use MWPD\BasicScaffold\Infrastructure\HasDependencies;
use MWPD\BasicScaffold\Infrastructure\Registerable;
use MWPD\BasicScaffold\Infrastructure\Service;
use RuntimeException;

/**
 * Service whose get_dependencies() throws while building the graph.
 */
final class ThrowingDependenciesService implements Service, Registerable, HasDependencies {

	public static function get_dependencies(): array {
		throw new RuntimeException( 'Dependency declaration failed.' );
	}

	public function register(): void {}
}
