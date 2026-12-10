# Quick-reference index

A lookup map for `mwpd/basic-scaffold`. Use this page to jump straight to the
right capability interface, pattern, architecture rule, or source file without
scanning the full catalogues.

- [Design principles](design-principles.md): architectural rationale and maintainer rulings.
- [Patterns](patterns.md): need-first recipes ("I need to ...") that pass every check.
- [Architecture rules](architecture-rules.md): every automated check, its configuration, and its fix.
- [GitHub process](process/github.md): labels, readiness, triage, and PR workflow.
- [AGENTS.md](../AGENTS.md): hard rules, verification commands, and repository layout.

## Verification commands

```sh
composer verify             # full bar: check:autoloader + test + lint
composer test               # unit + integration + architecture (no WordPress needed)
composer lint               # phpcs + phpstan (max) + psalm (level 2) + PHPStan rule tests
composer test:wp            # opt-in smoke tests against real WordPress core + MySQL
composer check:autoloader   # verify src/ loads via the bundled autoloader alone
composer api:snapshot       # regenerate tests/php/Architecture/infrastructure-api.txt
composer scaffold -- --help # rename this template into a new plugin (dry run by default)
```

## Service capabilities

Every service implements `Service` (`src/Infrastructure/Service.php`) and opts
into WordPress lifecycle points through small capability interfaces.

