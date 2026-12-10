<?php

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\PHPStan\Fixture\Names;

use MWPD\BasicScaffold\Infrastructure\Hook\GuardedHooks;
use MWPD\BasicScaffold\Infrastructure\Hooks;

final class HooksAjaxDeclarations {

	private const AJAX_PREFIX = 'acme_plugin_';

	public function register( Hooks $hooks, GuardedHooks $guarded, string $dynamic ): void {
		$hooks->add_action( 'admin_notices', static function (): void {} );
		$hooks->add_action( 'wp_ajax_acme_plugin_save', static function (): void {} );
		$hooks->add_action( 'wp_ajax_nopriv_acme_plugin_save', static function (): void {} );
		$hooks->add_action( 'wp_ajax_' . self::AJAX_PREFIX . $dynamic, static function (): void {} );
		$hooks->add_action( 'wp_ajax_save', static function (): void {} );
		$hooks->add_action( 'wp_ajax_nopriv_save', static function (): void {} );
		$hooks->add_action( 'wp_ajax_' . $dynamic, static function (): void {} );
		$guarded->add_action( 'wp_ajax_concrete', static function (): void {} );
	}
}
