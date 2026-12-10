<?php
/**
 * Rewrite the reviewed API listing with: composer api:snapshot.
 */

declare( strict_types=1 );

require __DIR__ . '/../vendor/autoload.php';

( static function (): void {
	$root          = dirname( __DIR__ );
	$composer_path = $root . '/composer.json';
	$composer      = json_decode( (string) file_get_contents( $composer_path ), true );
	$psr4          = is_array( $composer ) && is_array( $composer['autoload-dev']['psr-4'] ?? null )
		? $composer['autoload-dev']['psr-4']
		: [];

	$layout_class   = null;
	$snapshot_class = null;

	foreach ( $psr4 as $prefix => $directories ) {
		$normalized_prefix = trim( (string) $prefix, '\\' ) . '\\';
		foreach ( (array) $directories as $directory ) {
			if ( ! is_string( $directory ) ) {
				continue;
			}
			$base = rtrim( $root . '/' . ltrim( str_replace( '\\', '/', $directory ), '/' ), '/' );
			if (
				is_file( $base . '/Architecture/RepositoryLayout.php' )
				&& is_file( $base . '/Architecture/InfrastructureApiSnapshot.php' )
			) {
				$layout_class   = $normalized_prefix . 'Architecture\\RepositoryLayout';
				$snapshot_class = $normalized_prefix . 'Architecture\\InfrastructureApiSnapshot';
				break 2;
			}
		}
	}

	if ( null === $layout_class || null === $snapshot_class ) {
		fwrite( STDERR, "Could not locate Architecture\\RepositoryLayout and InfrastructureApiSnapshot via composer.json.\n" );
		exit( 1 );
	}

	$layout        = $layout_class::of_plugin();
	$snapshot      = ( new $snapshot_class( $layout ) )->build();
	$relative_path = $snapshot_class::PATH;

	if ( file_put_contents( $layout->absolute( $relative_path ), $snapshot ) === false ) {
		fwrite( STDERR, 'Could not write ' . $relative_path . ".\n" );
		exit( 1 );
	}

	echo 'Updated ' . $relative_path . ".\n";
} )();
