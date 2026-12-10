<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Injector;

use MWPD\BasicScaffold\Tests\Fixture\DummyClass;

final class OptionalConcreteConsumer {

	public ?DummyClass $dependency;

	public function __construct( ?DummyClass $dependency = null ) {
		$this->dependency = $dependency;
	}
}
