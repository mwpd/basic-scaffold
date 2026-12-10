<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\PHPStan\Fixture\Names;

final class AjaxForwarder {

	public function forward( string $hook_name ): void {
		add_action( $hook_name, static function (): void {} );
		add_action( 'wp_ajax_' . $hook_name, static function (): void {} );
		add_action( 'wp_ajax_its_own', static function (): void {} );
	}
}
