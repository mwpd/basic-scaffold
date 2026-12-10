<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Failure;

use MWPD\BasicScaffold\Infrastructure\Conditional;
use MWPD\BasicScaffold\Infrastructure\HasDependencies;
use MWPD\BasicScaffold\Infrastructure\Registerable;
use MWPD\BasicScaffold\Infrastructure\Service;
use RuntimeException;

/**
 * Pending conditional service whose is_needed() throws during unregistrable check.
 */
final class ThrowingPendingConditionService implements Service, Registerable, Conditional, HasDependencies {

	public static function get_dependencies(): array {
		return [ 'unneeded_service' ];
	}

	public static function is_needed(): bool {
		throw new RuntimeException( 'Pending condition failed.' );
	}

	public function register(): void {}
}
