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

use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * The repository's structure follows the rules that look at files.
 *
 * Each rule is checked twice: on this plugin, where it has to pass, and on a
 * temporary repository that breaks it, to prove that the check notices.
 */
final class RepositoryStructureTest extends TestCase {

	private const SIDE_EFFECT_FIX = 'move this into a method of a service, called from register()';

	/**
	 * Temporary repository of the current test, if any.
	 */
	private ?TemporaryRepository $repository = null;

	protected function tear_down() {
		if ( $this->repository !== null ) {
			$this->repository->delete();
			$this->repository = null;
		}

		parent::tear_down();
	}

	public function test_the_plugin_declares_strict_types(): void {
		$this->assertNoProblems( $this->plugin_checks()->check_strict_types() );
	}

	public function test_the_documentation_citations_resolve(): void {
		$this->assertNoProblems( $this->plugin_checks()->check_citations_resolve() );
	}

	public function test_the_documentation_php_examples_are_valid(): void {
		$this->assertNoProblems( $this->plugin_checks()->check_doc_examples() );
	}

	public function test_it_reports_unknown_plugin_symbols_in_documentation(): void {
		$namespace = $this->repository()->get_namespace();
		$problems  = $this->repository()
			->write(
				'src/PriorityTrait.php',
				$this->php(
					'declare( strict_types=1 );',
					'',
					'namespace NAMESPACE;',
					'',
					'trait PriorityTrait {',
					'	public static function get_priority(): int { return 10; }',
					'}'
				)
			)
			->write(
				'src/BaseService.php',
				$this->php(
					'declare( strict_types=1 );',
					'',
					'namespace NAMESPACE;',
					'',
					'abstract class BaseService {',
					"	public const HOOK_PREFIX = 'acme.';",
					'	public function register(): void {}',
					'}'
				)
			)
			->write(
				'src/SampleService.php',
				$this->php(
					'declare( strict_types=1 );',
					'',
					'namespace NAMESPACE;',
					'',
					'final class SampleService extends BaseService {',
					'	use PriorityTrait;',
					'	public function handle(): void {}',
					'}'
				)
			)
			->write(
				'docs/symbols.md',
				implode(
					"\n",
					[
						'Valid: `SampleService::handle()`, `SampleService::register()`,',
						'`SampleService::get_priority()`, `SampleService::HOOK_PREFIX`, `SampleService::class`.',
						'External ignored: `Services::get()`, `WP_Dependencies::add()`, `Unknown::CONST_NAME`.',
						'Broken: `SampleService::missing_method()` and `SampleService::MISSING_CONST`.',
					]
				)
			)
			->checks()
			->check_citations_resolve();

		$this->assertProblems(
			[
				[
					'[architecture.citationsResolve] docs/symbols.md cites SampleService::missing_method(),'
						. " but method missing_method() does not exist on {$namespace}\\SampleService.",
					'Update the symbol name in the documentation or restore the missing member.',
				],
				[
					'[architecture.citationsResolve] docs/symbols.md cites SampleService::MISSING_CONST,'
						. " but constant MISSING_CONST does not exist on {$namespace}\\SampleService.",
					'Update the symbol name in the documentation or restore the missing member.',
				],
			],
			$problems
		);
	}

	public function test_it_reports_invalid_php_examples_in_documentation(): void {
		$rule     = '[' . RuleManifest::DOC_EXAMPLES_VALID . ']';
		$problems = $this->repository()
			->write(
				'docs/examples.md',
				implode(
					"\n",
					[
						'```php',
						'final class ValidTraitService implements Service, Delayed {',
						'	use DefaultRegistrationPriority;',
						"	public static function get_registration_action(): string { return 'init'; }",
						'}',
						'```',
						'',
						'```php',
						'final class ValidPriorityService implements Service, Delayed {',
						"	public static function get_registration_action(): string { return 'init'; }",
						'	public static function get_registration_priority(): int { return 20; }',
						'}',
						'```',
						'',
						'```php',
						'final class MissingPriorityService implements Service, Delayed {',
						"	public static function get_registration_action(): string { return 'init'; }",
						'}',
						'```',
						'',
						'```php',
						'final class BrokenSyntax {',
						'	public function nope( {',
						'}',
						'```',
					]
				)
			)
			->checks()
			->check_doc_examples();

		$this->assertProblems(
			[
				[
					"{$rule} docs/examples.md:16 declares MissingPriorityService implementing Delayed"
						. ' without get_registration_priority() or DefaultRegistrationPriority.',
					'Add use DefaultRegistrationPriority; or declare get_registration_priority()',
				],
				[
					"{$rule} docs/examples.md:22 has a fenced php example that is not valid PHP",
					'Fix the syntax so readers can copy the example without errors.',
				],
			],
			$problems
		);
	}

