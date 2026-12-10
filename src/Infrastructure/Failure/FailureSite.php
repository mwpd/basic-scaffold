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

namespace MWPD\BasicScaffold\Infrastructure\Failure;

use MWPD\BasicScaffold\Infrastructure\Asset\AssetContext;

/**
 * Value object naming where in the plugin a contained failure occurred.
 *
 * Passed to the exception boundary and its production diagnostic action so
 * listeners can tell whether a failure happened during plugin registration,
 * inside a specific service, while loading a service's assets, or inside a
 * WordPress hook callback.
 */
final class FailureSite {

	/**
	 * A failure during whole-run plugin registration (configuration,
	 * normalization, or dependency-graph resolution).
	 */
	public const REGISTRATION = 'registration';

	/**
	 * A failure isolated to a single service during registration
	 * (is_needed(), instantiation, or register()).
	 */
	public const SERVICE = 'service';

	/**
	 * A failure while collecting or enqueueing a service's assets.
	 */
	public const ASSETS = 'assets';

	/**
	 * A failure inside a guarded WordPress action or filter callback.
	 */
	public const HOOK = 'hook';

	/**
	 * Category of failure site, one of the class constants.
	 */
	private string $kind;

	/**
	 * Identifier of the service involved, when applicable.
	 */
	private ?string $service_id;

	/**
	 * Phase or enqueue context where the failure happened, when applicable.
	 */
	private ?string $phase;

	/**
	 * WordPress hook name, for hook callback failures.
	 */
	private ?string $hook_name;

	/**
	 * WordPress hook priority, for hook callback failures.
	 */
	private ?int $priority;

	/**
	 * Human-readable callback description, for hook callback failures.
	 */
	private ?string $callback;

	/**
	 * Instantiate a FailureSite object.
	 *
	 * @param string      $kind       Category constant.
	 * @param string|null $service_id Service identifier, if any.
	 * @param string|null $phase      Registration phase or asset context, if any.
	 * @param string|null $hook_name  Hook name, if any.
	 * @param int|null    $priority   Hook priority, if any.
	 * @param string|null $callback   Callback description, if any.
	 */
	private function __construct(
		string $kind,
		?string $service_id = null,
		?string $phase = null,
		?string $hook_name = null,
		?int $priority = null,
		?string $callback = null
	) {
		$this->kind       = $kind;
		$this->service_id = $service_id;
		$this->phase      = $phase;
		$this->hook_name  = $hook_name;
		$this->priority   = $priority;
		$this->callback   = $callback;
	}

	/**
	 * Describe a whole-run registration failure.
	 *
	 * @param string $phase Registration phase (for example, configure_injector,
	 *                      resolve_services, or dependencies).
	 */
	public static function for_registration( string $phase ): self {
		return new self( self::REGISTRATION, null, $phase );
	}

	/**
	 * Describe a failure isolated to a single service during registration.
	 *
	 * @param string $service_id Identifier of the failing service.
	 * @param string $phase      Phase (is_needed, instantiate, or register).
	 */
	public static function for_service( string $service_id, string $phase ): self {
		return new self( self::SERVICE, $service_id, $phase );
	}

	/**
	 * Describe a failure while loading a service's assets at an enqueue point.
	 *
	 * @param string       $service_id Identifier of the failing service.
	 * @param AssetContext $context    Enqueue point that was running.
	 */
	public static function for_assets( string $service_id, AssetContext $context ): self {
		return new self( self::ASSETS, $service_id, self::describe_asset_context( $context ) );
	}

	/**
	 * Describe a failure inside a guarded WordPress hook callback.
	 *
	 * @param string $hook_name Hook name.
	 * @param int    $priority  Hook priority.
	 * @param string $callback  Human-readable callback description.
	 */
	public static function for_hook( string $hook_name, int $priority, string $callback ): self {
		return new self( self::HOOK, null, null, $hook_name, $priority, $callback );
	}

	/**
	 * Get the category of failure site.
	 *
	 * @return string One of the class constants.
	 */
	public function get_kind(): string {
		return $this->kind;
	}

	/**
	 * Get the identifier of the failing service, if any.
	 *
	 * @return string|null Service identifier, or null.
	 */
	public function get_service_id(): ?string {
		return $this->service_id;
	}

	/**
	 * Get the registration phase or asset context, if any.
	 *
	 * @return string|null Phase name, or null.
	 */
	public function get_phase(): ?string {
		return $this->phase;
	}

	/**
	 * Get the WordPress hook name, for hook failures.
	 *
	 * @return string|null Hook name, or null.
	 */
	public function get_hook_name(): ?string {
		return $this->hook_name;
	}

	/**
	 * Get the WordPress hook priority, for hook failures.
	 *
	 * @return int|null Priority, or null.
	 */
	public function get_priority(): ?int {
		return $this->priority;
	}

	/**
	 * Get the callback description, for hook failures.
	 *
	 * @return string|null Callback description, or null.
	 */
	public function get_callback(): ?string {
		return $this->callback;
	}

	/**
	 * Return a concise human-readable description of the failure site.
	 *
	 * @return string Site description.
	 */
	public function describe(): string {
		if ( self::SERVICE === $this->kind ) {
			return \sprintf( 'service "%s" (%s)', (string) $this->service_id, (string) $this->phase );
		}

		if ( self::ASSETS === $this->kind ) {
			return \sprintf( 'assets of "%s" (%s)', (string) $this->service_id, (string) $this->phase );
		}

		if ( self::HOOK === $this->kind ) {
			return \sprintf(
				'hook "%s" at priority %d (%s)',
				(string) $this->hook_name,
				(int) $this->priority,
				(string) $this->callback
			);
		}

		return \sprintf( 'registration (%s)', (string) $this->phase );
	}

	/**
	 * Describe an enqueue point as a stable short string.
	 *
	 * @param AssetContext $context Enqueue point.
	 * @return string Context label.
	 */
	private static function describe_asset_context( AssetContext $context ): string {
		if ( $context->is_front_end() ) {
			return 'front-end';
		}

		if ( $context->is_block_editor() ) {
			return 'block-editor';
		}

		if ( $context->is_login() ) {
			return 'login';
		}

		$hook_suffix = $context->get_hook_suffix();

		return '' === $hook_suffix ? 'admin' : 'admin:' . $hook_suffix;
	}
}
