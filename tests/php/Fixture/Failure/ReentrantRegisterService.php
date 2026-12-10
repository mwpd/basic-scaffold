<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Fixture\Failure;

use MWPD\BasicScaffold\Infrastructure\DefaultRegistrationPriority;
use MWPD\BasicScaffold\Infrastructure\Delayed;
use MWPD\BasicScaffold\Infrastructure\Registerable;
use MWPD\BasicScaffold\Infrastructure\Service;

/**
 * Delayed service whose register() re-triggers its own registration hook.
 */
final class ReentrantRegisterService implements Service, Registerable, Delayed {

	use DefaultRegistrationPriority;

	public static int $register_calls = 0;

	/**
	 * Callback set by the test to re-fire the registration action inside register().
	 *
	 * @var callable|null
	 */
	public static $on_register = null;

	public static function get_registration_action(): string {
		return 'init';
	}

	public function register(): void {
		++self::$register_calls;

		if ( is_callable( self::$on_register ) ) {
			$callback          = self::$on_register;
			self::$on_register = null;
			$callback();
		}
	}
}
