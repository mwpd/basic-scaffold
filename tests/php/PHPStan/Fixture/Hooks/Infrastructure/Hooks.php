<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\PHPStan\Fixture\Hooks\Infrastructure;

interface Hooks {

	public function add_action(
		string $hook_name,
		callable $callback,
		int $priority = 10,
		int $accepted_args = 1
	): void;

	public function add_filter(
		string $hook_name,
		callable $callback,
		int $priority = 10,
		int $accepted_args = 1
	): void;

	public function remove_action( string $hook_name, callable $callback, int $priority = 10 ): bool;

	public function remove_filter( string $hook_name, callable $callback, int $priority = 10 ): bool;

	/**
	 * @param int|false $priority
	 * @return int|bool
	 */
	public function has_action( string $hook_name, callable $callback, $priority = false );

	/**
	 * @param int|false $priority
	 * @return int|bool
	 */
	public function has_filter( string $hook_name, callable $callback, $priority = false );
}
