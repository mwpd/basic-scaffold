<?php
/**
 * Configuration for shipmonk/composer-dependency-analyser.
 *
 * The analyser loads this file before Composer's autoloader, so it loads the
 * autoloader itself. The paths it scans come from RepositoryLayout, shared
 * with the other checks of the repository's structure, discovered through
 * autoload-dev.psr-4 in composer.json so generated plugins need not edit this file.
 *
 * Run it through the architecture test suite, see docs/architecture-rules.md.
 */

declare( strict_types=1 );

require_once __DIR__ . '/vendor/autoload.php';

return ( static function () {
	$composer_path = __DIR__ . '/composer.json';
	$composer      = json_decode( (string) file_get_contents( $composer_path ), true );
	$psr4          = is_array( $composer ) && is_array( $composer['autoload-dev']['psr-4'] ?? null )
		? $composer['autoload-dev']['psr-4']
		: [];

	foreach ( $psr4 as $prefix => $directories ) {
		$normalized_prefix = trim( (string) $prefix, '\\' ) . '\\';
		foreach ( (array) $directories as $directory ) {
			if ( ! is_string( $directory ) ) {
				continue;
			}
			$base = rtrim( __DIR__ . '/' . ltrim( str_replace( '\\', '/', $directory ), '/' ), '/' );
			if (
				is_file( $base . '/Architecture/RepositoryLayout.php' )
				&& is_file( $base . '/Architecture/RuntimeDependencyConfiguration.php' )
			) {
				$layout_class = $normalized_prefix . 'Architecture\\RepositoryLayout';
				$config_class = $normalized_prefix . 'Architecture\\RuntimeDependencyConfiguration';

				return $config_class::for_layout( $layout_class::of_plugin() );
			}
		}
	}

	throw new RuntimeException(
		'Could not locate Architecture\\RepositoryLayout and RuntimeDependencyConfiguration via composer.json.'
	);
} )();
