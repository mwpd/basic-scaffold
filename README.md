# MWPD Basic Plugin Scaffold

A zero-dependency, object-oriented starting point for WordPress plugins, written
as the companion code to the *Modern WordPress Plugin Development* book.

## Why this architecture

WordPress plugins rarely start messy—they grow messy. Every feature has to hook
in at a different point in the request, under different conditions. Written the
usual way, each new feature adds more nested `is_admin()` checks, globals, and
hook tangles that have to account for everything already there. Complexity grows
faster than the codebase.

This scaffold keeps complexity **linear**. Every concern is its own **service**
that declares, in isolation, where and when it participates in WordPress. The
plugin infrastructure reads those declarations and orchestrates the lifecycle
for you. Adding a feature means adding one self-contained service—not threading
another condition through existing code.

![Comparison between a tangled traditional WordPress plugin and the MWPD linear service architecture](docs/images/linear-complexity.jpg)

## How services work

Each lifecycle question is a small capability interface in `src/Infrastructure/`.
A service implements only the ones it needs:

- **`Conditional`** — run only when `is_needed()` returns `true` for the current request.
- **`Delayed`** — wait for a specific WordPress action (such as `wp`) and priority.
- **`HasDependencies`** — wait until required services are registered first.
- **`Registerable`** — attach actions and filters through the injected `Hooks` collaborator.
- **`HasAssets`** — declare scripts and styles per context (front end, admin, editor, login).
- **Lifecycle interfaces** — `Activateable`, `Deactivateable`, and multisite-aware `Site*` / `Network*` interfaces for activation, deactivation, new/deleted sites, and uninstalling.

```php
final class SampleLoopService implements Service, Registerable, Conditional, Delayed {

	use DefaultRegistrationPriority;

	private Hooks $hooks;

	public function __construct( Hooks $hooks ) {
		$this->hooks = $hooks;
	}

	public static function is_needed(): bool {
		return \is_singular();             // Checked before the service is built
	}

	public static function get_registration_action(): string {
		return 'wp';                       // Waits until the main query has run
	}

	public function register(): void {
		$this->hooks->add_filter( 'the_content', [ $this, 'prepend_post_header' ] );
	}

	// …
}
```

Because `is_needed()` and `get_registration_action()` are static, the plugin
**decides before it builds**. On a front-end request, admin-only services are
never even instantiated—each request only pays for the services it actually
uses. An optional Query Monitor panel (`ObservesRegistration`) can show every
registered, skipped, and waiting service per request, with zero overhead when
turned off.

![Request timeline showing an unneeded admin service skipped before instantiation while a delayed frontend service waits for the wp hook](docs/images/decide-before-you-build.jpg)

## SOLID inside, WordPress at the edges

The scaffold avoids turning WordPress into an unfamiliar framework while still
keeping your domain code clean, strict, and unit-testable without WordPress:

- **One composition root** ([`src/BasicScaffoldPlugin.php`](src/BasicScaffoldPlugin.php))
  wires services, interface bindings, shared instances, and factories in one
  place—no singletons, no globals, and no service locators.
- **Replaceable defaults out of the box (poka-yoke)** — a simple built-in
  injector, service container, view factory, and hooks wrapper work with zero
  configuration and can be swapped behind their interfaces in one line.
- **Safe boundaries** — untrusted WordPress data is validated and typed at
  entry, and views escape output by default inside an isolated scope with
  scoped child-theme and parent-theme overrides.

![Diagram of a clean SOLID core with composition root and replaceable default sockets separated from WordPress by input validation and auto-escaping view boundaries](docs/images/solid-core-and-edges.jpg)

## Built not to take down your site

Inside the plugin, every failure is a typed SPL exception—never silent `false`
returns or `WP_Error` leaks. At runtime boundaries (service registration,
guarded hook callbacks via `Hooks`, asset loading, and views), `ExceptionBoundary`
applies two clear behaviors:

- **`WP_DEBUG` on** — exceptions surface immediately and loudly so developers
  see the exact failure and cause.
- **`WP_DEBUG` off** — the failing service, callback, or view is isolated and
  degrades gracefully (filters return unmodified content; failed views render
  nothing) so the rest of the site keeps running.

![Diagram showing an internal exception hitting ExceptionBoundary and splitting into loud failure when WP_DEBUG is on versus isolated graceful degradation keeping the page intact when WP_DEBUG is off](docs/images/exception-boundary.jpg)

## Built for real WordPress production

- **Zero runtime dependencies.** Runs on PHP 7.4+ and WordPress 6.0+ alone—no
  production `composer install` and no build step. Composer is used for
  development tooling, and the bundled `Autoloader` takes over automatically
  when `vendor/` is absent.
- **Single-site and multisite lifecycle.** Scoped, idempotent interfaces cover
  single-site and network activation/deactivation, new and deleted sites, and
  uninstall cleanup through a static bridge (`src/BasicScaffoldUninstallHook.php`)
  rather than a separate `uninstall.php`.
