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

namespace MWPD\BasicScaffold\Tests\PHPStan\Rule;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * The four rules about how and where hooks are added, each tested against the
 * same fixtures.
 *
 * @phpstan-type TestedRule (
 *     NoHooksInConstructorRule
 *     | HooksInLifecycleMethodsRule
 *     | HooksThroughBoundaryRule
 *     | NoContextChecksInRegisterRule
 * )
 * @extends RuleTestCase<TestedRule>
 */
final class HookPlacementRulesTest extends RuleTestCase {

	private const FIXTURES = __DIR__ . '/../Fixture/Hooks/';

	private const HOOKS = 'MWPD\BasicScaffold\Tests\PHPStan\Fixture\Hooks';

	private const BAD = self::HOOKS . '\Feature\BadService';

	private const BOUNDARY = self::HOOKS . '\Feature\BoundaryService';

	/**
	 * Rule under test.
	 *
	 * @var TestedRule
	 */
	private Rule $rule;

	protected function getRule(): Rule {
		return $this->rule;
	}

	public function test_constructors_do_not_hook_into_wordpress(): void {
		$this->rule = new NoHooksInConstructorRule(
			new PluginNamespace( self::HOOKS ),
			$this->createReflectionProvider(),
			self::HOOKS . '\Infrastructure\Hooks'
		);

		$tip = $this->tip( 'nohooksinconstructor', 'i-need-to-add-hooks' );

		$this->analyse(
			$this->fixtures(),
			[
				[
					$this->constructor( 'add_action', self::HOOKS . '\Infrastructure\Orchestrator::__construct()' ),
					10,
					$tip,
				],
				[ $this->constructor( 'add_filter', self::BAD . '::__construct()' ), 12, $tip ],
				[ $this->constructor( 'Hooks::add_action', self::BOUNDARY . '::__construct()' ), 18, $tip ],
			]
		);
	}

	public function test_feature_services_change_hooks_only_in_lifecycle_methods(): void {
		$this->rule = new HooksInLifecycleMethodsRule(
			new PluginNamespace( self::HOOKS ),
			self::HOOKS . '\Infrastructure',
			self::HOOKS . '\Exception',
			[ self::HOOKS . '\Plugin' ],
			[
				'register'   => self::HOOKS . '\Infrastructure\Registerable',
				'activate'   => self::HOOKS . '\Infrastructure\Activateable',
				'deactivate' => self::HOOKS . '\Infrastructure\Deactivateable',
			],
			$this->createReflectionProvider(),
			self::HOOKS . '\Infrastructure\Hooks'
		);

		$tip = $this->tip( 'hooksinlifecyclemethods', 'i-need-to-add-hooks' );

		$this->analyse(
			$this->fixtures(),
			[
				[ $this->lifecycle( 'add_action', 'a closure in ' . self::BAD . '::__construct()' ), 14, $tip ],
				[ $this->lifecycle( 'add_filter', 'a closure in ' . self::BAD . '::register()' ), 26, $tip ],
				[ $this->lifecycle( 'add_action', self::BAD . '::helper()' ), 33, $tip ],
				[ $this->lifecycle( 'remove_action', self::BAD . '::filter()' ), 37, $tip ],
				[ $this->lifecycle( 'add_action', 'a closure in ' . self::BAD . '::arrow()' ), 41, $tip ],
				[
					$this->lifecycle( 'Hooks::remove_action', 'a closure in ' . self::BOUNDARY . '::register()' ),
					32,
					$tip,
				],
				[ $this->lifecycle( 'Hooks::add_filter', self::BOUNDARY . '::handle()' ), 46, $tip ],
				[ $this->lifecycle( 'add_action', self::HOOKS . '\Feature\NotRegisterable::register()' ), 10, $tip ],
			]
		);
	}

