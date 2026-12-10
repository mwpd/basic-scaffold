<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Injector;

use MWPD\BasicScaffold\Tests\Fixture\DummyInterface;

final class OptionalInterfaceConsumer {

	public ?DummyInterface $dependency;

	public function __construct( ?DummyInterface $dependency = null ) {
		$this->dependency = $dependency;
	}
}
