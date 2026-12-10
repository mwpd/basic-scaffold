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

use Composer\Autoload\ClassLoader;
use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * End-to-end verification of scripts/scaffold.php on throwaway copies of the
 * repository, proving a scaffolded plugin passes the bundled autoloader check
 * and the repository architecture checks without manual edits.
 */
final class ScaffoldScriptTest extends TestCase {

	/**
	 * Temporary repositories created during the current test.
	 *
	 * @var list<TemporaryRepository>
	 */
	private array $repositories = [];

	protected function tear_down() {
		foreach ( $this->repositories as $repository ) {
			$repository->delete();
		}
		$this->repositories = [];

		parent::tear_down();
	}

	public function test_help_exits_cleanly_with_usage(): void {
		[ $exit_code, $output ] = $this->run_php(
			[
				RepositoryLayout::of_plugin()->absolute( 'scripts/scaffold.php' ),
				'--help',
			]
		);

		$this->assertSame( 0, $exit_code, $output );
		$this->assertStringContainsString( '--namespace=<NS>', $output );
		$this->assertStringContainsString( '--slug=<slug>', $output );
		$this->assertStringContainsString( '--strip-samples', $output );
		$this->assertStringContainsString( '--apply', $output );
	}

	public function test_it_rejects_missing_or_invalid_options_and_non_template_targets(): void {
		$script = RepositoryLayout::of_plugin()->absolute( 'scripts/scaffold.php' );

		[ $missing_code, $missing_output ] = $this->run_php( [ $script, '--slug=widget-engine' ] );
		$this->assertSame( 1, $missing_code, $missing_output );
		$this->assertStringContainsString( 'Missing required option --namespace', $missing_output );

		[ $bad_ns_code, $bad_ns_output ] = $this->run_php(
			[ $script, '--namespace=SingleSegment', '--slug=widget-engine' ]
		);
		$this->assertSame( 1, $bad_ns_code, $bad_ns_output );
		$this->assertStringContainsString( 'Invalid --namespace', $bad_ns_output );

		[ $bad_slug_code, $bad_slug_output ] = $this->run_php(
			[ $script, '--namespace=Acme\\WidgetEngine', '--slug=Bad_Slug' ]
		);
		$this->assertSame( 1, $bad_slug_code, $bad_slug_output );
		$this->assertStringContainsString( 'Invalid --slug', $bad_slug_output );

		$empty                = new TemporaryRepository();
		$this->repositories[] = $empty;

		[ $target_code, $target_output ] = $this->run_php(
			[
				$script,
				'--namespace=Acme\\WidgetEngine',
				'--slug=widget-engine',
				'--target=' . $empty->get_root(),
			]
		);
		$this->assertSame( 1, $target_code, $target_output );
		$this->assertStringContainsString( 'does not look like an unscaffolded', $target_output );
	}

	public function test_dry_run_reports_plan_without_modifying_the_target_repository(): void {
		$this->require_unscaffolded_template();
		$copy = $this->copy_repository();
		$root = $copy->get_root();

		[ $exit_code, $output ] = $this->run_php(
			[
				RepositoryLayout::of_plugin()->absolute( 'scripts/scaffold.php' ),
				'--namespace=Acme\\WidgetEngine',
				'--slug=widget-engine',
				'--target=' . $root,
			]
		);

		$this->assertSame( 0, $exit_code, $output );
		$this->assertStringContainsString( 'Dry run against ' . $root, $output );
		$this->assertFileExists( $root . '/' . $this->template_bootstrap_filename() );
		$this->assertFileDoesNotExist( $root . '/widget-engine.php' );
	}

