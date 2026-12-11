Configuration
=============

All features live in one map, ``features``, below the root key
``vivace_feature_flag``. Each key is the name of a feature:

.. verified: tests/App/config/packages/vivace_feature_flag.yaml

.. code-block:: yaml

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

In this example, ``missionFlagsIcons`` is on for everyone, ``missionDocuments``
is off but enabled for two users, one role and one group, and the two other
features take their value from the environment variable ``APP_FEATURES``
(see `Values from Environment Variables`_).

Options of a Feature
--------------------

``enabled``
    **type**: ``boolean`` or ``%env(bool:...)%`` **default**: ``false``

    Enables the feature for everyone, anonymous users included.

``description``
    **type**: ``string`` **default**: ``null``

    Documentation only, never evaluated. It appears in the output of
    ``php bin/console debug:config vivace_feature_flag``.

``users``
    **type**: ``list of strings`` **default**: ``[]``

    User identifiers the feature is enabled for in addition, as the
    :doc:`context provider </targeting>` returns them.

``roles``
    **type**: ``list of strings`` **default**: ``[]``

    Roles the feature is enabled for in addition. The role hierarchy of
    SecurityBundle applies.

``groups``
    **type**: ``list of strings`` **default**: ``[]``

    Groups the feature is enabled for in addition, as the context provider
    returns them. The bundle's own provider returns no groups; see
    :ref:`a context provider of your own <feature-flag-own-provider>`.

``users``, ``roles`` and ``groups`` never restrict a feature: they enable it in
addition to ``enabled``. :doc:`Users, Roles and Groups </targeting>` explains
the rule.

The Short Form
~~~~~~~~~~~~~~

``name: true``, ``name: false`` and ``name: '%env(bool:...)%'`` are short for
``name: { enabled: ... }``. A long form without ``enabled`` is disabled.

Feature Names
~~~~~~~~~~~~~

Names are case-sensitive and used exactly as written: ``mission-docs`` stays
``mission-docs`` (the bundle turns off the conversion of ``-`` to ``_`` that the
Symfony configuration applies to keys by default).

PHP constants work as keys, so the configuration and your code share one
definition of each name:

.. code-block:: yaml

    # config/packages/vivace_feature_flag.yaml
    vivace_feature_flag:
        features:
            !php/const App\Service\Feature\FeatureFlags::MISSION_DOCUMENTS:
                enabled: false
                roles: ['ROLE_BETA_TESTER']

.. tip::

    Use constants for the names in your code as well. A misspelled or removed
    feature name is then a PHP error instead of a feature that silently reads as
    disabled. This matters most for ``#[FeatureDisabled]`` and
    ``_feature_disabled``, which let every request through for an unknown
    feature (see :doc:`/gates`).

Values from Environment Variables
---------------------------------

``enabled`` accepts any chain of Symfony's `environment variable processors`_
whose outermost processor is ``bool:``. This lets you keep all flags of an
environment in one variable, for example in ``.env.local`` or in the real
environment of the server:

.. verified: tests/App/.env.local

.. code-block:: env

    # .env.local
    APP_FEATURES='{"test":true,"missionTypeContext":true,"missionFlagsIcons":true}'

``%env(bool:default:feature_flag_default:key:test:json:APP_FEATURES)%`` reads the
key ``test`` of the JSON in ``APP_FEATURES``. If the variable or the key is
missing, the container parameter ``feature_flag_default`` applies, which your
application defines:

.. verified: tests/App/config/services.yaml

.. code-block:: yaml

    # config/services.yaml
    parameters:
        feature_flag_default: false

The bundle has no ``.env`` parsing of its own and needs no central
``APP_FEATURES`` variable: plain ``true`` and ``false`` in YAML work just as
well, and so does one variable per feature.

Symfony resolves environment variables when the container creates the feature
manager, that is once per request or once per worker process. A long-running
worker, such as a Messenger consumer, keeps the value until it is restarted, as
with every other environment variable.

Invalid JSON in ``APP_FEATURES`` is an error when the manager is created; it
never silently counts as ``false``. Only what checks a feature fails then (a
gated route, a template that calls ``feature_enabled()``, a service that asks the
manager); other pages and the error page keep working, because the bundle
creates the manager only when a feature is checked.

.. _feature-flag-json-env:

One Variable for All Switches: ``json_env``
-------------------------------------------

The chain above needs a fallback parameter in every project and fails on an
empty ``APP_FEATURES=``. With the root option ``json_env``, the defaults stay in
the YAML, and the variable holds only what an installation switches:

