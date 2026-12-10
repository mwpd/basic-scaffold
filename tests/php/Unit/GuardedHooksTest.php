<?php
/**
 * MWPD Basic Plugin Scaffold.
 *
 * @package   MWPD\BasicScaffold
 * @author    Alain Schlesser <alain.schlesser@gmail.com>
 * @license   MIT
 * @link      https://www.mwpd.io/
 * @copyright 2019 Alain Schlesser
 */

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use MWPD\BasicScaffold\Exception\InvalidArgument;
use MWPD\BasicScaffold\Infrastructure\Failure\FailureSite;
use MWPD\BasicScaffold\Infrastructure\Failure\WordPressExceptionBoundary;
use MWPD\BasicScaffold\Infrastructure\Hook\GuardedCallback;
use MWPD\BasicScaffold\Infrastructure\Hook\GuardedHooks;
use RuntimeException;
use Throwable;
use TypeError;

/**
 * Tests for GuardedHooks and GuardedCallback.
 *
 * @covers \MWPD\BasicScaffold\Infrastructure\Hook\GuardedHooks
 * @covers \MWPD\BasicScaffold\Infrastructure\Hook\GuardedCallback
 */
final class GuardedHooksTest extends TestCase {

	/**
	 * Diagnostic action name used in tests.
	 */
	private const DIAGNOSTIC_ACTION = 'acme.failure_contained';

	/**
	 * Static callback helper for identity and description tests.
	 *
	 * @param string $value Input string.
	 * @return string Decorated output.
	 */
	public static function static_filter( string $value ): string {
		return 'static:' . $value;
	}

	/**
	 * Static callback helper declaring a by-reference parameter.
	 *
	 * @param array<int, string> $items Items modified by reference.
	 */
	public static function static_by_reference( array &$items ): void {
		$items[] = 'mutated';
	}

	public function test_action_failure_rethrows_same_instance_in_debug_mode(): void {
		$original = new RuntimeException( 'Action broke.' );
		$captured = null;

		Actions\expectAdded( 'acme_action' )
			->once()
			->whenHappen(
				static function ( callable $callback ) use ( &$captured ): void {
					$captured = $callback;
				}
			);

		Actions\expectDone( self::DIAGNOSTIC_ACTION )->never();

		$hooks = new GuardedHooks(
			new WordPressExceptionBoundary( self::DIAGNOSTIC_ACTION, $this->debug_mode( true ) )
		);

		$hooks->add_action(
			'acme_action',
			static function () use ( $original ): void {
				throw $original;
			}
		);

		$this->assertInstanceOf( GuardedCallback::class, $captured );

		try {
			$captured( '' );
			$this->fail( 'Expected the action exception to surface in debug mode.' );
		} catch ( Throwable $caught ) {
			$this->assertSame( $original, $caught );
		}
	}

	public function test_action_failure_is_contained_and_reported_in_production(): void {
		$original = new RuntimeException( 'Action broke in production.' );
		$captured = null;
		$reported = [];

		Actions\expectAdded( 'acme_action' )
			->once()
			->whenHappen(
				static function ( callable $callback, int $priority, int $accepted_args ) use ( &$captured ): void {
					$captured = [ $callback, $priority, $accepted_args ];
				}
			);

		Actions\expectDone( self::DIAGNOSTIC_ACTION )
			->once()
			->whenHappen(
				static function ( Throwable $failure, FailureSite $site ) use ( &$reported ): void {
					$reported[] = [ $failure, $site ];
				}
			);

		$hooks = new GuardedHooks(
			new WordPressExceptionBoundary( self::DIAGNOSTIC_ACTION, $this->debug_mode( false ) )
		);

		$hooks->add_action(
			'acme_action',
			static function () use ( $original ): void {
				throw $original;
			},
			15,
			0
		);

		$this->assertIsArray( $captured );
		$this->assertInstanceOf( GuardedCallback::class, $captured[0] );
		$this->assertSame( 15, $captured[1] );
		// Registered with max(1, accepted_args) so WordPress always supplies at least one arg.
		$this->assertSame( 1, $captured[2] );

		$this->assertNull( ( $captured[0] )( '' ) );
		$this->assertCount( 1, $reported );
		$this->assertSame( $original, $reported[0][0] );
		$this->assertSame( FailureSite::HOOK, $reported[0][1]->get_kind() );
		$this->assertSame( 'acme_action', $reported[0][1]->get_hook_name() );
		$this->assertSame( 15, $reported[0][1]->get_priority() );
		$this->assertSame( 'Closure', $reported[0][1]->get_callback() );
	}

