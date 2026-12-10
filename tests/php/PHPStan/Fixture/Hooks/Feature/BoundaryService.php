<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\PHPStan\Fixture\Hooks\Feature;

use MWPD\BasicScaffold\Tests\PHPStan\Fixture\Hooks\Infrastructure\Activateable;
use MWPD\BasicScaffold\Tests\PHPStan\Fixture\Hooks\Infrastructure\Deactivateable;
use MWPD\BasicScaffold\Tests\PHPStan\Fixture\Hooks\Infrastructure\Hooks;
use MWPD\BasicScaffold\Tests\PHPStan\Fixture\Hooks\Infrastructure\Registerable;

final class BoundaryService implements Registerable, Activateable, Deactivateable {

	private Hooks $hooks;

	public function __construct( Hooks $hooks ) {
		$this->hooks = $hooks;
		$hooks->add_action( 'init', [ $this, 'handle' ] );
	}

	public function register(): void {
		$this->hooks->add_action( 'admin_notices', [ $this, 'handle' ] );
		$this->hooks->has_action( 'admin_notices', [ $this, 'handle' ] );
		has_action( 'admin_notices' );
		has_filter( 'the_content', false );
		has_action( 'admin_notices', [ $this, 'handle' ] );
		has_filter( 'the_content', [ $this, 'handle' ] );

		$this->hooks->add_action(
			'init',
			function (): void {
				$this->hooks->remove_action( 'wp', [ $this, 'handle' ] );
			}
		);
	}

	public function activate(): void {
		$this->hooks->add_filter( 'option_x', [ $this, 'handle' ] );
	}

	public function deactivate(): void {
		$this->hooks->remove_filter( 'option_x', [ $this, 'handle' ] );
	}

	public function handle(): void {
		$this->hooks->add_filter( 'the_title', [ $this, 'handle' ] );
	}
}
