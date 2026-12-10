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

use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;

/**
 * Recognizes method calls made through the configured Hooks boundary interface.
 */
final class HookBoundaryCall {

	/**
	 * Get a display name when a call invokes one of the given methods on a
	 * value typed to the configured Hooks boundary.
	 *
	 * @param CallLike      $node     Call to inspect.
	 * @param Scope         $scope    Scope of the call.
	 * @param string        $boundary Fully qualified Hooks interface name, or empty string.
	 * @param array<string> $methods  Lowercase method names to match.
	 * @return string|null Label such as "Hooks::add_action", or null.
	 */
	public static function name_of( CallLike $node, Scope $scope, string $boundary, array $methods ): ?string {
		if ( '' === $boundary
			|| ( ! $node instanceof MethodCall && ! $node instanceof NullsafeMethodCall )
			|| ! $node->name instanceof Identifier ) {
			return null;
		}

		$method = strtolower( $node->name->toString() );
		if ( ! in_array( $method, $methods, true ) ) {
			return null;
		}

		$boundary_name = ltrim( $boundary, '\\' );
		$boundary_type = new ObjectType( $boundary_name );

		foreach ( TypeCombinator::removeNull( $scope->getType( $node->var ) )->getObjectClassNames() as $name ) {
			if ( $boundary_type->isSuperTypeOf( new ObjectType( $name ) )->yes() ) {
				$short = substr( (string) strrchr( '\\' . $boundary_name, '\\' ), 1 );

				return $short . '::' . $method;
			}
		}

		return null;
	}
}