	public function test_filter_failure_rethrows_in_debug_mode_and_returns_input_in_production(): void {
		$original = new RuntimeException( 'Filter broke.' );
		$debug_cb = null;
		$prod_cb  = null;
		$reported = [];

		Filters\expectAdded( 'the_content' )
			->twice()
			->whenHappen(
				static function ( callable $callback ) use ( &$debug_cb, &$prod_cb ): void {
					if ( null === $debug_cb ) {
						$debug_cb = $callback;
					} else {
						$prod_cb = $callback;
					}
				}
			);

		Actions\expectDone( self::DIAGNOSTIC_ACTION )
			->once()
			->whenHappen(
				static function ( Throwable $failure, FailureSite $site ) use ( &$reported ): void {
					$reported[] = [ $failure, $site ];
				}
			);

		$debug_hooks = new GuardedHooks(
			new WordPressExceptionBoundary( self::DIAGNOSTIC_ACTION, $this->debug_mode( true ) )
		);
		$debug_hooks->add_filter(
			'the_content',
			static function ( string $content ) use ( $original ): string {
				if ( '' !== $content ) {
					throw $original;
				}

				return $content;
			}
		);

		$prod_hooks = new GuardedHooks(
			new WordPressExceptionBoundary( self::DIAGNOSTIC_ACTION, $this->debug_mode( false ) )
		);
		$prod_hooks->add_filter(
			'the_content',
			static function ( string $content ) use ( $original ): string {
				if ( '' !== $content ) {
					throw $original;
				}

				return $content;
			},
			20
		);

		$this->assertInstanceOf( GuardedCallback::class, $debug_cb );
		$this->assertInstanceOf( GuardedCallback::class, $prod_cb );

		try {
			$debug_cb( '<p>Original</p>' );
			$this->fail( 'Expected the filter exception to surface in debug mode.' );
		} catch ( Throwable $caught ) {
			$this->assertSame( $original, $caught );
		}

		$this->assertSame( '<p>Original</p>', $prod_cb( '<p>Original</p>' ) );
		$this->assertCount( 1, $reported );
		$this->assertSame( $original, $reported[0][0] );
		$this->assertSame( 'the_content', $reported[0][1]->get_hook_name() );
		$this->assertSame( 20, $reported[0][1]->get_priority() );
	}

	public function test_zero_argument_filter_returns_value_on_success_and_input_on_failure(): void {
		$wrappers = [];

		Filters\expectAdded( 'acme_zero_arg_filter' )
			->twice()
			->whenHappen(
				static function ( callable $callback, int $priority, int $accepted_args ) use ( &$wrappers ): void {
					$wrappers[] = [ $callback, $accepted_args ];
				}
			);

		$hooks    = new GuardedHooks(
			new WordPressExceptionBoundary( '', $this->debug_mode( false ) )
		);
		$received = null;

		$hooks->add_filter(
			'acme_zero_arg_filter',
			static function () use ( &$received ): string {
				$received = \func_get_args();

				return 'replaced';
			},
			10,
			0
		);
		$hooks->add_filter(
			'acme_zero_arg_filter',
			static function (): string {
				throw new RuntimeException( 'Zero-arg failure.' );
			},
			20,
			0
		);

		$this->assertCount( 2, $wrappers );
		$this->assertSame( 1, $wrappers[0][1] );
		$this->assertSame( 1, $wrappers[1][1] );

		$this->assertSame( 'replaced', ( $wrappers[0][0] )( 'original' ) );
		$this->assertSame( [], $received );
		$this->assertSame( 'original', ( $wrappers[1][0] )( 'original' ) );
	}

