# Design principles

Every technical decision in this scaffold is measured against these principles.
When two implementations both work, pick the one that fits here. When a change
contradicts a principle, stop and get a maintainer ruling on the issue
(`needs: decision`) before writing code.

Plugins generated from this scaffold inherit the same rules. They explain why
the infrastructure has the shape it does, and why certain WordPress habits are
explicitly rejected.

## The core idea: complexity that grows linearly

WordPress plugins hook into many points in time, under many conditions, across
separate subsystems. In a typical plugin, hooks and `is_admin()` or
`is_singular()` checks accumulate in shared setup files. Every new feature has
to account for everything already there, so each addition multiplies the states
that can conflict. Complexity grows exponentially.

This scaffold keeps complexity **linear**. Every concern lives in its own
**service** (or subsystem of services). Each service declares, in isolation,
when and where it acts in the WordPress lifecycle. The infrastructure resolves
those declarations and wires the hooks automatically. Adding a feature means
adding one self-contained service, not threading another conditional through
unrelated code.

![Comparison between a tangled traditional WordPress plugin and the MWPD linear service architecture](images/linear-complexity.jpg)

### What "the WordPress lifecycle" means here

The lifecycle covers everything WordPress executes from request start to
shutdown, plus out-of-band plugin events:

- **Boot:** WordPress loads configuration, must-use plugins, network-activated
  and site-activated plugins (`plugins_loaded`), the active theme
  (`after_setup_theme`), and core initialization (`init`, `wp_loaded`).
- **Routing and output:** depending on the request type (front end, admin,
  AJAX, REST, cron, or WP-CLI), WordPress parses the request and runs the main
  query (`wp`), then produces output through template and rendering hooks
  (`template_redirect`, `wp_head`, `the_content`, `admin_notices`).
- **Shutdown:** WordPress fires `shutdown`, then PHP terminates the request.
- **Plugin lifecycle events:** activation, deactivation (single-site or
  network-wide), site creation and deletion on multisite, uninstall, and
  upgrades.

The same plugin code loads in every one of those contexts. Two WordPress rules
make lifecycle code easy to get wrong:

1. Many conditionals only become meaningful after a specific hook runs
   (`is_singular()`, for example, has no valid answer before `wp`).
2. A hook that has already fired will not fire again.