	/**
	 * Run in a separate process so the scaffolded copy's classes do not remain
	 * loaded in the main PHPUnit process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_scaffolding_a_copy_passes_autoloader_and_architecture_checks(): void {
		$this->require_unscaffolded_template();
		$copy   = $this->copy_repository();
		$root   = $copy->get_root();
		$script = RepositoryLayout::of_plugin()->absolute( 'scripts/scaffold.php' );

		[ $exit_code, $output ] = $this->run_php(
			[
				$script,
				'--namespace=Acme\\WidgetEngine',
				'--slug=widget-engine',
				'--author=Jane Doe',
				'--author-email=jane@example.com',
				'--apply',
				'--target=' . $root,
			]
		);

		$this->assertSame( 0, $exit_code, $output );
		$this->assertFileDoesNotExist( $root . '/' . $this->template_bootstrap_filename() );
		$this->assertFileExists( $root . '/widget-engine.php' );
		$this->assertFileExists( $root . '/src/WidgetEnginePlugin.php' );
		$this->assertFileExists( $root . '/src/WidgetEnginePluginFactory.php' );
		$this->assertFileExists( $root . '/src/WidgetEngineUninstallHook.php' );
		$this->assertFileExists( $root . '/src/Exception/WidgetEngineException.php' );
		$this->assertDirectoryExists( $root . '/tests/php/Fixture/views/scoped/child_theme/widget-engine' );
		$this->assertDirectoryExists( $root . '/tests/php/Fixture/views/scoped/parent_theme/widget-engine' );
		$this->assertFileExists( $root . '/tests/php/PHPStan/Fixture/PluginFactoryOnlyAtEdges/widget-engine.php' );

		$bootstrap = (string) file_get_contents( $root . '/widget-engine.php' );
		$this->assertStringContainsString( 'Plugin Name:  Widget Engine', $bootstrap );
		$this->assertStringContainsString( 'Text Domain:  widget-engine', $bootstrap );
		$this->assertStringContainsString( 'Author:       Jane Doe <jane@example.com>', $bootstrap );

		$template_ns   = implode( '\\', [ 'MWPD', 'BasicScaffold' ] );
		$template_file = $this->template_bootstrap_filename();
		foreach (
			[
				'composer.json',
				'phpstan.neon.dist',
				'phpcs.xml.dist',
				'psalm.xml',
				'tests/php/PHPStan/rules.neon',
				'widget-engine.php',
			] as $checked
		) {
			$contents = (string) file_get_contents( $root . '/' . $checked );
			$this->assertStringNotContainsString(
				$template_ns,
				$contents,
				"{$checked} still cites template namespace."
			);
			$this->assertStringNotContainsString( $template_file, $contents, "{$checked} still cites template file." );
		}

		[ $loader_code, $loader_output ] = $this->run_php(
			[ '-n', $root . '/scripts/check-bundled-autoloader.php' ]
		);
		$this->assertSame( 0, $loader_code, $loader_output );
		$this->assertStringContainsString( 'Bundled autoloader loaded all ', $loader_output );

		$this->assert_scaffolded_architecture_passes( $root, 'widget-engine.php', 'Acme\\WidgetEngine' );

		// Re-running on an already-scaffolded copy is refused cleanly.
		[ $rerun_code, $rerun_output ] = $this->run_php(
			[
				$script,
				'--namespace=Acme\\SecondAttempt',
				'--slug=second-attempt',
				'--apply',
				'--target=' . $root,
			]
		);
		$this->assertSame( 1, $rerun_code, $rerun_output );
	}

	/**
	 * Run in a separate process so the stripped copy's classes do not remain
	 * loaded in the main PHPUnit process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_strip_samples_removes_sample_code_while_keeping_checks_green(): void {
		$this->require_unscaffolded_template();
		$copy = $this->copy_repository();
		$root = $copy->get_root();

		[ $exit_code, $output ] = $this->run_php(
			[
				RepositoryLayout::of_plugin()->absolute( 'scripts/scaffold.php' ),
				'--namespace=Acme\\MinimalApp',
				'--slug=minimal-app',
				'--strip-samples',
				'--apply',
				'--target=' . $root,
			]
		);

		$this->assertSame( 0, $exit_code, $output );
		$this->assertDirectoryDoesNotExist( $root . '/src/SampleSubsystem' );
		$this->assertFileDoesNotExist( $root . '/views/test-backend-service.php' );
		$this->assertFileDoesNotExist( $root . '/views/test-loop-service.php' );
		$this->assertFileDoesNotExist( $root . '/assets/css/sample-loop-service.css' );
		$this->assertFileDoesNotExist( $root . '/assets/js/sample-backend-service.js' );
		$this->assertFileExists( $root . '/views/query-monitor-registration.php' );

		[ $loader_code, $loader_output ] = $this->run_php(
			[ '-n', $root . '/scripts/check-bundled-autoloader.php' ]
		);
		$this->assertSame( 0, $loader_code, $loader_output );
		$this->assertStringContainsString( 'Bundled autoloader loaded all ', $loader_output );

		$this->assert_scaffolded_architecture_passes( $root, 'minimal-app.php', 'Acme\\MinimalApp' );
	}

	private function assert_scaffolded_architecture_passes(
		string $root,
		string $bootstrap,
		string $root_namespace
	): void {
		$autoload = new ClassLoader();
		$autoload->addPsr4( $root_namespace . '\\', $root . '/src' );
		$autoload->addPsr4( $root_namespace . '\\Tests\\', $root . '/tests/php' );
		$autoload->register();

		try {
			$layout = new RepositoryLayout(
				$root,
				$bootstrap,
				RepositoryLayout::PRODUCTION,
				RepositoryLayout::PRODUCTION_VIEWS,
				RepositoryLayout::TESTS,
				RepositoryLayout::TEST_VIEWS,
				RepositoryLayout::RULE_FIXTURES,
				RepositoryLayout::SERVICES_BUILT_ELSEWHERE,
				RepositoryLayout::REGISTRATION_ACTIONS,
				RepositoryLayout::ADDITIONAL_CORE_ACTIONS
			);

			$repo_checks        = new RepositoryChecks( $layout );
			$path_checks        = new EveryPathAnalysedChecks( $layout );
			$strength_checks    = new GatesAtStrengthChecks( $layout );
			$suppression_checks = new SuppressionChecks( $layout );

			$problems = array_merge(
				$repo_checks->check_strict_types(),
				$repo_checks->check_declarations_follow_psr4(),
				$repo_checks->check_no_side_effects_on_include(),
				$repo_checks->check_runtime_requirements(),
				$repo_checks->check_tests_are_discovered(),
				$repo_checks->check_samples_are_tested(),
				$repo_checks->check_citations_resolve(),
				$repo_checks->check_doc_examples(),
				$path_checks->check_paths(),
				$strength_checks->check_strength(),
				$suppression_checks->check_inline_suppressions(),
				$suppression_checks->check_named_suppressions()
			);
		} finally {
			$autoload->unregister();
		}

		$this->assertSame( [], $problems, implode( "\n\n", $problems ) );
	}

	private function require_unscaffolded_template(): void {
		if ( basename( RepositoryLayout::of_plugin()->get_bootstrap() ) !== $this->template_bootstrap_filename() ) {
			$this->markTestSkipped( 'This repository has already been scaffolded into a generated plugin.' );
		}
	}

	private function template_bootstrap_filename(): string {
		return implode( '-', [ 'basic', 'scaffold.php' ] );
	}

	private function copy_repository(): TemporaryRepository {
		$source               = dirname( __DIR__, 3 );
		$copy                 = new TemporaryRepository();
		$this->repositories[] = $copy;

		// Remove the stub files TemporaryRepository creates so the copy mirrors the real repo.
		foreach ( [ 'composer.json', 'phpunit.xml.dist', 'plugin.php' ] as $stub ) {
			$stub_path = $copy->get_root() . '/' . $stub;
			if ( is_file( $stub_path ) ) {
				unlink( $stub_path );
			}
		}

		$skipped  = [ '.git', 'vendor', 'node_modules' ];
		$iterator = new RecursiveIteratorIterator(
			new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( $source, FilesystemIterator::SKIP_DOTS ),
				static function ( SplFileInfo $current ) use ( $skipped ): bool {
					return ! ( $current->isDir() && in_array( $current->getFilename(), $skipped, true ) );
				}
			)
		);

		$source_prefix = rtrim( str_replace( '\\', '/', $source ), '/' ) . '/';
		foreach ( $iterator as $file ) {
			if ( ! ( $file instanceof SplFileInfo ) || ! $file->isFile() ) {
				continue;
			}
			$relative = substr( str_replace( '\\', '/', $file->getPathname() ), strlen( $source_prefix ) );
			$target   = $copy->get_root() . '/' . $relative;
			$dir      = dirname( $target );
			if ( ! is_dir( $dir ) ) {
				mkdir( $dir, 0777, true );
			}
			copy( $file->getPathname(), $target );
		}

		return $copy;
	}

	/**
	 * Run PHP with the given arguments and return exit code plus combined output.
	 *
	 * @param list<string> $arguments Arguments passed to PHP_BINARY.
	 * @return array{0: int, 1: string} Exit code and combined output.
	 */
	private function run_php( array $arguments ): array {
		$command = implode(
			' ',
			array_map(
				'escapeshellarg',
				array_merge( [ PHP_BINARY ], $arguments )
			)
		);

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
		exec( $command . ' 2>&1', $lines, $exit_code );

		return [ $exit_code, implode( "\n", $lines ) ];
	}
}