	public function test_it_reports_broken_documentation_citations_with_full_messages(): void {
		$problems = $this->repository()
			->write( 'target.txt', "First.\nLast.\n" )
			->write( 'AGENTS.md', '``src/Missing.php:1``' )
			->write( 'README.md', '`target.txt:3`' )
			->write(
				'docs/nested/citations.md',
				'`src/Missing.php:1` `target.txt:3` `target.txt:2-1` `target.txt:1-3` `target.txt:0`'
			)
			->checks()
			->check_citations_resolve();

		$explanation = ' Principle 14: The code teaches, see docs/design-principles.md#14-the-code-teaches.'
			. ' Rule: docs/architecture-rules.md#architecturecitationsresolve.';
		$fix         = ' Correct the path or line numbers to cite existing lines in the repository.';
		$this->assertSame(
			[
				'[architecture.citationsResolve] AGENTS.md cites src/Missing.php:1, but the file'
					. ' does not exist.' . $fix . $explanation,
				'[architecture.citationsResolve] README.md cites target.txt:3, but line 3 is beyond'
					. ' the end of target.txt (2 lines).' . $fix . $explanation,
				'[architecture.citationsResolve] docs/nested/citations.md cites src/Missing.php:1, but the file'
					. ' does not exist.' . $fix . $explanation,
				'[architecture.citationsResolve] docs/nested/citations.md cites target.txt:3, but line 3 is beyond'
					. ' the end of target.txt (2 lines).' . $fix . $explanation,
				'[architecture.citationsResolve] docs/nested/citations.md cites target.txt:2-1, but the range is'
					. ' reversed (2 > 1).' . $fix . $explanation,
				'[architecture.citationsResolve] docs/nested/citations.md cites target.txt:1-3, but line 3 is beyond'
					. ' the end of target.txt (2 lines).' . $fix . $explanation,
				'[architecture.citationsResolve] docs/nested/citations.md cites target.txt:0, but line numbers'
					. ' start at 1.' . $fix . $explanation,
			],
			$problems
		);
	}

	public function test_it_checks_inline_citations_only_in_the_documentation_paths(): void {
		$problems = $this->repository()
			->write( 'target.txt', "First.\nLast." )
			->write( 'AGENTS.md', '`target.txt:1`' )
			->write( 'README.md', '``target.txt:1-2`` and `target.txt:2`, including the final unterminated line.' )
			->write(
				'docs/citations.md',
				implode(
					"\n",
					[
						'`target.txt:1, target.txt:2-2` and a multiline `target.txt:1',
						'target.txt:2` span.',
						'Outside code: absent.php:999. Escaped backticks: \\`absent.php:999\\`.',
						'`https://example.com/absent.php:999` `http://example.com:8080` `localhost:8080`',
						'`Class::method()` `Class.php::123` `/tmp/absent.php:999` `../absent.php:999`',
						'`12:34` `label:123` `absent.unknown:123`',
						'```md',
						'`absent.php:999`',
						'```',
						'~~~md',
						'`absent.php:999`',
						'~~~',
						'   ```md',
						'`absent.php:999`',
						'   ````',
						'  ~~~~md',
						'`absent.php:999`',
						'  ~~~~~',
						'```md',
						'`absent.php:999` in an unclosed fence.',
					]
				)
			)
			->write( 'other.md', '`absent.php:999`' )
			->write( 'docs/other.txt', '`absent.php:999`' )
			->checks()
			->check_citations_resolve();

		$this->assertSame( [], $problems );
	}

