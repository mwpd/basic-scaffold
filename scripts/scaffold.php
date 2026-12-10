<?php
/**
 * Rename this template repository into a plugin of your own.
 *
 *   php scripts/scaffold.php --namespace="Acme\WidgetEngine" --slug="widget-engine"
 *   php scripts/scaffold.php --namespace="Acme\WidgetEngine" --slug="widget-engine" --apply
 *   php scripts/scaffold.php --namespace="Acme\WidgetEngine" --slug="widget-engine" --strip-samples --apply
 *
 * A dry run is the default so you can review the derived identifiers and file
 * changes before anything on disk is modified. Pass --apply to write changes.
 *
 * Runs on plain PHP 7.4+ with no Composer or WordPress dependencies.
 */

declare( strict_types=1 );

( static function (): void {
	$fail = static function ( string $message ): void {
		fwrite( STDERR, $message . PHP_EOL );
		exit( 1 );
	};

	$usage = static function (): string {
		return implode(
			PHP_EOL,
			[
				'Usage:',
				'  php scripts/scaffold.php --namespace="Vendor\\Plugin" --slug="my-plugin" [options]',
				'',
				'Required:',
				'  --namespace=<NS>           Root PHP namespace with at least two segments (e.g. Acme\\WidgetEngine)',
				'  --slug=<slug>              Plugin slug and bootstrap filename stem (e.g. widget-engine)',
				'',
				'Optional (derived automatically when omitted):',
				'  --name=<title>             Human-readable plugin name (default: title-cased slug)',
				'  --package=<vendor/pkg>     Composer package name (default: <vendor>/<slug>)',
				'  --class-prefix=<Pascal>    Prefix for <Prefix>Plugin, <Prefix>PluginFactory,',
				'                             <Prefix>UninstallHook, and <Prefix>Exception',
				'  --text-domain=<slug>       WordPress text domain (default: <slug>)',
				'  --view-override-dir=<dir>  Theme view override directory (default: <slug>)',
				'  --hook-prefix=<prefix>     Hook prefix ending with "." (default: <vendor>.<plugin>.)',
				'  --service-prefix=<prefix>  Service prefix ending with "." (default: same as --hook-prefix)',
				'  --snake-prefix=<prefix>    Snake-case prefix ending with "_" for options, meta, transients,',
				'                             shortcodes, cron, settings, ajax (default: <vendor>_<plugin>_)',
				'  --kebab-prefix=<prefix>    Kebab-case prefix ending with "-" for assets, admin pages,',
				'                             CSS/data attributes, and QM panel slug (default: <vendor>-<plugin>-)',
				'  --short-prefix=<prefix>    Short prefix ending with "_" (<= 12 chars) for postTypes/taxonomies',
				'  --rest-prefix=<prefix>     REST route namespace prefix (default: <package>)',
				'  --author=<name>            Plugin author name (updates header and composer.json)',
				'  --author-email=<email>     Author email (updates header and composer.json)',
				'  --author-uri=<url>         Author URI (updates header)',
				'  --plugin-uri=<url>         Plugin URI (updates header)',
				'  --description=<text>       Plugin description (updates header and composer.json)',
				'  --strip-samples            Remove SampleSubsystem, sample views, sample assets, and sample tests',
				'  --target=<dir>             Repository directory to scaffold (default: repository root)',
				'  --apply                    Apply changes on disk (default is a dry run)',
				'  --help                     Show this message',
			]
		);
	};

	$camel_to_snake = static function ( string $value ): string {
		$converted = (string) preg_replace( '/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '_', $value );

		return strtolower( $converted );
	};

	$long_options = [
		'namespace:',
		'slug:',
		'name:',
		'package:',
		'class-prefix:',
		'text-domain:',
		'view-override-dir:',
		'hook-prefix:',
		'service-prefix:',
		'snake-prefix:',
		'kebab-prefix:',
		'short-prefix:',
		'rest-prefix:',
		'author:',
		'author-email:',
		'author-uri:',
		'plugin-uri:',
		'description:',
		'strip-samples',
		'target:',
		'apply',
		'help',
	];

	$optind  = 0;
	$options = getopt( '', $long_options, $optind );
	if ( false === $options ) {
		$fail( "Could not parse CLI options.\n\n" . $usage() );
	}

	if ( isset( $options['help'] ) ) {
		echo $usage() . PHP_EOL;
		exit( 0 );
	}

	$argv_list = isset( $GLOBALS['argv'] ) && is_array( $GLOBALS['argv'] ) ? $GLOBALS['argv'] : [];
	if ( $optind < count( $argv_list ) ) {
		$unexpected = implode( ' ', array_slice( $argv_list, $optind ) );
		$fail( "Unexpected argument(s): {$unexpected}\n\n" . $usage() );
	}

	$option_string = static function ( string $key ) use ( $options, $fail ): ?string {
		if ( ! array_key_exists( $key, $options ) ) {
			return null;
		}
		if ( ! is_string( $options[ $key ] ) ) {
			$fail( "Option --{$key} may only be specified once." );
		}

		return trim( $options[ $key ] );
	};

	$raw_namespace = $option_string( 'namespace' );
	$slug          = $option_string( 'slug' );

	if ( null === $raw_namespace || '' === $raw_namespace ) {
		$fail( "Missing required option --namespace.\n\n" . $usage() );
	}
	if ( null === $slug || '' === $slug ) {
		$fail( "Missing required option --slug.\n\n" . $usage() );
	}

	// Accept single or double backslashes regardless of shell quoting.
	$root_namespace = (string) preg_replace( '/\\\\+/', '\\', trim( $raw_namespace, '\\' ) );
	if ( ! preg_match( '/^[A-Z][A-Za-z0-9_]*(?:\\\\[A-Z][A-Za-z0-9_]*)+$/', $root_namespace ) ) {
		$fail(
			"Invalid --namespace '{$raw_namespace}'. Use at least two PascalCase PHP namespace segments,"
			. ' for example Acme\\WidgetEngine.'
		);
	}
	if ( 0 === strcasecmp( $root_namespace, 'MWPD\\BasicScaffold' ) ) {
		$fail( 'Choose a new --namespace different from MWPD\\BasicScaffold.' );
	}

	if ( ! preg_match( '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $slug ) ) {
		$fail( "Invalid --slug '{$slug}'. Use lowercase letters, digits, and single hyphens (e.g. widget-engine)." );
	}
	if ( 'basic-scaffold' === $slug ) {
		$fail( 'Choose a new --slug different from basic-scaffold.' );
	}

	$ns_parts     = explode( '\\', $root_namespace );
	$vendor_snake = $camel_to_snake( $ns_parts[0] );
	$vendor_kebab = str_replace( '_', '-', $vendor_snake );
	$plugin_parts = array_slice( $ns_parts, 1 );
	$plugin_snake = implode( '_', array_map( $camel_to_snake, $plugin_parts ) );
	$plugin_kebab = str_replace( '_', '-', $plugin_snake );

	$default_name = ucwords( str_replace( '-', ' ', $slug ) );
	$name         = $option_string( 'name' ) ?? $default_name;
	if ( '' === $name ) {
		$fail( '--name cannot be empty.' );
	}

	$package = $option_string( 'package' ) ?? ( $vendor_kebab . '/' . $slug );
	if ( ! preg_match( '/^[a-z0-9](?:[_.-]?[a-z0-9]+)*\/[a-z0-9](?:[_.-]?[a-z0-9]+)*$/', $package ) ) {
		$fail( "Invalid --package '{$package}'. Use a valid Composer vendor/package name." );
	}
	if ( 'mwpd/basic-scaffold' === $package ) {
		$fail( 'Choose a new --package different from mwpd/basic-scaffold.' );
	}

	$last_segment = (string) end( $ns_parts );
	if ( strlen( $last_segment ) > 6 && 'Plugin' === substr( $last_segment, -6 ) ) {
		$default_class_prefix = substr( $last_segment, 0, -6 );
	} elseif ( 'Plugin' === $last_segment ) {
		$default_class_prefix = $ns_parts[0];
	} else {
		$default_class_prefix = $last_segment;
	}
	$class_prefix = $option_string( 'class-prefix' ) ?? $default_class_prefix;
	if ( ! preg_match( '/^[A-Z][A-Za-z0-9_]*$/', $class_prefix ) ) {
		$fail( "Invalid --class-prefix '{$class_prefix}'. Use a valid PascalCase PHP identifier." );
	}
	if ( 'BasicScaffold' === $class_prefix ) {
		$fail( 'Choose a new --class-prefix different from BasicScaffold.' );
	}

	$text_domain = $option_string( 'text-domain' ) ?? $slug;
	if ( ! preg_match( '/^[a-z][a-z0-9-]*$/', $text_domain ) ) {
		$fail( "Invalid --text-domain '{$text_domain}'. Use lowercase letters, digits, and hyphens." );
	}

	$view_override_dir = $option_string( 'view-override-dir' ) ?? $slug;
	if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]*$/', $view_override_dir ) ) {
		$fail( "Invalid --view-override-dir '{$view_override_dir}'. Use lowercase letters, digits, hyphens, or underscores." );
	}

	$hook_prefix = $option_string( 'hook-prefix' ) ?? ( $vendor_snake . '.' . $plugin_snake . '.' );
	if ( ! preg_match( '/^[a-z][a-z0-9_.-]*\.$/', $hook_prefix ) ) {
		$fail( "Invalid --hook-prefix '{$hook_prefix}'. Start with a lowercase letter and end with '.'." );
	}

	$service_prefix = $option_string( 'service-prefix' ) ?? $hook_prefix;
	if ( ! preg_match( '/^[a-z][a-z0-9_.-]*\.$/', $service_prefix ) ) {
		$fail( "Invalid --service-prefix '{$service_prefix}'. Start with a lowercase letter and end with '.'." );
	}

	$snake_prefix = $option_string( 'snake-prefix' ) ?? ( $vendor_snake . '_' . $plugin_snake . '_' );
	if ( ! preg_match( '/^[a-z][a-z0-9_]*_$/', $snake_prefix ) ) {
		$fail( "Invalid --snake-prefix '{$snake_prefix}'. Use lowercase letters, digits, and underscores, ending with '_'." );
	}

	$kebab_prefix = $option_string( 'kebab-prefix' ) ?? ( $vendor_kebab . '-' . $plugin_kebab . '-' );
	if ( ! preg_match( '/^[a-z][a-z0-9-]*-$/', $kebab_prefix ) ) {
		$fail( "Invalid --kebab-prefix '{$kebab_prefix}'. Use lowercase letters, digits, and hyphens, ending with '-'." );
	}

	$vendor_short = substr( preg_replace( '/[^a-z0-9]/', '', $vendor_snake ) ?? $vendor_snake, 0, 4 );
	$initials     = '';
	foreach ( explode( '_', $plugin_snake ) as $word ) {
		if ( '' !== $word ) {
			$initials .= $word[0];
		}
	}
	$initials             = substr( $initials, 0, 4 );
	$default_short_prefix = $vendor_short . '_' . ( '' !== $initials ? $initials : 'p' ) . '_';
	$short_prefix         = $option_string( 'short-prefix' ) ?? $default_short_prefix;
	if ( ! preg_match( '/^[a-z][a-z0-9_]*_$/', $short_prefix ) || strlen( $short_prefix ) > 12 ) {
		$fail(
			"Invalid --short-prefix '{$short_prefix}'. Use lowercase letters, digits, and underscores,"
			. " ending with '_', at most 12 characters so post types stay within WordPress's 20-character limit."
		);
	}

	$rest_prefix = $option_string( 'rest-prefix' ) ?? $package;
	if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]*(?:\/[a-z0-9][a-z0-9_-]*)*$/', $rest_prefix ) ) {
		$fail( "Invalid --rest-prefix '{$rest_prefix}'. Use lowercase path segments such as vendor/plugin." );
	}

	$author        = $option_string( 'author' );
	$author_email  = $option_string( 'author-email' );
	$author_uri    = $option_string( 'author-uri' );
	$plugin_uri    = $option_string( 'plugin-uri' );
	$description   = $option_string( 'description' );
	$strip_samples = isset( $options['strip-samples'] );
	$apply         = isset( $options['apply'] );

	$target_arg = $option_string( 'target' ) ?? dirname( __DIR__ );
	$target     = realpath( $target_arg );
	if ( false === $target || ! is_dir( $target ) ) {
		$fail( "Target directory does not exist: {$target_arg}" );
	}

	// Guard against running against an already-scaffolded or unrelated directory.
	$composer_path = $target . '/composer.json';
	if (
		! is_file( $target . '/basic-scaffold.php' )
		|| ! is_file( $target . '/src/BasicScaffoldPlugin.php' )
		|| ! is_readable( $composer_path )
	) {
		$fail( "Target {$target} does not look like an unscaffolded mwpd/basic-scaffold repository." );
	}

	$composer_data = json_decode( (string) file_get_contents( $composer_path ), true );
	if (
		! is_array( $composer_data )
		|| ! is_array( $composer_data['autoload']['psr-4'] ?? null )
		|| ! array_key_exists( 'MWPD\\BasicScaffold\\', $composer_data['autoload']['psr-4'] )
	) {
		$fail(
			"Target {$target}/composer.json does not declare MWPD\\BasicScaffold\\ under autoload.psr-4."
			. ' Has this repository already been scaffolded?'
		);
	}

	$config = [
		'namespace'         => $root_namespace,
		'namespace_doubled' => str_replace( '\\', '\\\\', $root_namespace ),
		'slug'              => $slug,
		'name'              => $name,
		'package'           => $package,
		'class_prefix'      => $class_prefix,
		'text_domain'       => $text_domain,
		'view_override_dir' => $view_override_dir,
		'hook_prefix'       => $hook_prefix,
		'service_prefix'    => $service_prefix,
		'snake_prefix'      => $snake_prefix,
		'title_snake'       => implode(
			'_',
			array_map( 'ucfirst', explode( '_', rtrim( $snake_prefix, '_' ) ) )
		) . '_',
		'kebab_prefix'      => $kebab_prefix,
		'short_prefix'      => $short_prefix,
		'rest_prefix'       => $rest_prefix,
		'author'            => $author,
		'author_email'      => $author_email,
		'author_uri'        => $author_uri,
		'plugin_uri'        => $plugin_uri,
		'description'       => $description,
		'strip_samples'     => $strip_samples,
	];

	// File and directory renames (only include ones present in the target).
	$candidate_renames = [
		'basic-scaffold.php'                                                  => $slug . '.php',
		'src/BasicScaffoldPlugin.php'                                         => 'src/' . $class_prefix . 'Plugin.php',
		'src/BasicScaffoldPluginFactory.php'                                  => 'src/' . $class_prefix . 'PluginFactory.php',
		'src/BasicScaffoldUninstallHook.php'                                  => 'src/' . $class_prefix . 'UninstallHook.php',
		'src/Exception/BasicScaffoldException.php'                            => 'src/Exception/' . $class_prefix . 'Exception.php',
		'tests/php/Fixture/views/scoped/child_theme/basic-scaffold'           => 'tests/php/Fixture/views/scoped/child_theme/' . $view_override_dir,
		'tests/php/Fixture/views/scoped/parent_theme/basic-scaffold'          => 'tests/php/Fixture/views/scoped/parent_theme/' . $view_override_dir,
		'tests/php/PHPStan/Fixture/PluginFactoryOnlyAtEdges/basic-scaffold.php' => 'tests/php/PHPStan/Fixture/PluginFactoryOnlyAtEdges/' . $slug . '.php',
	];

	$renames = [];
	foreach ( $candidate_renames as $from => $to ) {
		if ( $from === $to ) {
			continue;
		}
		if ( file_exists( $target . '/' . $from ) ) {
			if ( file_exists( $target . '/' . $to ) ) {
				$fail( "Rename destination already exists: {$to}" );
			}
			$renames[ $from ] = $to;
		}
	}

	$sample_deletions = [];
	if ( $strip_samples ) {
		$candidate_deletions = [
			'src/SampleSubsystem/MainLoop.php',
			'src/SampleSubsystem/PostHeader.php',
			'src/SampleSubsystem/QueriedPostHeader.php',
			'src/SampleSubsystem/SampleBackendService.php',
			'src/SampleSubsystem/SampleLoopService.php',
			'src/SampleSubsystem/WordPressMainLoop.php',
			'views/test-backend-service.php',
			'views/test-loop-service.php',
			'assets/css/sample-loop-service.css',
			'assets/js/sample-backend-service.js',
			'tests/php/Unit/QueriedPostHeaderTest.php',
			'tests/php/Unit/WordPressMainLoopTest.php',
			'tests/php/Integration/SampleAssetsTest.php',
			'tests/php/Integration/SampleBackendServiceTest.php',
			'tests/php/Integration/SampleLoopServiceTest.php',
		];

		foreach ( $candidate_deletions as $relative ) {
			if ( is_file( $target . '/' . $relative ) ) {
				$sample_deletions[] = $relative;
			}
		}
	}

	$deleted_lookup = array_flip( $sample_deletions );

	$text_extensions = [
		'php'  => true,
		'md'   => true,
		'txt'  => true,
		'json' => true,
		'neon' => true,
		'xml'  => true,
		'dist' => true,
		'yml'  => true,
		'yaml' => true,
		'css'  => true,
		'js'   => true,
		'ts'   => true,
		'html' => true,
		'svg'  => true,
		'sh'   => true,
		'ini'  => true,
	];

	$skipped_dirs = [ '.git', 'vendor', 'node_modules' ];

	$collect_files = static function ( string $root ) use ( $skipped_dirs ): array {
		$result   = [];
		$iterator = new RecursiveIteratorIterator(
			new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
				static function ( SplFileInfo $current ) use ( $skipped_dirs ): bool {
					if ( $current->isDir() && in_array( $current->getFilename(), $skipped_dirs, true ) ) {
						return false;
					}

					return true;
				}
			)
		);

		foreach ( $iterator as $file ) {
			if ( $file instanceof SplFileInfo && $file->isFile() ) {
				$relative = substr( str_replace( '\\', '/', $file->getPathname() ), strlen( str_replace( '\\', '/', $root ) ) + 1 );
				$result[] = $relative;
			}
		}

		sort( $result );

		return $result;
	};

	$transform_composer = static function ( string $contents ) use ( $config ): string {
		$decoded = json_decode( $contents, true );
		if ( ! is_array( $decoded ) ) {
			return $contents;
		}

		$decoded['name'] = $config['package'];
		if ( null !== $config['description'] && '' !== $config['description'] ) {
			$decoded['description'] = $config['description'];
		}
		if ( null !== $config['author'] || null !== $config['author_email'] ) {
			$author_entry = [];
			if ( null !== $config['author'] && '' !== $config['author'] ) {
				$author_entry['name'] = $config['author'];
			} elseif ( is_string( $decoded['authors'][0]['name'] ?? null ) ) {
				$author_entry['name'] = $decoded['authors'][0]['name'];
			}
			if ( null !== $config['author_email'] && '' !== $config['author_email'] ) {
				$author_entry['email'] = $config['author_email'];
			} elseif ( is_string( $decoded['authors'][0]['email'] ?? null ) ) {
				$author_entry['email'] = $decoded['authors'][0]['email'];
			}
			if ( [] !== $author_entry ) {
				$decoded['authors'] = [ $author_entry ];
			}
		}

		foreach ( [ 'autoload', 'autoload-dev' ] as $section ) {
			if ( ! is_array( $decoded[ $section ]['psr-4'] ?? null ) ) {
				continue;
			}
			$updated_psr4 = [];
			foreach ( $decoded[ $section ]['psr-4'] as $prefix => $dir ) {
				$new_prefix                  = str_replace(
					'MWPD\\BasicScaffold\\',
					$config['namespace'] . '\\',
					(string) $prefix
				);
				$updated_psr4[ $new_prefix ] = $dir;
			}
			$decoded[ $section ]['psr-4'] = $updated_psr4;
		}

		return json_encode(
			$decoded,
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		) . "\n";
	};

	$transform_bootstrap_headers = static function ( string $contents ) use ( $config ): string {
		$contents = (string) preg_replace(
			'/^( \* Plugin Name:\s+).*$/m',
			'$1' . $config['name'],
			$contents
		);
		$contents = (string) preg_replace(
			'/^( \* Text Domain:\s+).*$/m',
			'$1' . $config['text_domain'],
			$contents
		);
		if ( null !== $config['description'] && '' !== $config['description'] ) {
			$contents = (string) preg_replace(
				'/^( \* Description:\s+).*$/m',
				'$1' . $config['description'],
				$contents
			);
		}
		if ( null !== $config['plugin_uri'] && '' !== $config['plugin_uri'] ) {
			$contents = (string) preg_replace(
				'/^( \* Plugin URI:\s+).*$/m',
				'$1' . $config['plugin_uri'],
				$contents
			);
		}
		if ( null !== $config['author'] || null !== $config['author_email'] ) {
			$author_line = $config['author'] ?? 'Plugin Author';
			if ( null !== $config['author_email'] && '' !== $config['author_email'] ) {
				$author_line .= ' <' . $config['author_email'] . '>';
			}
			$contents = (string) preg_replace(
				'/^( \* Author:\s+).*$/m',
				'$1' . $author_line,
				$contents
			);
		}
		if ( null !== $config['author_uri'] && '' !== $config['author_uri'] ) {
			$contents = (string) preg_replace(
				'/^( \* Author URI:\s+).*$/m',
				'$1' . $config['author_uri'],
				$contents
			);
		}

		return $contents;
	};

	$transform_generic = static function ( string $relative, string $contents ) use ( $config ): string {
		// File-specific pre-passes before general token replacements.
		if ( 'phpstan.neon.dist' === $relative ) {
			$contents = str_replace(
				'prefix: mwpd/basic-scaffold',
				'prefix: ' . $config['rest_prefix'],
				$contents
			);
			$contents = str_replace(
				'MWPD\\BasicScaffold\\basic-scaffold',
				$config['namespace'] . '\\' . $config['slug'],
				$contents
			);
		}

		if ( 'basic-scaffold.php' === $relative ) {
			$contents = str_replace(
				'Text Domain:  mwpd-basic',
				'Text Domain:  ' . $config['text_domain'],
				$contents
			);
		}

		// Service prefix entries stay distinct when --service-prefix differs from --hook-prefix.
		$ordered_replacements = [
			'MWPD\\\\BasicScaffold'                                       => $config['namespace_doubled'],
			'MWPD\\BasicScaffold'                                         => $config['namespace'],
			'mwpd\\\\basicscaffold'                                       => strtolower( $config['namespace_doubled'] ),
			'mwpd\\basicscaffold'                                         => strtolower( $config['namespace'] ),
			'BasicScaffoldPluginFactory'                                  => $config['class_prefix'] . 'PluginFactory',
			'BasicScaffoldUninstallHook'                                  => $config['class_prefix'] . 'UninstallHook',
			'BasicScaffoldException'                                      => $config['class_prefix'] . 'Exception',
			'BasicScaffoldPlugin'                                         => $config['class_prefix'] . 'Plugin',
			'basic-scaffold.php'                                          => $config['slug'] . '.php',
			"protected const SERVICE_PREFIX = 'mwpd.basic_scaffold.';"    => "protected const SERVICE_PREFIX = '" . $config['service_prefix'] . "';",
			"'mwpd.basic_scaffold.' . ServiceBasedPlugin::INJECTOR_ID"    => "'" . $config['service_prefix'] . "' . ServiceBasedPlugin::INJECTOR_ID",
			"'mwpd.basic_scaffold.injector'"                              => "'" . $config['service_prefix'] . "injector'",
			'mwpd.basic_scaffold.'                                        => $config['hook_prefix'],
			'MWPD_Basic_Scaffold_'                                        => $config['title_snake'],
			'mwpd_basic_scaffold_'                                        => $config['snake_prefix'],
			'mwpd-basic-scaffold-'                                        => $config['kebab_prefix'],
			'mwpd_bs_'                                                    => $config['short_prefix'],
			'Basic Scaffold services'                                     => $config['name'] . ' services',
			'MWPD Basic Plugin Scaffold'                                  => $config['name'],
			'MWPD Basic Scaffold'                                         => $config['name'],
			"'mwpd-basic'"                                                => "'" . $config['text_domain'] . "'",
			'MWPD Boilerplate'                                            => $config['name'],
			'wp-content/plugins/basic-scaffold'                           => 'wp-content/plugins/' . $config['slug'],
		];

		$contents = str_replace(
			array_keys( $ordered_replacements ),
			array_values( $ordered_replacements ),
			$contents
		);

		// Replace package name in prose and config while keeping historical GitHub URLs and template commands intact.
		$contents = (string) preg_replace(
			'~(?<!github\.com/)(?<!--template )mwpd/basic-scaffold~',
			$config['package'],
			$contents
		);

		// Replace remaining standalone view override directory / slug mentions without touching mwpd/basic-scaffold URLs.
		$contents = (string) preg_replace(
			'~(?<!mwpd/)(?<![a-z0-9_-])basic-scaffold(?![a-z0-9_-])~',
			$config['view_override_dir'],
			$contents
		);

		return $contents;
	};

	$strip_samples_from_file = static function ( string $original_relative, string $contents ) use ( $config ): string {
		$plugin_class = $config['class_prefix'] . 'Plugin';
		$ns           = $config['namespace'];

		if ( 'src/BasicScaffoldPlugin.php' === $original_relative ) {
			// Remove SampleSubsystem imports.
			$contents = (string) preg_replace(
				'/^use ' . preg_quote( $ns, '/' ) . '\\\\SampleSubsystem\\\\[^;]+;\n/m',
				'',
				$contents
			);

			// Remove sample entries from get_service_classes().
			$contents = str_replace(
				"\t\t\tself::SAMPLE_BACKEND_SERVICE_ID => SampleBackendService::class,\n"
				. "\t\t\tself::SAMPLE_LOOP_SERVICE_ID    => SampleLoopService::class,\n",
				'',
				$contents
			);

			// Remove sample bindings from get_bindings().
			$contents = (string) preg_replace(
				'/\n\t\t\t\/\*\n\t\t\t \* SampleLoopService asks the main loop.*?'
				. 'PostHeader::class\s*=>\s*QueriedPostHeader::class,\n\n/s',
				"\n",
				$contents
			);

			// Remove sample shared instances from get_shared_instances().
			$contents = str_replace(
				"\t\t\tMainLoop::class,\n\t\t\tPostHeader::class,\n",
				'',
				$contents
			);

			// Remove sample service ID constants.
			$contents = (string) preg_replace(
				'/\tpublic const SAMPLE_BACKEND_SERVICE_ID = [^\n]+\n\n'
				. '\tpublic const SAMPLE_LOOP_SERVICE_ID = [^\n]+\n\n/',
				'',
				$contents
			);

			return $contents;
		}

		if ( 'tests/php/Integration/CompositionRootViewConfigurationTest.php' === $original_relative ) {
			$contents = str_replace(
				[
					"use {$ns}\\SampleSubsystem\\MainLoop;\n",
					"use {$ns}\\SampleSubsystem\\PostHeader;\n",
					"\t\t\t\tMainLoop::class,\n",
					"\t\t\t\tPostHeader::class,\n",
				],
				'',
				$contents
			);

			$contents = str_replace(
				"\t\t\$this->assertStringContainsString(\n"
				. "\t\t\t'Raw value: <b>Plugin</b>',\n"
				. "\t\t\t\$factory->create( 'views/test-backend-service' )->render( [ 'plugin' => 'Plugin' ] )\n"
				. "\t\t);",
				"\t\t\$this->assertStringContainsString(\n"
				. "\t\t\t'Plugin: current state',\n"
				. "\t\t\t\$factory->create( 'views/query-monitor-registration' )->render(\n"
				. "\t\t\t\t[\n"
				. "\t\t\t\t\t'panel_id' => 'qm-test',\n"
				. "\t\t\t\t\t'title'    => 'Plugin',\n"
				. "\t\t\t\t\t'records'  => [],\n"
				. "\t\t\t\t\t'services' => [],\n"
				. "\t\t\t\t]\n"
				. "\t\t\t)\n"
				. "\t\t);",
				$contents
			);

			$contents = str_replace(
				"\t\t\$first_factory->create( 'views/test-backend-service' );\n"
				. "\t\t\$next_factory->create( 'views/test-loop-service' );",
				"\t\t\$first_factory->create( 'views/query-monitor-registration' );\n"
				. "\t\t\$next_factory->create( 'views/query-monitor-registration' );",
				$contents
			);

			return $contents;
		}

		if ( 'tests/php/Integration/QueryMonitorPanelTest.php' === $original_relative ) {
			$contents = str_replace(
				[
					"use {$ns}\\SampleSubsystem\\SampleBackendService;\n",
					"use {$ns}\\SampleSubsystem\\SampleLoopService;\n",
				],
				'',
				$contents
			);

			$contents = (string) preg_replace(
				'/\t\t\$this->assertMatchesRegularExpression\(\n'
				. "\t\t\t'~<code>' \. preg_quote\( " . preg_quote( $plugin_class, '/' ) . '::SAMPLE_BACKEND_SERVICE_ID.*?'
				. 'Awaited actions: wp~s\',\n\t\t\t\$html\n\t\t\);\n/s',
				"\t\t\$this->assertMatchesRegularExpression(\n"
				. "\t\t\t'~<code>' . preg_quote( {$plugin_class}::REGISTRATION_PANEL_ID, '~' ) . '</code>.*?<code>'\n"
				. "\t\t\t\t. preg_quote( RegistrationPanel::class, '~' ) . '</code>.*?Registered~s',\n"
				. "\t\t\t\$html\n"
				. "\t\t);\n",
				$contents
			);

			return $contents;
		}

		if ( 'tests/php/WordPress/BootstrapAndSamplesTest.php' === $original_relative ) {
			$contents = str_replace(
				[
					"use {$ns}\\{$plugin_class};\n",
					"use {$ns}\\SampleSubsystem\\SampleBackendService;\n",
					"use {$ns}\\SampleSubsystem\\SampleLoopService;\n",
					"use WP_Query;\n",
				],
				'',
				$contents
			);

			$contents = (string) preg_replace(
				'/\n\tpublic function test_sample_loop_service_.*$/s',
				"}\n",
				$contents
			);

			return $contents;
		}

		if ( 'tests/php/WordPress/AssetPipelineTest.php' === $original_relative ) {
			$contents = str_replace(
				[
					"use {$ns}\\{$plugin_class};\n",
					"use WP_Query;\n",
				],
				'',
				$contents
			);

			$contents = (string) preg_replace(
				'/\n\tpublic function test_sample_loop_service_.*?(?=\n\tpublic function test_late_service_before_footer_)/s',
				"\n",
				$contents
			);

			$contents = str_replace( 'assets/js/sample-backend-service.js', 'assets/js/smoke.js', $contents );

			return $contents;
		}

		if ( 'tests/php/PHPStan/Rule/CapabilitiesOnServicesRuleTest.php' === $original_relative ) {
			return (string) preg_replace(
				'/\n\tpublic function test_the_sample_services_pass\(\): void \{.*?\n\t\}\n/s',
				"\n",
				$contents
			);
		}

		if ( 'tests/php/PHPStan/Rule/OutputOnlyThroughViewsRuleTest.php' === $original_relative ) {
			return (string) preg_replace(
				'/\n\tpublic function test_the_sample_backend_service_passes\(\): void \{.*?\n\t\}\n/s',
				"\n",
				$contents
			);
		}

		if ( 'tests/php/PHPStan/Rule/QueryContextNeedsDelayRuleTest.php' === $original_relative ) {
			return (string) preg_replace(
				'/\n\tpublic function test_the_sample_loop_service_passes\(\): void \{.*?\n\t\}\n/s',
				"\n",
				$contents
			);
		}

		if ( 'tests/php/PHPStan/Rule/RawIsEscapedRuleTest.php' === $original_relative ) {
			return str_replace(
				"[ \$views . 'test-backend-service.php', \$views . 'test-loop-service.php' ]",
				"[ \$views . 'query-monitor-registration.php' ]",
				$contents
			);
		}

		if ( 0 === strpos( $original_relative, 'docs/' ) && '.md' === substr( $original_relative, -3 ) ) {
			// Replace backticked citations to removed sample files so docs remain readable without failing citation checks.
			$contents = (string) preg_replace(
				'/`((?:src\/SampleSubsystem\/[\w.-]+\.php|views\/test-(?:backend|loop)-service\.php'
				. '|assets\/(?:css\/sample-loop-service\.css|js\/sample-backend-service\.js)'
				. '|tests\/php\/(?:Unit\/(?:QueriedPostHeader|WordPressMainLoop)|Integration\/Sample(?:Assets|BackendService|LoopService))Test\.php)'
				. '(?::[0-9]+(?:-[0-9]+)?)?)`/',
				'$1 (removed sample)',
				$contents
			);

			// Drop line ranges on the shortened composition root file so citations do not point past EOF.
			$contents = (string) preg_replace(
				'/`(src\/' . preg_quote( $plugin_class, '/' ) . '\.php):[0-9]+(?:-[0-9]+)?`/',
				'`$1`',
				$contents
			);

			// Avoid symbol citations to removed sample service ID constants on the composition root.
			$contents = str_replace(
				[
					'`' . $plugin_class . '::SAMPLE_BACKEND_SERVICE_ID`',
					'`' . $plugin_class . '::SAMPLE_LOOP_SERVICE_ID`',
				],
				[
					'`SAMPLE_BACKEND_SERVICE_ID`',
					'`SAMPLE_LOOP_SERVICE_ID`',
				],
				$contents
			);

			return $contents;
		}

		return $contents;
	};

	$resolve_destination = static function ( string $relative ) use ( $renames ): string {
		if ( isset( $renames[ $relative ] ) ) {
			return $renames[ $relative ];
		}
		foreach ( $renames as $from => $to ) {
			if ( 0 === strpos( $relative, $from . '/' ) ) {
				return $to . substr( $relative, strlen( $from ) );
			}
		}

		return $relative;
	};

	$writes = [];
	foreach ( $collect_files( $target ) as $relative ) {
		if ( 'scripts/scaffold.php' === $relative || 'composer.lock' === $relative ) {
			continue;
		}
		if ( isset( $deleted_lookup[ $relative ] ) ) {
			continue;
		}

		$extension = strtolower( pathinfo( $relative, PATHINFO_EXTENSION ) );
		if ( ! isset( $text_extensions[ $extension ] ) ) {
			continue;
		}

		$original = (string) file_get_contents( $target . '/' . $relative );
		$updated  = $original;

		if ( 'composer.json' === $relative ) {
			$updated = $transform_composer( $updated );
		} else {
			$updated = $transform_generic( $relative, $updated );
			if ( 'basic-scaffold.php' === $relative ) {
				$updated = $transform_bootstrap_headers( $updated );
			}
			if ( $strip_samples ) {
				$updated = $strip_samples_from_file( $relative, $updated );
			}
		}

		if ( $updated !== $original ) {
			$writes[ $resolve_destination( $relative ) ] = $updated;
		}
	}

	echo 'Scaffold plan for ' . $target . PHP_EOL;
	echo str_repeat( '-', 60 ) . PHP_EOL;
	$summary = [
		'Namespace'           => $config['namespace'],
		'Slug / bootstrap'    => $config['slug'] . ' (' . $config['slug'] . '.php)',
		'Plugin name'         => $config['name'],
		'Composer package'    => $config['package'],
		'Class prefix'        => $config['class_prefix'] . ' (Plugin, PluginFactory, UninstallHook, Exception)',
		'Text domain'         => $config['text_domain'],
		'View override dir'   => $config['view_override_dir'],
		'Hook prefix'         => $config['hook_prefix'],
		'Service prefix'      => $config['service_prefix'],
		'Snake prefix'        => $config['snake_prefix'],
		'Kebab prefix'        => $config['kebab_prefix'],
		'Short prefix'        => $config['short_prefix'],
		'REST route prefix'   => $config['rest_prefix'],
		'Strip sample code'   => $strip_samples ? 'yes' : 'no',
	];
	foreach ( $summary as $label => $value ) {
		printf( "  %-20s %s\n", $label . ':', $value );
	}
	echo PHP_EOL;

	if ( [] !== $renames ) {
		echo 'Renames (' . count( $renames ) . '):' . PHP_EOL;
		foreach ( $renames as $from => $to ) {
			echo "  rename  {$from} -> {$to}" . PHP_EOL;
		}
		echo PHP_EOL;
	}

	if ( [] !== $sample_deletions ) {
		echo 'Sample files to delete (' . count( $sample_deletions ) . '):' . PHP_EOL;
		foreach ( $sample_deletions as $path ) {
			echo "  delete  {$path}" . PHP_EOL;
		}
		echo PHP_EOL;
	}

	echo 'Files with content updates: ' . count( $writes ) . PHP_EOL;

	if ( ! $apply ) {
		echo PHP_EOL . "Dry run against {$target}. Re-run with --apply to make these changes." . PHP_EOL;
		exit( 0 );
	}

	foreach ( $sample_deletions as $relative ) {
		$absolute = $target . '/' . $relative;
		if ( is_file( $absolute ) && ! unlink( $absolute ) ) {
			$fail( "Could not delete {$relative}." );
		}
	}

	if ( $strip_samples ) {
		foreach ( [ 'src/SampleSubsystem', 'assets/css', 'assets/js', 'assets' ] as $empty_dir ) {
			$absolute = $target . '/' . $empty_dir;
			if ( is_dir( $absolute ) ) {
				$entries = scandir( $absolute );
				if ( is_array( $entries ) && 2 === count( $entries ) ) {
					rmdir( $absolute );
				}
			}
		}
	}

	foreach ( $renames as $from => $to ) {
		$source_path = $target . '/' . $from;
		$dest_path   = $target . '/' . $to;
		$dest_dir    = dirname( $dest_path );
		if ( ! is_dir( $dest_dir ) && ! mkdir( $dest_dir, 0777, true ) && ! is_dir( $dest_dir ) ) {
			$fail( "Could not create directory for {$to}." );
		}
		if ( ! rename( $source_path, $dest_path ) ) {
			$fail( "Could not rename {$from} to {$to}." );
		}
	}

	foreach ( $writes as $relative => $contents ) {
		$absolute = $target . '/' . $relative;
		if ( false === file_put_contents( $absolute, $contents ) ) {
			$fail( "Could not write {$relative}." );
		}
	}

	echo PHP_EOL . 'Applied scaffolding to ' . $target . '.' . PHP_EOL;
	if ( $strip_samples ) {
		echo 'Note: Removed sample services, views, assets, and sample-only tests while keeping views/query-monitor-registration.php.' . PHP_EOL;
	}
	echo 'Next steps: run `composer dump-autoload` (or `composer install`) and `composer verify`.' . PHP_EOL;
} )();
