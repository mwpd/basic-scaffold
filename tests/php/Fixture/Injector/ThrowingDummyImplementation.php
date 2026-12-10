<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Injector;

use MWPD\BasicScaffold\Tests\Fixture\DummyClass;
use MWPD\BasicScaffold\Tests\Fixture\DummyInterface;
use RuntimeException;

final class ThrowingDummyImplementation implements DummyInterface {

	public function __construct() {
		throw new RuntimeException( 'Configured collaborator failed.' );
	}

	public function get_dummy(): DummyClass {
		return new DummyClass();
	}
}
