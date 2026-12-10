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

namespace MWPD\BasicScaffold\Infrastructure\View;

use MWPD\BasicScaffold\Exception\InvalidPath;

/**
 * The directories views may be loaded from.
 *
 * Rendering a view includes its file as PHP. A view path that could climb out
 * of these directories with `..` segments or a symbolic link would turn into a
 * local file inclusion as soon as any part of a view name came from input. So
 * every path is resolved to its canonical form and only accepted when it lies
 * inside one of the locations.
 */
final class ViewLocations {

	/**
	 * Locations as they were configured.
	 *
	 * @var array<string>
	 */
	private array $locations;

	/**
	 * Canonical location prefixes with trailing directory separator, resolved once per instance.
	 *
	 * @var list<string>|null
	 */
	private ?array $canonical_prefixes = null;

	/**
	 * Instantiate a ViewLocations object.
	 *
	 * @param array<string> $locations Directories views may be loaded from.
	 */
	public function __construct( array $locations ) {
		$this->locations = $locations;
	}

	/**
	 * Confine a readable path to the locations.
	 *
	 * @param string $path Readable path to confine.
	 *
	 * @return string Canonical form of the path, without `.` or `..` segments
	 *                or symbolic links.
	 * @throws InvalidPath If the path cannot be resolved, or resolves to a file
	 *                     outside of all locations.
	 */
	public function confine( string $path ): string {
		$canonical_path = \realpath( $path );

		if ( false === $canonical_path ) {
			throw InvalidPath::from_path( $path );
		}

		foreach ( $this->get_canonical_prefixes() as $prefix ) {
			if ( 0 === \strpos( $canonical_path, $prefix ) ) {
				return $canonical_path;
			}
		}

		throw InvalidPath::for_path_outside_locations( $path, $this->locations );
	}

	/**
	 * Resolve and cache the canonical prefix for every existing location.
	 *
	 * @return list<string> Canonical prefixes, each ending with DIRECTORY_SEPARATOR.
	 */
	private function get_canonical_prefixes(): array {
		if ( null !== $this->canonical_prefixes ) {
			return $this->canonical_prefixes;
		}

		$prefixes = [];

		foreach ( $this->locations as $location ) {
			$canonical_location = \realpath( $location );

			// A location that does not exist cannot contain anything.
			if ( false === $canonical_location ) {
				continue;
			}

			// Compare against the location with a trailing separator, so that a
			// sibling such as `views-other` does not pass as being inside `views`.
			$prefixes[] = \rtrim( $canonical_location, '/\\' ) . DIRECTORY_SEPARATOR;
		}

		$this->canonical_prefixes = $prefixes;

		return $this->canonical_prefixes;
	}
}