.. verified: tests/App/config/json_env/vivace_feature_flag.yaml

.. code-block:: yaml

    # config/packages/vivace_feature_flag.yaml
    vivace_feature_flag:
        json_env: APP_FEATURES
        features:
            test:
                enabled: false
                description: 'Test'

.. code-block:: env

    # .env.local
    APP_FEATURES='{"test":true,"missionTypeContext":false}'

* A feature that the variable names takes ``enabled`` from it, which must be
  ``true`` or ``false``. Users, roles and groups stay: ``"missionDocuments":false``
  still enables the feature for ``user-123``.
* A feature that the variable does not name keeps ``enabled`` from the YAML. A
  missing or empty variable counts as ``{}``.
* Invalid JSON, anything but an object, or a value other than ``true`` and
  ``false`` (also ``"false"``, ``0`` and ``null``) is an error when the manager
  is created, with the same effect as above: only what checks a feature fails.
* A name that is not configured is ignored: the variable may list a feature of
  the next release or one that was removed, and removing a feature never breaks
  an installation that still switches it. ``debug:feature-flags`` warns about
  such names, because a typo would otherwise go unnoticed.
* The value is read when the container creates the manager, like every
  environment variable. It wins over an ``%env()%`` in ``enabled`` of the same
  feature.

Several Configuration Files
---------------------------

When a feature is defined in several files (for example in
``config/packages/vivace_feature_flag.yaml`` and below ``when@test:``), a later
definition replaces the earlier one **as a whole**: options and lists are not
merged.

.. code-block:: yaml

    # config/packages/vivace_feature_flag.yaml
    vivace_feature_flag:
        features:
            missionDocuments:
                enabled: false
                roles: ['ROLE_BETA_TESTER']

    when@test:
        vivace_feature_flag:
            features:
                # replaces the definition above: no roles in the test environment
                missionDocuments: true

Validation
----------

Invalid configuration stops the container build with a message that names the
path of the error, for example:

* ``enabled`` that is not a boolean (``'yes'``, ``1``, ``~``), or an
  ``%env(...)%`` expression without ``bool:`` as its outermost processor;
* ``users``, ``roles`` or ``groups`` that are not lists of non-empty strings.
  Quote numeric identifiers: ``users: ['42']``;
* an empty feature name, an unknown option (``rollout: 50``) or an unknown key
  below the root.

Checking the Configuration
--------------------------

.. code-block:: terminal

    # the features with their descriptions
    $ php bin/console debug:config vivace_feature_flag

    # the same with the environment variables resolved
    $ php bin/console debug:config vivace_feature_flag --resolve-env

    # the values of this environment, also those of json_env (needs symfony/console)
    $ php bin/console debug:feature-flags

:ref:`debug:feature-flags <feature-flag-debug-command>` also warns about names
in the ``json_env`` variable that are not configured.

Configuration Reference
-----------------------

These are all options and their defaults:

.. code-block:: yaml

    # config/packages/vivace_feature_flag.yaml
    vivace_feature_flag:
        # Name of an environment variable with a JSON object of feature names
        # and booleans (e.g. APP_FEATURES). A name in it replaces "enabled" of
        # that feature, read when the container creates the manager; missing or
        # empty counts as {}, names that are not configured are ignored.
        json_env: null

        # The gate of the routes: their defaults "_feature_enabled" and
        # "_feature_disabled" and the route resolvers.
        route_gate:
            # Check the conditions of a route before the firewall, so that a
            # route whose feature is off answers 404 to everybody instead of
            # asking for a login first. A condition "enabled" of a feature with
            # users, roles or groups is checked after the firewall only, with
            # the user; the attributes of controllers as well.
            before_firewall: false

        # Features by name (case-sensitive, used exactly as written).
        # "name: true|false" is short for "name: {enabled: true|false}".
        features:
            # Prototype
            name:
                # Enabled for everyone, also anonymous users; a boolean or
                # %env(bool:...)%. When false, the feature is enabled only for
                # the users, roles and groups listed.
                enabled: false

                # Documentation only, not evaluated.
                description: null

                # User identifiers the feature is enabled for, as the context
                # provider returns them. Exact, case-sensitive strings.
                users: []

                # Roles the feature is enabled for; the role hierarchy applies.
                roles: []

                # Groups the feature is enabled for, as the context provider
                # returns them. Exact, case-sensitive strings.
                groups: []

.. _`environment variable processors`: https://symfony.com/doc/current/configuration/env_var_processors.html