	public function test_feature_subsystems_route_hooks_through_the_boundary(): void {
		$this->rule = new HooksThroughBoundaryRule(
			new PluginNamespace( self::HOOKS ),
			self::HOOKS . '\Infrastructure',
			self::HOOKS . '\Exception',
			[ self::HOOKS . '\Plugin' ],
			self::HOOKS . '\Infrastructure\Hooks',
			$this->createReflectionProvider()
		);

		$tip = 'Principle 10: Errors are exceptions, see docs/design-principles.md#10-errors-are-exceptions.'
			. ' Pattern: docs/patterns.md#i-need-to-add-hooks.'
			. ' Rule: docs/architecture-rules.md#architecturehooksthroughboundary';

		$good   = self::HOOKS . '\Feature\GoodService';
		$not    = self::HOOKS . '\Feature\NotRegisterable';
		$timing = self::HOOKS . '\Feature\TimingService';

		$this->analyse(
			$this->fixtures(),
			[
				[ $this->direct_hook( 'add_action', $good . '::register()' ), 18, $tip ],
				[ $this->direct_hook( 'add_filter', $good . '::activate()' ), 22, $tip ],
				[ $this->direct_hook( 'remove_filter', $good . '::deactivate()' ), 26, $tip ],
				[ $this->direct_hook( 'add_filter', self::BAD . '::__construct()' ), 12, $tip ],
				[ $this->direct_hook( 'add_action', 'a closure in ' . self::BAD . '::__construct()' ), 14, $tip ],
				[ $this->direct_hook( 'add_action', self::BAD . '::register()' ), 20, $tip ],
				[ $this->direct_hook( 'add_action', self::BAD . '::register()' ), 23, $tip ],
				[ $this->direct_hook( 'add_filter', 'a closure in ' . self::BAD . '::register()' ), 26, $tip ],
				[ $this->direct_hook( 'add_action', self::BAD . '::helper()' ), 33, $tip ],
				[ $this->direct_hook( 'remove_action', self::BAD . '::filter()' ), 37, $tip ],
				[ $this->direct_hook( 'add_action', 'a closure in ' . self::BAD . '::arrow()' ), 41, $tip ],
				[ $this->direct_query( 'has_action', self::BOUNDARY . '::register()' ), 26, $tip ],
				[ $this->direct_query( 'has_filter', self::BOUNDARY . '::register()' ), 27, $tip ],
				[ $this->direct_hook( 'add_action', $not . '::register()' ), 10, $tip ],
				[ $this->direct_hook( 'add_action', $timing . '::register()' ), 19, $tip ],
				[ $this->direct_hook( 'add_action', $timing . '::register()' ), 30, $tip ],
			]
		);
	}

	public function test_register_leaves_context_checks_to_conditional(): void {
		$this->rule = new NoContextChecksInRegisterRule(
			new PluginNamespace( self::HOOKS ),
			[ 'is_admin', 'is_singular' ],
			$this->createReflectionProvider(),
			[]
		);

		$this->analyse(
			$this->fixtures(),
			[
				[
					'is_admin() in ' . self::BAD . '::register() decides at registration whether the service applies'
						. ' to this request. Implement Conditional and return the answer from is_needed(), so the'
						. ' plugin does not even build the service when it is not needed.',
					19,
					$this->tip( 'nocontextchecksinregister', 'i-need-a-service-only-in-some-requests' ),
				],
			]
		);
	}

	public function test_register_leaves_action_timing_to_delayed(): void {
		$functions = [
			'did_action',
			'doing_action',
			'did_filter',
			'doing_filter',
			'current_action',
			'current_filter',
		];

		$this->rule = new NoContextChecksInRegisterRule(
			new PluginNamespace( self::HOOKS ),
			[],
			$this->createReflectionProvider(),
			$functions
		);

		$errors = [];
		foreach ( $functions as $offset => $function ) {
			$errors[] = [
				$function . '() in ' . self::HOOKS . '\Feature\TimingService::register() waits for an action itself.'
					. ' Implement Delayed and return the action from get_registration_action(), so the plugin defers'
					. ' the service until that action.',
				12 + $offset,
				$this->tip( 'nocontextchecksinregister', 'i-need-a-service-only-in-some-requests' ),
			];
		}

		$this->analyse( $this->fixtures(), $errors );
	}

	/**
	 * @return array<string>
	 */
	private function fixtures(): array {
		$files = [
			'Infrastructure/Registerable',
			'Infrastructure/Activateable',
			'Infrastructure/Deactivateable',
			'Infrastructure/Hooks',
			'Infrastructure/Orchestrator',
			'Feature/GoodService',
			'Feature/BadService',
			'Feature/BoundaryService',
			'Feature/NotRegisterable',
			'Feature/TimingService',
			'Plugin',
		];

		return array_map( static fn( string $file ): string => self::FIXTURES . $file . '.php', $files );
	}

	private function constructor( string $called, string $location ): string {
		return "{$called}() in {$location} hooks into WordPress while the object is being built. Constructors"
			. ' only store dependencies; add hooks in register() (Registerable), which the plugin calls at the right'
			. ' time.';
	}

	private function lifecycle( string $called, string $location ): string {
		return "{$called}() in {$location} changes a hook outside a lifecycle method. Add it in register() of a"
			. ' class implementing Registerable, or in activate() or deactivate() for Activateable and'
			. ' Deactivateable; if it must wait for a later action, implement Delayed.';
	}

	private function direct_hook( string $called, string $location ): string {
		return "{$called}() in {$location} calls WordPress's hook API directly instead of going through Hooks."
			. " Inject Hooks through the constructor and call \$this->hooks->{$called}(), so callback failures"
			. " stay inside the plugin's exception boundary.";
	}

	private function direct_query( string $called, string $location ): string {
		return "{$called}() in {$location} checks a callback through WordPress's hook API directly instead of going"
			. ' through Hooks. Wrapped callbacks have a different identity in WordPress; inject Hooks and call'
			. " \$this->hooks->{$called}().";
	}

	private function tip( string $anchor, string $pattern ): string {
		return 'Principle 7: Show the alternative to WordPress anti-patterns, see'
			. ' docs/design-principles.md#7-show-the-alternative-to-wordpress-anti-patterns.'
			. ' Pattern: docs/patterns.md#' . $pattern . '.'
			. ' Rule: docs/architecture-rules.md#architecture' . $anchor;
	}
}
