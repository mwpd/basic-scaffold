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
use Brain\Monkey\Functions;
use MWPD\BasicScaffold\Exception\InvalidConfiguration;
use MWPD\BasicScaffold\Infrastructure\Asset\AssetContext;
use MWPD\BasicScaffold\Infrastructure\Failure\FailureSite;
use MWPD\BasicScaffold\Infrastructure\Failure\WordPressExceptionBoundary;
use MWPD\BasicScaffold\Infrastructure\Injector\SimpleInjector;
use MWPD\BasicScaffold\Infrastructure\Registration\RegistrationRecord;
use MWPD\BasicScaffold\Infrastructure\Registration\SimpleRegistrationLog;
use MWPD\BasicScaffold\Infrastructure\Service\DebugMode;
use MWPD\BasicScaffold\Infrastructure\ServiceBasedPlugin;
use MWPD\BasicScaffold\Tests\Fixture\Asset\AssetRequests;
use MWPD\BasicScaffold\Tests\Fixture\Asset\EnabledDebugMode;
use MWPD\BasicScaffold\Tests\Fixture\Asset\FailingAssetService;
use MWPD\BasicScaffold\Tests\Fixture\Asset\FrontEndStyleService;
use MWPD\BasicScaffold\Tests\Fixture\Asset\RecordingAssets;
use MWPD\BasicScaffold\Tests\Fixture\Asset\TestAssetPlugin;
use MWPD\BasicScaffold\Tests\Fixture\Failure\BoundaryReadingService;
use MWPD\BasicScaffold\Tests\Fixture\Failure\DependentOnFailingService;
use MWPD\BasicScaffold\Tests\Fixture\Failure\ReentrantRegisterService;
use MWPD\BasicScaffold\Tests\Fixture\Failure\ThrowingConditionService;
use MWPD\BasicScaffold\Tests\Fixture\Failure\ThrowingConstructorService;
use MWPD\BasicScaffold\Tests\Fixture\Failure\ThrowingDependenciesService;
use MWPD\BasicScaffold\Tests\Fixture\Failure\ThrowingPendingConditionService;
use MWPD\BasicScaffold\Tests\Fixture\Failure\ThrowingRegisterService;
use MWPD\BasicScaffold\Tests\Fixture\Failure\TransitiveDependentOnFailingService;
use MWPD\BasicScaffold\Tests\Fixture\Lifecycle\LazyLifecycleService;
use MWPD\BasicScaffold\Tests\Fixture\Lifecycle\LifecycleRecorder;
use MWPD\BasicScaffold\Tests\Fixture\Registration\ObservingService;
use MWPD\BasicScaffold\Tests\Fixture\Service\TestDelayedService;
use MWPD\BasicScaffold\Tests\Fixture\Service\TestServiceA;
use MWPD\BasicScaffold\Tests\Fixture\Service\TestUnneededService;
use MWPD\BasicScaffold\Tests\Fixture\TestServiceBasedPlugin;
use MWPD\BasicScaffold\Tests\Fixture\TestServicesPlugin;
use RuntimeException;
use Throwable;
use TypeError;

/**
 * Tests for FailureSite, WordPressExceptionBoundary, and ServiceBasedPlugin's
 * runtime exception boundary across registration, assets, and lifecycle edges.
 *
 * @covers \MWPD\BasicScaffold\Infrastructure\Failure\FailureSite
 * @covers \MWPD\BasicScaffold\Infrastructure\Failure\WordPressExceptionBoundary
 * @covers \MWPD\BasicScaffold\Infrastructure\ServiceBasedPlugin
 */
final class ExceptionBoundaryTest extends TestCase {

	protected function set_up() {
		parent::set_up();

		ThrowingConditionService::$calls          = 0;
		ThrowingConstructorService::$calls        = 0;
		ThrowingRegisterService::$calls           = 0;
		ReentrantRegisterService::$register_calls = 0;
		ReentrantRegisterService::$on_register    = null;
	}

