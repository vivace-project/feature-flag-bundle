Checking Features
=================

The bundle offers one way to ask whether a feature is enabled, the feature
manager, and uses it everywhere: in PHP, in Twig and in the
:doc:`controller and route gates </gates>`. All of them follow the same
:doc:`rule </targeting>` and see the same current user.

In PHP
------

.. verified: tests/App/src/Service/MissionService.php

Inject ``Vivace\FeatureFlagBundle\FeatureFlagManagerInterface``; it is
autowired::

    // src/Service/MissionService.php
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

The interface has two methods:

* ``isEnabled(string $name, ?FeatureContext $context = null): bool``
* ``isDisabled(string $name, ?FeatureContext $context = null): bool``, always
  the negation of ``isEnabled()``

The context is a ``Vivace\FeatureFlagBundle\FeatureContext`` with three
constructor arguments, all optional: ``userId`` (a string or ``null``),
``roles`` and ``groups`` (lists of strings). ``new FeatureContext()`` is the
anonymous context.

The Current User and an Explicit Context
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

**Without a context**, the manager asks the :doc:`context provider
</targeting>` for the current one, anew on every check. The manager keeps
nothing of a user, so a worker that handles many requests or messages never
mixes them up.

**A context you pass** wins over the current user and works without a request:
in console commands, Messenger handlers and tests. The role hierarchy applies
to it as well.

.. caution::

    The manager trusts a context you pass completely. Build it from data your
    application loaded itself (the user from the database, found by the ID in a
    message), never from identifiers, roles or groups that a request or a
    message supplies. Otherwise a client can switch features on for itself.

In Twig
-------

If Twig is installed, the bundle registers two functions, ``feature_enabled()``
and ``feature_disabled()``. They use the same manager and the same current
context as PHP and the gates:

.. verified: tests/App/templates/mission/index.html.twig

.. code-block:: html+twig

    {# templates/mission/index.html.twig #}
    {% if feature_enabled('missionDocuments') %}
        {% include 'mission/documents.html.twig' %}
    {% endif %}

    {% if feature_disabled('missionTypeContext') %}
        {# fallback view #}
        {% include 'mission/type_context_fallback.html.twig' %}
    {% endif %}

Names can come from constants:

.. code-block:: twig

    {% if feature_enabled(constant('App\\Service\\Feature\\FeatureFlags::MISSION_DOCUMENTS')) %}
        {# ... #}
    {% endif %}

Like the methods of the manager, both functions take a ``FeatureContext`` as
an optional second argument.

Listing the Features a User Sees
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

The bundle has no function that lists features. To show a user the features
they see, keep the names in your code and filter them. For example, with a
constant ``BETA`` that maps feature names to labels:

.. code-block:: html+twig

    {# templates/admin/layout.html.twig #}
    {% set beta = constant('App\\Feature\\Features::BETA')|filter((label, feature) => feature_enabled(feature)) %}
    {% for label in beta %}
        <li>{{ label }}</li>
    {% endfor %}

.. _feature-flag-http-caches:

Responses and HTTP Caches
-------------------------

A response that depends on a targeted feature (through a gate or
``feature_enabled()``) depends on the user. With a session firewall, Symfony
marks such responses as private when the security token is read. With
stateless firewalls (API tokens, HTTP basic), never mark them ``public``, and
keep them out of ESI fragments and ``{% cache %}`` blocks that all users share.
