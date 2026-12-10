<?php
/**
 * Verify every source declaration loads without Composer or WordPress.
 *
 * Run with: php -n scripts/check-bundled-autoloader.php
 *
 * Reads the plugin's PSR-4 source roots from composer.json and loads the
 * bundled autoloader directly so this check is namespace-agnostic, independent
 * of the bootstrap's Composer detection, and does not run plugin lifecycle hooks.
 */

declare( strict_types=1 );

( static function (): void {
	$fail = static function ( string $message ): void {
		fwrite( STDERR, $message . "\n" );
		exit( 1 );
	};

	/*
	 * PHP 8.0+ always bundles json_decode(). On PHP 7.4 builds where ext-json
	 * is a shared module, running under `php -n` skips ini files and leaves
	 * json_decode() unavailable, so fall back to a small pure-PHP JSON parser.
	 */
	$decode_json = static function ( string $json ) {
		if ( function_exists( 'json_decode' ) ) {
			$decoded = json_decode( $json, true );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				throw new RuntimeException( json_last_error_msg() );
			}

			return $decoded;
		}

		$parser = new class( $json ) {
			private string $input;

			private int $length;

			private int $offset = 0;

			public function __construct( string $input ) {
				$this->input  = $input;
				$this->length = strlen( $input );
			}

			/**
			 * @return mixed
			 */
			public function parse() {
				$this->skip_whitespace();
				$value = $this->parse_value();
				$this->skip_whitespace();

				if ( $this->offset !== $this->length ) {
					throw new RuntimeException( 'Unexpected trailing characters in JSON.' );
				}

				return $value;
			}

			/**
			 * @return mixed
			 */
			private function parse_value() {
				$this->skip_whitespace();
				if ( $this->offset >= $this->length ) {
					throw new RuntimeException( 'Unexpected end of JSON input.' );
				}

				$char = $this->input[ $this->offset ];
				if ( '{' === $char ) {
					return $this->parse_object();
				}
				if ( '[' === $char ) {
					return $this->parse_array();
				}
				if ( '"' === $char ) {
					return $this->parse_string();
				}
				if ( 'true' === substr( $this->input, $this->offset, 4 ) ) {
					$this->offset += 4;
					return true;
				}
				if ( 'false' === substr( $this->input, $this->offset, 5 ) ) {
					$this->offset += 5;
					return false;
				}
				if ( 'null' === substr( $this->input, $this->offset, 4 ) ) {
					$this->offset += 4;
					return null;
				}
				if ( preg_match( '/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?/', substr( $this->input, $this->offset ), $match ) ) {
					$this->offset += strlen( $match[0] );
					return false !== strpbrk( $match[0], '.eE' ) ? (float) $match[0] : (int) $match[0];
				}

				throw new RuntimeException( 'Unexpected token at offset ' . $this->offset . '.' );
			}

			/**
			 * @return array<string, mixed>
			 */
			private function parse_object(): array {
				++$this->offset;
				$this->skip_whitespace();
				$result = [];

				if ( $this->offset < $this->length && '}' === $this->input[ $this->offset ] ) {
					++$this->offset;
					return $result;
				}

				while ( true ) {
					$this->skip_whitespace();
					if ( $this->offset >= $this->length || '"' !== $this->input[ $this->offset ] ) {
						throw new RuntimeException( 'Expected string key in JSON object.' );
					}
					$key = $this->parse_string();
					$this->skip_whitespace();
					if ( $this->offset >= $this->length || ':' !== $this->input[ $this->offset ] ) {
						throw new RuntimeException( 'Expected ":" after JSON object key.' );
					}
					++$this->offset;
					$result[ $key ] = $this->parse_value();
					$this->skip_whitespace();

					if ( $this->offset < $this->length && ',' === $this->input[ $this->offset ] ) {
						++$this->offset;
						continue;
					}
					if ( $this->offset < $this->length && '}' === $this->input[ $this->offset ] ) {
						++$this->offset;
						return $result;
					}

					throw new RuntimeException( 'Expected "," or "}" in JSON object.' );
				}
			}

			/**
			 * @return list<mixed>
			 */
			private function parse_array(): array {
				++$this->offset;
				$this->skip_whitespace();
				$result = [];

				if ( $this->offset < $this->length && ']' === $this->input[ $this->offset ] ) {
					++$this->offset;
					return $result;
				}

				while ( true ) {
					$result[] = $this->parse_value();
					$this->skip_whitespace();

					if ( $this->offset < $this->length && ',' === $this->input[ $this->offset ] ) {
						++$this->offset;
						continue;
					}
					if ( $this->offset < $this->length && ']' === $this->input[ $this->offset ] ) {
						++$this->offset;
						return $result;
					}

					throw new RuntimeException( 'Expected "," or "]" in JSON array.' );
				}
			}

			private function parse_string(): string {
				++$this->offset;
				$result = '';

				while ( $this->offset < $this->length ) {
					$char = $this->input[ $this->offset ];
					++$this->offset;

					if ( '"' === $char ) {
						return $result;
					}

					if ( '\\' !== $char ) {
						$result .= $char;
						continue;
					}

					if ( $this->offset >= $this->length ) {
						throw new RuntimeException( 'Unterminated escape sequence in JSON string.' );
					}

					$escaped = $this->input[ $this->offset ];
					++$this->offset;
					$simple  = [
						'"'  => '"',
						'\\' => '\\',
						'/'  => '/',
						'b'  => "\x08",
						'f'  => "\f",
						'n'  => "\n",
						'r'  => "\r",
						't'  => "\t",
					];

					if ( isset( $simple[ $escaped ] ) ) {
						$result .= $simple[ $escaped ];
						continue;
					}

					if ( 'u' === $escaped && $this->offset + 4 <= $this->length ) {
						$hex           = substr( $this->input, $this->offset, 4 );
						$this->offset += 4;
						$codepoint     = (int) hexdec( $hex );
						$result       .= $this->encode_utf8( $codepoint );
						continue;
					}

					throw new RuntimeException( 'Invalid escape sequence in JSON string.' );
				}

				throw new RuntimeException( 'Unterminated JSON string.' );
			}

			private function encode_utf8( int $codepoint ): string {
				if ( $codepoint < 0x80 ) {
					return chr( $codepoint );
				}
				if ( $codepoint < 0x800 ) {
					return chr( 0xC0 | ( $codepoint >> 6 ) )
						. chr( 0x80 | ( $codepoint & 0x3F ) );
				}

				return chr( 0xE0 | ( $codepoint >> 12 ) )
					. chr( 0x80 | ( ( $codepoint >> 6 ) & 0x3F ) )
					. chr( 0x80 | ( $codepoint & 0x3F ) );
			}

			private function skip_whitespace(): void {
				while (
					$this->offset < $this->length
					&& false !== strpos( " \t\r\n", $this->input[ $this->offset ] )
				) {
					++$this->offset;
				}
			}
		};

		return $parser->parse();
	};

	$root          = dirname( __DIR__ );
	$composer_path = $root . '/composer.json';

	if ( ! is_readable( $composer_path ) ) {
		$fail( "Could not read {$composer_path}." );
	}

	try {
		$composer = $decode_json( (string) file_get_contents( $composer_path ) );
	} catch ( Throwable $exception ) {
		$fail( "Could not parse {$composer_path}: " . $exception->getMessage() );
	}

	$psr4 = is_array( $composer ) && is_array( $composer['autoload']['psr-4'] ?? null )
		? $composer['autoload']['psr-4']
		: [];

	if ( [] === $psr4 ) {
		$fail( "No autoload.psr-4 mappings found in {$composer_path}." );
	}

	$roots            = [];
	$autoloader_file  = null;
	$autoloader_class = null;

	foreach ( $psr4 as $prefix => $directories ) {
		$normalized_prefix = trim( (string) $prefix, '\\' );
		if ( '' === $normalized_prefix ) {
			$fail( "Empty PSR-4 namespace prefix in {$composer_path}." );
		}

		foreach ( (array) $directories as $directory ) {
			if ( ! is_string( $directory ) || '' === trim( $directory ) ) {
				$fail( "Invalid PSR-4 directory for {$normalized_prefix} in {$composer_path}." );
			}

			$relative_dir = trim( str_replace( '\\', '/', $directory ), '/' );
			$absolute_dir = '' === $relative_dir ? $root . '/' : $root . '/' . $relative_dir . '/';

			if ( ! is_dir( $absolute_dir ) ) {
				$fail( "PSR-4 source directory not found: {$absolute_dir}." );
			}

			$roots[] = [ $normalized_prefix, $absolute_dir ];

			if ( null === $autoloader_file && is_file( $absolute_dir . 'Infrastructure/Autoloader.php' ) ) {
				$autoloader_file  = $absolute_dir . 'Infrastructure/Autoloader.php';
				$autoloader_class = $normalized_prefix . '\\Infrastructure\\Autoloader';
			}
		}
	}

	if ( null === $autoloader_file || null === $autoloader_class ) {
		$fail( "Could not locate Infrastructure/Autoloader.php under any autoload.psr-4 root in {$composer_path}." );
	}

	$names = [];
	foreach ( $roots as [ $prefix, $source ] ) {
		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $source, FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $files as $file ) {
			if ( $file instanceof SplFileInfo && $file->isFile() && 'php' === $file->getExtension() ) {
				$relative = substr( $file->getPathname(), strlen( $source ), -4 );
				$names[]  = $prefix . '\\' . str_replace( [ '/', '\\' ], '\\', $relative );
			}
		}
	}

	$names = array_values( array_unique( $names ) );

	if ( [] === $names ) {
		$fail( "No PHP source declarations found in {$composer_path} autoload.psr-4 roots." );
	}

	// Another autoloader could hide a missing dependency on Composer. PHP 7 returns
	// false instead of an empty array here, hence empty().
	if ( ! empty( spl_autoload_functions() ) ) {
		$fail( 'Run this check in a fresh PHP process without other autoloaders.' );
	}

	require $autoloader_file;

	if ( ! class_exists( $autoloader_class, false ) ) {
		$fail( "Expected bundled autoloader class {$autoloader_class} in {$autoloader_file}." );
	}

	$autoloader = new $autoloader_class();
	foreach ( $roots as [ $prefix, $source ] ) {
		$autoloader->add_namespace( $prefix, $source );
	}
	$autoloader->register();

	$failures = [];
	sort( $names );

	foreach ( $names as $name ) {
		try {
			// class_exists triggers loading for all three declaration kinds. Avoid
			// loading an interface or trait again after it returned false.
			if ( ! class_exists( $name ) && ! interface_exists( $name, false ) && ! trait_exists( $name, false ) ) {
				$failures[] = $name . ': declaration not found';
			}
		} catch ( Throwable $exception ) {
			$failures[] = $name . ': ' . $exception->getMessage();
		}
	}

	if ( [] !== $failures ) {
		$fail( "Bundled autoloader failures:\n" . implode( "\n", $failures ) );
	}

	echo 'Bundled autoloader loaded all ' . count( $names ) . " source declarations.\n";
} )();