	public function test_accepted_args_slicing_and_no_arg_action_invocation(): void {
		$wrappers = [];

		Actions\expectAdded( 'acme_sliced' )
			->twice()
			->whenHappen(
				static function ( callable $callback, int $priority, int $accepted_args ) use ( &$wrappers ): void {
					$wrappers[] = [ $callback, $accepted_args ];
				}
			);

		$hooks     = new GuardedHooks( new WordPressExceptionBoundary( '', $this->debug_mode( true ) ) );
		$two_args  = null;
		$zero_args = null;

		$hooks->add_action(
			'acme_sliced',
			static function ( ...$args ) use ( &$two_args ): string {
				$two_args = $args;

				return 'ignored';
			},
			10,
			2
		);
		$hooks->add_action(
			'acme_sliced',
			static function ( ...$args ) use ( &$zero_args ): void {
				$zero_args = $args;
			},
			20,
			0
		);

		$this->assertSame( 2, $wrappers[0][1] );
		$this->assertSame( 1, $wrappers[1][1] );

		$this->assertNull( ( $wrappers[0][0] )( 'a', 'b', 'c', 'd' ) );
		$this->assertSame( [ 'a', 'b' ], $two_args );

		$this->assertNull( ( $wrappers[1][0] )( '' ) );
		$this->assertSame( [], $zero_args );

		// Invoking with zero arguments works cleanly too.
		$zero_args = null;
		$this->assertNull( ( $wrappers[1][0] )() );
		$this->assertSame( [], $zero_args );
	}

	public function test_strict_typing_surfaces_type_error_in_debug_and_contains_it_in_production(): void {
		$wrappers = [];

		Filters\expectAdded( 'acme_strict_filter' )
			->twice()
			->whenHappen(
				static function ( callable $callback ) use ( &$wrappers ): void {
					$wrappers[] = $callback;
				}
			);

		$reported = [];
		Actions\expectDone( self::DIAGNOSTIC_ACTION )
			->once()
			->whenHappen(
				static function ( Throwable $failure ) use ( &$reported ): void {
					$reported[] = $failure;
				}
			);

		$strict_callback = static fn( string $content ): string => $content . '!';

		$debug_hooks = new GuardedHooks(
			new WordPressExceptionBoundary( self::DIAGNOSTIC_ACTION, $this->debug_mode( true ) )
		);
		$debug_hooks->add_filter( 'acme_strict_filter', $strict_callback );

		$prod_hooks = new GuardedHooks(
			new WordPressExceptionBoundary( self::DIAGNOSTIC_ACTION, $this->debug_mode( false ) )
		);
		$prod_hooks->add_filter( 'acme_strict_filter', $strict_callback );

		$this->assertCount( 2, $wrappers );

		try {
			( $wrappers[0] )( 123 );
			$this->fail( 'Expected a strict TypeError in debug mode.' );
		} catch ( TypeError $error ) {
			$this->assertInstanceOf( TypeError::class, $error );
		}

		// In production, the TypeError is contained and the original input is returned unchanged.
		$this->assertSame( 123, ( $wrappers[1] )( 123 ) );
		$this->assertCount( 1, $reported );
		$this->assertInstanceOf( TypeError::class, $reported[0] );
	}

