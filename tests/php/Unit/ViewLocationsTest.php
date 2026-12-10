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

namespace MWPD\BasicScaffold\Tests\Unit;

use MWPD\BasicScaffold\Exception\InvalidPath;
use MWPD\BasicScaffold\Infrastructure\View\ViewLocations;
use MWPD\BasicScaffold\Tests\ViewHelper;

final class ViewLocationsTest extends TestCase {

	public function test_it_returns_the_canonical_form_of_a_path_inside_a_location(): void {
		$locations = new ViewLocations( ViewHelper::LOCATIONS );

		$this->assertSame(
			\realpath( ViewHelper::PLUGIN_FOLDER . '/static-view.php' ),
			$locations->confine( ViewHelper::CHILD_THEME_FOLDER . '/../plugin/./static-view.php' )
		);
	}

	public function test_it_rejects_a_path_outside_all_locations(): void {
		$locations = new ViewLocations( ViewHelper::LOCATIONS );

		$this->expectException( InvalidPath::class );
		$this->expectExceptionMessage( 'outside of the allowed view locations' );

		$locations->confine( ViewHelper::VIEWS_FOLDER . 'static-view.php' );
	}

	public function test_it_rejects_a_path_in_a_sibling_that_shares_the_location_prefix(): void {
		// The directory "src/Infrastructure/View" is a string prefix of the
		// file "src/Infrastructure/ViewFactory.php", but does not contain it.
		$locations = new ViewLocations( [ 'src/Infrastructure/View' ] );

		$this->expectException( InvalidPath::class );

		$locations->confine( 'src/Infrastructure/ViewFactory.php' );
	}

	public function test_it_rejects_a_path_that_does_not_exist(): void {
		$locations = new ViewLocations( ViewHelper::LOCATIONS );

		$this->expectException( InvalidPath::class );
		$this->expectExceptionMessage( 'is not accessible or readable' );

		$locations->confine( ViewHelper::PLUGIN_FOLDER . '/missing-view.php' );
	}

	public function test_it_caches_canonical_locations_per_instance(): void {
		$base  = \sys_get_temp_dir() . '/mwpd-view-locations-' . \uniqid( '', true );
		$dir_a = $base . '/a';
		$dir_b = $base . '/b';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Unit test without WordPress.
		\mkdir( $dir_a, 0777, true );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Unit test without WordPress.
		\file_put_contents( $dir_a . '/a.php', '<p>A</p>' );

		try {
			$locations = new ViewLocations( [ $dir_a, $dir_b ] );
			$this->assertSame( \realpath( $dir_a . '/a.php' ), $locations->confine( $dir_a . '/a.php' ) );

			// Create the second location after the first confine() cached canonical prefixes.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Unit test without WordPress.
			\mkdir( $dir_b, 0777, true );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Unit test without WordPress.
			\file_put_contents( $dir_b . '/b.php', '<p>B</p>' );

			// A fresh instance sees the new location (no static cache).
			$fresh = new ViewLocations( [ $dir_a, $dir_b ] );
			$this->assertSame( \realpath( $dir_b . '/b.php' ), $fresh->confine( $dir_b . '/b.php' ) );

			// The original instance keeps its cached canonical prefixes instead of re-running realpath().
			$this->expectException( InvalidPath::class );
			$locations->confine( $dir_b . '/b.php' );
		} finally {
			// phpcs:disable WordPress.WP.AlternativeFunctions -- Cleaning up unit test temp files without WordPress.
			foreach ( [ $dir_a . '/a.php', $dir_b . '/b.php' ] as $file ) {
				if ( \file_exists( $file ) ) {
					\unlink( $file );
				}
			}
			foreach ( [ $dir_a, $dir_b, $base ] as $dir ) {
				if ( \is_dir( $dir ) ) {
					\rmdir( $dir );
				}
			}
			// phpcs:enable WordPress.WP.AlternativeFunctions
		}
	}
}