	public function test_it_reports_a_class_file_without_strict_types(): void {
		$problems = $this->repository()
			->write( 'src/Service.php', $this->php( 'namespace NAMESPACE;', '', 'final class Service {', '}' ) )
			->write( 'views/notice.php', $this->php( 'function helper() {', '}' ) )
			->write(
				'views/conditional.php',
				$this->php( "if ( ! function_exists( 'helper' ) ) {", '	function helper() {', '	}', '}' )
			)
			->write( 'views/closure.php', $this->php( '$format = static function ( $value ) {', '};' ) )
			->write( 'views/reference.php', $this->php( 'function &helper() {', '}' ) )
			->write( 'views/reference-closure.php', $this->php( '$format = static function &( $value ) {', '};' ) )
			->write( 'views/fine.php', "<p><?= 'Fine.' ?></p>\n" )
			->checks()
			->check_strict_types();

		$this->assertProblems(
			[
				[
					'[architecture.strictTypes] src/Service.php does not declare strict types.',
					'Add declare( strict_types=1 ); right after the file header',
				],
				[
					'[architecture.strictTypes] views/conditional.php is a view template but declares a class,'
						. ' interface, trait or function.',
					'move the declaration to its own class file',
				],
				[
					'[architecture.strictTypes] views/notice.php is a view template but declares a class,'
						. ' interface, trait or function.',
					'move the declaration to its own class file',
				],
				[
					'[architecture.strictTypes] views/reference.php is a view template but declares a class,'
						. ' interface, trait or function.',
					'move the declaration to its own class file',
				],
			],
			$problems
		);
	}

	public function test_the_plugin_declares_one_class_per_file_named_after_its_path(): void {
		$this->assertNoProblems( $this->plugin_checks()->check_declarations_follow_psr4() );
	}

	public function test_it_reports_files_that_do_not_follow_psr4(): void {
		$namespace = $this->repository()->get_namespace();
		$problems  = $this->repository()
			->write(
				'src/Service.php',
				$this->php( 'declare( strict_types=1 );', '', 'namespace NAMESPACE;', 'final class Servise {', '}' )
			)
			->write(
				'src/Pair.php',
				$this->php( 'namespace NAMESPACE;', '', 'interface Pair {', '}', '', 'final class Other {', '}' )
			)
			->write(
				'src/Factory.php',
				$this->php(
					'namespace NAMESPACE;',
					'',
					'final class Factory {',
					'	public function make(): object {',
					'		return new class() {',
					'		};',
					'	}',
					'}'
				)
			)
			->write( 'src/lowercase.php', $this->php( 'namespace NAMESPACE;', 'final class Lowercase {', '}' ) )
			->write(
				'src/Switched.php',
				$this->php( 'namespace NAMESPACE {', '}', 'namespace Other {', 'final class Switched {', '}', '}' )
			)
			->write(
				'tests/php/Fixture/Anything.php',
				$this->php( 'final class One {', '}', 'final class Two {', '}' )
			)
			->checks()
			->check_declarations_follow_psr4();

		$this->assertProblems(
			[
				[
					'[architecture.declarationsFollowPsr4] src/Pair.php declares 2 classes, interfaces or traits'
						. ' instead of one.',
					'a file of its own',
				],
				[
					"[architecture.declarationsFollowPsr4] src/Service.php declares {$namespace}\\Servise, but its"
						. " path makes the autoloaders look for {$namespace}\\Service.",
					'Rename the class or move the file',
				],
				[
					'[architecture.declarationsFollowPsr4] src/Switched.php declares Other\\Switched, but its path'
						. " makes the autoloaders look for {$namespace}\\Switched.",
					'Rename the class or move the file',
				],
				[
					"[architecture.declarationsFollowPsr4] src/lowercase.php declares {$namespace}\\Lowercase, but"
						. " its path makes the autoloaders look for {$namespace}\\lowercase.",
					'Rename the class or move the file',
				],
			],
			$problems
		);
	}

