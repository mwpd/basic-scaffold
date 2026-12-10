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

namespace MWPD\BasicScaffold\Tests\Architecture;

use PhpParser\Error as PhpParserError;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Checks of the repository's structure that look at files, not code.
 *
 * Each check returns one message per problem it finds, in the same three
 * parts as every architecture failure: what is wrong and where, what to do
 * instead, and why.
 *
 * @phpstan-type SymbolEntry array{
 *     fqcn: string,
 *     parents: list<string>,
 *     methods: list<string>,
 *     constants: list<string>
 * }
 * @phpstan-type SymbolIndex array{
 *     by_fqcn: array<string, SymbolEntry>,
 *     by_short: array<string, list<string>>
 * }
 */
final class RepositoryChecks {

	/**
	 * Layout of the repository to check.
	 */
	private RepositoryLayout $layout;

	/**
	 * Instantiate a RepositoryChecks object.
	 *
	 * @param RepositoryLayout $layout Layout of the repository to check.
	 */
	public function __construct( RepositoryLayout $layout ) {
		$this->layout = $layout;
	}

	/**
	 * Inline code citations use semantic file paths and plugin symbols that
	 * exist in the repository rather than volatile line numbers.
	 *
	 * @return array<string> Problems found.
	 */
	public function check_citations_resolve(): array {
		$problems     = [];
		$symbol_index = $this->build_symbol_index();
		foreach ( $this->layout->get_documentation_files() as $document ) {
			// Fences can be indented by up to three spaces and closed by a
			// longer delimiter of the same kind. An unclosed fence runs to EOF.
			$markdown = (string) preg_replace(
				'/^ {0,3}(`{3,})[^`\n]*\n.*?(?:^ {0,3}\1`*[ \t\r]*$|\z)'
				. '|^ {0,3}(~{3,})[^\n]*\n.*?(?:^ {0,3}\2~*[ \t\r]*$|\z)/ms',
				'',
				(string) file_get_contents( $document )
			);
			// Matching delimiter lengths allow double-backtick spans and avoid
			// treating escaped backticks or fenced examples as citations.
			preg_match_all( '/(?<![\\\\`])(`+)(?!`)(.*?)(?<!`)\1(?!`)/s', $markdown, $spans );
			foreach ( $spans[2] as $span ) {
				// Reject volatile file:line / file:start-end citations in docs.
				preg_match_all(
					'~(?<![\w./:\\\\-])((?:[\w.-]+/)*[\w.-]+\.'
					. '(?:php|md|txt|json|lock|neon|ya?ml|xml|dist|ini|sh|js|ts|css|html|svg))'
					. ':([0-9]+)(?:-([0-9]+))?(?![\w:-])~',
					$span,
					$line_citations,
					PREG_SET_ORDER
				);
				foreach ( $line_citations as $citation ) {
					if ( in_array( '..', explode( '/', $citation[1] ), true ) ) {
						continue;
					}
					$problems[] = $this->problem(
						RuleManifest::CITATIONS_RESOLVE,
						sprintf(
							'%s cites %s with line numbers. Replace line numbers with a semantic reference'
							. ' (file path and ClassName::method() or ClassName::CONSTANT), so edits do not'
							. ' cause citation churn.',
							$this->layout->relative( $document ),
							$citation[0]
						)
					);
				}

				// Reject standalone shorthand :line / :start-end citations in docs.
				preg_match_all(
					'~(?:^|[\s,(])(:[0-9]+(?:-[0-9]+)?)(?=$|[\s,.)])~',
					$span,
					$shorthand_citations,
					PREG_SET_ORDER
				);
				foreach ( $shorthand_citations as $shorthand ) {
					$problems[] = $this->problem(
						RuleManifest::CITATIONS_RESOLVE,
						sprintf(
							'%s cites %s with line numbers. Replace line numbers with a semantic reference'
							. ' (file path and ClassName::method() or ClassName::CONSTANT), so edits do not'
							. ' cause citation churn.',
							$this->layout->relative( $document ),
							$shorthand[1]
						)
					);
				}

				// Verify repo-rooted file paths cited without line numbers exist.
				preg_match_all(
					'~(?<![\w./:\\\\<*-])((?:src|tests|views|assets|scripts|docs|\.github|\.agents)/'
					. '[\w./-]+\.(?:php|md|txt|json|lock|neon|ya?ml|xml|dist|ini|sh|js|ts|css|html|svg))'
					. '(?![\w.:-])~',
					$span,
					$file_citations,
					PREG_SET_ORDER
				);
				foreach ( $file_citations as $file_citation ) {
					if ( in_array( '..', explode( '/', $file_citation[1] ), true ) ) {
						continue;
					}
					if ( ! is_file( $this->layout->absolute( $file_citation[1] ) ) ) {
						$problems[] = $this->problem(
							RuleManifest::CITATIONS_RESOLVE,
							sprintf(
								'%s cites %s, but the file does not exist. Correct the path to cite an'
								. ' existing file in the repository.',
								$this->layout->relative( $document ),
								$file_citation[1]
							)
						);
					}
				}

				preg_match_all(
					'~(?<![\w\\\\])(\\\\?[A-Z][A-Za-z0-9_\\\\]*)::'
					. '(?:([A-Za-z_][A-Za-z0-9_]*)\s*\(|([A-Z][A-Z0-9_]+)(?![A-Za-z0-9_(]))~',
					$span,
					$symbols,
					PREG_SET_ORDER
				);
				foreach ( $symbols as $symbol ) {
					$class_ref    = ltrim( $symbol[1], '\\' );
					$method_match = $symbol[2] ?? '';
					$is_method    = '' !== $method_match;
					$member       = $is_method ? $method_match : ( $symbol[3] ?? '' );
					$problem      = $this->symbol_problem( $class_ref, $member, $is_method, $symbol_index );
					if ( '' !== $problem ) {
						$problems[] = $this->problem(
							RuleManifest::CITATIONS_RESOLVE,
							sprintf(
								'%s cites %s::%s%s, but %s Update the symbol name in the documentation or'
								. ' restore the missing member.',
								$this->layout->relative( $document ),
								$class_ref,
								$member,
								$is_method ? '()' : '',
								$problem
							)
						);
					}
				}
			}
		}

		return $problems;
	}

