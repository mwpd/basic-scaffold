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

namespace MWPD\BasicScaffold\Tests\WordPress;

use MWPD\BasicScaffold\BasicScaffoldPlugin;
use MWPD\BasicScaffold\Infrastructure\Failure\FailureSite;
use MWPD\BasicScaffold\Infrastructure\Failure\WordPressExceptionBoundary;
use MWPD\BasicScaffold\Infrastructure\Hook\GuardedHooks;
use MWPD\BasicScaffold\SampleSubsystem\MainLoop;
use RuntimeException;
use Throwable;
use WP_Query;

/**
 * Smoke tests verifying GuardedHooks against WordPress core's real WP_Hook
 * implementation (identity, in-place replacement, nesting, dynamic adds, and
 * sample service containment).
 */
final class GuardedHooksWordPressTest extends TestCase {

	public function test_re_adding_callback_replaces_in_place_and_preserves_wp_hook_order(): void {
		$hooks = new GuardedHooks(
			new WordPressExceptionBoundary( '', $this->debug_mode( true ) )
		);
		$order = [];

		$first = static function ( string $value, string $suffix = '' ) use ( &$order ): string {
			$order[] = 'first';

			return $value . '-first' . $suffix;
		};

		$hooks->add_filter( 'mwpd_test_order', $first, 10, 1 );
		$hooks->add_filter(
			'mwpd_test_order',
			static function ( string $value ) use ( &$order ): string {
				$order[] = 'second';

				return $value . '-second';
			},
			10,
			1
		);

		// Re-add $first at priority 10 with 2 accepted args: WP_Hook must replace it in place,
		// keeping it before 'second' while passing the second argument.
		$hooks->add_filter( 'mwpd_test_order', $first, 10, 2 );

		$result = \apply_filters( 'mwpd_test_order', 'start', ':extra' );

		$this->assertSame( [ 'first', 'second' ], $order );
		$this->assertSame( 'start-first:extra-second', $result );
	}

	public function test_zero_argument_filter_degrades_cleanly_through_real_apply_filters(): void {
		$reported = [];
		\add_action(
			'mwpd_test_failure',
			static function ( Throwable $failure, FailureSite $site ) use ( &$reported ): void {
				$reported[] = [ $failure, $site ];
			},
			10,
			2
		);

		$hooks = new GuardedHooks(
			new WordPressExceptionBoundary( 'mwpd_test_failure', $this->debug_mode( false ) )
		);

		$hooks->add_filter(
			'mwpd_test_zero_arg',
			static function (): string {
				return 'computed';
			},
			10,
			0
		);
		$hooks->add_filter(
			'mwpd_test_zero_arg',
			static function (): string {
				throw new RuntimeException( 'Zero-arg filter failed.' );
			},
			20,
			0
		);

		$result = \apply_filters( 'mwpd_test_zero_arg', 'initial' );

		$this->assertSame( 'computed', $result );
		$this->assertCount( 1, $reported );
		$this->assertSame( 'mwpd_test_zero_arg', $reported[0][1]->get_hook_name() );
		$this->assertSame( 20, $reported[0][1]->get_priority() );
	}

	public function test_callback_added_at_later_priority_during_running_hook_runs_in_same_pass(): void {
		$hooks = new GuardedHooks(
			new WordPressExceptionBoundary( '', $this->debug_mode( true ) )
		);
		$ran   = [];

		$hooks->add_action(
			'mwpd_test_dynamic',
			static function () use ( $hooks, &$ran ): void {
				$ran[] = 'first';
				$hooks->add_action(
					'mwpd_test_dynamic',
					static function () use ( &$ran ): void {
						$ran[] = 'added_later';
					},
					20,
					0
				);
			},
			10,
			0
		);

		\do_action( 'mwpd_test_dynamic' );

		$this->assertSame( [ 'first', 'added_later' ], $ran );
	}