	/**
	 * @dataProvider by_reference_callbacks
	 *
	 * @param callable $callback       Callback declaring a by-reference parameter.
	 * @param string   $expected_param Expected parameter name in the error message.
	 */
	public function test_it_rejects_callbacks_with_by_reference_parameters(
		callable $callback,
		string $expected_param
	): void {
		Actions\expectAdded( 'acme_ref_hook' )->never();

		$hooks = new GuardedHooks();

		try {
			$hooks->add_action( 'acme_ref_hook', $callback );
			$this->fail( 'Expected InvalidArgument for a by-reference hook callback.' );
		} catch ( InvalidArgument $exception ) {
			$this->assertStringContainsString( 'acme_ref_hook', $exception->getMessage() );
			$this->assertStringContainsString( '$' . $expected_param, $exception->getMessage() );
		}
	}

	/**
	 * @return array<string, array{callable, string}>
	 */
	public static function by_reference_callbacks(): array {
		$invokable = new class() {
			/**
			 * @param string $value Value passed by value.
			 * @param int    $count Counter passed by reference.
			 */
			public function __invoke( string $value, int &$count ): void {
				++$count;
			}
		};

		return [
			'closure first parameter'   => [
				static function ( array &$query ): void {
					$query['modified'] = true;
				},
				'query',
			],
			'static method array'       => [ [ self::class, 'static_by_reference' ], 'items' ],
			'static method string'      => [ self::class . '::static_by_reference', 'items' ],
			'invokable later parameter' => [ $invokable, 'count' ],
		];
	}

	public function test_re_adding_same_callback_reuses_and_updates_wrapper_in_place(): void {
		$captured_actions = [];
		$captured_filters = [];

		Actions\expectAdded( 'acme_hook' )
			->twice()
			->whenHappen(
				static function ( callable $callback, int $priority, int $args ) use ( &$captured_actions ): void {
					$captured_actions[] = [ $callback, $priority, $args ];
				}
			);

		Filters\expectAdded( 'acme_hook' )
			->once()
			->whenHappen(
				static function ( callable $callback, int $priority, int $args ) use ( &$captured_filters ): void {
					$captured_filters[] = [ $callback, $priority, $args ];
				}
			);

		$hooks    = new GuardedHooks( new WordPressExceptionBoundary( '', $this->debug_mode( true ) ) );
		$callback = static fn( string $a, string $b = 'default' ): string => $a . ':' . $b;

		// Add as action with 1 arg, then re-add at same priority as filter with 2 args,
		// and also add at a different priority.
		$hooks->add_action( 'acme_hook', $callback, 10, 1 );
		$hooks->add_filter( 'acme_hook', $callback, 10, 2 );
		$hooks->add_action( 'acme_hook', $callback, 20, 1 );

		$this->assertCount( 2, $captured_actions );
		$this->assertCount( 1, $captured_filters );

		// Same (hook, priority, identity) reuses the exact same wrapper instance.
		$this->assertSame( $captured_actions[0][0], $captured_filters[0][0] );
		$this->assertSame( 2, $captured_filters[0][2] );

		// Wrapper was updated in place from action (returns null) to filter (returns result with 2 args).
		$this->assertSame( 'x:y', ( $captured_filters[0][0] )( 'x', 'y', 'z' ) );

		// Different priority gets a distinct wrapper instance.
		$this->assertNotSame( $captured_actions[0][0], $captured_actions[1][0] );
		$this->assertNull( ( $captured_actions[1][0] )( 'x', 'y' ) );
	}