	/**
	 * Fenced PHP code examples in documentation parse cleanly and satisfy
	 * required capability contracts such as Delayed.
	 *
	 * @return array<string> Problems found.
	 */
	public function check_doc_examples(): array {
		$problems = [];
		$parser   = ( new ParserFactory() )->createForNewestSupportedVersion();
		$finder   = new NodeFinder();

		foreach ( $this->layout->get_documentation_files() as $document ) {
			$contents = (string) file_get_contents( $document );
			$relative = $this->layout->relative( $document );

			preg_match_all(
				'/^ {0,3}(`{3,}|~{3,})[ \t]*php\b[^\n]*\n(.*?)^ {0,3}\1[ \t\r]*$/ms',
				$contents,
				$matches,
				PREG_OFFSET_CAPTURE
			);

			foreach ( $matches[2] as $match ) {
				$code        = $match[0];
				$line        = substr_count( substr( $contents, 0, $match[1] ), "\n" ) + 1;
				$parse_error = '';
				$nodes       = $this->parse_doc_php_snippet( $code, $parser, $parse_error );

				if ( null === $nodes ) {
					$problems[] = $this->problem(
						RuleManifest::DOC_EXAMPLES_VALID,
						sprintf(
							'%s:%d has a fenced php example that is not valid PHP (%s).'
							. ' Fix the syntax so readers can copy the example without errors.',
							$relative,
							$line,
							$parse_error
						)
					);
					continue;
				}

				foreach ( $finder->findInstanceOf( $nodes, Class_::class ) as $class ) {
					assert( $class instanceof Class_ );
					if ( null === $class->name || '_DocExample_' === $class->name->toString()
						|| $class->isAbstract() ) {
						continue;
					}

					$problems = array_merge(
						$problems,
						$this->check_doc_example_class( $class, $relative, $line )
					);
				}
			}
		}

		return $problems;
	}

