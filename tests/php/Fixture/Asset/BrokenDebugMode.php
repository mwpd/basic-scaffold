<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Asset;

use MWPD\BasicScaffold\Infrastructure\Service\DebugMode;
use MWPD\BasicScaffold\Tests\Fixture\DummyInterface;

final class BrokenDebugMode implements DebugMode {

	public DummyInterface $missing;

	public function __construct( DummyInterface $missing ) {
		$this->missing = $missing;
	}

	public function is_debug_mode(): bool {
		return true;
	}
}