	public function test_failure_site_describes_each_category(): void {
		$registration = FailureSite::for_registration( 'dependencies' );
		$this->assertSame( FailureSite::REGISTRATION, $registration->get_kind() );
		$this->assertNull( $registration->get_service_id() );
		$this->assertSame( 'dependencies', $registration->get_phase() );
		$this->assertSame( 'registration (dependencies)', $registration->describe() );

		$service = FailureSite::for_service( 'acme.sample', 'register' );
		$this->assertSame( FailureSite::SERVICE, $service->get_kind() );
		$this->assertSame( 'acme.sample', $service->get_service_id() );
		$this->assertSame( 'register', $service->get_phase() );
		$this->assertSame( 'service "acme.sample" (register)', $service->describe() );

		$front_assets = FailureSite::for_assets( 'acme.assets', AssetContext::front_end() );
		$this->assertSame( FailureSite::ASSETS, $front_assets->get_kind() );
		$this->assertSame( 'front-end', $front_assets->get_phase() );
		$this->assertSame( 'assets of "acme.assets" (front-end)', $front_assets->describe() );

		$admin_assets = FailureSite::for_assets( 'acme.assets', AssetContext::admin( 'edit.php' ) );
		$this->assertSame( 'admin:edit.php', $admin_assets->get_phase() );

		$admin_plain = FailureSite::for_assets( 'acme.assets', AssetContext::admin( '' ) );
		$this->assertSame( 'admin', $admin_plain->get_phase() );

		$editor_assets = FailureSite::for_assets( 'acme.assets', AssetContext::block_editor() );
		$this->assertSame( 'block-editor', $editor_assets->get_phase() );

		$login_assets = FailureSite::for_assets( 'acme.assets', AssetContext::login() );
		$this->assertSame( 'login', $login_assets->get_phase() );

		$hook = FailureSite::for_hook( 'the_content', 20, 'SampleLoopService::prepend_post_header' );
		$this->assertSame( FailureSite::HOOK, $hook->get_kind() );
		$this->assertSame( 'the_content', $hook->get_hook_name() );
		$this->assertSame( 20, $hook->get_priority() );
		$this->assertSame( 'SampleLoopService::prepend_post_header', $hook->get_callback() );
		$this->assertSame(
			'hook "the_content" at priority 20 (SampleLoopService::prepend_post_header)',
			$hook->describe()
		);
	}

	public function test_boundary_rethrows_unchanged_in_debug_mode_without_firing_diagnostic_action(): void {
		$original = new TypeError( 'Bad type from WordPress.' );
		$site     = FailureSite::for_service( 'sample', 'register' );
		$boundary = new WordPressExceptionBoundary( 'acme.failure_contained', $this->debug_mode( true ) );

		Actions\expectDone( 'acme.failure_contained' )->never();

		try {
			$boundary->contain( $original, $site );
			$this->fail( 'Expected the original Throwable to be rethrown in debug mode.' );
		} catch ( Throwable $caught ) {
			$this->assertSame( $original, $caught );
		}
	}

	public function test_boundary_fires_diagnostic_action_and_returns_in_production(): void {
		$original = new RuntimeException( 'Production error.' );
		$site     = FailureSite::for_service( 'sample', 'register' );
		$boundary = new WordPressExceptionBoundary( 'acme.failure_contained', $this->debug_mode( false ) );

		Actions\expectDone( 'acme.failure_contained' )
			->once()
			->with( $original, $site );

		$boundary->contain( $original, $site );
	}

	public function test_boundary_with_empty_diagnostic_action_contains_silently(): void {
		$boundary = new WordPressExceptionBoundary( '', $this->debug_mode( false ) );

		Functions\expect( 'do_action' )->never();

		$boundary->contain( new RuntimeException( 'Quiet.' ), FailureSite::for_registration( 'schedule' ) );
	}

	public function test_boundary_guards_against_reentrant_reporting_and_propagates_listener_errors(): void {
		$boundary = new WordPressExceptionBoundary( 'acme.failure_contained', $this->debug_mode( false ) );
		$calls    = 0;

		Actions\expectDone( 'acme.failure_contained' )
			->twice()
			->whenHappen(
				static function () use ( &$calls, $boundary ): void {
					++$calls;

					if ( 1 === $calls ) {
						// Nested containment during reporting must not fire the diagnostic action again.
						$boundary->contain(
							new RuntimeException( 'Nested.' ),
							FailureSite::for_registration( 'nested' )
						);

						throw new RuntimeException( 'Listener failed.' );
					}
				}
			);

		try {
			$boundary->contain( new RuntimeException( 'First.' ), FailureSite::for_registration( 'first' ) );
			$this->fail( 'Listener exception should propagate.' );
		} catch ( RuntimeException $listener_failure ) {
			$this->assertSame( 'Listener failed.', $listener_failure->getMessage() );
		}

		// Reporting guard was reset in finally, so a subsequent failure still reports.
		$boundary->contain( new RuntimeException( 'Second.' ), FailureSite::for_registration( 'second' ) );
		$this->assertSame( 2, $calls );
	}

