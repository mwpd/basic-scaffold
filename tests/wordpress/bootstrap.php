<?php
/**
 * PHPUnit bootstrap for the wp-integration suite running against WordPress core.
 *
 * Uses the installed wp-phpunit/wp-phpunit harness and loads the plugin
 * bootstrap declared by RepositoryLayout on muplugins_loaded so the real
 * bootstrap and hook pipeline execute.
 *
 * @package MWPD\BasicScaffold
 */

declare( strict_types=1 );

use MWPD\BasicScaffold\Tests\Architecture\RepositoryLayout;

$mwpd_repo_root    = dirname( __DIR__, 2 );
$mwpd_wp_phpunit   = $mwpd_repo_root . '/vendor/wp-phpunit/wp-phpunit';
$mwpd_polyfills    = $mwpd_repo_root . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
$mwpd_wp_config    = getenv( 'WP_PHPUNIT__TESTS_CONFIG' );
$mwpd_default_conf = __DIR__ . '/wp-tests-config.php';

if ( ! is_readable( $mwpd_wp_phpunit . '/includes/bootstrap.php' ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	fwrite( STDERR, "wp-phpunit is not installed. Run composer install first.\n" );
	exit( 1 );
}

if ( ! defined( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
	define(
		'WP_TESTS_CONFIG_FILE_PATH',
		( false !== $mwpd_wp_config && '' !== $mwpd_wp_config ) ? $mwpd_wp_config : $mwpd_default_conf
	);
}

$mwpd_core_dir      = getenv( 'WP_CORE_DIR' );
$mwpd_resolved_core = ( false !== $mwpd_core_dir && '' !== $mwpd_core_dir )
	? rtrim( $mwpd_core_dir, '/\\' )
	: '/tmp/wordpress';
if (
	WP_TESTS_CONFIG_FILE_PATH === $mwpd_default_conf
	&& ! is_readable( $mwpd_resolved_core . '/wp-settings.php' )
) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	fwrite(
		STDERR,
		'WordPress core not found. Set WP_CORE_DIR (and WP_DB_NAME, WP_DB_USER, WP_DB_PASS, WP_DB_HOST) '
		. "before running composer test:wp.\n"
	);
	exit( 1 );
}

require_once $mwpd_repo_root . '/vendor/autoload.php';
require_once $mwpd_polyfills;

/**
 * wp-phpunit path is derived from the repository root at runtime.
 *
 * @psalm-suppress UnresolvableInclude
 */
require_once $mwpd_wp_phpunit . '/includes/functions.php';

\tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		/**
		 * Load the real plugin bootstrap inside WordPress's plugin loading phase.
		 *
		 * @psalm-suppress UnresolvableInclude
		 */
		require_once RepositoryLayout::of_plugin()->get_bootstrap();
	}
);

/**
 * Boot WordPress through wp-phpunit's bootstrap.
 *
 * @psalm-suppress UnresolvableInclude
 */
require_once $mwpd_wp_phpunit . '/includes/bootstrap.php';