	public function test_static_string_and_array_callables_share_identity_and_all_callable_forms_report_labels(): void {
		$wrappers = [];

		Filters\expectAdded( 'acme_forms' )
			->atLeast()
			->once()
			->whenHappen(
				static function ( callable $callback ) use ( &$wrappers ): void {
					$wrappers[] = $callback;
				}
			);

		$reported = [];
		Actions\expectDone( self::DIAGNOSTIC_ACTION )
			->atLeast()
			->once()
			->whenHappen(
				static function ( Throwable $failure, FailureSite $site ) use ( &$reported ): void {
					$reported[] = $site->get_callback();
				}
			);

		$hooks = new GuardedHooks(
			new WordPressExceptionBoundary( self::DIAGNOSTIC_ACTION, $this->debug_mode( false ) )
		);

		// Array and string static callables share one wrapper identity matching _wp_filter_build_unique_id().
		$hooks->add_filter( 'acme_forms', [ self::class, 'static_filter' ], 10 );
		$hooks->add_filter( 'acme_forms', self::class . '::static_filter', 10 );
		$this->assertSame( $wrappers[0], $wrappers[1] );
		$this->assertSame( 'static:hello', ( $wrappers[0] )( 'hello' ) );

		// Built-in function string.
		$hooks->add_filter( 'acme_forms', 'strtoupper', 11 );
		$this->assertSame( 'HELLO', ( $wrappers[2] )( 'hello' ) );

		// Invokable object throwing.
		$invokable = new class() {
			public function __invoke( string $v ): string {
				throw new RuntimeException( 'Invokable failed: ' . $v );
			}
		};
		$hooks->add_filter( 'acme_forms', $invokable, 12 );
		$this->assertSame( 'keep', ( $wrappers[3] )( 'keep' ) );

		// Instance method array throwing.
		$object = new class() {
			public function handle( string $v ): string {
				throw new RuntimeException( 'Method failed: ' . $v );
			}
		};
		$hooks->add_filter( 'acme_forms', [ $object, 'handle' ], 13 );
		$this->assertSame( 'keep', ( $wrappers[4] )( 'keep' ) );

		$this->assertSame(
			[
				\get_class( $invokable ) . '::__invoke',
				\get_class( $object ) . '::handle',
			],
			$reported
		);
	}

	public function test_has_and_remove_work_by_priority_and_return_lowest_priority(): void {
		$hooks    = new GuardedHooks();
		$callback = static function (): void {};

		$this->assertFalse( $hooks->has_action( 'acme_order', $callback ) );
		$this->assertFalse( $hooks->has_action( 'acme_order', $callback, 10 ) );
		$this->assertFalse( $hooks->remove_action( 'acme_order', $callback, 10 ) );

		// Add higher priority first, lower priority second.
		$hooks->add_action( 'acme_order', $callback, 20 );
		$hooks->add_action( 'acme_order', $callback, 5 );

		$this->assertSame( 5, $hooks->has_action( 'acme_order', $callback ) );
		$this->assertTrue( $hooks->has_action( 'acme_order', $callback, 5 ) );
		$this->assertTrue( $hooks->has_action( 'acme_order', $callback, 20 ) );
		$this->assertFalse( $hooks->has_action( 'acme_order', $callback, 10 ) );

		// Removing wrong priority does nothing.
		$this->assertFalse( $hooks->remove_action( 'acme_order', $callback, 10 ) );

		// Removing priority 5 leaves priority 20 intact.
		$this->assertTrue( $hooks->remove_action( 'acme_order', $callback, 5 ) );
		$this->assertFalse( $hooks->has_action( 'acme_order', $callback, 5 ) );
		$this->assertSame( 20, $hooks->has_action( 'acme_order', $callback ) );
		$this->assertTrue( $hooks->has_action( 'acme_order', $callback, 20 ) );

		// Removing priority 20 leaves nothing registered.
		$this->assertTrue( $hooks->remove_action( 'acme_order', $callback, 20 ) );
		$this->assertFalse( $hooks->has_action( 'acme_order', $callback ) );
		$this->assertFalse( $hooks->remove_action( 'acme_order', $callback, 20 ) );
	}

