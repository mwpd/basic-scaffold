<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Failure;

use MWPD\BasicScaffold\Infrastructure\HasDependencies;
use MWPD\BasicScaffold\Infrastructure\Registerable;
use MWPD\BasicScaffold\Infrastructure\Service;

/**
 * Service depending transitively on 'failing' through 'dependent'.
 */
final class TransitiveDependentOnFailingService implements Service, Registerable, HasDependencies {

	public static function get_dependencies(): array {
		return [ 'dependent' ];
	}

	public function register(): void {}
}