	public function test_nested_hook_failure_leaves_current_filter_clean_and_runs_siblings(): void {
		$hooks         = new GuardedHooks(
			new WordPressExceptionBoundary( '', $this->debug_mode( false ) )
		);
		$outer_after   = null;
		$sibling_after = null;

		$hooks->add_action(
			'mwpd_test_inner',
			static function (): void {
				throw new RuntimeException( 'Inner hook failure.' );
			},
			10,
			0
		);
		$hooks->add_action(
			'mwpd_test_inner',
			static function () use ( &$sibling_after ): void {
				$sibling_after = \current_filter();
			},
			20,
			0
		);

		$hooks->add_action(
			'mwpd_test_outer',
			static function () use ( &$outer_after ): void {
				\do_action( 'mwpd_test_inner' );
				$outer_after = \current_filter();
			},
			10,
			0
		);

		\do_action( 'mwpd_test_outer' );

		$this->assertSame( 'mwpd_test_inner', $sibling_after );
		$this->assertSame( 'mwpd_test_outer', $outer_after );
		$this->assertFalse( \current_filter() );
	}

	public function test_external_remove_all_actions_at_one_priority_is_reflected_by_has_action(): void {
		$hooks    = new GuardedHooks();
		$callback = static function (): void {};

		$hooks->add_action( 'mwpd_test_external', $callback, 5 );
		$hooks->add_action( 'mwpd_test_external', $callback, 20 );

		$this->assertSame( 5, $hooks->has_action( 'mwpd_test_external', $callback ) );

		\remove_all_actions( 'mwpd_test_external', 5 );

		$this->assertFalse( $hooks->has_action( 'mwpd_test_external', $callback, 5 ) );
		$this->assertTrue( $hooks->has_action( 'mwpd_test_external', $callback, 20 ) );
		$this->assertSame( 20, $hooks->has_action( 'mwpd_test_external', $callback ) );
	}

	public function test_sample_loop_service_callback_failure_is_contained_in_production(): void {
		$post_id    = $this->create_post( 'Sample Title', 'Original body.' );
		$main_query = new WP_Query( [ 'p' => $post_id ] );
		$this->set_main_query( $main_query );

		$failing_loop = $this->createMock( MainLoop::class );
		$failing_loop->method( 'is_rendering_queried_post' )
			->willThrowException( new RuntimeException( 'Main loop probe exploded.' ) );

		$reported = [];
		\add_action(
			'mwpd.basic_scaffold.failure_contained',
			static function ( Throwable $failure, FailureSite $site ) use ( &$reported ): void {
				$reported[] = [ $failure, $site ];
			},
			10,
			2
		);

		\add_filter(
			'mwpd.basic_scaffold.bindings',
			static function ( $bindings ) {
				if ( \is_array( $bindings ) ) {
					unset( $bindings[ MainLoop::class ] );
				}

				return $bindings;
			}
		);
		\add_filter(
			'mwpd.basic_scaffold.delegations',
			static function ( $delegations ) use ( $failing_loop ) {
				if ( \is_array( $delegations ) ) {
					$delegations[ MainLoop::class ] = static fn(): MainLoop => $failing_loop;
				}

				return $delegations;
			}
		);

		$boundary = new WordPressExceptionBoundary(
			'mwpd.basic_scaffold.failure_contained',
			$this->debug_mode( false )
		);

		$plugin = new BasicScaffoldPlugin( true, null, null, null, null, null, null, $boundary );
		$plugin->register_services();
		\do_action( 'wp' );

		$this->assertTrue( $plugin->get_container()->has( BasicScaffoldPlugin::SAMPLE_LOOP_SERVICE_ID ) );

		$filtered = \apply_filters( 'the_content', '<p>Original body.</p>' );

		$this->assertIsString( $filtered );
		$this->assertSame( '<p>Original body.</p>', \trim( $filtered ) );
		$this->assertStringNotContainsString( 'mwpd-basic-scaffold-post-header', $filtered );
		$this->assertCount( 1, $reported );
		$this->assertSame( 'Main loop probe exploded.', $reported[0][0]->getMessage() );
		$this->assertSame( FailureSite::HOOK, $reported[0][1]->get_kind() );
		$this->assertSame( 'the_content', $reported[0][1]->get_hook_name() );
	}
}