- **Self-enforcing architecture.** PHPUnit, PHPStan at `max`, Psalm, WordPress
  Coding Standards, PHPCompatibility, and dedicated architecture rules run in
  CI. When code breaks a principle, the check explains *what to do instead* and
  points directly to the recipe in [docs/patterns.md](docs/patterns.md).

## Used in production

The architecture in this scaffold powers two of Google's WordPress plugins. Each
keeps its own adapted copy of the infrastructure, and fixes proven there flow
back into this scaffold.

| Plugin | Active installs | Infrastructure |
| --- | --- | --- |
| [AMP](https://wordpress.org/plugins/amp/): the official AMP plugin for WordPress | ![AMP active installs](https://img.shields.io/wordpress/plugin/installs/amp) | [`src/Infrastructure`](https://github.com/ampproject/amp-wp/tree/develop/src/Infrastructure) |
| [Web Stories](https://wordpress.org/plugins/web-stories/): Google's visual storytelling plugin | ![Web Stories active installs](https://img.shields.io/wordpress/plugin/installs/web-stories) | [`includes/Infrastructure`](https://github.com/GoogleForCreators/web-stories-wp/tree/main/includes/Infrastructure) |

## Requirements

- PHP 7.4 or later
- WordPress 6.0 or later

## Getting started

1. Create your own repository with **Use this template** on GitHub, or:

   ```sh
   gh repo create my-plugin --template mwpd/basic-scaffold
   ```

2. Preview and apply the automated rename with the zero-dependency scaffolding
   script (`scripts/scaffold.php`, runs on plain PHP 7.4+ before
   `composer install`; add `--strip-samples` to remove `src/SampleSubsystem/`,
   sample views, sample assets, and sample-only tests right away):

   ```sh
   php scripts/scaffold.php --namespace="Acme\\MyPlugin" --slug="my-plugin"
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

3. If you kept the samples, replace `src/SampleSubsystem/` and the sample views
   in `views/` (keeping `views/query-monitor-registration.php`) with your own
   services, and declare them in `BasicScaffoldPlugin::get_service_classes()`.

<details>
<summary>Prefer to rename the template by hand?</summary>

Update the following locations:

- The plugin header and file name in `basic-scaffold.php` (including the text
  domain), plus `<file>` / `paths` entries in `phpcs.xml.dist`, `psalm.xml`,
  `phpstan.neon.dist`, and `RepositoryLayout::BOOTSTRAP` in
  `tests/php/Architecture/RepositoryLayout.php`.
- The `MWPD\BasicScaffold` namespace in `src/`, `tests/`, `views/`, the
  `autoload` and `autoload-dev` sections of `composer.json`, `phpcs.xml.dist`,
  `tests/php/PHPStan/rules.neon`, and the package `name` in `composer.json`
  (`scripts/check-bundled-autoloader.php`, `scripts/snapshot-infrastructure-api.php`,
  and `composer-dependency-analyser.php` discover your namespace from
  `composer.json` automatically).
- The namespaces, bootstrap path, composition-root classes, and all
  `prefixedNames` / `prefixedDeclarations` entries under
  `parameters.architecture` and `universalObjectCratesClasses` in
  `phpstan.neon.dist`, so the [architecture rules](docs/architecture-rules.md)
  check your code.
- `BasicScaffoldPlugin`, `BasicScaffoldPluginFactory`,
  `BasicScaffoldUninstallHook`, and `BasicScaffoldException`, plus
  `RepositoryLayout::COMPOSITION_ROOT`.
- The `HOOK_PREFIX`, `SERVICE_PREFIX`, `VIEW_OVERRIDE_DIRECTORY`,
  `REGISTRATION_PANEL_SLUG`, and `REGISTRATION_PANEL_TITLE` constants in
  `src/BasicScaffoldPlugin.php` (themes override views under
  `<theme>/<VIEW_OVERRIDE_DIRECTORY>/views/`, and scoped view test fixtures
  under `tests/php/Fixture/views/scoped/` mirror that directory).

</details>

## Development

```sh
composer install
composer verify               # full bar: bundled autoloader + test + lint
composer test                 # unit, integration and architecture tests
composer lint                 # PHPCS, PHPStan (max), Psalm, PHPStan rule tests
composer test:wp              # opt-in smoke tests against WordPress core + MySQL
composer scaffold -- --help   # preview/apply template renaming into a new plugin
```

Psalm 5 supports PHP up to 8.3, so run `composer lint` on PHP 8.3.
`.github/workflows/ci.yml` is the reference environment.

## Documentation & contributing

- [Quick-reference index](docs/index.md) — map any need or capability to its file.
- [Design principles](docs/design-principles.md) — the rationale behind every architectural choice.
- [Patterns](docs/patterns.md) — copy-ready recipes ("I need to …") that pass every check.
- [Architecture rules](docs/architecture-rules.md) — every automated check and its fix.
- [GitHub issues](https://github.com/mwpd/basic-scaffold/issues),
  [GitHub process](docs/process/github.md), and [`AGENTS.md`](AGENTS.md) — how
  work is planned and contributed.

## License

[MIT](LICENSE)