| Need | Capability interface(s) | Pattern | Key file(s) |
| --- | --- | --- | --- |
| Hook into WordPress actions/filters | `Registerable::register()` + injected `Hooks` | [Add hooks](patterns.md#i-need-to-add-hooks) | `src/Infrastructure/Registerable.php`, `src/Infrastructure/Hooks.php`, `src/Infrastructure/Hook/GuardedHooks.php` |
| Run only in matching requests | `Conditional::is_needed()` | [Conditional service](patterns.md#i-need-a-service-only-in-some-requests) | `src/Infrastructure/Conditional.php` |
| Wait for a later hook (e.g. `wp`, `init`) | `Delayed::get_registration_action()`, `Delayed::get_registration_priority()`, `DefaultRegistrationPriority` | [Hook in later](patterns.md#i-need-to-hook-in-later) | `src/Infrastructure/Delayed.php`, `src/Infrastructure/DefaultRegistrationPriority.php` |
| Wait for other services first | `HasDependencies::get_dependencies()` | [Add a feature](patterns.md#i-need-to-add-a-feature) | `src/Infrastructure/HasDependencies.php` |
| Load scripts and styles | `HasAssets::get_assets()` (`Style`, `Script`, `AssetContext`) | [Load a script or style](patterns.md#i-need-to-load-a-script-or-style) | `src/Infrastructure/HasAssets.php`, `src/Infrastructure/Asset/` |
| Single-site activate / deactivate | `Activateable::activate()`, `Deactivateable::deactivate()` | [Activation setup](patterns.md#i-need-to-set-something-up-when-the-plugin-is-activated) | `src/Infrastructure/Activateable.php`, `src/Infrastructure/Deactivateable.php` |
| Multisite-aware activate / deactivate | `SiteActivateable`, `NetworkActivateable`, `SiteDeactivateable`, `NetworkDeactivateable` | [Activation setup](patterns.md#i-need-to-set-something-up-when-the-plugin-is-activated) | `src/Infrastructure/SiteActivateable.php`, `src/Infrastructure/Lifecycle/` |
| New or deleted site on multisite | `SiteInitializable`, `SiteUninitializable` | [Activation setup](patterns.md#i-need-to-set-something-up-when-the-plugin-is-activated) | `src/Infrastructure/SiteInitializable.php`, `src/Infrastructure/SiteUninitializable.php` |
| Clean up on plugin deletion | `SiteUninstallable`, `NetworkUninstallable` | [Uninstall cleanup](patterns.md#i-need-to-clean-up-when-the-plugin-is-uninstalled) | `src/Infrastructure/SiteUninstallable.php`, `src/BasicScaffoldUninstallHook.php` |
| Observe registration decisions | `ObservesRegistration::observes_registration()`, `RegistrationReport` | [See why a service did not run](patterns.md#i-need-to-see-why-a-service-did-not-run) | `src/Infrastructure/Registration/`, `src/Infrastructure/QueryMonitor/` |

## Common needs to patterns and rules

| When you need to ... | Pattern | Enforcing rule(s) |
| --- | --- | --- |
| Add a new feature / subsystem | [I need to add a feature](patterns.md#i-need-to-add-a-feature) | `capabilitiesOnServices`, `servicesDeclared`, `compositionRootContracts` |
| Create objects later or per use | [I need to create objects on demand](patterns.md#i-need-to-create-objects-on-demand) | `newOnlyWhereAllowed`, `noServiceLocator`, `dependencyDirection` |
| Pick an implementation at runtime | [I need to choose an implementation at runtime](patterns.md#i-need-to-choose-an-implementation-at-runtime) | `newOnlyWhereAllowed`, `noServiceLocator` |
| Share one instance (instead of Singleton) | [I need a singleton](patterns.md#i-need-a-singleton) | `noStaticState` |
| Replace a service locator | [I need a service locator](patterns.md#i-need-a-service-locator) | `noServiceLocator` |
| Reach the plugin from a static WP hook | [I need to reach the plugin from a static WordPress callback](patterns.md#i-need-to-reach-the-plugin-from-a-static-wordpress-callback) | `pluginFactoryOnlyAtEdges` |
| Offer hooks to themes or other plugins | [I need a public API for themes or other plugins](patterns.md#i-need-a-public-api-for-themes-or-other-plugins) | `pluginFactoryOnlyAtEdges`, `prefixedNames` |
| Read globals / current post / request input | [I need WordPress state, such as the current post](patterns.md#i-need-wordpress-state-such-as-the-current-post) | `noGlobalState`, `queryContextNeedsDelay` |
| Provide a replaceable default (poka-yoke) | [I need a default collaborator that can be replaced](patterns.md#i-need-a-default-collaborator-that-can-be-replaced) | `newOnlyWhereAllowed` |
| Name types cleanly and keep classes `final` | [I need to start simple and add implementations later](patterns.md#i-need-to-start-simple-and-add-implementations-later) | `finalByDefault`, `namesWithoutTypeKind` |
| Render HTML safely | [I need to print output](patterns.md#i-need-to-print-output) | `outputOnlyThroughViews`, `rawIsEscaped` |
| Give a template typed domain helpers | [I need a template to ask for more than its context](patterns.md#i-need-a-template-to-ask-for-more-than-its-context) | `outputOnlyThroughViews`, `rawIsEscaped` |
| Report or catch a failure | [I need to report a failure](patterns.md#i-need-to-report-a-failure) | `hooksThroughBoundary`, `noWordPressErrorMechanisms`, `noFalseOnFailure`, `throwOnlyPluginExceptions`, `exceptionShape`, `exceptionsThroughNamedConstructors`, `exceptionsKeepCause` |
| Run code at plugin include time | [I need to run code when the plugin file loads](patterns.md#i-need-to-run-code-when-the-plugin-file-loads) | `noSideEffectsOnInclude`, `bootstrapContract` |
| Name hooks, options, assets, CPTs, service IDs | [I need a name in a space WordPress shares](patterns.md#i-need-a-name-in-a-space-wordpress-shares) | `prefixedNames`, `serviceIdsPrefixed` |

## Repository integrity rules

These checks enforce the hard rules in [AGENTS.md](../AGENTS.md#hard-rules) and
[principle 14](design-principles.md#14-the-code-teaches) on every change:

| Rule | What it protects | Catalogue section |
| --- | --- | --- |
| `architecture.strictTypes` | `declare( strict_types=1 );` on class/bootstrap files; no declarations in views | [strictTypes](architecture-rules.md#architecturestricttypes) |
| `architecture.explicitNullableParameters` | Explicit `?Type` for nullable parameters (PHP 8.4 compatibility) | [explicitNullableParameters](architecture-rules.md#architectureexplicitnullableparameters) |
| `architecture.declarationsFollowPsr4` | One PSR-4 class/interface/trait per file | [declarationsFollowPsr4](architecture-rules.md#architecturedeclarationsfollowpsr4) |
| `architecture.noRuntimeDependencies` | `composer.json` requires only `php` at runtime; no dev packages in `src/` | [noRuntimeDependencies](architecture-rules.md#architecturenoruntimedependencies) |
| `architecture.infrastructureApiSnapshot` | Reviewed public/protected signature snapshot of `src/Infrastructure/` | [infrastructureApiSnapshot](architecture-rules.md#architectureinfrastructureapisnapshot) |
| `architecture.testsAreDiscovered` | Every `*Test.php` and concrete test case belongs to a PHPUnit suite | [testsAreDiscovered](architecture-rules.md#architecturetestsarediscovered) |
| `architecture.samplesAreTested` | Every sample class and production view is referenced by unit/integration tests | [samplesAreTested](architecture-rules.md#architecturesamplesaretested) |
| `architecture.citationsResolve` | Doc citations use semantic file paths and plugin symbols (no brittle line numbers) | [citationsResolve](architecture-rules.md#architecturecitationsresolve) |
| `architecture.docExamplesValid` | Fenced PHP examples in docs parse cleanly and satisfy `Delayed` | [docExamplesValid](architecture-rules.md#architecturedocexamplesvalid) |
| `architecture.noSuppression`, `suppressionsAreNamed`, `gatesAtStrength`, `everyPathAnalysed` | Quality gates stay at full strength and cover all paths | [Rules](architecture-rules.md#rules) |

## Key files at a glance

- **Bootstrap and composition root:** `basic-scaffold.php`, `src/BasicScaffoldPlugin.php`, `src/BasicScaffoldPluginFactory.php`, `src/BasicScaffoldUninstallHook.php`
- **Core orchestration:** `src/Infrastructure/ServiceBasedPlugin.php`
- **Runtime exception boundary and guarded hooks:** `src/Infrastructure/ExceptionBoundary.php`, `src/Infrastructure/Failure/WordPressExceptionBoundary.php`, `src/Infrastructure/Failure/FailureSite.php`, `src/Infrastructure/Hooks.php`, `src/Infrastructure/Hook/GuardedHooks.php`, `src/Infrastructure/Hook/GuardedCallback.php`
- **DI and container:** `src/Infrastructure/Injector/SimpleInjector.php`, `src/Infrastructure/ServiceContainer/SimpleServiceContainer.php`
- **Views and presenters:** `src/Infrastructure/View/SimpleView.php`, `src/Infrastructure/View/TemplatedViewFactory.php`, `src/Infrastructure/View/SimpleTemplateScope.php`
- **Assets:** `src/Infrastructure/Asset/WordPressAssets.php`, `src/Infrastructure/Asset/Style.php`, `src/Infrastructure/Asset/Script.php`
- **Multisite lifecycle:** `src/Infrastructure/Lifecycle/SynchronousSiteRunner.php`
- **Rule registry and settings:** `tests/php/Architecture/RuleManifest.php`, `tests/php/Architecture/RepositoryLayout.php`, `phpstan.neon.dist`
