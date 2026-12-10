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
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\Node\Stmt\Foreach_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Templates explicitly escape values that bypass the view's automatic escaping.
 *
 * Taint starts at $this->raw() calls and at unescaped non-escaping function
 * calls, and propagates through variable assignments (including destructuring
 * and compound assignments), foreach key/value variables, and closure captures,
 * conservatively for the rest of the template. An escaping call protects its
 * argument subtree, so escaping a concatenation is sufficient, but escaping
 * one sibling never protects another.
 *
 * @implements Rule<FileNode>
 */
final class RawIsEscapedRule implements Rule {

	private const TAINT_RAW = 'raw';

	private const TAINT_CALL = 'call';

	/**
	 * Production view directories, without trailing slashes.
	 *
	 * @var array<string>
	 */
	private array $views;

	/**
	 * Accepted escaping functions, normalized as PHP function names.
	 *
	 * @var array<string>
	 */
	private array $escaping_functions;

	/**
	 * @param array<string> $views              Production view directories.
	 * @param array<string> $escaping_functions Functions accepted for escaping.
	 */
	public function __construct( array $views, array $escaping_functions ) {
		$this->views              = array_map( static fn( string $view ): string => rtrim( $view, '/' ), $views );
		$this->escaping_functions = array_map(
			static fn( string $name ): string => strtolower( ltrim( $name, '\\' ) ),
			$escaping_functions
		);
	}

	public function getNodeType(): string {
		return FileNode::class;
	}

	/**
	 * @param FileNode $node  File to inspect.
	 * @param Scope    $scope Scope of the file.
	 * @return list<IdentifierRuleError> Errors found.
	 */
	public function processNode( Node $node, Scope $scope ): array {
		foreach ( $this->views as $views ) {
			if ( strpos( $scope->getFile(), $views . '/' ) === 0 ) {
				$variables = [];
				$errors    = [];
				foreach ( $node->getNodes() as $statement ) {
					$this->inspect( $statement, basename( $scope->getFile() ), $variables, $errors );
				}
				return $errors;
			}
		}

		return [];
	}

	/**
	 * Inspect template code, checking nested function bodies in their own scope.
	 *
	 * @param Node                         $node      Node to inspect.
	 * @param string                       $template  Template file name.
	 * @param array<string, 'raw'|'call'>  $variables Tainted variables in the current scope.
	 * @param list<IdentifierRuleError>    $errors    Errors found.
	 */
	private function inspect( Node $node, string $template, array &$variables, array &$errors ): void {
		if ( $node instanceof FunctionLike || $node instanceof ClassLike ) {
			$local_variables = $this->seed_nested_scope( $node, $variables );
			foreach ( $this->children( $node ) as $child ) {
				$this->inspect( $child, $template, $local_variables, $errors );
			}
			return;
		}

		if ( $node instanceof Foreach_ ) {
			$this->inspect( $node->expr, $template, $variables, $errors );
			$taint = $this->find_unescaped_taint( $node->expr, $variables );
			if ( null !== $taint ) {
				// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PhpParser.
				$key_var = $node->keyVar;
				if ( null !== $key_var ) {
					$this->taint_target( $key_var, $taint, $variables );
				}
				// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PhpParser.
				$this->taint_target( $node->valueVar, $taint, $variables );
			}
			foreach ( $node->stmts as $statement ) {
				$this->inspect( $statement, $template, $variables, $errors );
			}
			return;
		}

		if ( $node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp ) {
			$this->inspect( $node->expr, $template, $variables, $errors );
			$this->inspect( $node->var, $template, $variables, $errors );
			$taint = $this->find_unescaped_taint( $node->expr, $variables );
			if ( null !== $taint ) {
				$this->taint_target( $node->var, $taint, $variables );
			}
			return;
		}

		// An output expression can itself assign a tainted value. Record that
		// before checking its siblings, even if the assignment is escaped.
		foreach ( $this->children( $node ) as $child ) {
			$this->inspect( $child, $template, $variables, $errors );
		}

		$outputs = $node instanceof Echo_ ? $node->exprs : [];
		if ( $node instanceof Print_ ) {
			$outputs = [ $node->expr ];
		}

		$found_taint = null;
		foreach ( $outputs as $output ) {
			$found_taint = $this->merge_taint( $found_taint, $this->find_unescaped_taint( $output, $variables ) );
			if ( self::TAINT_RAW === $found_taint ) {
				break;
			}
		}

		if ( null !== $found_taint ) {
			$errors[] = $this->build_error( $template, $node->getStartLine(), $found_taint );
		}
	}

	/**
	 * Build the initial taint map for a nested function or class scope.
	 *
	 * Closures inherit taint for explicitly captured `use` variables; arrow
	 * functions inherit the outer scope by value. Local assignments inside the
	 * nested scope never leak back to the enclosing template.
	 *
	 * @param FunctionLike|ClassLike      $node      Nested scope node.
	 * @param array<string, 'raw'|'call'> $variables Outer tainted variables.
	 * @return array<string, 'raw'|'call'> Initial tainted variables for the nested scope.
	 */
	private function seed_nested_scope( Node $node, array $variables ): array {
		if ( $node instanceof ArrowFunction ) {
			return $variables;
		}

		if ( ! $node instanceof Closure ) {
			return [];
		}

		$local_variables = [];
		foreach ( $node->uses as $use ) {
			if ( is_string( $use->var->name ) && isset( $variables[ $use->var->name ] ) ) {
				$local_variables[ $use->var->name ] = $variables[ $use->var->name ];
			}
		}

		return $local_variables;
	}

