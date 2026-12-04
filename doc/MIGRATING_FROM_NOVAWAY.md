# Migrating from novaway/feature-flag-bundle

This guide moves a project from `novaway/feature-flag-bundle` to `vivace-project/feature-flag-bundle`, step by step,
with the configuration of a real project as the example. Feature names, PHP constants and environment variables stay
as they are.

> **There is no automatic 1:1 compatibility.** The configuration root, the PHP interface, the Twig functions, the
> attributes and the route defaults all change their names, and a few things of Novaway do not exist here (see
> [Not supported](#8-not-supported-in-v1)). Global flags give the same results after the migration; every place that
> uses Novaway has to be converted, and the regression tests at the end show that nothing was missed.

How the examples were checked:

- The **"before"** examples ran with `novaway/feature-flag-bundle` **3.0.1** in a Symfony 7.4 application, including
  the results stated for them (e.g. that a long form without `enabled` is enabled).
- The **"after"** examples are files of this bundle's test application, which the test suite runs on Symfony 7.4
  and 8; blocks marked `<!-- verified: ... -->` in the source of this file must match those files
  (`tests/Functional/DocumentationTest.php`). `tests/Functional/MigrationRegressionTest.php` runs the regression
  checks of [section 11](#11-regression-tests) against the "after" configuration.

Contents:

1. [Starting point](#1-starting-point)
2. [Configuration](#2-configuration)
3. [Composer and bundle registration](#3-composer-and-bundle-registration)
4. [PHP](#4-php)
5. [Twig](#5-twig)
6. [Controller attributes](#6-controller-attributes)
7. [Routing](#7-routing)
8. [Not supported in v1](#8-not-supported-in-v1)
9. [Semantics compared](#9-semantics-compared)
10. [Checklist per project](#10-checklist-per-project)
11. [Regression tests](#11-regression-tests)

---

## 1. Starting point

Novaway registers one or more **managers** (`novaway_feature_flag.managers.<name>`), each built by a **factory**
service from its `options`. The factory `novaway_feature_flag.factory.array` takes the flags from
`options.features`, each with `enabled` and `description`. `default_manager` names a manager, but all managers are
chained: a feature is enabled if any manager enables it.

The example project has one manager `default` with four flags. Their values come from the JSON in the environment
variable `APP_FEATURES` through Symfony's environment variable processors; a key that is missing in the JSON falls
back to the parameter `feature_flag_default`.

```yaml
# config/packages/novaway_feature_flag.yaml (before)
novaway_feature_flag:
    default_manager: default
    managers:
        default:
            factory: 'novaway_feature_flag.factory.array'
            options:
                features:
                    !php/const App\Service\Feature\FeatureFlags::TEST:
                        enabled: '%env(bool:default:feature_flag_default:key:test:json:APP_FEATURES)%'
                        description: 'Test'
                    !php/const App\Service\Feature\FeatureFlags::MISSION_DOCUMENTS:
                        enabled: '%env(bool:default:feature_flag_default:key:missionDocuments:json:APP_FEATURES)%'
                        description: 'Mission Documents'
                    !php/const App\Service\Feature\FeatureFlags::MISSION_TYPE_CONTEXT:
                        enabled: '%env(bool:default:feature_flag_default:key:missionTypeContext:json:APP_FEATURES)%'
                        description: 'Mission Type Context'
                    !php/const App\Service\Feature\FeatureFlags::MISSION_FLAGS_ICONS:
                        enabled: '%env(bool:default:feature_flag_default:key:missionFlagsIcons:json:APP_FEATURES)%'
                        description: 'Mission Flags Icons'
```

The environment (`.env.local`), unchanged by the migration. `missionDocuments` is **not** in it, so it takes the
default:

<!-- verified: tests/App/.env.local -->
```dotenv
APP_FEATURES='{"test":true,"missionTypeContext":true,"missionFlagsIcons":true}'
```

The default, unchanged:

<!-- verified: tests/App/config/services.yaml -->
```yaml
# config/services.yaml
parameters:
    feature_flag_default: false
```

The constants of the feature names, unchanged:

<!-- verified: tests/App/src/Service/Feature/FeatureFlags.php -->
```php
<?php

declare(strict_types=1);

namespace App\Service\Feature;

/**
 * The feature names of the project, as constants for PHP and for the YAML keys (!php/const).
 */
final class FeatureFlags
{
    public const TEST = 'test';
    public const MISSION_DOCUMENTS = 'missionDocuments';
    public const MISSION_TYPE_CONTEXT = 'missionTypeContext';
    public const MISSION_FLAGS_ICONS = 'missionFlagsIcons';
}
```

With Novaway, this gives: `test`, `missionTypeContext` and `missionFlagsIcons` enabled, `missionDocuments` disabled,
for everyone.

## 2. Configuration

Delete `config/packages/novaway_feature_flag.yaml` (and its variants per environment, e.g. under `when@test:` or
`config/packages/test/`) and create:

<!-- verified: tests/App/config/migration/vivace_feature_flag.yaml -->
```yaml
# config/packages/vivace_feature_flag.yaml
vivace_feature_flag:
    features:
        !php/const App\Service\Feature\FeatureFlags::TEST:
            enabled: '%env(bool:default:feature_flag_default:key:test:json:APP_FEATURES)%'
            description: 'Test'

        !php/const App\Service\Feature\FeatureFlags::MISSION_DOCUMENTS:
            enabled: '%env(bool:default:feature_flag_default:key:missionDocuments:json:APP_FEATURES)%'
            description: 'Mission Documents'
            # new: also enabled for these roles and groups, whatever APP_FEATURES says
            roles: ['ROLE_BETA_TESTER']
            groups: ['pilot']

        !php/const App\Service\Feature\FeatureFlags::MISSION_TYPE_CONTEXT:
            enabled: '%env(bool:default:feature_flag_default:key:missionTypeContext:json:APP_FEATURES)%'
            description: 'Mission Type Context'

        !php/const App\Service\Feature\FeatureFlags::MISSION_FLAGS_ICONS:
            enabled: '%env(bool:default:feature_flag_default:key:missionFlagsIcons:json:APP_FEATURES)%'
            description: 'Mission Flags Icons'
```

What changed:

- The root is `vivace_feature_flag`; `default_manager`, `managers`, `factory` and `options` are gone, and
  `features` moves up to the root.
- Keys, `!php/const`, the `%env(...)%` expressions, `description`, `.env.local` and `feature_flag_default` stay
  exactly as they were.
- `missionDocuments` gets `roles` and `groups`. They are **additive**: `enabled` (from `APP_FEATURES`) still switches
  the feature on for everyone; the roles and groups enable it in addition for beta testers and the group `pilot`
  while it is off. Leave them out for a migration without any change in behavior.

The results with the `.env.local` above:

| Feature | Novaway, everyone | after, anonymous | after, `ROLE_BETA_TESTER` or group `pilot` |
|---|---|---|---|
| `test` | enabled | enabled | enabled |
| `missionDocuments` (not in `APP_FEATURES`) | disabled | disabled | **enabled** (new targeting) |
| `missionTypeContext` | enabled | enabled | enabled |
| `missionFlagsIcons` | enabled | enabled | enabled |

Groups need a context provider of the project (README, "A project's own provider"); the bundle's provider has no
groups, the roles come from the security token.

**Check every feature of the old configuration for these differences:**

| In Novaway | Novaway's result | Here | Convert to |
|---|---|---|---|
| `name: { description: '...' }` (long form without `enabled`) | **enabled** | disabled | `enabled: true` explicitly |
| `name: []` | **enabled** | disabled | `name: true` |
| `name: ~` | **enabled** | configuration error | `name: true` |
| `name: true` / `false` / `'%env(bool:...)%'` | as written | as written | unchanged |
| several managers | enabled if any manager enables it | one map | one entry per name, with the resulting value |

`enabled` must be a boolean or an environment variable with `bool:` as the outermost processor; Novaway's factory
accepted anything its options resolver let through. Unknown options (Novaway features had none besides `enabled` and
`description`) are errors.

## 3. Composer and bundle registration

1. Swap the packages:

   ```bash
   composer remove novaway/feature-flag-bundle
   composer require vivace-project/feature-flag-bundle
   ```

2. `config/bundles.php`: remove Novaway's line (Symfony Flex may already have done it) and add the new bundle (there
   is no Flex recipe):

   ```php
   return [
       // ...
       // removed: Novaway\Bundle\FeatureFlagBundle\NovawayFeatureFlagBundle::class => ['all' => true],
       Vivace\FeatureFlagBundle\VivaceFeatureFlagBundle::class => ['all' => true],
   ];
   ```

3. Remove the import of Novaway's API routes, if the project had one (e.g. a `resource:
   '@NovawayFeatureFlagBundle/...'` in `config/routes/`).
4. Convert the configuration (section 2) and the code (sections 4 to 7), then rebuild the cache:

   ```bash
   php bin/console cache:clear
   ```

Checks:

```bash
composer show vivace-project/feature-flag-bundle       # installed
php bin/console debug:config vivace_feature_flag        # the features with their descriptions
php bin/console debug:container 'Vivace\FeatureFlagBundle\FeatureFlagManagerInterface'
php bin/console debug:router mission_documents          # route defaults _feature_enabled / _feature_disabled
php bin/console lint:container
grep -rnE 'Novaway|novaway|isFeatureEnabled|isFeatureDisabled|_features' config src templates tests
```

The `grep` must find nothing. This matters: after `composer remove`, a forgotten `#[Novaway\...\FeatureEnabled]`
attribute is **silently ignored** by PHP, because attribute classes are only loaded when someone asks for them. The
controller would then run without its gate. (A forgotten `_features` route default is an error instead, see section 7.)

## 4. PHP

Novaway's `Novaway\Bundle\FeatureFlagBundle\Manager\FeatureManager` becomes
`Vivace\FeatureFlagBundle\FeatureFlagManagerInterface`. `isEnabled()` and `isDisabled()` keep their meaning for
global flags; both now take an optional `FeatureContext` as the second argument.

Before:

```php
<?php

declare(strict_types=1);

namespace App\Service;

use App\Service\Feature\FeatureFlags;
use Novaway\Bundle\FeatureFlagBundle\Manager\FeatureManager;

final class MissionService
{
    public function __construct(
        private readonly FeatureManager $features,
    ) {
    }

    public function canUseDocuments(): bool
    {
        return $this->features->isEnabled(FeatureFlags::MISSION_DOCUMENTS);
    }

    public function showsLegacyIcons(): bool
    {
        return $this->features->isDisabled(FeatureFlags::MISSION_FLAGS_ICONS);
    }
}
```

After:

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

Further replacements:

| Novaway | Here |
|---|---|
| type `FeatureManager`, `ChainedFeatureManager` or `DefaultFeatureManager` | `FeatureFlagManagerInterface` |
| service `novaway_feature_flag.manager` | `vivace_feature_flag.manager` (better: autowire the interface) |
| services `novaway_feature_flag.manager.<name>`, `novaway_feature_flag.storage.<name>` | none, there is one manager |
| `getName()`, `all()`, `Feature`/`FeatureFlag` models, `getDescription()`, `getOptions()` | none |
| mocks of `FeatureManager` in tests | mocks of `FeatureFlagManagerInterface` (two methods) |

Without a context, `isEnabled()` now uses the current user; for global flags that changes nothing. In commands and
Messenger handlers there is no user, so targeting needs an explicit `FeatureContext` there, built from the user the
handler loaded (as `canUseDocumentsFor()` does), never from roles or groups the message carries.

## 5. Twig

`isFeatureEnabled()` becomes `feature_enabled()`, `isFeatureDisabled()` becomes `feature_disabled()`; the argument
stays the same.

Before:

```twig
{% if isFeatureEnabled('missionDocuments') %}
    {% include 'mission/documents.html.twig' %}
{% endif %}

{% if isFeatureDisabled('missionTypeContext') %}
    {# fallback view #}
    {% include 'mission/type_context_fallback.html.twig' %}
{% endif %}
```

After:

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

`constant('App\\Service\\Feature\\FeatureFlags::MISSION_DOCUMENTS')` as the argument works as before. A forgotten
`isFeatureEnabled()` stops the template from compiling (`Unknown "isFeatureEnabled" function`), so it cannot go
unnoticed once the template is rendered or checked with `php bin/console lint:twig templates`.

## 6. Controller attributes

The attributes keep their names and the parameter `name:`; only the namespace changes:
`Novaway\Bundle\FeatureFlagBundle\Attribute\` becomes `Vivace\FeatureFlagBundle\Attribute\`.

Before:

```php
<?php

declare(strict_types=1);

namespace App\Controller;

use Novaway\Bundle\FeatureFlagBundle\Attribute\FeatureDisabled;
use Novaway\Bundle\FeatureFlagBundle\Attribute\FeatureEnabled;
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

After:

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

- On a class, the attribute applies to every action; on a method, to that action. All of them must be met (AND),
  as with Novaway, and a failed one answers **404** before the controller runs, as with Novaway's default.
- `exceptionClass:` and `exceptionFactory:` do not exist. PHP throws an `Error` ("Unknown named parameter") when the
  attribute is read, so the request fails with 500 until they are removed. See
  [section 8](#8-not-supported-in-v1) for a replacement.
- Novaway threw an `UnexpectedValueException` when the same feature appeared on the class and on the method; here
  both are simply checked.
- **Attributes on parent classes now apply.** Novaway, like Symfony, read only the controller's own class, so a
  `#[FeatureEnabled]` on a base controller had no effect. Here it gates every controller that extends the base class:
  check such base classes, they may close routes that were open before.
- The attributes go on classes and methods only (Novaway allowed any target, but only read those two), and only on
  HTTP controllers: on commands, Messenger handlers or services they have no effect, with Novaway as now.

## 7. Routing

Novaway's `_features` list becomes two route defaults: `_feature_enabled` for the entries with `enabled: true` and
`_feature_disabled` for those with `enabled: false`. Each takes one name or a list of names.

Before:

```yaml
# config/routes.yaml (before)
mission_documents:
    path: /missions/documents
    controller: App\Controller\MissionController::documents
    defaults:
        _features:
            - { feature: missionDocuments, enabled: true }
            - { feature: missionTypeContext, enabled: true }
            - { feature: legacyMode, enabled: false }
```

After:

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

- All entries must be met (AND), together with the attributes of the controller, as before. A failed one answers
  **404** before the controller runs.
- A single condition can be written without a list: `_feature_enabled: missionDocuments`.
- The same goes for attribute routes: `#[Route('/missions/documents', defaults: ['_feature_enabled' =>
  ['missionDocuments', 'missionTypeContext'], '_feature_disabled' => 'legacyMode'])]`.
- Novaway's README shows `{ feature: foo }` without `enabled` as "enabled"; in Novaway 3.0.1 that entry fails with
  "Undefined array key "enabled"". Where it exists, the intent was `_feature_enabled: foo`.
- Entries with `exceptionClass` or `exceptionFactory`: see section 8.
- A gate on a login route (the check path of `form_login`, `json_login`, `login_link`) never switched the login off,
  with Novaway neither: the authenticator answers before any controller gate. README, "What a gate does not cover",
  shows what to do instead.
- `~` or `[]` as a route default is an error now; with Novaway an empty or missing `_features` list gated nothing.
- A forgotten `_features` default is **not** ignored: the bundle answers it with a `LogicException` (HTTP 500) that
  points here, so a route never opens because its gate was lost in the migration.

## 8. Not supported in v1

These parts of Novaway have no counterpart. They are not API-compatible, and nothing emulates them:

| Novaway | Manual migration |
|---|---|
| Several managers, `ChainedFeatureManager`, `default_manager` | Merge all features into the one `features` map. Novaway enabled a feature if any manager did; write that resulting value. Use name prefixes where managers separated areas. |
| Storage factories, own `Storage` implementations, `factory`/`options` | None in v1. A project that read flags from elsewhere decorates or replaces `FeatureFlagManagerInterface` (README, "Replacing or decorating the manager"). |
| `exceptionClass` (attributes and routes) | Gates always answer 404. For another response, check in the controller with `FeatureFlagManagerInterface` and throw the exception there, or convert the `NotFoundHttpException` in an own `kernel.exception` listener. |
| `exceptionFactory`, the interface `ExceptionFactory` | As for `exceptionClass`. |
| REST API `GET /features` (`FeatureApiController`) | None, and no HTTP endpoint at all. If a frontend needs flags, a project controller returns exactly those it needs, behind the project's access control. |
| Console command `novaway:feature-flag:list` | `php bin/console debug:config vivace_feature_flag` shows the features with their descriptions (`--resolve-env` resolves the environment variables). |
| Profiler panel (data collector) | None. |
| Expression Language functions `is_feature_enabled()`, `is_feature_disabled()` (a provider class of Novaway, which projects registered themselves) | None. Use the route defaults or attributes, or an own expression function provider that calls `FeatureFlagManagerInterface`. |
| `FeatureManager::all()`, `getName()`, the `Feature` models with `getOptions()` | None. |

## 9. Semantics compared

| Topic | novaway/feature-flag-bundle 3.0.1 | vivace-project/feature-flag-bundle |
|---|---|---|
| Global flag | `enabled` of the storage | `enabled`; same results for the same YAML and environment |
| Long form without `enabled`, `[]`, `~` | enabled | disabled, disabled, configuration error |
| Unknown feature | disabled, no exception | disabled, no exception |
| Feature names | strings, case-sensitive | the same; also `!php/const` keys |
| Environment variables | Symfony's processors | the same; `enabled` must resolve to a boolean (`bool:`) |
| Several managers | OR across managers | one map |
| Users, roles, groups | none | additive: `enabled` OR user OR role OR group |
| Controller attributes and route defaults | all conditions (AND) | all conditions (AND), attributes and route defaults together |
| Same feature on class and method | `UnexpectedValueException` | both checked |
| Gate attributes on a parent class | ignored | applied |
| When the gate runs | `kernel.controller`, priority 0 | last on `kernel.controller` (-10001), for the controller that runs |
| Failed gate | `NotFoundHttpException` (404), or `exceptionClass`/`exceptionFactory` | always `NotFoundHttpException` (404) |
| User identifier | none | `getUserIdentifier()` of the token, or what a project's provider returns (e.g. a UUID) |
| Role hierarchy | none | SecurityBundle's hierarchy extends the roles of every context |
| Anonymous access | all flags are global | only `enabled` counts; targeted features stay off |
| Twig | `isFeatureEnabled()`, `isFeatureDisabled()` | `feature_enabled()`, `feature_disabled()` |
| HTTP endpoint | `GET /features` when its routes are imported | none |

The **user identifier** deserves a decision per project: the bundle's provider uses `getUserIdentifier()`, i.e. the
login name or e-mail address. If `users:` should hold database IDs or UUIDs, or `groups:` should be used at all, the
project needs its own context provider (README, "A project's own provider").

Feature flags were never access control and are not now: the targeting by roles hides or shows functionality; the
security of routes and data stays in the application's access control.

## 10. Checklist per project

- [ ] `composer remove novaway/feature-flag-bundle`; `composer require vivace-project/feature-flag-bundle`.
- [ ] `config/bundles.php`: Novaway's line gone, `VivaceFeatureFlagBundle` added.
- [ ] Convert `config/packages/novaway_feature_flag.yaml` (and its per-environment variants) to
      `config/packages/vivace_feature_flag.yaml`; delete the old files.
- [ ] Long forms without `enabled`, `[]` and `~`: write `enabled: true` where Novaway had them enabled.
- [ ] Several managers merged into one map.
- [ ] `APP_FEATURES` and `feature_flag_default` exist in every environment as before (`.env`, `.env.local`, the
      server, CI).
- [ ] PHP: `FeatureManager` → `FeatureFlagManagerInterface`, including mocks in tests.
- [ ] Twig: `isFeatureEnabled` → `feature_enabled`, `isFeatureDisabled` → `feature_disabled`.
- [ ] Attributes: new namespace; `exceptionClass`/`exceptionFactory` removed and replaced where needed; gate
      attributes on base controllers checked (they now apply to the controllers that extend them).
- [ ] Routes: `_features` → `_feature_enabled` / `_feature_disabled`.
- [ ] Gates on login or logout routes replaced by a check in the authenticator (README, "What a gate does not
      cover"); names in gates as constants, so a removed feature cannot leave a `_feature_disabled` gate open.
- [ ] Import of Novaway's `/features` routes removed; consumers of that API (frontend, monitoring) served otherwise.
- [ ] Optional: roles, groups or users added (additive), and an own context provider if IDs or groups are needed.
- [ ] `php bin/console cache:clear`, `debug:config vivace_feature_flag`, `lint:container`, `lint:twig templates`.
- [ ] `grep -rnE 'Novaway|novaway|isFeatureEnabled|isFeatureDisabled|_features' config src templates tests` finds
      nothing.
- [ ] The regression tests below pass.
- [ ] After the deployment: restart the workers (Messenger, long-running runtimes), so they read the configuration.

## 11. Regression tests

At least these checks belong in each migrated project: a global flag on and off, a key missing in `APP_FEATURES`,
roles, groups and users, Twig, a 404 of a controller attribute and of a route default, and no user leaking into
the next request. A template for a project's `tests/`, to adapt where it says "project" (the user lookup, the route,
the names):

```php
<?php

declare(strict_types=1);

namespace App\Tests\Feature;

use App\Repository\UserRepository;
use App\Service\Feature\FeatureFlags;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Twig\Environment;

final class FeatureFlagRegressionTest extends WebTestCase
{
    private ?string $appFeatures = null;

    protected function setUp(): void
    {
        parent::setUp();
        // the value from the project's .env files, restored after each test
        $this->appFeatures = $_SERVER['APP_FEATURES'] ?? null;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        self::setAppFeatures($this->appFeatures);
    }

    public function testGlobalFlagOnAndOff(): void
    {
        self::assertTrue(self::features('{"test":true}')->isEnabled(FeatureFlags::TEST));
        self::assertFalse(self::features('{"test":false}')->isEnabled(FeatureFlags::TEST));
    }

    public function testAMissingKeyFallsBackToFeatureFlagDefault(): void
    {
        self::assertFalse(self::features('{"test":true}')->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext()));
    }

    public function testRolesGroupsAndUsers(): void
    {
        $features = self::features('{}');

        self::assertTrue($features->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext('someone', ['ROLE_BETA_TESTER'])));
        self::assertTrue($features->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext('someone', [], ['pilot'])));
        self::assertFalse($features->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext('someone', ['ROLE_USER'])));
        self::assertFalse($features->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext()));
    }

    public function testTwig(): void
    {
        self::features('{"missionTypeContext":true}');
        $twig = static::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $template = $twig->createTemplate("{{ feature_enabled('missionDocuments') ? 'on' : 'off' }}|{{ feature_disabled('missionTypeContext') ? 'on' : 'off' }}");
        self::assertSame('off|off', $template->render());
    }

    public function testGatesAnswer404AndNoUserLeaksIntoTheNextRequest(): void
    {
        self::setAppFeatures('{"missionTypeContext":true}');
        $client = static::createClient();
        $client->disableReboot(); // one container for all requests, like a worker

        $client->request('GET', '/missions/documents'); // project: a route with a gate
        self::assertResponseStatusCodeSame(404);

        // project: a user with ROLE_BETA_TESTER
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'beta@example.com']));
        $client->request('GET', '/missions/documents');
        self::assertResponseIsSuccessful();

        $client->getCookieJar()->clear(); // logged out again
        $client->request('GET', '/missions/documents');
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * The manager of a new kernel for the given APP_FEATURES: Symfony reads the variable when it creates the manager.
     */
    private static function features(string $appFeatures): FeatureFlagManagerInterface
    {
        self::setAppFeatures($appFeatures);
        self::ensureKernelShutdown();
        self::bootKernel();

        return static::getContainer()->get(FeatureFlagManagerInterface::class);
    }

    private static function setAppFeatures(?string $appFeatures): void
    {
        if (null === $appFeatures) {
            unset($_SERVER['APP_FEATURES'], $_ENV['APP_FEATURES']);

            return;
        }
        $_SERVER['APP_FEATURES'] = $_ENV['APP_FEATURES'] = $appFeatures;
    }
}
```

The template is not part of this bundle's test suite, because it depends on the project's users and routes. It was
run once as it is in the bundle's test application, set up like a project (the configuration of section 2, a firewall
with a session for `loginUser()`, a `UserRepository`), on Symfony 8.1. `tests/Functional/MigrationRegressionTest.php`
runs the same checks against the configuration of section 2 in every pipeline.