	/**
	 * Describe why a documented Class::member reference is invalid, if at all.
	 *
	 * References to classes not declared under the repository's PSR-4 roots
	 * (such as WordPress or illustrative example classes) are ignored.
	 *
	 * @param string      $class_ref    Referenced short or qualified class name.
	 * @param string      $member       Referenced method or constant name.
	 * @param bool        $is_method    Whether the reference is a method call.
	 * @param SymbolIndex $symbol_index Indexed repository declarations.
	 * @return string Problem, or an empty string when valid or external.
	 */
	private function symbol_problem(
		string $class_ref,
		string $member,
		bool $is_method,
		array $symbol_index
	): string {
		$targets = $this->resolve_symbol_targets( $class_ref, $symbol_index );
		if ( [] === $targets ) {
			return '';
		}

		foreach ( $targets as $fqcn ) {
			if ( $this->class_has_symbol( $fqcn, $member, $is_method, $symbol_index, [] ) ) {
				return '';
			}
		}

		$kind = $is_method ? 'method ' . $member . '()' : 'constant ' . $member;

		return sprintf( '%s does not exist on %s.', $kind, implode( ' or ', $targets ) );
	}

	/**
	 * Resolve a documented class reference to matching repository FQCNs.
	 *
	 * @param string      $class_ref    Short or qualified class name.
	 * @param SymbolIndex $symbol_index Indexed repository declarations.
	 * @return list<string> Matching FQCNs, or empty if not declared in the repository.
	 */
	private function resolve_symbol_targets( string $class_ref, array $symbol_index ): array {
		$lower = strtolower( $class_ref );
		if ( false !== strpos( $class_ref, '\\' ) ) {
			if ( isset( $symbol_index['by_fqcn'][ $lower ] ) ) {
				return [ $symbol_index['by_fqcn'][ $lower ]['fqcn'] ];
			}

			return [];
		}

		return $symbol_index['by_short'][ $lower ] ?? [];
	}