	/**
	 * Mark every variable assigned by an assignment or foreach target as tainted.
	 *
	 * @param Node                        $target    Assigned target node.
	 * @param 'raw'|'call'                $taint     Kind of taint to record.
	 * @param array<string, 'raw'|'call'> $variables Tainted variables in the current scope.
	 */
	private function taint_target( Node $target, string $taint, array &$variables ): void {
		if ( $target instanceof Variable && is_string( $target->name ) ) {
			$existing                   = $variables[ $target->name ] ?? null;
			$variables[ $target->name ] = $this->merge_taint( $existing, $taint ) ?? $taint;
			return;
		}

		if ( $target instanceof ArrayDimFetch || $target instanceof PropertyFetch ) {
			$this->taint_target( $target->var, $taint, $variables );
			return;
		}

		if ( $target instanceof Array_ || $target instanceof List_ ) {
			foreach ( $target->items as $item ) {
				if ( null !== $item ) {
					$this->taint_target( $item->value, $taint, $variables );
				}
			}
		}
	}

	/**
	 * Combine two taint kinds, keeping raw() taint ahead of function-call taint.
	 *
	 * @param 'raw'|'call'|null $first  First taint kind.
	 * @param 'raw'|'call'|null $second Second taint kind.
	 * @return 'raw'|'call'|null Combined taint kind.
	 */
	private function merge_taint( ?string $first, ?string $second ): ?string {
		if ( self::TAINT_RAW === $first || self::TAINT_RAW === $second ) {
			return self::TAINT_RAW;
		}

		return $first ?? $second;
	}

	/**
	 * Look for unescaped raw reads or non-escaping function calls outside the
	 * argument subtree of an escaping function.
	 *
	 * @param Node                        $node      Expression or descendant.
	 * @param array<string, 'raw'|'call'> $variables Tainted variables in the current scope.
	 * @return 'raw'|'call'|null Kind of unescaped taint found here, or null.
	 */
	private function find_unescaped_taint( Node $node, array $variables ): ?string {
		if ( $node instanceof FunctionLike || $node instanceof ClassLike ) {
			return null;
		}

		if ( $node instanceof FuncCall ) {
			if ( $node->name instanceof Name
				&& in_array( strtolower( ltrim( $node->name->toString(), '\\' ) ), $this->escaping_functions, true ) ) {
				return null;
			}

			foreach ( $this->children( $node ) as $child ) {
				if ( self::TAINT_RAW === $this->find_unescaped_taint( $child, $variables ) ) {
					return self::TAINT_RAW;
				}
			}

			return self::TAINT_CALL;
		}

		if ( $this->is_raw_call( $node ) ) {
			return self::TAINT_RAW;
		}

		// Presenter methods and render_partial() on $this are escaped or render
		// their own template through TemplateScope, so arguments passed into
		// them (such as context for render_partial()) are not printed raw here.
		if ( $node instanceof MethodCall && $node->var instanceof Variable && $node->var->name === 'this' ) {
			return null;
		}

		if ( $node instanceof Variable && is_string( $node->name ) && isset( $variables[ $node->name ] ) ) {
			return $variables[ $node->name ];
		}

		// A full ternary's condition selects a branch without being printed;
		// only the chosen value branches contribute to output. An Elvis ternary
		// ($a ?: $b) can print $a directly, so it falls through to all children.
		if ( $node instanceof Ternary && null !== $node->if ) {
			return $this->merge_taint(
				$this->find_unescaped_taint( $node->if, $variables ),
				$this->find_unescaped_taint( $node->else, $variables )
			);
		}

		$found = null;
		foreach ( $this->children( $node ) as $child ) {
			$found = $this->merge_taint( $found, $this->find_unescaped_taint( $child, $variables ) );
			if ( self::TAINT_RAW === $found ) {
				return self::TAINT_RAW;
			}
		}

		return $found;
	}

	/**
	 * @param Node $node Possible raw() call.
	 * @return bool Whether this is a direct call to $this->raw().
	 */
	private function is_raw_call( Node $node ): bool {
		return $node instanceof MethodCall && $node->var instanceof Variable && $node->var->name === 'this'
			&& $node->name instanceof Identifier && strtolower( $node->name->toString() ) === 'raw';
	}

	/**
	 * @param Node $node Parent node.
	 * @return list<Node> Child nodes in source order.
	 */
	private function children( Node $node ): array {
		$children = [];
		foreach ( $node->getSubNodeNames() as $name ) {
			$value = $node->$name;
			foreach ( is_array( $value ) ? $value : [ $value ] as $child ) {
				if ( $child instanceof Node ) {
					$children[] = $child;
				}
			}
		}

		return $children;
	}

	/**
	 * @param string       $template Template file name.
	 * @param int          $line     Line of the output expression.
	 * @param 'raw'|'call' $taint    Kind of unescaped value printed.
	 * @return IdentifierRuleError Error to report.
	 */
	private function build_error( string $template, int $line, string $taint ): IdentifierRuleError {
		$message = self::TAINT_RAW === $taint
			? 'Template %1$s, line %2$d, prints an unescaped raw() value. Wrap it in a context-appropriate'
				. ' esc_*(), wp_kses*(), absint() or intval() function listed in'
				. ' parameters.architecture.rawIsEscaped.escapingFunctions.'
			: 'Template %1$s, line %2$d, prints an unescaped value from a function call. Wrap it in a'
				. ' context-appropriate esc_*(), wp_kses*(), absint() or intval() function listed in'
				. ' parameters.architecture.rawIsEscaped.escapingFunctions.';

		return RuleErrorBuilder::message( sprintf( $message, $template, $line ) )
			->line( $line )
			->identifier( RuleManifest::RAW_IS_ESCAPED )
			->tip( RuleManifest::get_explanation( RuleManifest::RAW_IS_ESCAPED ) )
			->build();
	}
}
