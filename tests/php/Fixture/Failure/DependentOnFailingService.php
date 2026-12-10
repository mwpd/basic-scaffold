<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Failure;

use MWPD\BasicScaffold\Infrastructure\HasDependencies;
use MWPD\BasicScaffold\Infrastructure\Registerable;
use MWPD\BasicScaffold\Infrastructure\Service;

/**
 * Service depending on 'failing'.
 */
final class DependentOnFailingService implements Service, Registerable, HasDependencies {

	public static function get_dependencies(): array {
		return [ 'failing' ];
	}

	public function register(): void {}
}