	public function test_with_debug_mode_returns_an_independent_copy(): void {
		$production = new WordPressExceptionBoundary( 'acme.failure_contained', $this->debug_mode( false ) );
		$debug      = $production->with_debug_mode( $this->debug_mode( true ) );

		Actions\expectDone( 'acme.failure_contained' )->once();
		$production->contain( new RuntimeException( 'Contained.' ), FailureSite::for_registration( 'a' ) );

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Thrown.' );
		$debug->contain( new RuntimeException( 'Thrown.' ), FailureSite::for_registration( 'b' ) );
	}

	/**
	 * @return array<string, array{class-string, string, string}>
	 */
	public static function data_failing_services(): array {
		return [
			'throwing is_needed'   => [ ThrowingConditionService::class, 'is_needed', 'Condition check failed.' ],
			'throwing constructor' => [ ThrowingConstructorService::class, 'instantiate', 'Constructor failed.' ],
			'throwing register'    => [ ThrowingRegisterService::class, 'register', 'Register failed.' ],
		];
	}

	/**
	 * @dataProvider data_failing_services
	 *
	 * @param class-string $failing_class Service class that throws.
	 * @param string       $expected_phase Expected FailureSite phase.
	 * @param string       $expected_message Expected exception message.
	 */
	public function test_per_service_registration_failure_is_isolated_in_production_and_skips_dependents(
		string $failing_class,
		string $expected_phase,
		string $expected_message
	): void {
		$reported = [];
		Actions\expectDone( ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )
			->once()
			->whenHappen(
				static function ( Throwable $failure, FailureSite $site ) use ( &$reported ): void {
					$reported[] = [ $failure, $site ];
				}
			);

		$log    = new SimpleRegistrationLog();
		$plugin = new TestServicesPlugin(
			[
				'observer'   => ObservingService::class,
				'failing'    => $failing_class,
				'dependent'  => DependentOnFailingService::class,
				'transitive' => TransitiveDependentOnFailingService::class,
				'healthy'    => TestServiceA::class,
			],
			null,
			null,
			$log,
			$this->exception_boundary( false, ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )
		);

		$plugin->register_services();

		$container = $plugin->get_container();
		$this->assertFalse( $container->has( 'failing' ) );
		$this->assertFalse( $container->has( 'dependent' ) );
		$this->assertFalse( $container->has( 'transitive' ) );
		$this->assertTrue( $container->has( 'healthy' ) );

		$this->assertCount( 1, $reported );
		$this->assertSame( $expected_message, $reported[0][0]->getMessage() );
		$this->assertSame( FailureSite::SERVICE, $reported[0][1]->get_kind() );
		$this->assertSame( 'failing', $reported[0][1]->get_service_id() );
		$this->assertSame( $expected_phase, $reported[0][1]->get_phase() );

		$states = [];
		foreach ( $log->get_records() as $record ) {
			$states[ $record->get_service_id() ] = $record->get_state();
		}

		$this->assertSame( RegistrationRecord::FAILED, $states['failing'] );
		$this->assertSame( RegistrationRecord::SKIPPED, $states['dependent'] );
		$this->assertSame( RegistrationRecord::SKIPPED, $states['transitive'] );
		$this->assertSame( RegistrationRecord::REGISTERED, $states['healthy'] );
	}

	/**
	 * @dataProvider data_failing_services
	 *
	 * @param class-string $failing_class    Service class that throws.
	 * @param string       $expected_phase   Unused in debug mode.
	 * @param string       $expected_message Expected exception message.
	 */
	public function test_per_service_registration_failure_rethrows_unchanged_in_debug_mode(
		string $failing_class,
		string $expected_phase,
		string $expected_message
	): void {
		unset( $expected_phase );
		Actions\expectDone( ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )->never();

		$plugin = new TestServicesPlugin(
			[
				'failing' => $failing_class,
				'healthy' => TestServiceA::class,
			],
			null,
			null,
			null,
			$this->exception_boundary( true, ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )
		);

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( $expected_message );

		try {
			$plugin->register_services();
		} finally {
			$this->assertFalse( $plugin->get_container()->has( 'failing' ) );
		}
	}