	public function test_has_filter_and_remove_filter_mirror_action_lookup(): void {
		$hooks    = new GuardedHooks();
		$callback = static fn( string $v ): string => $v;

		$hooks->add_filter( 'acme_filter', $callback, 30 );
		$hooks->add_filter( 'acme_filter', $callback, 10 );

		$this->assertSame( 10, $hooks->has_filter( 'acme_filter', $callback ) );
		$this->assertTrue( $hooks->has_filter( 'acme_filter', $callback, 10 ) );
		$this->assertTrue( $hooks->has_filter( 'acme_filter', $callback, 30 ) );
		$this->assertFalse( $hooks->has_filter( 'acme_filter', $callback, 15 ) );

		$this->assertTrue( $hooks->remove_filter( 'acme_filter', $callback, 10 ) );
		$this->assertSame( 30, $hooks->has_filter( 'acme_filter', $callback ) );
		$this->assertTrue( $hooks->remove_filter( 'acme_filter', $callback, 30 ) );
		$this->assertFalse( $hooks->has_filter( 'acme_filter', $callback ) );
	}

	public function test_callback_that_opens_output_buffer_keeps_it_open(): void {
		$captured = null;

		Actions\expectAdded( 'template_redirect' )
			->once()
			->whenHappen(
				static function ( callable $callback ) use ( &$captured ): void {
					$captured = $callback;
				}
			);

		$hooks = new GuardedHooks( new WordPressExceptionBoundary( '', $this->debug_mode( false ) ) );
		$hooks->add_action(
			'template_redirect',
			static function (): void {
				\ob_start();
				echo 'buffered';
			}
		);

		$this->assertInstanceOf( GuardedCallback::class, $captured );

		$level_before = \ob_get_level();
		try {
			$captured();
			$this->assertSame( $level_before + 1, \ob_get_level() );
			$this->assertSame( 'buffered', (string) \ob_get_clean() );
		} finally {
			while ( \ob_get_level() > $level_before ) {
				\ob_end_clean();
			}
		}
	}

	public function test_throwing_diagnostic_listener_propagates_without_recursing(): void {
		$listener_failure = new RuntimeException( 'Logger broke.' );
		$captured         = null;
		$listener_calls   = 0;

		Actions\expectAdded( 'acme_boom' )
			->once()
			->whenHappen(
				static function ( callable $callback ) use ( &$captured ): void {
					$captured = $callback;
				}
			);

		$hooks = new GuardedHooks(
			new WordPressExceptionBoundary( self::DIAGNOSTIC_ACTION, $this->debug_mode( false ) )
		);

		Actions\expectDone( self::DIAGNOSTIC_ACTION )
			->once()
			->whenHappen(
				static function () use ( &$listener_calls, &$captured, $listener_failure ): void {
					++$listener_calls;
					if ( 1 === $listener_calls && $captured instanceof GuardedCallback ) {
						// Trigger another contained failure inside the listener: must not recurse into the action.
						$captured();
					}

					throw $listener_failure;
				}
			);

		$hooks->add_action(
			'acme_boom',
			static function (): void {
				throw new RuntimeException( 'Callback failed.' );
			}
		);

		$this->assertInstanceOf( GuardedCallback::class, $captured );

		try {
			$captured();
			$this->fail( 'Expected the diagnostic listener exception to propagate.' );
		} catch ( Throwable $caught ) {
			$this->assertSame( $listener_failure, $caught );
		}

		$this->assertSame( 1, $listener_calls );
	}

	public function test_poka_yoke_default_boundary_works_without_arguments(): void {
		$captured = null;
		Filters\expectAdded( 'acme_default' )
			->once()
			->whenHappen(
				static function ( callable $callback ) use ( &$captured ): void {
					$captured = $callback;
				}
			);

		$hooks = new GuardedHooks();
		$hooks->add_filter(
			'acme_default',
			static function ( string $value ): string {
				throw new RuntimeException( 'Default boundary containment: ' . $value );
			}
		);

		$this->assertInstanceOf( GuardedCallback::class, $captured );
		$this->assertSame( 'unchanged', $captured( 'unchanged' ) );
	}
}