For full core reference, see the Plugin Handbook on
[hooks](https://developer.wordpress.org/plugins/hooks/),
[activation and deactivation](https://developer.wordpress.org/plugins/plugin-basics/activation-deactivation-hooks/),
[uninstall](https://developer.wordpress.org/plugins/plugin-basics/uninstall-methods/),
and the [action reference](https://developer.wordpress.org/apis/hooks/action-reference/).

### How services map to it

Each lifecycle question is a small capability interface in `src/Infrastructure/`.
A service implements only the ones it needs:

| Lifecycle question | Interface | How the plugin uses it |
| --- | --- | --- |
| Is it needed in this request at all? | `Conditional::is_needed()` | Asked before the service is built; if `false`, the service is never instantiated. Query-dependent conditions must also implement `Delayed` to wait for `wp` or later. |
| When does it hook in? | `Delayed::get_registration_action()`, `Delayed::get_registration_priority()` | Defers registration until that action and priority, or runs immediately if the action already fired. Dependencies that arrive later take precedence over priority. |
| Which services must exist first? | `HasDependencies::get_dependencies()` | Waits until declared dependencies register, or fails with `FailedToResolveDependencies` if they cannot be satisfied. |
| What does it hook into? | `Registerable::register()` | Called once after construction to register actions and filters through `Hooks`. |
| What happens on single-site activation or deactivation? | `Activateable`, `Deactivateable` | Called once in the current site, unless the service implements a scoped interface for the same event. |
| What happens per site or per network on activation or deactivation? | `SiteActivateable`, `NetworkActivateable`, `SiteDeactivateable`, `NetworkDeactivateable` | Called with `SiteContext` in every affected site (switched to) or `NetworkContext` once for the network. Implementing any scoped interface replaces the parameterless call for that event. |
| What happens when a multisite blog is created or deleted? | `SiteInitializable`, `SiteUninitializable` | Called in a new site where the plugin is network-active, and in a site about to be deleted, whenever the plugin is loaded in that request. |
| What happens when the plugin is deleted? | `SiteUninstallable`, `NetworkUninstallable` | Dispatched via the static uninstall bridge in every site, then once per network on multisite (or in the single site on single-site installs). |
| Which scripts and styles does it need? | `HasAssets::get_assets()` | Queried at each enqueue action (front end, admin, block editor, login) once registered, and immediately for actions that already fired. Served via `Assets` using the main file's directory and plugin version. [Pattern](patterns.md#i-need-to-load-a-script-or-style) |
| Does it observe registration decisions? | `ObservesRegistration::observes_registration()` | Checked statically before scheduling any service. When an observer opts in, the plugin records every decision and injects a read-only `RegistrationReport`; otherwise it records nothing. The optional Query Monitor panel uses this. [Pattern](patterns.md#i-need-to-see-why-a-service-did-not-run) |

`ServiceBasedPlugin::register()` (`src/Infrastructure/ServiceBasedPlugin.php`)
hooks only `plugins_loaded` during boot, while `basic-scaffold.php` wires
activation and deactivation. On multisite, registration hooks site creation and
deletion only when a service implements them, hooks enqueue actions only when a
service has assets, and activation stores the static uninstall callback
(`BasicScaffoldUninstallHook::uninstall()` in `src/BasicScaffoldUninstallHook.php`).
Everything else is owned by individual services. `SampleLoopService` shows the
result: it waits for `wp` and runs only on singular views
(`SampleLoopService::is_needed()` and
`SampleLoopService::get_registration_action()` in
`src/SampleSubsystem/SampleLoopService.php`), without any other class knowing
it exists.

![Request timeline showing an unneeded admin service skipped before instantiation while a delayed frontend service waits for the wp hook](images/decide-before-you-build.jpg)

Lifecycle questions are static methods by design so the plugin can **decide
before it builds**. Unneeded services are never instantiated, keeping every
request lean.

When a feature needs a lifecycle point no interface models yet (such as version
upgrades), add a new capability interface to `src/Infrastructure/`. Do not hide
lifecycle branching inside a service. That is why the site- and network-scoped
interfaces exist: services declare where their work belongs instead of checking
`$network_wide`.

![Diagram showing multisite lifecycle dispatch across NetworkActivateable on the main site and SiteRunner iterating SiteActivateable per site, plus SiteInitializable and SiteUninitializable for new or deleted sites](images/multisite-lifecycle.jpg)

## 1. Runs on PHP and WordPress alone

A WordPress plugin should not require a build pipeline just to run on a server.
A plugin built from this scaffold needs PHP and WordPress alone: copy the
directory and activate it, with no production `composer install` and no asset
build step.

Composer is strictly a development tool for tests, static analysis, and coding
standards. `basic-scaffold.php` loads `vendor/autoload.php` when present and
falls back to the bundled `Infrastructure\Autoloader` when it is absent.

In practice:

- **Zero runtime `require` packages:** `composer.json` requires only `php`.
  Nothing in `require-dev` may be referenced at runtime.
- **Both autoloaders stay verified:** class loading must work both with and
  without `vendor/`.
- **Generated plugins make their own call:** a downstream plugin may add
  runtime Composer packages and accept a build step for itself, as noted in
  `basic-scaffold.php`, but the scaffold never forces that cost upfront.

## 2. Self-contained infrastructure, replaceable by design

The scaffold ships minimal, self-contained implementations for its core
infrastructure: dependency injection, service container, view rendering, hooks,
assets, and autoloading. It avoids pulling in third-party runtime packages for
foundational concerns.

Every piece sits behind an interface so you can swap in a heavier third-party
implementation only when a concrete need justifies it:

- **`Injector` and `ServiceContainer`:** implemented by `SimpleInjector`
  (`src/Infrastructure/Injector/SimpleInjector.php`) and `SimpleServiceContainer`
  (`src/Infrastructure/ServiceContainer/SimpleServiceContainer.php`).
  `ServiceBasedPlugin::__construct()` (`src/Infrastructure/ServiceBasedPlugin.php`)
  accepts any implementation and falls back to the built-in defaults. Swapping
  containers changes one constructor call, not the plugin.
- **`ViewFactory`:** bound to `TemplatedViewFactory` in
  `BasicScaffoldPlugin::get_bindings()` (`src/BasicScaffoldPlugin.php`) and
  rebound the same way.

Keep built-in implementations focused and minimal. Add features only when the
scaffold itself requires them, and treat the interfaces as the stable contract.

## 3. Defaults out of the box (poka-yoke)

Clean architecture fails in practice when it requires pages of boilerplate before
anything works. Where a collaborator has an obvious default, that default ships
built in. Using it requires zero configuration; replacing it means passing your
own implementation.

The pattern is a nullable interface constructor parameter with the built-in
implementation as the fallback:

- **`ServiceBasedPlugin::__construct()`** (`src/Infrastructure/ServiceBasedPlugin.php`):
  accepts optional `Injector`, `ServiceContainer`, `SiteRunner`, and
  `InjectorFactory` instances, falling back to `SimpleInjector`,
  `SimpleServiceContainer`, `SynchronousSiteRunner`, and
  `SimpleInjectorFactory`. (Passing a custom injector also requires a matching
  `InjectorFactory` for scoped lifecycle graphs.)
- **`SimpleView::__construct()`** (`src/Infrastructure/View/SimpleView.php`):
  accepts an optional `DebugMode` and falls back to `WordPressDebugMode`, as do
  the view factories that construct views.

The fallback is the only place the default class is named. `SimpleInjector`
honors this contract too: an unconfigured optional interface or abstract-class
parameter falls back to its declared default (typically `null`) so the built-in
fallback runs both for direct construction and through the injector, while an
explicit binding, delegation, shared entry, or argument override takes
precedence and propagates construction errors.

Do not invent defaults when none can be guessed safely. The plugin root
directory is computed once in `BasicScaffoldPlugin::get_delegations()`
(`src/BasicScaffoldPlugin.php`) alongside `BasicScaffoldPlugin::VIEW_OVERRIDE_DIRECTORY`
and passed to view factories as a `ViewConfiguration`. Building a `SimpleView`
or factory outside the composition root without a `ViewConfiguration` throws
`InvalidViewConfiguration` rather than guessing paths. A `TemplatedView` given
explicit locations needs none.

Not every class is a swap point. `TemplatedView` implements WordPress's theme
override cascade (child theme, parent theme, then plugin) scoped to the
plugin's override directory (principle 13). Use it or skip it; changes to
rendering behavior belong in `SimpleView`, which `TemplatedView` inherits.

## 4. SOLID at the top, WordPress at the edges

This is a WordPress plugin architecture, not Symfony wearing a WordPress coat.
It draws a clear boundary between high-level design and edge implementation.

![Diagram of a clean SOLID core with composition root and replaceable default sockets separated from WordPress by input validation and auto-escaping view boundaries](images/solid-core-and-edges.jpg)

**High-level design follows SOLID strictly.** That covers `src/Infrastructure/`,
the composition root, service boundaries, and every shared interface:

- **Single responsibility:** each service owns one concern. The plugin class
  wires services together and implements no features itself.
- **Open/closed:** new behavior arrives as new services and bindings in the
  composition root rather than edits to existing services.
- **Liskov substitution:** any implementation of `Injector`, `ServiceContainer`,
  `ViewFactory`, or `DebugMode` can replace another without callers noticing.
- **Interface segregation:** services opt into small capability interfaces
  (`Registerable`, `Conditional`, `Delayed`, `HasDependencies`, `Activateable`,
  `Deactivateable`) instead of implementing one bloated base contract.
- **Dependency inversion:** high-level code depends on interfaces supplied by
  the injector. `SampleBackendService::__construct()`
  (`src/SampleSubsystem/SampleBackendService.php`) receives a `ViewFactory` and
  never instantiates one.

**Implementation details may talk to WordPress directly.** Behind an interface,
calling core functions and reading WordPress state is fine.
`WordPressDebugMode::is_debug_mode()`
(`src/Infrastructure/Service/WordPressDebugMode.php`) reads `WP_DEBUG` directly
behind `DebugMode`. Use WordPress actions and filters directly instead of
inventing a parallel event bus on top of them.

Rule of thumb: introduce an interface when higher-level code needs decoupling
for unit testing or a second implementation is realistic. Otherwise, call
WordPress.

## 5. One composition root builds the object graph

Every object in the application flow is wired as one tree from a single
composition root. `BasicScaffoldPlugin` (`src/BasicScaffoldPlugin.php`)
declares services, bindings, arguments, shared instances, and delegations.
`ServiceBasedPlugin` turns that declaration into running services through the
injector, using constructor injection throughout.

![Four-tier dependency direction diagram showing Composition Root wiring Feature Subsystems, Infrastructure Interfaces, Concrete Infrastructure, and Exceptions, with Feature Subsystems blocked from depending on Concrete Infrastructure](images/dependency-layers.jpg)

Only two mechanisms defer part of that object graph:

- **Lazy instantiation:** services that do not hook into WordPress immediately
  are stored as `LazilyInstantiatedService` and built on first retrieval
  (`ServiceBasedPlugin::instantiate_service()` in
  `src/Infrastructure/ServiceBasedPlugin.php`). `Conditional` and `Delayed`
  services are not built until their static checks pass.
- **On-demand instantiation:** when an object must be created later or once per
  use, a service receives a factory (such as `ViewFactory`) or the `Injector`
  itself and asks it to construct the object.

**`new` is restricted to three cases:**

1. **Value objects and exceptions:** small immutable values (identifiers,
   validated paths, asset declarations) and exceptions built through their
   named constructors.
2. **Factories:** instantiation is a factory's sole job, so it may call `new`
   internally (`TemplatedViewFactory::create()` in
   `src/Infrastructure/View/TemplatedViewFactory.php`). Similarly,
   `BasicScaffoldPluginFactory::create()` (`src/BasicScaffoldPluginFactory.php`)
   holds the single shared plugin instance in a static variable so WordPress
   lifecycle hooks can reach it without leaking static state into the rest of
   the codebase.
3. **Poka-yoke defaults:** nullable interface constructor parameters falling
   back to a built-in implementation (principle 3).

Any other collaborator (service, repository, view, or WordPress adapter) is
injected, never constructed with `new` inside its consumer.

### Reaching the object graph from outside it

Some WordPress entry points demand static callables (activation hooks,
`register_uninstall_hook()`). A service locator is never the right fix. The
correct pattern depends on which side of the boundary the caller lives on:

- **Inside the graph:** receive dependencies through the constructor. For
  on-demand creation, inject a factory or `Injector`
  (`ServiceBasedPlugin::register_services()` in
  `src/Infrastructure/ServiceBasedPlugin.php`) and call only `make()`. For
  runtime selection, inject a typed registry. Never pull services out of the
  container.
- **At the edge:** use a listed *bridge* that fetches the plugin from the
  plugin factory and delegates immediately to an instance method, as
  `basic-scaffold.php` and `BasicScaffoldUninstallHook::uninstall()`
  (`src/BasicScaffoldUninstallHook.php`) do. A bridge holds no state and no
  feature logic. Activation, deactivation, and uninstall intentionally let
  exceptions propagate in both debug modes (principle 10).
- **Outside the plugin (themes or other plugins):** there is no bridge. Third
  parties integrate through the plugin's hooks (principle 13), not by reaching
  into internal containers. `BasicScaffoldPluginFactory::create()` and
  `Plugin::get_container()` are public for edge hooks and tests, not as an
  external API: the container also holds the injector, and its service contents
  vary by request and lifecycle stage.

See [I need a service locator](patterns.md#i-need-a-service-locator) and
[I need a public API for themes or other plugins](patterns.md#i-need-a-public-api-for-themes-or-other-plugins)
for concrete examples.

## 6. Final by default

Concrete classes are `final`. Vary behavior through interfaces and composition,
not inheritance hierarchies that couple subclasses to internal details.

Only classes explicitly designed as base classes stay open: `ServiceBasedPlugin`
(`src/Infrastructure/ServiceBasedPlugin.php`) is abstract for composition roots
to extend, and `SimpleView` (`src/Infrastructure/View/SimpleView.php`) is the
documented base for `TemplatedView`. Every other concrete class in `src/` is
`final`.

## 7. Show the alternative to WordPress anti-patterns

Many common WordPress patterns break testability and hide state. Because teams
copy patterns from this scaffold into real plugins, it rejects those shortcuts
and demonstrates the cleaner alternative directly:

| Common anti-pattern | What the scaffold does instead |
| --- | --- |
| Registering hooks in a constructor, mutating global state on `new` | Constructors only assign dependencies. Hooks go in `Registerable::register()` through injected `Hooks` (`SampleBackendService::register()` in `src/SampleSubsystem/SampleBackendService.php`). [Pattern](patterns.md#i-need-to-add-hooks) |
| Calling `add_action()` or `add_filter()` directly from a service, letting one exception white-screen the page | Services inject `Hooks` (`GuardedHooks`), running callbacks inside `ExceptionBoundary` (loud in debug mode, graceful degradation in production). [Pattern](patterns.md#i-need-to-add-hooks) |
| Singletons with `::instance()` and global static state | Shared instances are declared in the composition root (`share()`). The plugin factory holds one instance without the Singleton pattern (`BasicScaffoldPluginFactory::create()` in `src/BasicScaffoldPluginFactory.php`). [Pattern](patterns.md#i-need-a-singleton) |
| A static service locator (`Services::get( 'id' )`) | Use constructor injection, a factory, a typed registry, `share()`, or an edge bridge (principle 5). [Pattern](patterns.md#i-need-a-service-locator) |
| Globals or singletons so WordPress callbacks can find the plugin | A stateless edge bridge fetches the plugin from the factory and delegates immediately (`basic-scaffold.php`). [Pattern](patterns.md#i-need-to-reach-the-plugin-from-a-static-wordpress-callback) |
| Calling `new` on collaborators or reading `global` inside services | Inject collaborators through the constructor and configure bindings in the composition root. [Creating objects](patterns.md#i-need-to-create-objects-on-demand), [WordPress state](patterns.md#i-need-wordpress-state-such-as-the-current-post) |
| Scattering `is_admin()` checks around hook calls | State the condition once in `Conditional::is_needed()` (`SampleBackendService::is_needed()` in `src/SampleSubsystem/SampleBackendService.php`). [Pattern](patterns.md#i-need-a-service-only-in-some-requests) |
| Hooking early just to hook a later action | Implement `Delayed` and let the infrastructure defer registration. [Pattern](patterns.md#i-need-to-hook-in-later) |
| Checking query conditionals before the query runs | Combine `Conditional` with `Delayed` returning `wp` or later so `is_needed()` runs after the query. [Pattern](patterns.md#i-need-to-hook-in-later) |
| Running side effects on file include | Only `basic-scaffold.php` executes code on include; everything under `src/` is pure declarations. [Pattern](patterns.md#i-need-to-run-code-when-the-plugin-file-loads) |
| One god class holding the whole plugin | One composition root wiring small, single-purpose services. [Pattern](patterns.md#i-need-to-add-a-feature) |
| Echoing HTML inside business logic | Render views via `ViewFactory`, escaped by default. [Pattern](patterns.md#i-need-to-print-output) |

In code review, an anti-pattern from this table is a defect even when it works.

## 8. Types name concepts, not just data

Type names describe **what a concept is**, never its PHP construct kind. If a
concrete class later becomes an interface with multiple implementations, its
name stays valid across every type hint, `instanceof`, and `catch` (because
principle 5 keeps `new` in factories/composition root and principle 6 prevents
subclassing).

- **Avoid kind markers:** never write `FooInterface`, `IFoo`, `AbstractFoo`,
  `BaseFoo`, `DefaultFoo`, or `FooImpl`.
- **Name implementations by what distinguishes them:** `SimpleInjector`,
  `SimpleServiceContainer`, `TemplatedViewFactory`, `WordPressDebugMode`,
  `ServiceBasedPlugin`, `Stringify`. The single approved exception is the
  `DefaultRegistrationPriority` trait, where "default" describes the priority
  behavior it supplies rather than a generic implementation
  ([#36](https://github.com/mwpd/basic-scaffold/issues/36)).
- **Name exceptions by failure:** `FailedToLoadView`, `InvalidService`. Only
  the marker interface (`BasicScaffoldException`) may end in `Exception`.

Use distinct types for distinct domain concepts even when they wrap the same
primitive. A post ID and a user ID are both integers; distinct types turn an
accidental swap into a static analysis error rather than a subtle bug. In the
scaffold:

- `Service` is a pure marker interface so `ServiceContainer::get()`
  (`src/Infrastructure/ServiceContainer.php`) returns a `Service`, not an
  arbitrary object. `Registerable`, `Conditional`, and `Delayed` each name one
  capability.
- Failures live as dedicated classes in `src/Exception/` (`FailedToLoadView`,
  `InvalidService`, `InvalidContextProperty`) rather than generic exceptions
  differentiated only by message strings.

PHPStan at `max` and Psalm at level 2 enforce this discipline.

## 9. Never trust what WordPress hands over

WordPress data is loosely typed: options, post meta, filter return values,
request superglobals, and query results can hold unexpected values regardless
of docblocks. Treat all incoming WordPress data as untrusted.

At every incoming boundary:

1. **Sanitize, validate, and normalize** the raw value completely.
2. **Convert it into a strict internal type**, throwing a specific exception if
   it is invalid.
3. **Trust the internal type downstream** without re-checking it everywhere.

For example, because third-party plugins can filter the service map,
`ServiceBasedPlugin::normalize_services()`
(`src/Infrastructure/ServiceBasedPlugin.php`) validates that the result is an
array of string IDs pointing to existing `Service` classes, throwing
`InvalidConfiguration` or `InvalidService` otherwise. Bindings, arguments,
shared instances, and delegations undergo the same checks
(`ServiceBasedPlugin::parse_bindings()` checks subtype compatibility;
`SimpleInjector::make_with_delegate()` in
`src/Infrastructure/Injector/SimpleInjector.php` verifies delegate return
types).

**Outgoing output is escaped for its context.** Views escape properties read
through `$this->prop` by default (`SimpleView::__get()` in
`src/Infrastructure/View/SimpleView.php`) and run inside an isolated template
scope so context keys cannot shadow internal properties and assigning to `$this`
fails (`SimpleView::include_template()` in
`src/Infrastructure/View/SimpleView.php`). Reading unescaped data requires an
explicit `raw()` call, which must then be escaped with the matching `esc_*`
function for HTML text, attributes, URLs, or JavaScript. Presenter methods
follow the same rule: returned strings are escaped automatically, while
intentional markup returns `SafeHtml` (`SimpleTemplateScope::__call()` in
`src/Infrastructure/View/SimpleTemplateScope.php`).

![Two-stage view diagram showing template lookup from child theme to parent theme to plugin views, feeding into TemplateScope where properties and presenters auto-escape while raw requires esc functions](images/view-rendering-and-overrides.jpg)

## 10. Errors are exceptions

Inside the plugin, every failure is an exception. Code in `src/` never returns
`WP_Error`, returns `false` or `null` to signal failure, calls `error_log()`,
or triggers notices with `trigger_error()` or `_doing_it_wrong()`.

Translation to and from WordPress idioms happens strictly at the edges:

- **Inbound:** convert a `WP_Error` or falsy failure from a core call into an
  exception right at the call site.
- **Outbound:** where a WordPress API requires a `WP_Error` (such as a REST
  controller) or user message, catch the exception at the edge and translate it.

All exceptions in `src/Exception/` follow one contract:

- **SPL hierarchy:** extend `InvalidArgumentException` for invalid input or
  configuration (`InvalidService`, `InvalidConfiguration`, `InvalidPath`) and
  `RuntimeException` for runtime failures (`FailedToMakeInstance`,
  `FailedToLoadView`, `FailedToEscapeValue`), so callers can catch by category.
- **Single marker interface:** every exception implements
  `BasicScaffoldException` (`src/Exception/BasicScaffoldException.php`).
- **One `final` class per failure kind:** related causes share a class via
  named constructors and split into separate classes once callers need to catch
  them separately.
- **Named static constructors:** build consistent messages (such as
  `FailedToMakeInstance::for_circular_reference()` in
  `src/Exception/FailedToMakeInstance.php` or `InvalidService::from_service_id()`),
  using `Stringify` to format arbitrary values safely.
- **Preserve the previous exception:** always pass the caught cause through
  (as in `FailedToLoadView::from_view_exception()` in
  `src/Exception/FailedToLoadView.php`).

**Exceptions never reach the end user.** At runtime boundaries, control returns
to WordPress in one of two modes:

- **Debug mode on (`DebugMode` / `WP_DEBUG`):** fail immediately and loudly so
  developers see the exact error and stack trace.
- **Debug mode off (production):** contain the failure and degrade gracefully
  so the rest of the site stays online.

![Diagram showing an internal exception hitting ExceptionBoundary and splitting into loud failure when WP_DEBUG is on versus isolated graceful degradation keeping the page intact when WP_DEBUG is off](images/exception-boundary.jpg)

`ExceptionBoundary` (`src/Infrastructure/ExceptionBoundary.php`), implemented by
`WordPressExceptionBoundary` (`src/Infrastructure/Failure/WordPressExceptionBoundary.php`)
with `FailureSite` (`src/Infrastructure/Failure/FailureSite.php`), enforces this
policy consistently: rethrow unchanged in debug mode, or fire the prefixed
`mwpd.basic_scaffold.failure_contained` action (guarded against re-entrancy)
and degrade in production. `ServiceBasedPlugin` delegates
`ExceptionBoundary::class` to that shared instance across four runtime sites:

- **Service registration** (`ServiceBasedPlugin::register_services()`,
  `ServiceBasedPlugin::maybe_register_service()`): a failure in `is_needed()`,
  construction, or `register()` isolates that single service (tracked via
  explicit registering/registered/failed state, never added to the container,
  never retried) and skips its dependents while unrelated services proceed. A
  whole-run configuration or graph error stops further scheduling while keeping
  already-registered services intact. Exceptions from third-party listeners on
  configuration filters stay outside the boundary and propagate unchanged.
- **Service hook callbacks** (`Hooks` in `src/Infrastructure/Hooks.php`,
  `GuardedHooks` in `src/Infrastructure/Hook/GuardedHooks.php`, and
  `GuardedCallback` in `src/Infrastructure/Hook/GuardedCallback.php`): services
  register, query, and remove hooks through shared `Hooks`. Each callback runs
  under `strict_types=1` inside `ExceptionBoundary` (without adding extra
  output buffers, since views manage their own). In production, failing filters
  return their unmodified first argument and failing actions return nothing,
  firing the diagnostic action with `FailureSite::HOOK`. By-reference callback
  parameters are rejected at registration time with `InvalidArgument`.
- **Asset loading** (`ServiceBasedPlugin::enqueue_assets_of()`): rethrows in
  debug mode; in production reports through `ExceptionBoundary`, skips the
  failing service's remaining assets for that enqueue point, and continues
  other services.
- **Views** (`SimpleView::render()` in `src/Infrastructure/View/SimpleView.php`,
  `TemplatedViewFactory::create()` in
  `src/Infrastructure/View/TemplatedViewFactory.php`): in debug mode, factories
  rethrow and `SimpleView::render()` wraps template failures in
  `FailedToLoadView`; in production, factories return `EmptyView` and failed
  templates discard partial output buffers and return `''`.

**Lifecycle events propagate in both modes by design.** Failures during
activation, deactivation, site initialization/removal, or uninstall always
propagate unchanged regardless of `WP_DEBUG`
([ruling on #34](https://github.com/mwpd/basic-scaffold/issues/34)). If an
earlier registration failure was contained in the same request, `activate()` or
`deactivate()` rethrows it first so lifecycle code never runs over a partial
graph. For scoped events, the plugin:

1. Restores the previous site context before letting the exception escape.
2. Stops at the first failure without running later sites/phases or aggregating
   exceptions.
3. Leaves completed work in place, relying on idempotency (principle 11) so
   fixing the bug and re-running completes cleanly.
4. Re-registers the uninstall callback before propagating a failed uninstall so
   deleting the plugin again retries cleanup.

Interrupting WordPress here is intentional: reporting a false success on a
half-activated or half-uninstalled plugin causes worse damage later.

## 11. Lifecycle steps are idempotent

Registration, activation, deactivation, and uninstalling must be safe to run
repeatedly across every site and network they touch.

WordPress often reaches the same step through multiple paths. During activation,
for instance, `plugins_loaded` has already fired, so activation triggers
service registration itself. `ServiceBasedPlugin::register_services()` and
`ServiceBasedPlugin::maybe_register_service()`
(`src/Infrastructure/ServiceBasedPlugin.php`) ensure registration runs once and
no service registers twice. Scoped multisite steps depend on idempotency even
more: retrying a partially failed network activation or uninstall runs over
already-completed sites as well as remaining ones, and the second run must be a
safe no-op.

## 12. Extension points run at a hook, never at include time

Configuration filters that let other plugins modify services or injector wiring
always run inside a WordPress action, never while the plugin file is being
included.

At include time, plugins loaded alphabetically later have not had a chance to
register callbacks, making extension points load-order dependent. This scaffold
therefore applies its `services` filter in `ServiceBasedPlugin::resolve_services()`
and its injector filters in `ServiceBasedPlugin::configure_injector()` during
`ServiceBasedPlugin::register_services()`
(`src/Infrastructure/ServiceBasedPlugin.php`) at `plugins_loaded`, never in the
constructor.

## 13. One plugin, to arbitrary complexity

This scaffold solves everything a single plugin needs at any scale. It
deliberately omits cross-plugin coordination protocols or shared plugin
runtimes:

- **Hooks are the public integration surface:** other plugins extend this
  plugin through its configuration filters at `plugins_loaded` and through
  prefixed actions and filters exposed by individual services. There is no
  static facade, template-tag library, or external service lookup (whether
  extensions ever need one remains open in #144).
- **Service IDs are internal configuration keys:** they key the `services`
  filter and `HasDependencies`, not an external lookup API.
- **Shared runtimes belong elsewhere:** if multiple plugins truly need to
  coordinate, that calls for a dedicated integration layer, not boilerplate
  inside a single-plugin scaffold.

**Every public name carries the plugin's prefix** so multiple plugins built
from this scaffold run side by side without collisions. That includes hook
names, service IDs (`BasicScaffoldPlugin::HOOK_PREFIX`,
`BasicScaffoldPlugin::SERVICE_PREFIX`,
`BasicScaffoldPlugin::SAMPLE_BACKEND_SERVICE_ID`, and
`BasicScaffoldPlugin::SAMPLE_LOOP_SERVICE_ID` in `src/BasicScaffoldPlugin.php`),
options, meta keys, transients, asset handles, and the theme view-override
directory. Prefixes prevent collisions; they are not an inter-plugin protocol.

## 14. The code teaches

Generated plugins copy what this template demonstrates, so clarity and accuracy
in the sample code are functional requirements, not polish:

- **Comments explain why, not what:** `basic-scaffold.php` splits startup into
  three numbered phases explaining each responsibility, and
  `src/BasicScaffoldPlugin.php` follows the same numbered layout (sections 1 to
  4).
- **Samples are held to production standards:** sample services and views are
  the first files plugin authors copy. They demonstrate full escaping, boundary
  error handling, and unit/integration test coverage. A shortcut in a sample is
  a defect.