	public function test_pending_conditional_service_whose_is_needed_throws_is_isolated_in_production(): void {
		$reported = [];
		Actions\expectDone( ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )
			->once()
			->whenHappen(
				static function ( Throwable $failure, FailureSite $site ) use ( &$reported ): void {
					$reported[] = [ $failure, $site ];
				}
			);

		$plugin = new TestServicesPlugin(
			[
				'unneeded_service' => TestUnneededService::class,
				'pending_bad'      => ThrowingPendingConditionService::class,
				'healthy'          => TestServiceA::class,
			],
			null,
			null,
			null,
			$this->exception_boundary( false, ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )
		);

		$plugin->register_services();

		$this->assertTrue( $plugin->get_container()->has( 'healthy' ) );
		$this->assertFalse( $plugin->get_container()->has( 'pending_bad' ) );
		$this->assertCount( 1, $reported );
		$this->assertSame( 'pending_bad', $reported[0][1]->get_service_id() );
		$this->assertSame( 'is_needed', $reported[0][1]->get_phase() );
	}

	public function test_reentrant_register_action_registers_a_service_only_once(): void {
		$init_callbacks = [];
		Actions\expectAdded( 'init' )
			->once()
			->whenHappen(
				static function ( callable $callback ) use ( &$init_callbacks ): void {
					$init_callbacks[] = $callback;
				}
			);

		ReentrantRegisterService::$on_register = static function () use ( &$init_callbacks ): void {
			foreach ( $init_callbacks as $callback ) {
				$callback();
			}
		};

		$plugin = new TestServicesPlugin( [ 'reentrant' => ReentrantRegisterService::class ] );
		$plugin->register_services();

		foreach ( $init_callbacks as $callback ) {
			$callback();
		}

		$this->assertSame( 1, ReentrantRegisterService::$register_calls );
		$this->assertTrue( $plugin->get_container()->has( 'reentrant' ) );
	}

	public function test_whole_run_failure_is_contained_in_production_and_aborts_delayed_callbacks(): void {
		$init_callbacks = [];
		Actions\expectAdded( 'init' )
			->zeroOrMoreTimes()
			->whenHappen(
				static function ( callable $callback ) use ( &$init_callbacks ): void {
					$init_callbacks[] = $callback;
				}
			);

		$reported = [];
		Actions\expectDone( ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )
			->once()
			->whenHappen(
				static function ( Throwable $failure, FailureSite $site ) use ( &$reported ): void {
					$reported[] = [ $failure, $site ];
				}
			);

		$plugin = new TestServicesPlugin(
			[
				'healthy'   => TestServiceA::class,
				'delayed'   => TestDelayedService::class,
				'bad_graph' => ThrowingDependenciesService::class,
			],
			null,
			null,
			null,
			$this->exception_boundary( false, ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )
		);

		$plugin->register_services();

		// Already-registered service stays registered; whole-run failure is contained.
		$this->assertTrue( $plugin->get_container()->has( 'healthy' ) );
		$this->assertCount( 1, $reported );
		$this->assertSame( FailureSite::REGISTRATION, $reported[0][1]->get_kind() );
		$this->assertSame( 'Dependency declaration failed.', $reported[0][0]->getMessage() );

		// Delayed callbacks scheduled before the abort do nothing once aborted.
		foreach ( $init_callbacks as $callback ) {
			$callback();
		}
		$this->assertFalse( $plugin->get_container()->has( 'delayed' ) );
	}

	public function test_invalid_services_filter_value_is_contained_in_production(): void {
		Filters\expectApplied( ServiceBasedPlugin::SERVICES_FILTER )
			->once()
			->andReturn( 'not an array' );

		$reported = [];
		Actions\expectDone( ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )
			->once()
			->whenHappen(
				static function ( Throwable $failure, FailureSite $site ) use ( &$reported ): void {
					$reported[] = [ $failure, $site ];
				}
			);

		$plugin = new TestServiceBasedPlugin(
			true,
			null,
			null,
			null,
			null,
			null,
			null,
			$this->exception_boundary( false, ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )
		);
		$plugin->register_services();

		$this->assertCount( 1, $reported );
		$this->assertInstanceOf( InvalidConfiguration::class, $reported[0][0] );
		$this->assertSame( FailureSite::REGISTRATION, $reported[0][1]->get_kind() );
	}

