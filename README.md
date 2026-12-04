# vivace-project/feature-flag-bundle

Lean feature flags for Symfony 7.4 and 8: switch features on and off in the configuration (also from environment
variables), enable them in addition for single users, roles and groups, and check them in PHP, in Twig, with
controller attributes and with route defaults.

`vivace-project/feature-flag-bundle` is part of [Vivace](https://vivace-project.org/), a lean, independent open-source
ecosystem for Symfony, built from selected Sonata components and maintained for the long term. It is not one of the
core packages: it has its own repository, its own issues and its own releases, and it works in any Symfony application.

To replace `novaway/feature-flag-bundle`, see
[Migrating from novaway/feature-flag-bundle](doc/MIGRATING_FROM_NOVAWAY.md).

- [Goals](#goals)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [How a feature is evaluated](#how-a-feature-is-evaluated)
- [PHP](#php)
- [The context: users, roles and groups](#the-context-users-roles-and-groups)
- [Twig](#twig)
- [Controller attributes](#controller-attributes)
- [Route defaults](#route-defaults)
- [What a gate does not cover](#what-a-gate-does-not-cover)
- [Replacing or decorating the manager](#replacing-or-decorating-the-manager)
- [Limitations of v1](#limitations-of-v1)
- [Development](#development)
- [Contributing and security](#contributing-and-security)
- [License](#license)

---

## Goals

- **Small and predictable:** one configuration, one manager, one rule for every check.
- **Configuration, not data:** flags live in the Symfony configuration and follow its lifecycle (deploy, clear the
  cache, restart the workers). Nothing writes flags at runtime, and there is no database.
- **Existing setups keep working:** feature names, `APP_FEATURES` with JSON and `%env(bool:...)%` stay as they are.
- **Targeting without a framework:** a feature can be enabled for user identifiers, roles and groups in addition to
  its global switch. A project decides what its identifiers and groups are.
- **No access control:** a feature flag hides or shows functionality. Securing routes and data stays the job of
  Symfony Security in the application.

## Requirements

| | Version |
|---|---|
| PHP | `^8.2`; Symfony 8 itself requires PHP 8.4 |
| Symfony | 7.4 or 8.x (`symfony/config`, `symfony/dependency-injection`, `symfony/http-kernel`) |
| `symfony/security-bundle` | optional: the logged-in user, their roles and the role hierarchy |
| `twig/twig` with `symfony/twig-bundle` | optional: the functions `feature_enabled()` and `feature_disabled()` |

CI tests PHP 8.2 with the lowest dependencies (Symfony 7.4), and PHP 8.4 and 8.5 with the newest (Symfony 8.x).

Without SecurityBundle, every context is anonymous (global flags and explicitly passed contexts work). Without Twig,
no Twig functions are registered. Neither is an error.

## Installation

The package is on [Packagist](https://packagist.org/packages/vivace-project/feature-flag-bundle), the source on
[GitHub](https://github.com/vivace-project/feature-flag-bundle):

```bash
composer require vivace-project/feature-flag-bundle
```

There is no Flex recipe. If Symfony Flex does not register the bundle, add it to `config/bundles.php`:

```php
return [
    // ...
    Vivace\FeatureFlagBundle\VivaceFeatureFlagBundle::class => ['all' => true],
];
```

Add the configuration (next section) and clear the cache (`php bin/console cache:clear`). Check the result with
`php bin/console debug:config vivace_feature_flag`.

## Configuration

One root, `vivace_feature_flag`, with one map, `features`:

<!-- verified: tests/App/config/packages/vivace_feature_flag.yaml -->
```yaml
# config/packages/vivace_feature_flag.yaml
vivace_feature_flag:
    features:
        test:
            enabled: '%env(bool:default:feature_flag_default:key:test:json:APP_FEATURES)%'
            description: 'Test'

        missionDocuments:
            enabled: false
            description: 'Mission Documents'
            users: ['user-123', 'user-456']
            roles: ['ROLE_BETA_TESTER']
            groups: ['pilot']

        missionTypeContext:
            enabled: '%env(bool:default:feature_flag_default:key:missionTypeContext:json:APP_FEATURES)%'
            description: 'Mission Type Context'

        missionFlagsIcons: true
```

With the flags of the environment in `.env.local` (or in the real environment of the server):

<!-- verified: tests/App/.env.local -->
```dotenv
APP_FEATURES='{"test":true,"missionTypeContext":true,"missionFlagsIcons":true}'
```

and the fallback for a key that is missing in `APP_FEATURES`:

<!-- verified: tests/App/config/services.yaml -->
```yaml
# config/services.yaml
parameters:
    feature_flag_default: false
```

### Options of a feature

| Option | Type | Default | |
|---|---|---|---|
| `enabled` | boolean or `%env(bool:...)%` | `false` | Enabled for everyone, also anonymous users. |
| `description` | string | `null` | Documentation only, never evaluated. |
| `users` | list of strings | `[]` | User identifiers the feature is enabled for in addition. |
| `roles` | list of strings | `[]` | Roles the feature is enabled for in addition (role hierarchy included). |
| `groups` | list of strings | `[]` | Groups the feature is enabled for in addition. |

- **Short form:** `name: true`, `name: false` or `name: '%env(bool:...)%'` stands for `name: { enabled: ... }`.
- **Environment variables:** `enabled` takes any chain of Symfony's
  [environment variable processors](https://symfony.com/doc/current/configuration/env_var_processors.html) whose
  outermost processor is `bool:`. `bool:default:feature_flag_default:key:test:json:APP_FEATURES` reads the key `test`
  of the JSON in `APP_FEATURES`; if the variable or the key is missing, the parameter `feature_flag_default` applies
  (the project must define it). The bundle has no `.env` parsing of its own and needs no central `APP_FEATURES`:
  plain `true`/`false` in YAML is just as fine.
- **When values are read:** Symfony resolves the environment variables when the container creates the manager, i.e.
  once per request or per worker process. A long-running worker keeps the value until it is restarted, as with every
  other environment variable.
- **Names** are case-sensitive and used exactly as written (`mission-docs` stays `mission-docs`). PHP constants work
  as keys: `!php/const App\Service\Feature\FeatureFlags::MISSION_DOCUMENTS:`.
- **Several files** (e.g. `when@test:` or `config/packages/test/`): a later definition of a feature replaces the
  earlier one **as a whole**; lists and options are not merged.
- **Descriptions** appear in `php bin/console debug:config vivace_feature_flag`.

Invalid configuration stops the container build with a message that names the path, for example:

- a non-boolean `enabled` (`'yes'`, `1`, `~`), or `%env(...)%` without `bool:`,
- `users`, `roles`, `groups` that are not lists of non-empty strings (quote numeric IDs: `users: ['42']`),
- an empty feature name, an unknown option (`rollout: 50`) or an unknown root key.

Invalid JSON in `APP_FEATURES` is an error too, when the manager is created; it never silently counts as `false`.
Only what checks a feature fails then (a gated route, a template with `feature_enabled()`, a service that asks the
manager); other pages and the error page keep working.

## How a feature is evaluated

For a feature `F` and a context `C` (user identifier, roles, groups):

```text
isEnabled(F, C) =
    F.enabled
    OR (C.userId != null AND C.userId IN F.users)
    OR (C.roles, extended by the role hierarchy) INTERSECT F.roles IS NOT EMPTY
    OR C.groups INTERSECT F.groups IS NOT EMPTY
```

- **OR:** users, roles and groups enable a feature **in addition** to `enabled`; they never restrict it.
  `enabled: true` means everyone, anonymous users included. `enabled: false` does not stop the listed users, roles
  and groups: there is no kill switch.
- **Exact strings:** identifiers, roles and groups are compared exactly and case-sensitively; there are no wildcards,
  patterns or expressions.
- **Unknown features are disabled:** `isEnabled()` returns `false` and `isDisabled()` returns `true`; there is no
  exception. A misspelled name therefore just reads as "off". For `#[FeatureDisabled]` and `_feature_disabled` that
  means **open**: a misspelled, renamed or removed feature lets every request through. Use constants for the names
  of gates (`#[FeatureDisabled(name: FeatureFlags::LEGACY_MODE)]`): a typo or a constant removed with its feature is
  then a PHP error, and the request fails instead of passing.
- **Anonymous** means no user identifier, no roles, no groups; only `enabled` counts.
- **`isDisabled()`** is always exactly `!isEnabled()`.
- **Gates** (controller attributes and route defaults) are combined with **AND**: every condition must be met.

With the configuration and `.env.local` above:

| Feature | anonymous | user `user-123` | user with `ROLE_BETA_TESTER` | user in group `pilot` |
|---|---|---|---|---|
| `test` | enabled (`APP_FEATURES`) | enabled | enabled | enabled |
| `missionDocuments` | **disabled** | enabled (users) | enabled (roles) | enabled (groups) |
| `missionTypeContext` | enabled (`APP_FEATURES`) | enabled | enabled | enabled |
| `missionFlagsIcons` | enabled (`true`) | enabled | enabled | enabled |
| `unknownFeature` | disabled | disabled | disabled | disabled |

Groups come only from a [project's own context provider](#a-projects-own-provider); the bundle's provider has none.

## PHP

Inject `FeatureFlagManagerInterface` (autowired):

<!-- verified: tests/App/src/Service/MissionService.php -->
```php
<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Group;
use App\Entity\User;
use App\Service\Feature\FeatureFlags;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;

final class MissionService
{
    public function __construct(
        private readonly FeatureFlagManagerInterface $features,
    ) {
    }

    // for the current user (or anonymous), from the context provider
    public function canUseDocuments(): bool
    {
        return $this->features->isEnabled(FeatureFlags::MISSION_DOCUMENTS);
    }

    /**
     * For another user, e.g. in a Messenger handler that loaded the user by the ID in its message: the given context
     * wins. Build it from the stored user, never from roles or groups that a request or a message supplies.
     */
    public function canUseDocumentsFor(User $user): bool
    {
        return $this->features->isEnabled(
            FeatureFlags::MISSION_DOCUMENTS,
            new FeatureContext(
                userId: $user->getUserIdentifier(),
                roles: $user->getRoles(),
                groups: array_map(static fn (Group $group): string => $group->getCode(), $user->getGroups()),
            ),
        );
    }

    public function showsLegacyIcons(): bool
    {
        return $this->features->isDisabled(FeatureFlags::MISSION_FLAGS_ICONS);
    }
}
```

The API:

```php
interface FeatureFlagManagerInterface
{
    public function isEnabled(string $name, ?FeatureContext $context = null): bool;

    public function isDisabled(string $name, ?FeatureContext $context = null): bool;
}

final readonly class FeatureContext
{
    /**
     * @param list<string> $roles
     * @param list<string> $groups
     */
    public function __construct(
        public ?string $userId = null,
        public array $roles = [],
        public array $groups = [],
    ) {}
}
```

- **Without a context** the manager asks the context provider for the current one, anew on every check. The manager
  keeps nothing of a user, so a worker that handles many requests or messages never mixes them up.
- **A given context** wins over the current user and works without a request (commands, Messenger handlers, tests).
  The role hierarchy applies to it as well. The manager trusts it completely: build it from data the application
  loaded itself (the user from the database, by the ID in a message), never from IDs, roles or groups that a request
  or a message supplies, or a client can switch features on for itself.
- A flag that is enabled globally, or has no users, roles and groups, needs no context: the security token is not
  even read.

## The context: users, roles and groups

### The bundle's provider

`Vivace\FeatureFlagBundle\Security\TokenStorageContextProvider` reads the security token on every call:

- `userId`: `getUserIdentifier()` of the logged-in user (the login name or e-mail address, as the user provider has
  it),
- `roles`: the roles of the token,
- `groups`: none.

Without SecurityBundle, without a token or without a logged-in user, the context is anonymous. If SecurityBundle is
installed, its role hierarchy (`security.role_hierarchy`) extends the roles of **every** context, the current and
the given ones: with `ROLE_ADMIN: [ROLE_BETA_TESTER]`, an admin gets features for `ROLE_BETA_TESTER`.

**Choose the identifiers with care.** Login names and e-mail addresses can change, can be taken by a new account
after the old one was deleted, and can repeat across firewalls with different user providers (e.g. customers and
staff): a feature listed for `jane@example.com` follows whoever has that identifier. Beyond quick tests, target stable
IDs through a project's own provider (below), with a prefix where there are several kinds of users (`staff:42`). The
same goes for groups: return codes that users cannot choose or change themselves, prefixed per tenant where codes
repeat across tenants.

### A project's own provider

To target stable IDs instead of login names, or groups, clients or tenants of the project, a project implements
`FeatureContextProviderInterface` and points the interface's alias to it. The bundle makes no assumptions about
the user class, `getId()`, Doctrine or groups; the provider decides which strings it returns. An example for a user
with a UUID (`getId(): Uuid` of `symfony/uid`) and groups (`getGroups(): list<Group>` with `getCode(): string`):

<!-- verified: tests/App/src/Feature/AppFeatureContextProvider.php -->
```php
<?php

declare(strict_types=1);

namespace App\Feature;

use App\Entity\Group;
use App\Entity\User;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\FeatureContextProviderInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * The feature context of this application: the user's UUID instead of the login name (stable when the e-mail
 * address changes), the roles of the security token and the codes of the user's groups.
 */
final class AppFeatureContextProvider implements FeatureContextProviderInterface
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    public function getContext(): FeatureContext
    {
        // read on every call and never stored: the bundle asks again for each check
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return new FeatureContext();
        }

        return new FeatureContext(
            userId: $user->getId()->toRfc4122(),
            roles: array_values($this->security->getToken()?->getRoleNames() ?? []),
            groups: array_map(static fn (Group $group): string => $group->getCode(), $user->getGroups()),
        );
    }
}
```

<!-- verified: tests/App/config/services_custom_provider.yaml -->
```yaml
# config/services.yaml
services:
    # ... _defaults and the App\ resource as usual, which registers App\Feature\AppFeatureContextProvider

    # the manager, the Twig functions and the controller gates now use the project's provider
    Vivace\FeatureFlagBundle\FeatureContextProviderInterface: '@App\Feature\AppFeatureContextProvider'
```

The `users` of the features then hold UUIDs (`users: ['0190f1a2-7b3c-7d4e-8f50-a1b2c3d4e5f6']`), the `groups` the
group codes. A provider must read the current state on every call and must not keep a context in a property: the
manager is a shared service that outlives requests in workers.

## Twig

If Twig is installed, the bundle registers two functions. They use the same manager and the same current context
as PHP and the gates:

<!-- verified: tests/App/templates/mission/index.html.twig -->
```twig
{% if feature_enabled('missionDocuments') %}
    {% include 'mission/documents.html.twig' %}
{% endif %}

{% if feature_disabled('missionTypeContext') %}
    {# fallback view #}
    {% include 'mission/type_context_fallback.html.twig' %}
{% endif %}
```

Names can come from constants: `feature_enabled(constant('App\\Service\\Feature\\FeatureFlags::MISSION_DOCUMENTS'))`.

## Controller attributes

`#[FeatureEnabled(name: '...')]` lets a controller run only when the feature is enabled, `#[FeatureDisabled(name:
'...')]` only when it is disabled (or unknown). Both go on classes and methods and can be repeated:

<!-- verified: tests/App/src/Controller/MissionController.php -->
```php
<?php

declare(strict_types=1);

namespace App\Controller;

use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Symfony\Component\HttpFoundation\Response;

#[FeatureEnabled(name: 'missionDocuments')]
final class MissionController
{
    #[FeatureDisabled(name: 'legacyMode')]
    public function documents(): Response
    {
        return new Response('Mission documents');
    }
}
```

- The attributes of the class and of the method all apply (**AND**); a method's attribute never replaces the class's.
- Attributes on **parent classes** apply too. PHP does not inherit attributes (and Symfony ignores an `#[IsGranted]`
  on a parent class); the bundle reads them on purpose, so a gate on a base controller cannot silently fall away.
- If one is not met, the request ends with **404** (`NotFoundHttpException`) **before** the controller runs.
- A listener checks them last on `kernel.controller` (priority -10001), for controller services (`Class::method`) and
  invokable controllers alike: if another listener replaces the controller, the gate applies to the one that runs;
  and it runs before the arguments are resolved, so no entity is loaded for a feature that is off. Symfony's error
  pages are not gated.
- Only HTTP controllers: on a console command, a Messenger handler, a service method, a Live Component action or an
  API Platform operation the attributes have no effect. Check `isEnabled()` there.
- Sub-requests are gated too: the 404 of a gated controller in `render(controller(...))` fails the whole page, so
  wrap such a call in `{% if feature_enabled(...) %}`.

## Route defaults

Routes can be gated without touching the controller, with the route defaults `_feature_enabled` and
`_feature_disabled`, each a feature name or a list of names:

<!-- verified: tests/App/config/routes.yaml -->
```yaml
# config/routes.yaml
mission_documents:
    path: /missions/documents
    controller: App\Controller\MissionController::documents
    defaults:
        _feature_enabled: ['missionDocuments', 'missionTypeContext']
        _feature_disabled: ['legacyMode']
```

The same works on attribute routes: `#[Route('/missions/documents', defaults: ['_feature_enabled' =>
'missionDocuments'])]`.

- All conditions of the route and of the controller's attributes must be met (**AND**); otherwise **404** before
  the controller runs.
- Symfony matches the route as usual, and URLs are generated as usual; the route is not removed when a feature is
  off.
- A value that is neither a name nor a non-empty list of names (a number, a map, an empty string, `~`, `[]`) is an
  error (`LogicException`, HTTP 500), never an open route. So is `_features` of novaway/feature-flag-bundle, which
  would otherwise no longer gate anything.

There is no HTTP endpoint that lists the features.

## What a gate does not cover

Gates check the call of a controller. Read this before using them to keep something closed:

- **Whatever answers before the controller.** Authenticators on their check path (`form_login`, `json_login`,
  `login_link`, custom authenticators), `logout`, CORS preflights and other `kernel.request` listeners answer before
  any gate. A `_feature_enabled` default on a login route does **not** switch that login method off: `form_login`
  logs the user in and redirects, `json_login` logs the user in and then answers 404. To switch an authentication
  method by a feature, check it in the authenticator (return `false` from `supports()` while the feature is off) or
  configure the firewall per environment.
- **Other ways to the controller.** Route defaults belong to a route, not to the controller: another route to the
  same controller, `render(controller(...))` and signed fragment URLs (`render_esi()`, `render_hinclude()`,
  `/_fragment`) reach it without them. Use the attributes for controllers that must stay closed.
- **Other ways to the function.** The same function reached through a service, a command, a Messenger message, a
  Live Component or an API is not gated. Where it must be off everywhere, check `isEnabled()` where it is
  implemented.
- **That a route exists.** The router answers before the gate, e.g. `405 Method Not Allowed` with `Allow: GET` for a
  POST to a gated GET route, and the firewall asks for a login on protected paths. In debug mode the error page also
  names the feature; in production it does not.
- **Shared HTTP caches.** A response that depends on a targeted feature (a gate, `feature_enabled()`) depends on the
  user. With a session firewall Symfony marks such responses private when the token is read; with stateless
  firewalls (API tokens, HTTP basic), never mark them `public`, and keep them out of ESI and `{% cache %}` fragments
  that all users share.
- **Access control.** Feature flags hide or show functionality. Securing routes and data stays with Symfony
  Security: `#[IsGranted]`, `access_control`, voters.

## Replacing or decorating the manager

The manager is the service `vivace_feature_flag.manager` with the alias `FeatureFlagManagerInterface`; the Twig
functions and the gates use the alias. A project can point the alias to its own implementation or decorate the
manager, e.g. to add features from another source later:

<!-- verified: tests/App/config/decorated_manager.yaml -->
```yaml
# config/services.yaml
services:
    App\Feature\OverridingFeatureFlagManager:
        decorates: vivace_feature_flag.manager
        arguments: ['@.inner']
```

`OverridingFeatureFlagManager` implements `FeatureFlagManagerInterface` and asks the inner manager for everything it
does not decide itself.

## Limitations of v1

Not included, on purpose: a database or Doctrine entities, an admin UI, a REST API or any HTTP endpoint, several
managers, storage factories, percentage rollouts, schedules, A/B tests, block lists, a kill switch that wins over the
targeting, dependencies between features, auditing, expressions (also no Expression Language functions), a console
command or profiler panel for the features, and configurable exceptions for the gates (always 404).

Decisions this README documents above: a later configuration file replaces a feature as a whole; `~` for `enabled`
and numeric IDs are errors; `_features`, `~` and `[]` as route defaults are errors; gate attributes of parent classes
apply; a global flag never reads the security token, and nothing creates the manager before a feature is checked.

## Development

```bash
composer install
vendor/bin/phpunit                 # unit and functional tests against the test application tests/App
vendor/bin/phpstan analyse         # src/ at level 10, for PHP 8.2
php-cs-fixer fix --dry-run --diff  # global tool or PHAR; coding standard and file headers

# the lowest line of the CI matrix
php8.2 "$(command -v composer)" update --prefer-lowest --prefer-stable && php8.2 vendor/bin/phpunit
```

The test application has three variants (with SecurityBundle and Twig, with a project's own context provider, and
with FrameworkBundle only) and each documented example as a real file. The code blocks of this README and of
`doc/MIGRATING_FROM_NOVAWAY.md` marked `<!-- verified: ... -->` must match those files, which
`tests/Functional/DocumentationTest.php` checks; the tests run them. GitHub Actions checks `composer.json`, the coding
standard and PHPStan, and runs the tests for PHP 8.2 with the lowest dependencies and PHP 8.4 and 8.5 with the newest,
on every push and pull request and once a week.

## Contributing and security

Issues and pull requests are welcome in this repository, see [CONTRIBUTING.md](CONTRIBUTING.md). Please report
security issues privately, see [.github/SECURITY.md](.github/SECURITY.md).

## License

Released under the MIT License, see [LICENSE](LICENSE).
