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

use MWPD\BasicScaffold\Tests\Architecture\RuleManifest;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Feature subsystems register, query and remove hook callbacks through Hooks.
 *
 * Direct calls to WordPress's add_action(), add_filter(), remove_action() and
 * remove_filter() bypass the plugin's runtime exception boundary, leaving an
 * unhandled callback failure to take down the request in production. Direct
 * has_action() and has_filter() calls with a callback fail to find callbacks
 * wrapped by GuardedHooks because the wrapper has a different identity.
 *
 * Checking whether any callback is registered on a hook — has_action( 'init' )
 * or has_action( 'init', false ) — does not touch callback identity and remains
 * allowed. The infrastructure and composition root are exempt.
 *
 * @implements Rule<FuncCall>
 */
final class HooksThroughBoundaryRule implements Rule {

	/**
	 * Hook mutation functions that must route through the Hooks collaborator.
	 */
	private const DIRECT_HOOK_FUNCTIONS = [
		'add_action',
		'add_filter',
		'remove_action',
		'remove_filter',
	];

	/**
	 * Hook lookup functions that touch callback identity when given a callback.
	 */
	private const QUERY_HOOK_FUNCTIONS = [
		'has_action',
		'has_filter',
	];

	/**
	 * Code the rule applies to.
	 */
	private PluginNamespace $plugin_namespace;

	/**
	 * Namespace of the infrastructure, which implements the boundary.
	 */
	private PluginNamespace $infrastructure;

	/**
	 * Namespace of the exceptions.
	 */
	private PluginNamespace $exceptions;

	/**
	 * Classes of the composition root, normalized.
	 *
	 * @var array<string>
	 */
	private array $composition_root;

	/**
	 * Fully qualified name of the Hooks boundary interface.
	 */
	private string $hooks_boundary;

	/**
	 * Reflection, to tell which function a call refers to.
	 */
	private ReflectionProvider $reflection;

	/**
	 * Instantiate a HooksThroughBoundaryRule object.
	 *
	 * @param PluginNamespace    $plugin_namespace Code the rule applies to.
	 * @param string             $infrastructure   Namespace of the infrastructure.
	 * @param string             $exceptions       Namespace of the exceptions.
	 * @param array<string>      $composition_root Classes of the composition root.
	 * @param string             $hooks_boundary   Fully qualified Hooks interface name.
	 * @param ReflectionProvider $reflection       Reflection, to tell which
	 *                                             function a call refers to.
	 */
	public function __construct(
		PluginNamespace $plugin_namespace,
		string $infrastructure,
		string $exceptions,
		array $composition_root,
		string $hooks_boundary,
		ReflectionProvider $reflection
	) {
		$this->plugin_namespace = $plugin_namespace;
		$this->infrastructure   = new PluginNamespace( $infrastructure );
		$this->exceptions       = new PluginNamespace( $exceptions );
		$this->composition_root = array_map( [ PluginNamespace::class, 'normalize' ], $composition_root );
		$this->hooks_boundary   = ltrim( $hooks_boundary, '\\' );
		$this->reflection       = $reflection;
	}

	/**
	 * Get the type of node the rule inspects.
	 *
	 * @return string Node class name.
	 */
	public function getNodeType(): string {
		return FuncCall::class;
	}

	/**
	 * Report a direct WordPress hook API call in a feature subsystem.
	 *
	 * @param FuncCall $node  Function call to inspect.
	 * @param Scope    $scope Scope of the call.
	 * @return list<IdentifierRuleError> Errors found.
	 */
	public function processNode( Node $node, Scope $scope ): array {
		$called = CalledFunction::name_of( $node, $scope, $this->reflection );

		if ( $called === null || ! $this->is_feature_code( $scope ) ) {
			return [];
		}

		$short = substr( (string) strrchr( '\\' . $this->hooks_boundary, '\\' ), 1 );

		if ( in_array( $called, self::DIRECT_HOOK_FUNCTIONS, true ) ) {
			return [
				RuleErrorBuilder::message(
					sprintf(
						'%1$s() in %2$s calls WordPress\'s hook API directly instead of going through %3$s.'
						. ' Inject %3$s through the constructor and call $this->hooks->%1$s(), so callback failures'
						. ' stay inside the plugin\'s exception boundary.',
						$called,
						CalledFunction::describe_location( $scope ),
						$short
					)
				)
					->identifier( RuleManifest::HOOKS_THROUGH_BOUNDARY )
					->tip( RuleManifest::get_explanation( RuleManifest::HOOKS_THROUGH_BOUNDARY ) )
					->build(),
			];
		}

		if ( in_array( $called, self::QUERY_HOOK_FUNCTIONS, true ) && self::has_callback_argument( $node, $scope ) ) {
			return [
				RuleErrorBuilder::message(
					sprintf(
						'%1$s() in %2$s checks a callback through WordPress\'s hook API directly instead of going'
						. ' through %3$s. Wrapped callbacks have a different identity in WordPress; inject %3$s and'
						. ' call $this->hooks->%1$s().',
						$called,
						CalledFunction::describe_location( $scope ),
						$short
					)
				)
					->identifier( RuleManifest::HOOKS_THROUGH_BOUNDARY )
					->tip( RuleManifest::get_explanation( RuleManifest::HOOKS_THROUGH_BOUNDARY ) )
					->build(),
			];
		}

		return [];
	}

	/**
	 * Check whether a has_action() or has_filter() call passes a callback.
	 *
	 * @param FuncCall $node  Function call.
	 * @param Scope    $scope Scope of the call.
	 * @return bool Whether a callback (not provably false) is supplied.
	 */
	private static function has_callback_argument( FuncCall $node, Scope $scope ): bool {
		$args = $node->getArgs();

		if ( count( $args ) < 2 ) {
			return isset( $args[0] ) && $args[0]->unpack;
		}

		$callback = $args[1];
		if ( $callback->unpack ) {
			return true;
		}

		return ! $scope->getType( $callback->value )->isFalse()->yes();
	}

	/**
	 * Check whether code belongs to a feature subsystem.
	 *
	 * @param Scope $scope Scope of the code.
	 * @return bool Whether the rule applies to it.
	 */
	private function is_feature_code( Scope $scope ): bool {
		$namespace = $scope->getNamespace();
		$class     = $scope->getClassReflection();

		return $this->plugin_namespace->contains_namespace( $namespace )
			&& ! $this->infrastructure->contains_namespace( $namespace )
			&& ! $this->exceptions->contains_namespace( $namespace )
			&& ! ( $class !== null
				&& in_array( PluginNamespace::normalize( $class->getName() ), $this->composition_root, true ) );
	}
}
