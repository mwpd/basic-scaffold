<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Injector;

use MWPD\BasicScaffold\Tests\Fixture\DummyInterface;

final class RequiredInterfaceConsumer {

	public DummyInterface $dependency;

	public function __construct( DummyInterface $dependency ) {
		$this->dependency = $dependency;
	}
}
