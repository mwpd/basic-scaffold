# MWPD Basic Plugin Scaffold

An object-oriented starting point for WordPress plugins with zero runtime
dependencies, built around isolated services, explicit boundaries, and
automated architecture checks.

## Why this architecture

Most WordPress plugins become hard to maintain for the same reason: every
feature hooks into WordPress at a different point in the request, under
different conditions. When hooks and conditionals live in shared setup files or
god classes, each new feature has to work around everything already there.
Nested `is_admin()` checks, globals, and singletons pile up, and complexity
grows faster than the codebase.

This scaffold keeps complexity **linear**. Every concern lives in its own
**service** that declares, in isolation, when and where it runs in the
WordPress lifecycle. The infrastructure reads those declarations and wires the
hooks for you. Adding a feature means adding one self-contained service rather
than threading another condition through existing code.

![Comparison between a tangled traditional WordPress plugin and the MWPD linear service architecture](docs/images/linear-complexity.jpg)

## Used in production

This architecture powers two of Google's WordPress plugins. Each keeps its own
adapted copy of the infrastructure, and fixes proven in production flow back
into this scaffold.

| Plugin | Active installs | Infrastructure |
| --- | --- | --- |
| [AMP](https://wordpress.org/plugins/amp/): the official AMP plugin for WordPress | ![AMP active installs](https://img.shields.io/wordpress/plugin/installs/amp) | [`src/Infrastructure`](https://github.com/ampproject/amp-wp/tree/develop/src/Infrastructure) |
| [Web Stories](https://wordpress.org/plugins/web-stories/): Google's visual storytelling plugin | ![Web Stories active installs](https://img.shields.io/wordpress/plugin/installs/web-stories) | [`includes/Infrastructure`](https://github.com/GoogleForCreators/web-stories-wp/tree/main/includes/Infrastructure) |

## How services work

Each lifecycle question is a small capability interface in `src/Infrastructure/`.
A service implements only the ones it actually needs:

- **`Conditional`:** runs only when `is_needed()` returns `true` for the current request.
- **`Delayed`:** waits for a specific WordPress action (such as `wp`) and priority before registering.
- **`HasDependencies`:** waits until required services are registered first.
- **`Registerable`:** attaches actions and filters through the injected `Hooks` collaborator.
- **`HasAssets`:** declares scripts and styles per context (front end, admin, block editor, login).
- **Lifecycle interfaces:** `Activateable`, `Deactivateable`, and multisite-aware `Site*` / `Network*` interfaces for activation, deactivation, new or deleted sites, and uninstalling.

Here is what that looks like in practice:

```php
final class SampleLoopService implements Service, Registerable, Conditional, Delayed {

	use DefaultRegistrationPriority;

	private Hooks $hooks;

	public function __construct( Hooks $hooks ) {
		$this->hooks = $hooks;
	}

	public static function is_needed(): bool {
		return \is_singular();             // Checked before the service is built.
	}

	public static function get_registration_action(): string {
		return 'wp';                       // Waits until the main query has run.
	}

	public function register(): void {
		$this->hooks->add_filter( 'the_content', [ $this, 'prepend_post_header' ] );
	}

	// …
}
```

Because `is_needed()` and `get_registration_action()` are static, the plugin
**decides before it builds**. On a front-end single post request, an admin
service is never instantiated at all, so a request only pays for the services
it uses. Need to see why a service ran or did not run? Add the optional Query
Monitor panel (`ObservesRegistration`); when it is off, registration recording
stays off too.

![Request timeline showing an unneeded admin service skipped before instantiation while a delayed frontend service waits for the wp hook](docs/images/decide-before-you-build.jpg)

## SOLID inside, WordPress at the edges

Good WordPress architecture does not pretend WordPress is Symfony. This
scaffold draws a clear line: strict SOLID design at the service and
infrastructure level, direct WordPress calls behind those interfaces where an
extra abstraction would only get in the way.

- **One composition root:** [`src/BasicScaffoldPlugin.php`](src/BasicScaffoldPlugin.php)
  declares services, interface bindings, shared instances, and factories in one
  place. Singletons, globals, and service locators hide dependencies; keeping
  wiring in one file makes the object graph explicit and easy to unit-test
  without loading WordPress.
- **Poka-yoke defaults:** the built-in injector, service container, view
  factory, and hooks wrapper work out of the box with zero setup. Because each
  sits behind an interface, swapping in a third-party container or custom
  implementation takes one constructor argument or binding.
- **Strict boundaries:** WordPress hands over loosely typed data, so inputs are
  validated and converted to internal types at the edge. On the way out, views
  escape values by default inside an isolated template scope and support
  child-theme and parent-theme overrides scoped to the plugin's own directory.

![Diagram of a clean SOLID core with composition root and replaceable default sockets separated from WordPress by input validation and auto-escaping view boundaries](docs/images/solid-core-and-edges.jpg)

## Fault isolation at runtime

Inside the plugin, errors are typed SPL exceptions, never silent `false`
returns or `WP_Error` objects. Exceptions force failures to be handled rather
than silently ignored, but they should never reach an end user.

At runtime boundaries (service registration, hook callbacks registered through
`Hooks`, asset loading, and view rendering), `ExceptionBoundary` applies two
modes:

- **`WP_DEBUG` on:** exceptions surface immediately with their original cause
  so developers catch problems right away.
- **`WP_DEBUG` off:** the failing service, callback, or view is contained and
  degrades gracefully (a failing filter returns unmodified content; a broken
  view renders nothing) so one broken widget does not white-screen the site.

![Diagram showing an internal exception hitting ExceptionBoundary and splitting into loud failure when WP_DEBUG is on versus isolated graceful degradation keeping the page intact when WP_DEBUG is off](docs/images/exception-boundary.jpg)

## Practical defaults for production

- **Zero runtime dependencies:** PHP 7.4+ and WordPress 6.0+ are all a server
  needs. Composer is strictly a development tool here, not a deployment
  requirement. Copy the plugin directory and activate it: when `vendor/` is
  absent, the bundled `Autoloader` takes over automatically.
- **Single-site and multisite lifecycle:** activation, deactivation, new or
  deleted sites, and uninstalling are all idempotent and modeled through scoped
  interfaces rather than branching on `$network_wide` flags. Uninstalling runs
  through a static bridge (`src/BasicScaffoldUninstallHook.php`) instead of a
  standalone `uninstall.php`.
- **Architecture rules enforced in CI:** PHPUnit, PHPStan at `max`, Psalm,
  WordPress Coding Standards, PHPCompatibility, and custom architecture rules
  run on every change. When code breaks a design principle, the check explains
  what to do instead and points directly to the matching recipe in
  [docs/patterns.md](docs/patterns.md).

## Requirements

- PHP 7.4 or later
- WordPress 6.0 or later

## Getting started

1. Create your own repository with **Use this template** on GitHub, or via the
   GitHub CLI:

   ```sh
   gh repo create my-plugin --template mwpd/basic-scaffold
   ```

2. Preview and apply the automated rename with `scripts/scaffold.php` (runs on
   plain PHP 7.4+ before `composer install`; pass `--strip-samples` to also
   remove `src/SampleSubsystem/`, sample views, sample assets, and sample-only
   tests):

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

3. If you kept the sample code, replace `src/SampleSubsystem/` and the sample
   views in `views/` (keeping `views/query-monitor-registration.php`) with your
   own services, and register them in `BasicScaffoldPlugin::get_service_classes()`.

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

## Documentation and contributing

- [Quick-reference index](docs/index.md): map any need or capability to its file.
- [Design principles](docs/design-principles.md): the rationale behind every architectural choice.
- [Patterns](docs/patterns.md): copy-ready recipes ("I need to ...") that pass every check.
- [Architecture rules](docs/architecture-rules.md): every automated check and its fix.
- [GitHub issues](https://github.com/mwpd/basic-scaffold/issues),
  [GitHub process](docs/process/github.md), and [`AGENTS.md`](AGENTS.md): how
  work is planned and contributed.

## License

[MIT](LICENSE)
