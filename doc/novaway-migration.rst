Migrating from novaway/feature-flag-bundle
==========================================

This guide moves an application from ``novaway/feature-flag-bundle`` to
``vivace-project/feature-flag-bundle``, step by step, with the configuration of
a real project as the example. Feature names, PHP constants and environment
variables stay as they are.

.. caution::

    There is no automatic compatibility. The configuration root, the PHP
    interface, the Twig functions, the attribute namespace and the route
    defaults all change, and a few features of Novaway have no counterpart (see
    `Not Supported`_). Global flags give the same results after the migration;
    every place that uses Novaway has to be converted, and the
    `Regression Tests`_ at the end show that nothing was missed.

The "before" examples were run with ``novaway/feature-flag-bundle`` 3.0.1 in a
Symfony 7.4 application, including the results stated for them.

The Starting Point
------------------

Novaway registers one or more managers (``novaway_feature_flag.managers.<name>``),
each built by a factory service from its ``options``. The factory
``novaway_feature_flag.factory.array`` takes the flags from
``options.features``, each with ``enabled`` and ``description``.
``default_manager`` names a manager, but all managers are chained: a feature is
enabled if any manager enables it.

The example project has one manager with four flags. Their values come from
the JSON in the environment variable ``APP_FEATURES``; a key that is missing in
the JSON falls back to the parameter ``feature_flag_default``:

.. code-block:: yaml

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

The environment, the default and the constants of the feature names stay
unchanged by the migration. ``missionDocuments`` is not in ``APP_FEATURES``, so
it takes the default:

.. verified: tests/App/.env.local

.. code-block:: env

    # .env.local
    APP_FEATURES='{"test":true,"missionTypeContext":true,"missionFlagsIcons":true}'

.. verified: tests/App/config/services.yaml

.. code-block:: yaml

    # config/services.yaml
    parameters:
        feature_flag_default: false

.. verified: tests/App/src/Service/Feature/FeatureFlags.php

::

    // src/Service/Feature/FeatureFlags.php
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

With Novaway, this gives ``test``, ``missionTypeContext`` and
``missionFlagsIcons`` enabled and ``missionDocuments`` disabled, for everyone.

Configuration
-------------

Delete ``config/packages/novaway_feature_flag.yaml`` and its variants per
environment (below ``when@test:`` or in ``config/packages/test/``, for example)
and create:

.. verified: tests/App/config/migration/vivace_feature_flag.yaml

.. code-block:: yaml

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

What changed:

* The root is ``vivace_feature_flag``. ``default_manager``, ``managers``,
  ``factory`` and ``options`` are gone, and ``features`` moves up to the root.
* Keys, ``!php/const``, the ``%env(...)%`` expressions, ``description``,
  ``.env.local`` and ``feature_flag_default`` stay exactly as they were.
* ``missionDocuments`` gets ``roles`` and ``groups``. They only add:
  ``enabled`` (from ``APP_FEATURES``) still switches the feature on for
  everyone; the roles and groups enable it in addition for beta testers and the
  group ``pilot`` while it is off. Leave them out for a migration without any
  change in behavior. Groups need :ref:`a context provider of your own
  <feature-flag-own-provider>`; the bundle's provider has none.

The results with the ``.env.local`` above:

======================  =================  =================  ===============================================
Feature                 Novaway, everyone  Vivace, anonymous  Vivace, ``ROLE_BETA_TESTER`` or group ``pilot``
======================  =================  =================  ===============================================
``test``                enabled            enabled            enabled
``missionDocuments``    disabled           disabled           **enabled** (new targeting)
``missionTypeContext``  enabled            enabled            enabled
``missionFlagsIcons``   enabled            enabled            enabled
======================  =================  =================  ===============================================

Check every feature of the old configuration for these differences:

========================================  ==============  ===================  ===================
In Novaway                                Novaway         Vivace               Convert to
========================================  ==============  ===================  ===================
long form without ``enabled``             **enabled**     disabled             ``enabled: true``
``name: []``                              **enabled**     disabled             ``name: true``
``name: ~``                               **enabled**     configuration error  ``name: true``
``true``, ``false``, ``%env(bool:...)%``  as written      as written           unchanged
several managers                          enabled if any  one map              the resulting value
========================================  ==============  ===================  ===================

``enabled`` must be a boolean or an environment variable with ``bool:`` as the
outermost processor; Novaway's factory accepted anything its options resolver
let through. Unknown options are errors (Novaway features had none besides
``enabled`` and ``description``).

Composer and Bundle Registration
--------------------------------

Swap the packages:

