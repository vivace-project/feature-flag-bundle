Users, Roles and Groups
=======================

Besides its global switch ``enabled``, a feature can be enabled for single
users, for roles and for groups. The bundle compares them with a **feature
context**: the user identifier, the roles and the groups of the user a feature
is checked for.

How a Feature Is Evaluated
--------------------------

For a feature ``F`` and a context ``C``, the rule is:

.. code-block:: text

    isEnabled(F, C) =
        F.enabled
        OR (C.userId != null AND C.userId IN F.users)
        OR (C.roles, extended by the role hierarchy) INTERSECT F.roles IS NOT EMPTY
        OR C.groups INTERSECT F.groups IS NOT EMPTY

What follows from it:

* **Users, roles and groups only add.** They enable a feature in addition to
  ``enabled`` and never restrict it. ``enabled: true`` means everyone, anonymous
  users included. ``enabled: false`` does not stop the listed users, roles and
  groups: there is no kill switch that wins over the targeting.
* **Exact strings.** Identifiers, roles and groups are compared exactly and
  case-sensitively. There are no wildcards, patterns or expressions.
* **Unknown features are disabled.** ``isEnabled()`` returns ``false`` and
  ``isDisabled()`` returns ``true``; there is no exception.
* **Anonymous** means no user identifier, no roles and no groups: only
  ``enabled`` counts.
* ``isDisabled()`` is always exactly ``!isEnabled()``.

With the configuration of the :doc:`configuration example </configuration>`
and ``APP_FEATURES='{"test":true,"missionTypeContext":true,"missionFlagsIcons":true}'``,
the features are evaluated like this:

======================  =========  =================  =========================  ===============
Feature                 Anonymous  User ``user-123``  Role ``ROLE_BETA_TESTER``  Group ``pilot``
======================  =========  =================  =========================  ===============
``test``                enabled    enabled            enabled                    enabled
``missionDocuments``    disabled   enabled            enabled                    enabled
``missionTypeContext``  enabled    enabled            enabled                    enabled
``missionFlagsIcons``   enabled    enabled            enabled                    enabled
``unknownFeature``      disabled   disabled           disabled                   disabled
======================  =========  =================  =========================  ===============

The Bundle's Context Provider
-----------------------------

When you check a feature without passing a context, the manager asks the
context provider for the current one, anew on every check. The bundle's
provider, ``Vivace\FeatureFlagBundle\Security\TokenStorageContextProvider``,
reads the security token:

* the user identifier is ``getUserIdentifier()`` of the logged-in user (the
  login name or email address, as your user provider has it);
* the roles are the roles of the token;
* there are no groups.

Without SecurityBundle, without a token or without a logged-in user, the
context is anonymous.

If SecurityBundle is installed, its role hierarchy extends the roles of
**every** context, the current one and those you pass explicitly. With the
following hierarchy, an administrator gets the features of
``ROLE_BETA_TESTER``:

.. code-block:: yaml

    # config/packages/security.yaml
    security:
        role_hierarchy:
            ROLE_ADMIN: [ROLE_BETA_TESTER]

A feature that is enabled globally, or that has no users, roles and groups,
needs no context: the manager does not even read the security token for it.

Choosing Identifiers
~~~~~~~~~~~~~~~~~~~~

Login names and email addresses can change, can be taken by a new account
after the old one was deleted, and can repeat across firewalls with different
user providers (customers and staff, for example). A feature listed for
``jane@example.com`` follows whoever has that identifier. Beyond quick tests,
target stable identifiers through a context provider of your own, with a prefix
where there are several kinds of users (``staff:42``).

The same goes for groups: return codes that users cannot choose or change
themselves, prefixed per tenant where codes repeat across tenants.

.. _feature-flag-own-provider:

A Context Provider of Your Own
------------------------------

To target stable IDs instead of login names, or groups, clients or tenants of
your application, implement
``Vivace\FeatureFlagBundle\FeatureContextProviderInterface``. The bundle makes no
assumptions about your user class, Doctrine or groups: your provider decides
which strings it returns.

.. verified: tests/App/src/Feature/AppFeatureContextProvider.php

The following provider returns the UUID of the user (``getId()`` returns a
``Symfony\Component\Uid\Uuid``), the roles of the security token and the codes
of the user's groups::

    // src/Feature/AppFeatureContextProvider.php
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

Then point the alias of the interface to your service. The manager, the Twig
functions and the controller gates all use the alias:

.. verified: tests/App/config/services_custom_provider.yaml

.. code-block:: yaml

    # config/services.yaml
    services:
        # ... _defaults and the App\ resource as usual, which registers App\Feature\AppFeatureContextProvider

        # the manager, the Twig functions and the controller gates now use the project's provider
        Vivace\FeatureFlagBundle\FeatureContextProviderInterface: '@App\Feature\AppFeatureContextProvider'

The ``users`` of your features then hold UUIDs
(``users: ['0190f1a2-7b3c-7d4e-8f50-a1b2c3d4e5f6']``), the ``groups`` the group
codes.

.. caution::

    A provider must read the current state on every call and must not keep a
    context in a property. The manager is a shared service, and in a worker it
    outlives the request: a stored context would carry one user's features over
    to the next request.
