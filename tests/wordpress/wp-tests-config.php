<?php
/**
 * WordPress test suite configuration for the wp-integration PHPUnit suite.
 *
 * Reads connection and core path settings from environment variables so the
 * suite runs unchanged in CI and local Docker setups.
 *
 * @package MWPD\BasicScaffold
 */

declare( strict_types=1 );

$mwpd_wp_core_dir = getenv( 'WP_CORE_DIR' );
if ( false === $mwpd_wp_core_dir || '' === $mwpd_wp_core_dir ) {
	$mwpd_wp_core_dir = '/tmp/wordpress';
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', rtrim( $mwpd_wp_core_dir, '/\\' ) . '/' );
}

$mwpd_wp_env = static function ( string $name, string $fallback ): string {
	$value = getenv( $name );

	return false === $value ? $fallback : $value;
};

if ( ! defined( 'DB_NAME' ) ) {
	define( 'DB_NAME', $mwpd_wp_env( 'WP_DB_NAME', 'wordpress_test' ) );
}

if ( ! defined( 'DB_USER' ) ) {
	define( 'DB_USER', $mwpd_wp_env( 'WP_DB_USER', 'root' ) );
}

if ( ! defined( 'DB_PASSWORD' ) ) {
	define( 'DB_PASSWORD', $mwpd_wp_env( 'WP_DB_PASS', '' ) );
}

if ( ! defined( 'DB_HOST' ) ) {
	define( 'DB_HOST', $mwpd_wp_env( 'WP_DB_HOST', '127.0.0.1' ) );
}

if ( ! defined( 'DB_CHARSET' ) ) {
	define( 'DB_CHARSET', 'utf8' );
}

if ( ! defined( 'DB_COLLATE' ) ) {
	define( 'DB_COLLATE', '' );
}

if ( ! defined( 'WP_DEBUG' ) ) {
	define( 'WP_DEBUG', true );
}

if ( ! defined( 'WP_TESTS_DOMAIN' ) ) {
	define( 'WP_TESTS_DOMAIN', $mwpd_wp_env( 'WP_TESTS_DOMAIN', 'example.org' ) );
}

if ( ! defined( 'WP_TESTS_EMAIL' ) ) {
	define( 'WP_TESTS_EMAIL', $mwpd_wp_env( 'WP_TESTS_EMAIL', 'admin@example.org' ) );
}

if ( ! defined( 'WP_TESTS_TITLE' ) ) {
	define( 'WP_TESTS_TITLE', 'MWPD Basic Scaffold Tests' );
}

if ( ! defined( 'WP_PHP_BINARY' ) ) {
	define( 'WP_PHP_BINARY', PHP_BINARY );
}

// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Required by wp-phpunit bootstrap.
$table_prefix = $mwpd_wp_env( 'WP_TABLE_PREFIX', 'wptests_' );