.. code-block:: terminal

    $ composer remove novaway/feature-flag-bundle
    $ composer require vivace-project/feature-flag-bundle

In ``config/bundles.php``, remove Novaway's line (Symfony Flex may already have
done it) and add the new bundle if Flex did not::

    // config/bundles.php
    return [
        // ...
        // removed: Novaway\Bundle\FeatureFlagBundle\NovawayFeatureFlagBundle::class => ['all' => true],
        Vivace\FeatureFlagBundle\VivaceFeatureFlagBundle::class => ['all' => true],
    ];

Remove the import of Novaway's API routes, if your application had one (a
``resource: '@NovawayFeatureFlagBundle/...'`` in ``config/routes/``, for
example). Convert the configuration and the code as described on this page,
then rebuild the cache and check the result:

.. code-block:: terminal

    $ php bin/console cache:clear
    $ php bin/console debug:config vivace_feature_flag
    $ php bin/console debug:container 'Vivace\FeatureFlagBundle\FeatureFlagManagerInterface'
    $ php bin/console debug:router mission_documents
    $ php bin/console lint:container
    $ grep -rnE 'Novaway|novaway|isFeatureEnabled|isFeatureDisabled|_features' config src templates tests

The ``grep`` must find nothing. After ``composer remove``, PHP **silently
ignores** a forgotten ``#[Novaway\...\FeatureEnabled]`` attribute, because
attribute classes are only loaded when someone asks for them; the controller
would then run without its gate. A forgotten ``_features`` route default is an
error instead, see `Routing`_.

PHP
---

``Novaway\Bundle\FeatureFlagBundle\Manager\FeatureManager`` becomes
``Vivace\FeatureFlagBundle\FeatureFlagManagerInterface``. ``isEnabled()`` and
``isDisabled()`` keep their meaning for global flags; both now take an optional
``FeatureContext`` as the second argument.

Before::

    // src/Service/MissionService.php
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
    }

After::

    // src/Service/MissionService.php
    namespace App\Service;

    use App\Service\Feature\FeatureFlags;
    use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;

    final class MissionService
    {
        public function __construct(
            private readonly FeatureFlagManagerInterface $features,
        ) {
        }

        public function canUseDocuments(): bool
        {
            return $this->features->isEnabled(FeatureFlags::MISSION_DOCUMENTS);
        }
    }

Further replacements:

* the types ``FeatureManager``, ``ChainedFeatureManager`` and
  ``DefaultFeatureManager`` become ``FeatureFlagManagerInterface``;
* the service ``novaway_feature_flag.manager`` becomes
  ``vivace_feature_flag.manager`` (better: autowire the interface);
* the services ``novaway_feature_flag.manager.<name>`` and
  ``novaway_feature_flag.storage.<name>`` have no counterpart: there is one
  manager;
* ``getName()``, ``all()``, the ``Feature`` and ``FeatureFlag`` models,
  ``getDescription()`` and ``getOptions()`` have no counterpart;
* mocks of ``FeatureManager`` in tests become mocks of
  ``FeatureFlagManagerInterface``, which has two methods.

Without a context, ``isEnabled()`` now uses the current user; for global flags
that changes nothing. Console commands and Messenger handlers have no user, so
targeting needs an explicit ``FeatureContext`` there, built from the user the
handler loaded, never from roles or groups the message carries (see
:doc:`/checking-features`).

Twig
----

``isFeatureEnabled()`` becomes ``feature_enabled()``, ``isFeatureDisabled()``
becomes ``feature_disabled()``; the argument stays the same.

Before:

