# MWPD Basic Plugin Scaffold

A starting point for WordPress plugins with a clean object-oriented architecture,
written as the companion code to the *Modern WordPress Plugin Development* book.

Plugins hook into WordPress at many points in time, under many conditions. Written
the usual way, every new feature has to account for every existing one, and the
nested conditionals grow with each addition. This scaffold keeps that complexity
linear: every concern is its own **service**, and each service declares where and
when it acts in the WordPress lifecycle through small interfaces. The plugin
infrastructure works out when to trigger what.

```php
final class SampleLoopService implements Service, Registerable, Conditional, Delayed {

	use DefaultRegistrationPriority;   // Registers at priority 10 on its action.

	public static function is_needed(): bool {
		return \is_singular();             // Only on singular views…
	}

	public static function get_registration_action(): string {
		return 'wp';                       // …and only once the query has run.
	}

	public function register(): void {
		\add_filter( 'the_content', [ $this, 'prepend_post_header' ] );
	}

	// …
}
```

## Used in production

The architecture in this scaffold powers two of Google's WordPress plugins. Each
keeps its own adapted copy of the infrastructure, and fixes proven there flow back
into this scaffold.

| Plugin | Active installs | Infrastructure |
| --- | --- | --- |
| [AMP](https://wordpress.org/plugins/amp/): the official AMP plugin for WordPress | ![AMP active installs](https://img.shields.io/wordpress/plugin/installs/amp) | [`src/Infrastructure`](https://github.com/ampproject/amp-wp/tree/develop/src/Infrastructure) |
| [Web Stories](https://wordpress.org/plugins/web-stories/): Google's visual storytelling plugin | ![Web Stories active installs](https://img.shields.io/wordpress/plugin/installs/web-stories) | [`includes/Infrastructure`](https://github.com/GoogleForCreators/web-stories-wp/tree/main/includes/Infrastructure) |

## What you get

- **Services with a declared lifecycle**: `Registerable`, `Conditional`, `Delayed`,
  `HasDependencies`, `Activateable` and `Deactivateable` let each service state when
  it is needed and what it hooks into. Services that a request does not need are
  never even instantiated. Site- and network-scoped interfaces cover multisite
  activation, new and deleted sites, and uninstalling, through a static
  uninstall bridge rather than an `uninstall.php`.
- **Dependency injection** through a single composition root,
  [`src/BasicScaffoldPlugin.php`](src/BasicScaffoldPlugin.php), with a simple
  built-in injector and service container that you can swap for your own.
- **An optional Query Monitor panel** that shows, per request, which services
  were registered, skipped, or still wait for an action or their
  dependencies, and why. It is one service entry away, and off otherwise.
- **Views** with escaping by default and child-theme and parent-theme overrides,
  scoped to a directory of the plugin's own inside the theme.
- **No runtime dependencies.** The plugin needs only PHP and WordPress on the
  server. Composer is used for development tooling, and a bundled autoloader takes
  over when `vendor/` is absent.
- **Strict tooling**: PHPUnit, PHPStan at `max`, Psalm, the WordPress Coding
  Standards and PHPCompatibility, all run in CI.

The reasoning behind all of this is written down in the
[design principles](docs/design-principles.md).

## Requirements

- PHP 7.4 or later
- WordPress 6.0 or later

## Getting started

1. Create your own repository with **Use this template** on GitHub, or
   `gh repo create my-plugin --template mwpd/basic-scaffold`.
2. Preview the automated rename with the zero-dependency scaffolding script
   (`scripts/scaffold.php`, runs on plain PHP 7.4+ before `composer install`):

   ```sh
   php scripts/scaffold.php --namespace="Acme\\MyPlugin" --slug="my-plugin"
   ```

   Pass `--apply` once the derived identifiers look right (and add
   `--strip-samples` if you want to remove `src/SampleSubsystem/`, the sample
   views, sample assets and sample-only tests right away):

   ```sh
   php scripts/scaffold.php --namespace="Acme\\MyPlugin" --slug="my-plugin" --apply
   composer install
   composer verify
   ```

   Run `php scripts/scaffold.php --help` (or `composer scaffold -- --help`) to
   see all prefix and header override flags (`--name`, `--package`,
   `--class-prefix`, `--text-domain`, `--view-override-dir`, `--hook-prefix`,
   `--service-prefix`, `--snake-prefix`, `--kebab-prefix`, `--short-prefix`,
   `--rest-prefix`, `--author`, `--author-email`, `--author-uri`,
   `--plugin-uri`, `--description`).

   If you prefer to rename the template by hand instead of using
   `scripts/scaffold.php`, update:
   - the plugin header and file name in `basic-scaffold.php`, including the text
     domain, plus `<file>` / `paths` entries in `phpcs.xml.dist`, `psalm.xml`,
     `phpstan.neon.dist` and `RepositoryLayout::BOOTSTRAP` in
     `tests/php/Architecture/RepositoryLayout.php`;
   - the `MWPD\BasicScaffold` namespace in `src/`, `tests/`, `views/`, the
     `autoload` and `autoload-dev` sections of `composer.json`, `phpcs.xml.dist`,
     `tests/php/PHPStan/rules.neon`, and the package `name` in `composer.json`
     (`scripts/check-bundled-autoloader.php`, `scripts/snapshot-infrastructure-api.php`
     and `composer-dependency-analyser.php` discover your namespace from
     `composer.json` automatically);
   - the namespaces, bootstrap path, composition-root classes and all
     `prefixedNames` / `prefixedDeclarations` entries under
     `parameters.architecture` and `universalObjectCratesClasses` in
     `phpstan.neon.dist`, so the [architecture rules](docs/architecture-rules.md)
     check your code;
   - `BasicScaffoldPlugin`, `BasicScaffoldPluginFactory`,
     `BasicScaffoldUninstallHook` and `BasicScaffoldException`, plus
     `RepositoryLayout::COMPOSITION_ROOT`;
   - the `HOOK_PREFIX`, `SERVICE_PREFIX`, `VIEW_OVERRIDE_DIRECTORY`,
     `REGISTRATION_PANEL_SLUG` and `REGISTRATION_PANEL_TITLE` constants in
     `src/BasicScaffoldPlugin.php` (themes override views under
     `<theme>/<VIEW_OVERRIDE_DIRECTORY>/views/`, and scoped view test fixtures
     under `tests/php/Fixture/views/scoped/` mirror that directory).
3. If you did not pass `--strip-samples`, replace the sample services in
   `src/SampleSubsystem/` and the sample views in `views/` (keeping
   `views/query-monitor-registration.php`) with your own, and list your
   services in `BasicScaffoldPlugin::get_service_classes()`.

## Development

```sh
composer install
composer verify   # full bar: bundled autoloader + test + lint
composer test     # unit, integration and architecture tests
composer lint     # PHPCS, PHPStan and Psalm, plus the PHPStan rule tests
composer test:wp  # opt-in smoke tests against real WordPress core (needs WP_CORE_DIR and MySQL)
composer scaffold -- --help  # preview/apply template renaming into a new plugin
```

The architecture rules check that new code follows the
[design principles](docs/design-principles.md), and say what to do instead
when it does not. [docs/architecture-rules.md](docs/architecture-rules.md)
lists them.

Psalm 5 supports PHP up to 8.3, so run the lint step on PHP 8.3. CI
(`.github/workflows/ci.yml`) is the reference environment.

## Contributing

Work is planned and tracked in [GitHub issues](https://github.com/mwpd/basic-scaffold/issues),
including work done by coding agents. [`docs/process/github.md`](docs/process/github.md)
describes the labels and the lifecycle of an issue, and [`AGENTS.md`](AGENTS.md)
has the rules every change follows.

## License

[MIT](LICENSE)