	public function test_a_throwing_listener_on_the_services_filter_propagates_in_production(): void {
		$listener_error = new RuntimeException( 'Third-party listener exploded.' );

		Filters\expectApplied( ServiceBasedPlugin::SERVICES_FILTER )
			->once()
			->andThrow( $listener_error );

		Actions\expectDone( ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )->never();

		$plugin = new TestServiceBasedPlugin(
			true,
			null,
			null,
			null,
			null,
			null,
			null,
			$this->exception_boundary( false, ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )
		);

		try {
			$plugin->register_services();
			$this->fail( 'A throwing third-party filter listener must propagate even in production.' );
		} catch ( Throwable $caught ) {
			$this->assertSame( $listener_error, $caught );
		}
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function data_lifecycle_methods(): array {
		return [
			'activate'   => [ 'activate' ],
			'deactivate' => [ 'deactivate' ],
		];
	}

	/**
	 * @dataProvider data_lifecycle_methods
	 */
	public function test_lifecycle_events_propagate_registration_failures_even_in_production( string $method ): void {
		$plugin = new TestServicesPlugin(
			[ 'failing' => ThrowingRegisterService::class ],
			null,
			null,
			null,
			$this->exception_boundary( false, ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )
		);

		Actions\expectDone( ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )->never();

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Register failed.' );

		$plugin->$method();
	}

	/**
	 * @dataProvider data_lifecycle_methods
	 */
	public function test_lifecycle_rethrows_a_failure_contained_earlier_in_the_request( string $method ): void {
		$recorder = new LifecycleRecorder();
		$injector = ( new SimpleInjector() )->delegate(
			LifecycleRecorder::class,
			static fn(): LifecycleRecorder => $recorder
		);
		$plugin   = new TestServicesPlugin(
			[
				'failing' => ThrowingRegisterService::class,
				'lazy'    => LazyLifecycleService::class,
			],
			$injector,
			null,
			null,
			$this->exception_boundary( false, ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )
		);

		// First, registration runs at plugins_loaded and contains the failure.
		Actions\expectDone( ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )->once();
		$plugin->register_services();

		// Later in the same request, activate/deactivate must rethrow it before dispatching anything.
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Register failed.' );

		try {
			$plugin->$method();
		} finally {
			$this->assertSame( [], $recorder->events() );
		}
	}

	public function test_plugin_delegates_its_exception_boundary_and_honors_debug_mode_bindings(): void {
		$boundary = $this->exception_boundary( false, 'acme.failure_contained' );
		$plugin   = new TestServicesPlugin(
			[ 'reader' => BoundaryReadingService::class ],
			null,
			null,
			null,
			$boundary
		);
		$plugin->register_services();

		$service = $plugin->get_container()->get( 'reader' );
		$this->assertInstanceOf( BoundaryReadingService::class, $service );
		$this->assertSame( $boundary, $service->boundary );

		// Binding DebugMode::class in the injector controls the default boundary for registration too.
		$injector = ( new SimpleInjector() )->bind( DebugMode::class, EnabledDebugMode::class );
		$debug    = new TestServicesPlugin( [ 'failing' => ThrowingRegisterService::class ], $injector );

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Register failed.' );

		$debug->register_services();
	}

	public function test_asset_loading_failure_reports_through_the_exception_boundary_in_production(): void {
		$enqueue_callbacks = [];
		Actions\expectAdded( 'wp_enqueue_scripts' )
			->once()
			->whenHappen(
				static function ( callable $callback ) use ( &$enqueue_callbacks ): void {
					$enqueue_callbacks[] = $callback;
				}
			);
		Functions\when( 'plugins_url' )->justReturn( 'https://example.com/wp-content/plugins/acme' );
		Functions\when( 'get_file_data' )->justReturn( [ 'Version' => '1.0.0' ] );

		$reported = [];
		Actions\expectDone( ServiceBasedPlugin::FAILURE_CONTAINED_ACTION )
			->once()
			->whenHappen(
				static function ( Throwable $failure, FailureSite $site ) use ( &$reported ): void {
					$reported[] = [ $failure, $site ];
				}
			);

		$assets = new RecordingAssets();
		$plugin = ( new TestAssetPlugin(
			[
				'failing' => FailingAssetService::class,
				'style'   => FrontEndStyleService::class,
			],
			new AssetRequests(),
			$assets
		) )->with_debug_mode( $this->debug_mode( false ) );

		$plugin->register_services();
		foreach ( $enqueue_callbacks as $callback ) {
			$callback();
		}

		$this->assertSame( [ FrontEndStyleService::HANDLE ], $assets->handles() );
		$this->assertCount( 1, $reported );
		$this->assertSame( FailureSite::ASSETS, $reported[0][1]->get_kind() );
		$this->assertSame( 'failing', $reported[0][1]->get_service_id() );
		$this->assertSame( 'front-end', $reported[0][1]->get_phase() );
	}
}