	public function test_it_follows_psr4_roots_that_map_to_several_directories(): void {
		$namespace = $this->repository()->get_namespace();
		$problems  = $this->repository()
			->write(
				'composer.json',
				(string) json_encode( [ 'autoload' => [ 'psr-4' => [ $namespace . '\\' => [ 'src/', 'lib/' ] ] ] ] )
			)
			->write( 'lib/Helper.php', $this->php( 'namespace NAMESPACE;', 'final class Helpers {', '}' ) )
			->checks()
			->check_declarations_follow_psr4();

		$this->assertProblems(
			[
				[
					'[architecture.declarationsFollowPsr4] lib/Helper.php declares ',
					'Rename the class or move the file',
				],
			],
			$problems
		);
	}

	public function test_the_plugin_has_no_side_effects_on_include(): void {
		$this->assertNoProblems( $this->plugin_checks()->check_no_side_effects_on_include() );
	}

	public function test_it_reports_code_that_runs_on_include(): void {
		$problems = $this->repository()
			->write(
				'src/Service.php',
				$this->php(
					'declare( strict_types=1 );',
					'',
					'namespace NAMESPACE;',
					'',
					'use Exception;',
					'',
					'final class Service {',
					'	public function register(): void {',
					"		add_action( 'init', 'x' );",
					'	}',
					'}',
					'',
					"add_action( 'init', [ new Service(), 'register' ] );",
					'',
					'function helper(): void {',
					'}'
				)
			)
			->write(
				'src/Ticks.php',
				$this->php(
					'declare( ticks=1 ) {',
					"	echo 'Tick.';",
					'}',
					'',
					'',
					"declare( ticks=1 ) echo 'Tick.';"
				)
			)
			->write( 'src/Trailing.php', $this->php( 'final class Trailing {', '}', '?>', '', ' ' ) )
			->checks()
			->check_no_side_effects_on_include();

		$this->assertProblems(
			[
				[
					'[architecture.noSideEffectsOnInclude] src/Service.php:15 runs code when the file is included'
						. ' (add_action',
					self::SIDE_EFFECT_FIX,
				],
				[
					'[architecture.noSideEffectsOnInclude] src/Service.php:17 runs code when the file is included'
						. ' (function helper',
					self::SIDE_EFFECT_FIX,
				],
				[
					'[architecture.noSideEffectsOnInclude] src/Ticks.php:3 runs code when the file is included'
						. ' (declare ( ticks = 1 ) {',
					self::SIDE_EFFECT_FIX,
				],
				[
					'[architecture.noSideEffectsOnInclude] src/Ticks.php:8 runs code when the file is included'
						. " (declare ( ticks = 1 ) echo 'Tick.'",
					self::SIDE_EFFECT_FIX,
				],
				[
					'[architecture.noSideEffectsOnInclude] src/Trailing.php:6 runs code when the file is included'
						. ' (output outside the PHP tags)',
					self::SIDE_EFFECT_FIX,
				],
			],
			$problems
		);
	}

	public function test_the_plugin_requires_nothing_but_php_at_runtime(): void {
		$this->assertNoProblems( $this->plugin_checks()->check_runtime_requirements() );
	}

	public function test_it_reports_a_runtime_requirement(): void {
		$problems = $this->repository()
			->write( 'composer.json', '{"require": {"php": "^7.4", "acme/library": "^1.0"}}' )
			->checks()
			->check_runtime_requirements();

		$this->assertProblems(
			[
				[
					'[architecture.noRuntimeDependencies] composer.json requires acme/library at runtime.',
					'move the package to require-dev',
				],
			],
			$problems
		);
	}

	public function test_the_plugin_puts_every_test_where_phpunit_finds_it(): void {
		$this->assertNoProblems( $this->plugin_checks()->check_tests_are_discovered() );
	}

