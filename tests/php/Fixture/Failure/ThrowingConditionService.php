<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Failure;

use MWPD\BasicScaffold\Infrastructure\Conditional;
use MWPD\BasicScaffold\Infrastructure\Registerable;
use MWPD\BasicScaffold\Infrastructure\Service;
use RuntimeException;

/**
 * Service whose is_needed() throws.
 */
final class ThrowingConditionService implements Service, Registerable, Conditional {

	public static int $calls = 0;

	public static function is_needed(): bool {
		++self::$calls;

		throw new RuntimeException( 'Condition check failed.' );
	}

	public function register(): void {}
}