	/**
	 * Check whether a repository class/interface/trait declares or inherits a symbol.
	 *
	 * @param string        $fqcn         Fully qualified class name.
	 * @param string        $member       Method or constant name.
	 * @param bool          $is_method    Whether to check methods (true) or constants (false).
	 * @param SymbolIndex   $symbol_index Indexed repository declarations.
	 * @param array<string> $visited      Lowercased FQCNs already visited.
	 * @return bool Whether the member exists.
	 */
	private function class_has_symbol(
		string $fqcn,
		string $member,
		bool $is_method,
		array $symbol_index,
		array $visited
	): bool {
		$key = strtolower( $fqcn );
		if ( in_array( $key, $visited, true ) ) {
			return false;
		}
		$visited[] = $key;

		$entry = $symbol_index['by_fqcn'][ $key ] ?? null;
		if ( null === $entry ) {
			if ( class_exists( $fqcn ) || interface_exists( $fqcn ) || trait_exists( $fqcn ) ) {
				$reflection = new ReflectionClass( $fqcn );

				return $is_method ? $reflection->hasMethod( $member ) : $reflection->hasConstant( $member );
			}

			return false;
		}

		if ( $is_method ) {
			if ( in_array( strtolower( $member ), $entry['methods'], true ) ) {
				return true;
			}
		} elseif ( in_array( $member, $entry['constants'], true ) ) {
			return true;
		}

		foreach ( $entry['parents'] as $parent ) {
			if ( $this->class_has_symbol( $parent, $member, $is_method, $symbol_index, $visited ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Index classes, interfaces and traits declared under the PSR-4 roots.
	 *
	 * Parses files with php-parser instead of autoloading them so the check
	 * works identically on temporary test repositories.
	 *
	 * @return SymbolIndex Indexed declarations.
	 */
	private function build_symbol_index(): array {
		$parser   = ( new ParserFactory() )->createForNewestSupportedVersion();
		$finder   = new NodeFinder();
		$by_fqcn  = [];
		$by_short = [];

		foreach ( $this->layout->get_class_root_files() as $path ) {
			if ( $this->layout->is_view_template( $path ) || $this->layout->is_rule_fixture( $path ) ) {
				continue;
			}

			try {
				$parsed = $parser->parse( (string) file_get_contents( $path ) );
			} catch ( PhpParserError $error ) {
				continue;
			}

			if ( null === $parsed ) {
				continue;
			}

			$traverser = new NodeTraverser();
			$traverser->addVisitor( new NameResolver() );
			$nodes = $traverser->traverse( $parsed );

			foreach ( $finder->findInstanceOf( $nodes, ClassLike::class ) as $declaration ) {
				assert( $declaration instanceof ClassLike );
				if ( null === $declaration->name ) {
					continue;
				}

				// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- AST property.
				$namespaced_name = $declaration->namespacedName;
				$fqcn            = null !== $namespaced_name
					? $namespaced_name->toString()
					: $declaration->name->toString();
				$short           = $declaration->name->toString();
				$parents         = [];

				if ( $declaration instanceof Class_ ) {
					if ( null !== $declaration->extends ) {
						$parents[] = $declaration->extends->toString();
					}
					foreach ( $declaration->implements as $interface ) {
						$parents[] = $interface->toString();
					}
				} elseif ( $declaration instanceof Interface_ ) {
					foreach ( $declaration->extends as $interface ) {
						$parents[] = $interface->toString();
					}
				}

				foreach ( $declaration->getTraitUses() as $trait_use ) {
					foreach ( $trait_use->traits as $trait ) {
						$parents[] = $trait->toString();
					}
				}

				$methods = [];
				foreach ( $declaration->getMethods() as $method ) {
					$methods[] = strtolower( $method->name->toString() );
				}

				$constants = [];
				foreach ( $declaration->getConstants() as $class_const ) {
					foreach ( $class_const->consts as $const ) {
						$constants[] = $const->name->toString();
					}
				}

				$by_fqcn[ strtolower( $fqcn ) ]     = [
					'fqcn'      => $fqcn,
					'parents'   => $parents,
					'methods'   => $methods,
					'constants' => $constants,
				];
				$by_short[ strtolower( $short ) ][] = $fqcn;
			}
		}

		return [
			'by_fqcn'  => $by_fqcn,
			'by_short' => $by_short,
		];
	}

	/**
	 * Parse a fenced PHP example, supporting scripts, class-member snippets
	 * and array-entry snippets as well as teaching ellipsis placeholders.
	 *
	 * @param string $code        Raw snippet inside the fence.
	 * @param Parser $parser      PHP-Parser instance.
	 * @param string $parse_error Receives the parser error if parsing fails.
	 * @return array<\PhpParser\Node\Stmt>|null Parsed AST statements, or null on syntax error.
	 */
	private function parse_doc_php_snippet( string $code, Parser $parser, string &$parse_error ): ?array {
		$parse_error = '';
		$normalized  = str_replace(
			[ '/* … */', '// …' ],
			[ '/* ... */', '// ...' ],
			$code
		);
		$normalized  = str_replace( '…', '/* ... */', $normalized );
		$trimmed     = ltrim( $normalized );
		$has_tag     = 0 === strpos( $trimmed, '<?php' ) || 0 === strpos( $trimmed, '<?=' );

		$candidates = $has_tag
			? [ $normalized ]
			: [
				"<?php\n" . $normalized,
				"<?php\nclass _DocExample_ {\n" . $normalized . "\n}\n",
				"<?php\nreturn [\n" . $normalized . "\n];\n",
			];

		foreach ( $candidates as $index => $candidate ) {
			try {
				$nodes = $parser->parse( $candidate );
				if ( null !== $nodes ) {
					return $nodes;
				}
			} catch ( PhpParserError $error ) {
				if ( 0 === $index ) {
					$parse_error = $error->getMessage();
				}
			}
		}

		return null;
	}

	/**
	 * Validate capability contracts on a concrete class declared in a doc example.
	 *
	 * @param Class_ $declaration Parsed class declaration.
	 * @param string $relative    Repository-relative path of the Markdown file.
	 * @param int    $line        Starting line of the fenced block.
	 * @return array<string> Problems found.
	 */
	private function check_doc_example_class( Class_ $declaration, string $relative, int $line ): array {
		$problems   = [];
		$implements = array_map(
			static fn( Name $implemented_interface ): string => $implemented_interface->getLast(),
			$declaration->implements
		);

		if ( ! in_array( 'Delayed', $implements, true ) ) {
			return [];
		}

		$class_name = null !== $declaration->name ? $declaration->name->toString() : 'anonymous';
		$methods    = array_map(
			static fn( $method ): string => strtolower( $method->name->toString() ),
			$declaration->getMethods()
		);
		$traits     = [];
		foreach ( $declaration->getTraitUses() as $trait_use ) {
			foreach ( $trait_use->traits as $trait ) {
				$traits[] = $trait->getLast();
			}
		}

		if ( ! in_array( 'get_registration_action', $methods, true ) ) {
			$problems[] = $this->problem(
				RuleManifest::DOC_EXAMPLES_VALID,
				sprintf(
					'%s:%d declares %s implementing Delayed without get_registration_action().'
					. ' Declare get_registration_action() so the example satisfies Delayed.',
					$relative,
					$line,
					$class_name
				)
			);
		}

		if ( ! in_array( 'get_registration_priority', $methods, true )
			&& ! in_array( 'DefaultRegistrationPriority', $traits, true ) ) {
			$problems[] = $this->problem(
				RuleManifest::DOC_EXAMPLES_VALID,
				sprintf(
					'%s:%d declares %s implementing Delayed without get_registration_priority() or'
					. ' DefaultRegistrationPriority. Add use DefaultRegistrationPriority; or declare'
					. ' get_registration_priority() so the example satisfies Delayed.',
					$relative,
					$line,
					$class_name
				)
			);
		}

		return $problems;
	}

	/**
	 * The main file and every class file declare strict types, and view
	 * templates declare nothing.
	 *
	 * @return array<string> Problems found.
	 */
	public function check_strict_types(): array {
		$problems = [];
		$files    = array_merge( [ $this->layout->get_bootstrap() ], $this->layout->get_class_root_files() );

		foreach ( $files as $path ) {
			if ( $this->layout->is_view_template( $path ) || ! is_readable( $path ) ) {
				continue;
			}

			$file = PhpFile::from_path( $path );
			if ( ( $path === $this->layout->get_bootstrap() || $file->get_declarations() !== [] )
				&& ! $file->declares_strict_types() ) {
				$problems[] = $this->problem(
					RuleManifest::STRICT_TYPES,
					sprintf(
						'%s does not declare strict types. Add declare( strict_types=1 ); right after the file'
						. ' header, so scalar types are enforced instead of silently converted.',
						$this->layout->relative( $path )
					)
				);
			}
		}

		foreach ( $this->layout->get_view_template_files() as $path ) {
			if ( PhpFile::from_path( $path )->declares_anything() ) {
				$problems[] = $this->problem(
					RuleManifest::STRICT_TYPES,
					sprintf(
						'%s is a view template but declares a class, interface, trait or function. Keep'
						. ' templates to markup and output; move the declaration to its own class file.',
						$this->layout->relative( $path )
					)
				);
			}
		}

		return $problems;
	}

	/**
	 * Every class file declares exactly one class, interface or trait, named
	 * after its path.
	 *
	 * @return array<string> Problems found.
	 */
	public function check_declarations_follow_psr4(): array {
		$problems = [];

		foreach ( $this->layout->get_psr4_roots() as [ $prefix, $directory ] ) {
			foreach ( $this->layout->get_class_root_files() as $path ) {
				if ( strpos( $path, $directory . '/' ) !== 0
					|| $this->layout->is_view_template( $path )
					|| $this->layout->is_rule_fixture( $path )
					|| $this->is_in_nested_root( $path, $directory ) ) {
					continue;
				}

				$expected     = $prefix . str_replace( '/', '\\', substr( $path, strlen( $directory ) + 1, -4 ) );
				$declarations = PhpFile::from_path( $path )->get_declarations();
				$relative     = $this->layout->relative( $path );

				if ( count( $declarations ) !== 1 ) {
					$problems[] = $this->problem(
						RuleManifest::DECLARATIONS_FOLLOW_PSR4,
						sprintf(
							'%1$s declares %2$d classes, interfaces or traits instead of one. Give %3$s a file of'
							. ' its own, so both Composer and the bundled autoloader can find it.',
							$relative,
							count( $declarations ),
							$expected
						)
					);
					continue;
				}

				// Autoloaders map names to paths, and paths are case-sensitive on
				// most servers, so the names have to match exactly.
				if ( $declarations[0]['name'] !== $expected ) {
					$problems[] = $this->problem(
						RuleManifest::DECLARATIONS_FOLLOW_PSR4,
						sprintf(
							'%1$s declares %2$s, but its path makes the autoloaders look for %3$s. Rename the'
							. ' class or move the file, so both Composer and the bundled autoloader find it.',
							$relative,
							$declarations[0]['name'],
							$expected
						)
					);
				}
			}
		}

		return $problems;
	}

	/**
	 * Including a production file only declares things.
	 *
	 * @return array<string> Problems found.
	 */
	public function check_no_side_effects_on_include(): array {
		$problems = [];

		foreach ( $this->layout->get_production_files() as $path ) {
			foreach ( PhpFile::from_path( $path )->get_side_effects() as $side_effect ) {
				$problems[] = $this->problem(
					RuleManifest::NO_SIDE_EFFECTS_ON_INCLUDE,
					sprintf(
						'%1$s:%2$d runs code when the file is included (%3$s). Only the main plugin file has'
						. ' side effects; move this into a method of a service, called from register(), or'
						. ' into the main plugin file.',
						$this->layout->relative( $path ),
						$side_effect['line'],
						$side_effect['code']
					)
				);
			}
		}

		return $problems;
	}

	/**
	 * composer.json requires nothing at runtime but PHP.
	 *
	 * Whether production code uses a development package is checked with
	 * composer-dependency-analyser, see RuntimeDependenciesTest.
	 *
	 * @return array<string> Problems found.
	 */
	public function check_runtime_requirements(): array {
		$problems = [];

		foreach ( $this->layout->get_runtime_requirements() as $package ) {
			if ( $package === 'php' ) {
				continue;
			}

			$problems[] = $this->problem(
				RuleManifest::NO_RUNTIME_DEPENDENCIES,
				sprintf(
					'composer.json requires %s at runtime. The plugin runs on PHP and WordPress alone; move the'
					. ' package to require-dev if only development needs it, or bundle the code the plugin'
					. ' needs into src/.',
					$package
				)
			);
		}

		return $problems;
	}

	/**
	 * PHPUnit discovers every test.
	 *
	 * @return array<string> Problems found.
	 */
	public function check_tests_are_discovered(): array {
		$problems = [];
		$suites   = $this->layout->get_suite_directories();

		foreach ( $this->layout->get_test_files() as $path ) {
			if ( $this->layout->is_view_template( $path ) || $this->layout->is_rule_fixture( $path ) ) {
				continue;
			}

			$relative = $this->layout->relative( $path );

			if ( substr( $path, -8 ) === 'Test.php' && ! $this->is_discovered( $path, $suites ) ) {
				$problems[] = $this->problem(
					RuleManifest::TESTS_ARE_DISCOVERED,
					sprintf(
						'%1$s looks like a test, but no PHPUnit suite in phpunit.xml.dist includes it, so it never'
						. ' runs. Move it into one of the suite directories (%2$s), and out of their excluded'
						. ' paths.',
						$relative,
						$this->describe_suites( $suites )
					)
				);
				continue;
			}

			foreach ( PhpFile::from_path( $path )->get_declarations() as $declaration ) {
				if ( $this->is_discovered( $path, $suites )
					|| ! $this->is_concrete_test_case( $declaration['name'], $path ) ) {
					continue;
				}

				$problems[] = $this->problem(
					RuleManifest::TESTS_ARE_DISCOVERED,
					sprintf(
						'%1$s is a test case, but PHPUnit never runs it from %2$s. Name the file after the class'
						. ' with a Test.php suffix, inside one of the suite directories (%3$s).',
						$declaration['name'],
						$relative,
						$this->describe_suites( $suites )
					)
				);
			}
		}

		return $problems;
	}

	/**
	 * Every feature class and production template is named by a sample test.
	 *
	 * References prove the test exists, not how thoroughly it exercises the sample.
	 *
	 * @return array<string> Problems found.
	 */
	public function check_samples_are_tested(): array {
		$problems   = [];
		$references = [];
		$sources    = [];
		foreach ( $this->layout->get_suite_files( [ 'unit', 'integration' ] ) as $path ) {
			if ( $this->layout->is_view_template( $path ) || $this->layout->is_rule_fixture( $path ) ) {
				continue;
			}
			$source     = (string) file_get_contents( $path );
			$sources[]  = $source;
			$references = array_merge( $references, $this->get_class_references( $source ) );
		}

		$subsystems = $this->layout->get_subsystem_declarations();
		foreach ( $this->layout->get_production_files() as $path ) {
			foreach ( PhpFile::from_path( $path )->get_concrete_classes() as $class ) {
				if ( ! in_array( $class['name'], $subsystems, true )
					|| in_array( strtolower( $class['name'] ), $references, true ) ) {
					continue;
				}
				$problems[] = $this->problem(
					RuleManifest::SAMPLES_ARE_TESTED,
					sprintf(
						'Class %1$s in %2$s has no unit or integration test. Add a test in the unit or'
						. ' integration suite that references it with ::class or @covers.',
						$class['name'],
						$this->layout->relative( $path )
					)
				);
			}
		}

		foreach ( $this->layout->get_production_view_files() as $path ) {
			$relative = $this->layout->relative( $path );
			$view     = substr( $relative, 0, -4 );
			// Match the whole view path, so notice-extra cannot stand in for notice.
			$pattern = '~(?<![\w./-])' . preg_quote( $view, '~' ) . '(?:\.php)?(?![\w./-])~';
			if ( preg_match( $pattern, implode( "\n", $sources ) ) === 1 ) {
				continue;
			}
			$problems[] = $this->problem(
				RuleManifest::SAMPLES_ARE_TESTED,
				sprintf(
					'View %1$s has no unit or integration test. Add a test in the unit or integration'
					. ' suite that names %2$s and exercises its output.',
					$relative,
					$view
				)
			);
		}

		return $problems;
	}

	/**
	 * Resolve class constants using PHP's namespace and import rules; only
	 * actual docblocks count as coverage annotations, not comments or strings.
	 *
	 * @param string $source Source of a discovered test file.
	 * @return array<string> Referenced fully qualified class names, lowercased.
	 */
	private function get_class_references( string $source ): array {
		$parser    = ( new ParserFactory() )->createForNewestSupportedVersion();
		$traverser = new NodeTraverser();
		$traverser->addVisitor( new NameResolver() );
		$nodes      = $traverser->traverse( $parser->parse( $source ) ?? [] );
		$references = [];
		foreach ( ( new NodeFinder() )->findInstanceOf( $nodes, ClassConstFetch::class ) as $node ) {
			assert( $node instanceof ClassConstFetch );
			if ( $node->class instanceof Name && $node->name instanceof Identifier
				&& strtolower( $node->name->toString() ) === 'class' ) {
				$references[] = strtolower( $node->class->toString() );
			}
		}
		foreach ( token_get_all( $source ) as $token ) {
			if ( ! is_array( $token ) || $token[0] !== T_DOC_COMMENT ) {
				continue;
			}
			// PHPUnit @covers names are fully qualified, optionally followed by ::method.
			preg_match_all( '/@covers\s+(\\\\?[a-zA-Z_][a-zA-Z0-9_\\\\]*)/', $token[1], $matches );
			foreach ( $matches[1] as $name ) {
				$references[] = strtolower( ltrim( $name, '\\' ) );
			}
		}

		return $references;
	}

	/**
	 * Check whether a file belongs to a PSR-4 root nested inside another one.
	 *
	 * @param string $path      Absolute path of the file.
	 * @param string $directory Absolute directory of the root being checked.
	 * @return bool Whether a more specific root owns the file.
	 */
	private function is_in_nested_root( string $path, string $directory ): bool {
		foreach ( $this->layout->get_psr4_roots() as [ , $other ] ) {
			if ( $other !== $directory
				&& strpos( $other, $directory . '/' ) === 0
				&& strpos( $path, $other . '/' ) === 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check whether PHPUnit discovers a file.
	 *
	 * @param string                                                                $path   Absolute path.
	 * @param array<int, array{directory: string, suffix: string, excluded: array<string>}> $suites Suite directories.
	 * @return bool Whether a suite includes the file.
	 */
	private function is_discovered( string $path, array $suites ): bool {
		foreach ( $suites as $suite ) {
			if ( strpos( $path, $suite['directory'] . '/' ) !== 0
				|| substr( $path, -strlen( $suite['suffix'] ) ) !== $suite['suffix'] ) {
				continue;
			}

			foreach ( $suite['excluded'] as $excluded ) {
				if ( $path === $excluded || strpos( $path, $excluded . '/' ) === 0 ) {
					continue 2;
				}
			}

			return true;
		}

		return false;
	}

	/**
	 * Check whether a class is a test case PHPUnit would run.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @param string $path       File that declares it.
	 * @return bool Whether it is a concrete PHPUnit test case.
	 */
	private function is_concrete_test_case( string $class_name, string $path ): bool {
		if ( ! class_exists( $class_name ) ) {
			/**
			 * Files outside the autoloaded roots, such as those of a repository
			 * under test, are only declarations, so loading them is safe.
			 *
			 * @psalm-suppress UnresolvableInclude The path is only known at runtime.
			 */
			require_once $path;
		}

		if ( ! class_exists( $class_name ) ) {
			return false;
		}

		$reflection = new ReflectionClass( $class_name );

		return ! $reflection->isAbstract() && $reflection->isSubclassOf( TestCase::class );
	}

	/**
	 * Describe the suite directories for a message.
	 *
	 * @param array<int, array{directory: string, suffix: string, excluded: array<string>}> $suites Suite directories.
	 * @return string Suite directories, relative to the root.
	 */
	private function describe_suites( array $suites ): string {
		$directories = array_map(
			fn( array $suite ): string => $this->layout->relative( $suite['directory'] ),
			$suites
		);

		return implode( ', ', array_unique( $directories ) );
	}

	/**
	 * Complete a problem with the explanation of the rule it breaks.
	 *
	 * @param string $identifier Identifier of the rule.
	 * @param string $problem    What is wrong, where, and what to do instead.
	 * @return string Complete message.
	 */
	private function problem( string $identifier, string $problem ): string {
		return sprintf( '[%1$s] %2$s %3$s.', $identifier, $problem, RuleManifest::get_explanation( $identifier ) );
	}
}