	public function test_it_reports_tests_phpunit_never_runs(): void {
		$namespace = $this->repository()->get_namespace();
		$problems  = $this->repository()
			->write( 'tests/php/Unit/FoundTest.php', $this->test_case( 'Unit', 'final class FoundTest' ) )
			->write( 'tests/php/Unit/TestCase.php', $this->test_case( 'Unit', 'abstract class TestCase' ) )
			->write( 'tests/php/Unit/Forgotten.php', $this->test_case( 'Unit', 'final class Forgotten' ) )
			->write( 'tests/php/Elsewhere/LostTest.php', $this->test_case( 'Elsewhere', 'final class LostTest' ) )
			->write(
				'tests/php/Unit/Skipped/SkippedTest.php',
				$this->test_case( 'Unit\\Skipped', 'final class SkippedTest' )
			)
			->write(
				'phpunit.xml.dist',
				'<phpunit><testsuites><testsuite name="unit">'
				. '<directory suffix="Test.php">tests/php/Unit</directory>'
				. '<exclude>tests/php/Unit/Skipped</exclude>'
				. '</testsuite></testsuites></phpunit>'
			)
			->checks()
			->check_tests_are_discovered();

		$this->assertProblems(
			[
				[
					'[architecture.testsAreDiscovered] tests/php/Elsewhere/LostTest.php looks like a test, but no'
						. ' PHPUnit suite in phpunit.xml.dist includes it, so it never runs.',
					'Move it into one of the suite directories (tests/php/Unit)',
				],
				[
					"[architecture.testsAreDiscovered] {$namespace}\\Tests\\Unit\\Forgotten is a test case, but"
						. ' PHPUnit never runs it from tests/php/Unit/Forgotten.php.',
					'Name the file after the class with a Test.php suffix',
				],
				[
					'[architecture.testsAreDiscovered] tests/php/Unit/Skipped/SkippedTest.php looks like a test,'
						. ' but no PHPUnit suite in phpunit.xml.dist includes it, so it never runs.',
					'and out of their excluded paths',
				],
			],
			$problems
		);
	}

	/**
	 * Build the source of a PHP file from its lines.
	 *
	 * @param string ...$lines Lines after the opening tag.
	 * @return string Source of the file.
	 */
	private function php( string ...$lines ): string {
		return "<?php\n\n" . implode( "\n", $lines ) . "\n";
	}

	/**
	 * Build the source of a test case in the temporary repository.
	 *
	 * @param string $directory   Directory below tests/php, and namespace.
	 * @param string $declaration Class declaration up to its name.
	 * @return string Source of the file.
	 */
	private function test_case( string $directory, string $declaration ): string {
		return $this->php(
			'declare( strict_types=1 );',
			'',
			'namespace NAMESPACE\\Tests\\' . $directory . ';',
			'',
			$declaration . ' extends \\PHPUnit\\Framework\\TestCase {',
			'}'
		);
	}

	private function plugin_checks(): RepositoryChecks {
		return new RepositoryChecks( RepositoryLayout::of_plugin() );
	}

	private function repository(): TemporaryRepository {
		if ( $this->repository === null ) {
			$this->repository = new TemporaryRepository();
		}

		return $this->repository;
	}

	/**
	 * @param array<string> $problems Problems a check found.
	 */
	private function assertNoProblems( array $problems ): void {
		$this->assertSame( [], $problems, implode( "\n\n", $problems ) );
	}

	/**
	 * Assert that each problem starts as expected, says what to do instead,
	 * and ends with the rule's explanation.
	 *
	 * @param array<int, array{0: string, 1: string}> $expected Expected beginning and fix of each problem.
	 * @param array<string>                           $problems Problems a check found.
	 */
	private function assertProblems( array $expected, array $problems ): void {
		$this->assertCount( count( $expected ), $problems, implode( "\n\n", $problems ) );

		foreach ( array_values( $expected ) as $index => [ $beginning, $fix ] ) {
			$this->assertStringStartsWith( $beginning, $problems[ $index ] );
			$this->assertStringContainsString( $fix, $problems[ $index ] );
			$this->assertStringContainsString( 'Rule: docs/architecture-rules.md#', $problems[ $index ] );
		}
	}
}
