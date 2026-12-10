<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Asset;

use MWPD\BasicScaffold\Infrastructure\Service\DebugMode;

final class EnabledDebugMode implements DebugMode {

	public function is_debug_mode(): bool {
		return true;
	}
}