.. code-block:: html+twig

    {# templates/mission/index.html.twig #}
    {% if isFeatureEnabled('missionDocuments') %}
        {% include 'mission/documents.html.twig' %}
    {% endif %}

After:

.. verified: tests/App/templates/mission/index.html.twig

.. code-block:: html+twig

    {# templates/mission/index.html.twig #}
    {% if feature_enabled('missionDocuments') %}
        {% include 'mission/documents.html.twig' %}
    {% endif %}

A name from ``constant(...)`` works as before. A forgotten
``isFeatureEnabled()`` stops the template from compiling
(``Unknown "isFeatureEnabled" function``), so it cannot go unnoticed once the
template is rendered or checked with ``php bin/console lint:twig templates``.

Controller Attributes
---------------------

The attributes keep their names and the parameter ``name:``; only the
namespace changes: ``Novaway\Bundle\FeatureFlagBundle\Attribute\`` becomes
``Vivace\FeatureFlagBundle\Attribute\``.

Before::

    // src/Controller/MissionController.php
    use Novaway\Bundle\FeatureFlagBundle\Attribute\FeatureDisabled;
    use Novaway\Bundle\FeatureFlagBundle\Attribute\FeatureEnabled;

.. verified: tests/App/src/Controller/MissionController.php

After::

    // src/Controller/MissionController.php
    use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
    use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;

* On a class, the attribute applies to every action; on a method, to that
  action. All of them must be met (AND), as with Novaway, and a failed one
  answers 404 before the controller runs, as Novaway did by default.
* ``exceptionClass:`` and ``exceptionFactory:`` do not exist. PHP throws an
  ``Error`` ("Unknown named parameter") when the attribute is read, so the
  request fails with 500 until you remove them. See `Not Supported`_ for a
  replacement.
* Novaway threw an ``UnexpectedValueException`` when the same feature appeared
  on the class and on the method; now both are simply checked.
* **Attributes on parent classes now apply.** Novaway, like Symfony, read only
  the controller's own class, so a ``#[FeatureEnabled]`` on a base controller
  had no effect. Now it gates every controller that extends the base class:
  check such base classes, they may close routes that were open before.
* The attributes go on classes and methods only, and only on HTTP
  controllers. On commands, Messenger handlers or services they have no
  effect, with Novaway as now.

Routing
-------

Novaway's ``_features`` list becomes two route defaults: ``_feature_enabled``
for the entries with ``enabled: true`` and ``_feature_disabled`` for those with
``enabled: false``. Each takes one name or a list of names.

Before:

.. code-block:: yaml

    # config/routes.yaml (before)
    mission_documents:
        path: /missions/documents
        controller: App\Controller\MissionController::documents
        defaults:
            _features:
                - { feature: missionDocuments, enabled: true }
                - { feature: missionTypeContext, enabled: true }
                - { feature: legacyMode, enabled: false }

After:

.. verified: tests/App/config/routes.yaml

.. code-block:: yaml

    # config/routes.yaml
    mission_documents:
        path: /missions/documents
        controller: App\Controller\MissionController::documents
        defaults:
            _feature_enabled: ['missionDocuments', 'missionTypeContext']
            _feature_disabled: ['legacyMode']

* All entries must be met (AND), together with the attributes of the
  controller, as before. A failed one answers 404 before the controller runs.
* A single condition can be written without a list:
  ``_feature_enabled: missionDocuments``.
* Novaway's README shows ``{ feature: foo }`` without ``enabled`` as enabled;
  in Novaway 3.0.1 that entry fails with ``Undefined array key "enabled"``.
  Where it exists, the intent was ``_feature_enabled: foo``.
* A gate on a login route never switched the login off, with Novaway neither:
  the authenticator answers before any controller gate. See
  :ref:`what a gate does not cover <feature-flag-gate-limits>`.
* ``~`` or ``[]`` as a route default is an error now; with Novaway an empty or
  missing ``_features`` list gated nothing.
* A forgotten ``_features`` default is **not** ignored: the bundle answers it
  with a ``LogicException`` (HTTP 500), so a route never opens because its gate
  was lost in the migration.

Not Supported
-------------

These parts of Novaway have no counterpart. Nothing emulates them:

Several managers, ``ChainedFeatureManager``, ``default_manager``
    Merge all features into the one ``features`` map. Novaway enabled a feature
    if any manager did; write that resulting value. Use name prefixes where
    managers separated areas.

Storage factories, own ``Storage`` implementations, ``factory`` and ``options``
    A project that read flags from elsewhere decorates or replaces
    ``FeatureFlagManagerInterface`` (see :doc:`/extending`).

``exceptionClass`` and ``exceptionFactory`` (attributes and routes), the ``ExceptionFactory`` interface
    Gates always answer 404. For another response, check the feature in the
    controller with ``FeatureFlagManagerInterface`` and throw the exception
    there, or convert the ``NotFoundHttpException`` in a ``kernel.exception``
    listener of your own.

The REST API ``GET /features`` (``FeatureApiController``)
    There is no HTTP endpoint at all. If a frontend needs flags, a controller of
    your application returns exactly those it needs, behind your access
    control.

The console command ``novaway:feature-flag:list``
    ``php bin/console debug:config vivace_feature_flag`` shows the features with
    their descriptions; ``--resolve-env`` resolves the environment variables.

The profiler panel
    None.

The Expression Language functions ``is_feature_enabled()`` and ``is_feature_disabled()``
    None. Use the route defaults or the attributes, or an expression function
    provider of your own that calls ``FeatureFlagManagerInterface``.

``FeatureManager::all()``, ``getName()``, the ``Feature`` models with ``getOptions()``
    None.

Semantics Compared
------------------

=================================  =================================  ===========================================
Topic                              novaway/feature-flag-bundle 3.0.1  vivace-project/feature-flag-bundle
=================================  =================================  ===========================================
Global flag                        ``enabled`` of the storage         ``enabled``; same results
Long form without ``enabled``      enabled                            disabled
``[]`` and ``~``                   enabled                            disabled, configuration error
Unknown feature                    disabled, no exception             disabled, no exception
Feature names                      strings, case-sensitive            the same; also ``!php/const`` keys
Environment variables              Symfony's processors               the same; ``enabled`` must use ``bool:``
Several managers                   OR across managers                 one map
Users, roles, groups               none                               enabled OR user OR role OR group
Attributes and route defaults      all conditions (AND)               all conditions (AND), both together
Same feature on class and method   ``UnexpectedValueException``       both checked
Gate attributes on a parent class  ignored                            applied
When the gate runs                 ``kernel.controller``, priority 0  last on ``kernel.controller`` (-10001)
Failed gate                        404, or a configured exception     always 404
User identifier                    none                               ``getUserIdentifier()``, or your provider's
Role hierarchy                     none                               extends the roles of every context
Anonymous access                   all flags are global               only ``enabled`` counts
Twig                               ``isFeatureEnabled()``             ``feature_enabled()``
HTTP endpoint                      ``GET /features``                  none
=================================  =================================  ===========================================

The **user identifier** deserves a decision per project: the bundle's provider
uses ``getUserIdentifier()``, that is the login name or email address. If
``users`` should hold database IDs or UUIDs, or if you want to use ``groups``
at all, you need :ref:`a context provider of your own
<feature-flag-own-provider>`.

Feature flags were never access control and are not now: targeting by roles
hides or shows functionality; the security of routes and data stays in your
application's access control.

Checklist
---------

* ``composer remove novaway/feature-flag-bundle``, then
  ``composer require vivace-project/feature-flag-bundle``.
* ``config/bundles.php``: Novaway's line gone, ``VivaceFeatureFlagBundle``
  added.
* ``config/packages/novaway_feature_flag.yaml`` and its per-environment
  variants converted to ``config/packages/vivace_feature_flag.yaml``; the old
  files deleted.
* Long forms without ``enabled``, ``[]`` and ``~``: ``enabled: true`` written
  where Novaway had them enabled.
* Several managers merged into one map.
* ``APP_FEATURES`` and ``feature_flag_default`` exist in every environment as
  before (``.env``, ``.env.local``, the server, CI).
* PHP: ``FeatureManager`` replaced by ``FeatureFlagManagerInterface``,
  including mocks in tests.
* Twig: ``isFeatureEnabled`` replaced by ``feature_enabled``,
  ``isFeatureDisabled`` by ``feature_disabled``.
* Attributes: new namespace; ``exceptionClass`` and ``exceptionFactory``
  removed and replaced where needed; gate attributes on base controllers
  checked, because they now apply to the controllers that extend them.
* Routes: ``_features`` replaced by ``_feature_enabled`` and
  ``_feature_disabled``.
* Gates on login or logout routes replaced by a check in the authenticator;
  names in gates written as constants, so a removed feature cannot leave a
  ``_feature_disabled`` gate open.
* The import of Novaway's ``/features`` routes removed; consumers of that API
  (frontend, monitoring) served otherwise.
* Optional: roles, groups or users added, and a context provider of your own
  if you need IDs or groups.
* ``php bin/console cache:clear``, ``debug:config vivace_feature_flag``,
  ``lint:container`` and ``lint:twig templates`` run.
* ``grep -rnE 'Novaway|novaway|isFeatureEnabled|isFeatureDisabled|_features' config src templates tests``
  finds nothing.
* The regression tests below pass.
* After the deployment: the workers (Messenger, long-running runtimes)
  restarted, so they read the new configuration.

Regression Tests
----------------

At least these checks belong in each migrated project: a global flag on and
off, a key missing in ``APP_FEATURES``, roles, groups and users, Twig, a 404 of
a controller attribute and of a route default, and no user leaking into the
next request. Here is a template for your ``tests/`` directory; adapt the parts
marked "project" (the user lookup, the route, the names)::

    // tests/Feature/FeatureFlagRegressionTest.php
    namespace App\Tests\Feature;

    use App\Repository\UserRepository;
    use App\Service\Feature\FeatureFlags;
    use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
    use Twig\Environment;
    use Vivace\FeatureFlagBundle\FeatureContext;
    use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;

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

The login part of the last test needs a firewall with a session, so that
``loginUser()`` works.
