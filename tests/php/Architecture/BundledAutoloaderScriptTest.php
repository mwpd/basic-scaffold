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
 * Scripts and analyser configuration discover the plugin namespace from
 * composer.json instead of hardcoding the scaffold's own namespace.
 */
final class BundledAutoloaderScriptTest extends TestCase {

	/**
	 * Temporary repository holding a synthetic plugin, if any.
	 */
	private ?TemporaryRepository $repository = null;

	protected function tear_down() {
		if ( $this->repository !== null ) {
			$this->repository->delete();
			$this->repository = null;
		}

		parent::tear_down();
	}

	public function test_scripts_and_dependency_analyser_do_not_hardcode_the_plugin_namespace(): void {
		$layout   = RepositoryLayout::of_plugin();
		$prefixes = array_values(
			array_unique(
				array_map(
					static fn( array $root ): string => trim( $root[0], '\\' ),
					$layout->get_psr4_roots()
				)
			)
		);
		$targets  = [
			'scripts/check-bundled-autoloader.php',
			'scripts/snapshot-infrastructure-api.php',
			'composer-dependency-analyser.php',
		];

		$this->assertNotEmpty( $prefixes );

		foreach ( $targets as $relative ) {
			$contents = (string) file_get_contents( $layout->absolute( $relative ) );
			foreach ( $prefixes as $prefix ) {
				$doubled = str_replace( '\\', '\\\\', $prefix );
				$this->assertStringNotContainsString(
					$prefix,
					$contents,
					"{$relative} must not hardcode {$prefix}."
				);
				$this->assertStringNotContainsString(
					$doubled,
					$contents,
					"{$relative} must not hardcode {$doubled}."
				);
			}
		}
	}

	public function test_it_loads_declarations_for_a_custom_namespace_and_source_directory(): void {
		$repository = $this->create_repository(
			[ 'Acme\\WidgetEngine\\' => 'includes/' ],
			'Acme\\WidgetEngine',
			'includes'
		);

		$repository->write(
			'includes/Contract.php',
			"<?php\ndeclare( strict_types=1 );\nnamespace Acme\\WidgetEngine;\ninterface Contract {}\n"
		);
		$repository->write(
			'includes/HelperTrait.php',
			"<?php\ndeclare( strict_types=1 );\nnamespace Acme\\WidgetEngine;\ntrait HelperTrait {}\n"
		);
		$repository->write(
			'includes/Widget.php',
			"<?php\ndeclare( strict_types=1 );\nnamespace Acme\\WidgetEngine;\n"
			. "final class Widget implements Contract {\n\tuse HelperTrait;\n}\n"
		);

		[ $exit_code, $output ] = $this->run_autoloader_check( $repository );

		$this->assertSame( 0, $exit_code, $output );
		$this->assertSame( 'Bundled autoloader loaded all 4 source declarations.', trim( $output ) );
	}

	public function test_it_supports_multiple_psr4_directories_for_one_namespace(): void {
		$repository = $this->create_repository(
			[ 'Acme\\MultiRoot\\' => [ 'src/', 'lib/' ] ],
			'Acme\\MultiRoot',
			'src'
		);

		$repository->write(
			'src/First.php',
			"<?php\ndeclare( strict_types=1 );\nnamespace Acme\\MultiRoot;\nfinal class First {}\n"
		);
		$repository->write(
			'lib/Second.php',
			"<?php\ndeclare( strict_types=1 );\nnamespace Acme\\MultiRoot;\nfinal class Second {}\n"
		);

		[ $exit_code, $output ] = $this->run_autoloader_check( $repository );

		$this->assertSame( 0, $exit_code, $output );
		$this->assertSame( 'Bundled autoloader loaded all 3 source declarations.', trim( $output ) );
	}

	public function test_it_fails_when_a_declaration_does_not_match_its_psr4_path(): void {
		$repository = $this->create_repository(
			[ 'Acme\\BrokenPlugin\\' => 'src/' ],
			'Acme\\BrokenPlugin',
			'src'
		);

		$repository->write(
			'src/ExpectedName.php',
			"<?php\ndeclare( strict_types=1 );\nnamespace Acme\\BrokenPlugin;\nfinal class WrongName {}\n"
		);

		[ $exit_code, $output ] = $this->run_autoloader_check( $repository );

		$this->assertSame( 1, $exit_code, $output );
		$this->assertStringContainsString( 'Acme\\BrokenPlugin\\ExpectedName: declaration not found', $output );
	}

	public function test_it_fails_when_the_bundled_autoloader_file_is_missing(): void {
		$repository       = new TemporaryRepository();
		$this->repository = $repository;
		$repository->write(
			'composer.json',
			(string) json_encode(
				[
					'autoload' => [
						'psr-4' => [ 'Acme\\MissingLoader\\' => 'src/' ],
					],
				]
			)
		);
		$repository->write(
			'src/Service.php',
			"<?php\ndeclare( strict_types=1 );\nnamespace Acme\\MissingLoader;\nfinal class Service {}\n"
		);
		$this->copy_check_script( $repository );

		[ $exit_code, $output ] = $this->run_autoloader_check( $repository );

		$this->assertSame( 1, $exit_code, $output );
		$this->assertStringContainsString( 'Could not locate Infrastructure/Autoloader.php', $output );
	}

	/**
	 * Create a temporary repository with the bundled Autoloader placed under a
	 * custom namespace and source directory.
	 *
	 * @param array<string, string|list<string>> $psr4           PSR-4 map for composer.json.
	 * @param string                             $root_namespace Root namespace without trailing separator.
	 * @param string                             $loader_dir     Relative path holding Infrastructure/Autoloader.php.
	 */
	private function create_repository(
		array $psr4,
		string $root_namespace,
		string $loader_dir
	): TemporaryRepository {
		$repository       = new TemporaryRepository();
		$this->repository = $repository;
		$layout           = RepositoryLayout::of_plugin();
		$autoloader_code  = (string) file_get_contents( $layout->absolute( 'src/Infrastructure/Autoloader.php' ) );
		$autoloader_code  = (string) preg_replace(
			'/^namespace\s+[^;]+;/m',
			'namespace ' . $root_namespace . '\\Infrastructure;',
			$autoloader_code,
			1
		);

		$repository->write(
			'composer.json',
			(string) json_encode( [ 'autoload' => [ 'psr-4' => $psr4 ] ] )
		);
		$repository->write( rtrim( $loader_dir, '/' ) . '/Infrastructure/Autoloader.php', $autoloader_code );
		$this->copy_check_script( $repository );

		return $repository;
	}

	private function copy_check_script( TemporaryRepository $repository ): void {
		$script = (string) file_get_contents(
			RepositoryLayout::of_plugin()->absolute( 'scripts/check-bundled-autoloader.php' )
		);
		$repository->write( 'scripts/check-bundled-autoloader.php', $script );
	}

	/**
	 * Run the copied check-bundled-autoloader.php under `php -n`.
	 *
	 * @return array{0: int, 1: string} Exit code and combined output.
	 */
	private function run_autoloader_check( TemporaryRepository $repository ): array {
		$command = implode(
			' ',
			array_map(
				'escapeshellarg',
				[
					PHP_BINARY,
					'-n',
					$repository->get_root() . '/scripts/check-bundled-autoloader.php',
				]
			)
		);

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
		exec( $command . ' 2>&1', $lines, $exit_code );

		return [ $exit_code, implode( "\n", $lines ) ];
	}
}
