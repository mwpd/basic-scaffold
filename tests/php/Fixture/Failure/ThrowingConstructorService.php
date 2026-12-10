<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Failure;

use MWPD\BasicScaffold\Infrastructure\Registerable;
use MWPD\BasicScaffold\Infrastructure\Service;
use RuntimeException;

/**
 * Service whose constructor throws.
 */
final class ThrowingConstructorService implements Service, Registerable {

	public static int $calls = 0;

	public function __construct() {
		++self::$calls;

		throw new RuntimeException( 'Constructor failed.' );
	}

	public function register(): void {}
}
