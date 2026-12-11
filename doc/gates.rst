Gating Controllers and Routes
=============================

A gate lets a controller run only while a feature is enabled, or only while it
is disabled. You set gates with controller attributes or with route defaults.
If a condition is not met, the request ends with a **404** response
(``Symfony\Component\HttpKernel\Exception\NotFoundHttpException``) before the
controller runs.

Controller Attributes
---------------------

.. verified: tests/App/src/Controller/MissionController.php

``#[FeatureEnabled(name: '...')]`` lets a controller run only when the feature
is enabled, ``#[FeatureDisabled(name: '...')]`` only when it is disabled or
unknown. Both go on classes and methods and can be repeated::

    // src/Controller/MissionController.php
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

* The attributes of the class and of the method all apply (**AND**). An
  attribute on a method never replaces the one on the class.
* Attributes on **parent classes** apply too. PHP does not inherit attributes,
  and Symfony ignores an ``#[IsGranted]`` on a parent class; the bundle reads
  the parent classes on purpose, so that a gate on a base controller cannot
  silently fall away.
* An empty name is an error when the attribute is read.

How Gates Run
~~~~~~~~~~~~~

A listener checks the gates on the ``kernel.controller`` event with the
priority -10001, after Symfony's own listeners of that event. This has two
consequences:

* if another listener replaces the controller, the gate applies to the
  controller that finally runs;
* the gate runs before the controller's arguments are resolved, so no entity
  is loaded for a feature that is off.

The listener works for controller services (``Class::method``) and invokable
controllers alike. Symfony's error pages are not gated.

Besides HTTP controllers, the attributes gate
:doc:`console commands </console>` and :doc:`admins </admin>`. On a Messenger
handler, a service method, a Live Component action or an API Platform
operation they have no effect: check ``isEnabled()`` there.

Sub-requests are gated too. The 404 of a gated controller that a template
renders with ``render(controller(...))`` fails the whole page, so wrap such a
call in a condition:

.. code-block:: html+twig

    {# templates/mission/index.html.twig #}
    {% if feature_enabled('missionDocuments') %}
        {{ render(controller('App\\Controller\\MissionController::documents')) }}
    {% endif %}

Route Defaults
--------------

You can gate a route without touching its controller, with the route defaults
``_feature_enabled`` and ``_feature_disabled``. Each takes a feature name or a
list of names:

.. verified: tests/App/config/routes.yaml

.. code-block:: yaml

    # config/routes.yaml
    mission_documents:
        path: /missions/documents
        controller: App\Controller\MissionController::documents
        defaults:
            _feature_enabled: ['missionDocuments', 'missionTypeContext']
            _feature_disabled: ['legacyMode']

The same works on attribute routes::

    // src/Controller/MissionController.php
    namespace App\Controller;

    use Symfony\Component\HttpFoundation\Response;
    use Symfony\Component\Routing\Attribute\Route;

    final class MissionController
    {
        #[Route('/missions/documents', defaults: ['_feature_enabled' => 'missionDocuments'])]
        public function documents(): Response
        {
            // ...
        }
    }

* All conditions of the route and of the controller's attributes must be met
  (**AND**); otherwise the request ends with a 404 before the controller runs,
  or before the firewall with the option
  :ref:`route_gate.before_firewall <feature-flag-before-firewall>`.
* Symfony matches the route and generates its URLs as usual: a route is not
  removed while its feature is off.
* A value that is neither a name nor a non-empty list of names (a number, a
  map, an empty string, ``~``, ``[]``) is an error (``LogicException``, HTTP
  500), never an open route. The same goes for ``_features``, the route default
  of novaway/feature-flag-bundle, which would otherwise no longer gate anything
  after a :doc:`migration </novaway-migration>`.

.. caution::

    An unknown feature counts as disabled. For ``#[FeatureDisabled]`` and
    ``_feature_disabled`` that means **open**: a misspelled, renamed or removed
    feature lets every request through. Use PHP constants for the names of such
    gates (``#[FeatureDisabled(name: FeatureFlags::LEGACY_MODE)]``): a typo or a
    constant removed together with its feature is then a PHP error, and the
    request fails instead of passing.

The bundle has no HTTP endpoint that lists the features.

Gating Routes by a Rule
~~~~~~~~~~~~~~~~~~~~~~~

.. verified: tests/App/src/Feature/ModuleRouteResolver.php

For the routes of other packages, which cannot name the features of your
project, or for a rule such as "every route to the controllers of a module", a
service that implements
``Vivace\FeatureFlagBundle\Http\RouteFeatureResolverInterface`` adds
conditions. The service is autoconfigured::

    // src/Feature/ModuleRouteResolver.php
    namespace App\Feature;

    use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
    use Vivace\FeatureFlagBundle\Http\RouteFeatureResolverInterface;
    use Symfony\Component\HttpFoundation\Request;

    /**
     * Every route to a module's controller needs the module's feature: App\Controller\Billing\... needs "module.billing".
     */
    final class ModuleRouteResolver implements RouteFeatureResolverInterface
    {
        public function conditionsFor(Request $request): iterable
        {
            $controller = $request->attributes->get('_controller');
            if (\is_string($controller) && 1 === preg_match('/^App\\\\Controller\\\\(\w+)\\\\/', $controller, $module)) {
                yield new FeatureEnabled(name: 'module.'.strtolower($module[1]));
            }
        }
    }

* The resolver is asked once per request that has a route (main and
  sub-requests), after routing: the request attributes hold ``_route``,
  ``_controller`` and the route defaults, for example one that the route loader
  of another package sets. It is not asked for requests without a route, such
  as fragments (``render(controller(...))``) and error pages.
* Its conditions are added to the route defaults (**AND**); anything but
  ``FeatureEnabled`` and ``FeatureDisabled`` objects is an error, never
  ignored.
* The conditions must follow from the route, never from the user or the
  session: before the firewall there is none. The features themselves are
  checked with the context, as for a route default.

.. _feature-flag-before-firewall:

Before the Firewall
~~~~~~~~~~~~~~~~~~~

The gate checks the conditions of a route before the controller runs, that is
after the firewall: on a path that needs a login, an anonymous user first gets
the login page or a 401, and only a logged-in user gets the 404. With the
option ``route_gate.before_firewall``, the route defaults and the route
resolvers are checked before the firewall:

.. verified: tests/App/config/before_firewall.yaml

.. code-block:: yaml

    # config/packages/vivace_feature_flag.yaml
    vivace_feature_flag:
        route_gate:
            before_firewall: true

* A listener on ``kernel.request`` checks them with the priority 16: after the
  router (32), which has set the route, and before the firewall (8). A route
  whose feature is off answers 404 to everybody, like an unknown one: no login
  page, no HTTP basic challenge, no 401 of an API, and no authenticator looks
  at credentials for it. A route default on the check path of a login method
  (``form_login``, ``json_login``, a custom authenticator) then switches that
  method off.
* There is no logged-in user yet. A condition ``_feature_enabled`` of a
  feature with ``users``, ``roles`` or ``groups`` that is off globally is left
  to the gate before the controller, which decides with the user; a feature
  that is on globally is on for everyone, so ``_feature_disabled`` is decided
  right away.
* The attributes of a controller are checked before the controller only, as
  without the option: only then is the controller final.
* The gate before the controller still checks every condition, also those of
  the route, so the option only adds an earlier check. The resolvers are asked
  once per request all the same.
* The option is off by default, because it changes what anonymous users get on
  gated routes: a 404 instead of the login.

.. _feature-flag-gate-limits:

What a Gate Does Not Cover
--------------------------

Gates check the call of a controller. Read this before you use them to keep
something closed:

**Whatever answers before the controller.**
    Authenticators on their check path (``form_login``, ``json_login``,
    ``login_link``, custom authenticators), ``logout``, CORS preflight requests
    and other ``kernel.request`` listeners answer before any gate. A
    ``_feature_enabled`` default on a login route does **not** switch that login
    method off: ``form_login`` logs the user in and redirects, ``json_login``
    logs the user in and then answers 404. To switch an authentication method by
    a feature, use
    :ref:`route_gate.before_firewall <feature-flag-before-firewall>`, which
    checks the route defaults and the route resolvers before the firewall, not
    the attributes of a controller; check the feature in the authenticator
    (return ``false`` from ``supports()`` while the feature is off); or
    configure the firewall per environment.

**Other ways to the controller.**
    Route defaults belong to a route, not to the controller: another route to
    the same controller, ``render(controller(...))`` and signed fragment URLs
    (``render_esi()``, ``render_hinclude()``, ``/_fragment``) reach the
    controller without them. Use the attributes for controllers that must stay
    closed.

**Other ways to the function.**
    The same function reached through a service, a console command, a
    Messenger message, a Live Component or an API is not gated. Where it must
    be off everywhere, check ``isEnabled()`` where it is implemented.

**Commands started in code.**
    Only the commands that the console application runs pass the gate of the
    commands; ``$command->run()`` from another command or a service dispatches
    no event.

**The data of an admin.**
    The gate of the admins covers the admin, not its entities: a form field, a
    filter or an autocomplete of another admin, other controllers and an API
    still show them.

**That a route exists.**
    The router answers before the gate, for example with ``405 Method Not
    Allowed`` and ``Allow: GET`` for a POST to a gated GET route, and without
    :ref:`route_gate.before_firewall <feature-flag-before-firewall>` the
    firewall asks for a login on protected paths. In debug mode the error page
    also names the feature; in production it does not.

**Shared HTTP caches.**
    A response that depends on a targeted feature depends on the user, see
    :ref:`responses and HTTP caches <feature-flag-http-caches>`.

**Access control.**
    Feature flags hide or show functionality. Securing routes and data stays
    with Symfony Security: ``#[IsGranted]``, ``access_control`` and voters.
