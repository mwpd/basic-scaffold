<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Injector;

final class OptionalAbstractConsumer {

	public ?AbstractCollaborator $collaborator;

	public function __construct( ?AbstractCollaborator $collaborator = null ) {
		$this->collaborator = $collaborator;
	}
}
