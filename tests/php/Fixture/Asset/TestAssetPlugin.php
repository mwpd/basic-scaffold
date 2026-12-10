<?php

declare(strict_types=1);

namespace MWPD\BasicScaffold\Tests\Fixture\Asset;

use MWPD\BasicScaffold\Infrastructure\Asset\AssetLocation;
use MWPD\BasicScaffold\Infrastructure\Asset\Assets;
use MWPD\BasicScaffold\Infrastructure\Injector;
use MWPD\BasicScaffold\Infrastructure\Service\DebugMode;
use MWPD\BasicScaffold\Infrastructure\ServiceBasedPlugin;
use MWPD\BasicScaffold\Infrastructure\ServiceContainer;

/**
 * A plugin configured with asset services, an asset loader and a main file.
 */
final class TestAssetPlugin extends ServiceBasedPlugin {

	public const MAIN_FILE = '/plugins/acme/acme.php';

	/**
	 * @var array<string,class-string>
	 */
	private array $services;

	private AssetRequests $requests;

	private ?DebugMode $given_debug_mode = null;

	private ?AssetLocation $location = null;

	private string $main_file = self::MAIN_FILE;

	private string $version = '';

	/**
	 * @var array<class-string, class-string>
	 */
	private array $bindings = [];

	/**
	 * @param array<string,class-string> $services       Services, in registration order.
	 * @param AssetRequests              $requests       Recorder the services receive.
	 * @param Assets                     $assets         Asset loader.
	 * @param ServiceContainer|null      $container      Optional. Service container to use.
	 * @param bool                       $enable_filters Optional. Whether to apply plugin filters.
	 * @param Injector|null              $injector       Optional. Injector to use.
	 */
	public function __construct(
		array $services,
		AssetRequests $requests,
		Assets $assets,
		?ServiceContainer $container = null,
		bool $enable_filters = false,
		?Injector $injector = null
	) {
		$this->services = $services;
		$this->requests = $requests;
		parent::__construct( $enable_filters, $injector, $container, null, null, null, $assets );
	}

	/**
	 * @param array<class-string, class-string> $bindings Injector interface bindings.
	 */
	public function with_bindings( array $bindings ): self {
		$this->bindings = $bindings;

		return $this;
	}

	public function with_debug_mode( DebugMode $debug_mode ): self {
		$this->given_debug_mode = $debug_mode;

		return $this;
	}

	public function without_main_file(): self {
		$this->main_file = '';

		return $this;
	}

	public function with_location( AssetLocation $location ): self {
		$this->location = $location;

		return $this;
	}

	public function with_version( string $version ): self {
		$this->version = $version;

		return $this;
	}

	protected function get_service_classes(): array {
		return $this->services;
	}

	protected function get_bindings(): array {
		return $this->bindings;
	}

	protected function get_delegations(): array {
		$requests = $this->requests;

		return [ AssetRequests::class => static fn(): AssetRequests => $requests ];
	}

	protected function get_asset_location(): AssetLocation {
		return $this->location ?? parent::get_asset_location();
	}

	protected function get_debug_mode(): DebugMode {
		return $this->given_debug_mode ?? parent::get_debug_mode();
	}

	protected function get_main_file(): string {
		return $this->main_file;
	}

	protected function get_version(): string {
		return $this->version;
	}
}
