VivaceFeatureFlagBundle
=======================

VivaceFeatureFlagBundle adds feature flags to Symfony applications. You switch
features on and off in the configuration, also from environment variables,
enable them in addition for single users, roles and groups, and check them in
PHP, in Twig, with controller attributes and with route defaults. The same
attributes gate console commands and the admins of the Vivace admin.

Feature flags are configuration, not data: they follow the lifecycle of the
Symfony configuration (deploy, clear the cache, restart the workers). Nothing
writes flags at runtime, and the bundle needs no database. A feature flag hides
or shows functionality; securing routes and data stays the job of Symfony
Security in your application.

The bundle is part of `Vivace`_, but it is not one of the core packages: it has
its own repository and releases, and it works in any Symfony application.

Table of Contents
-----------------

* :doc:`Configuration </configuration>` (features, short and long form,
  environment variables, validation, configuration reference)
* :doc:`Users, Roles and Groups </targeting>` (how a feature is evaluated, the
  feature context, a context provider of your own)
* :doc:`Checking Features </checking-features>` (the manager in PHP, explicit
  contexts, Twig functions)
* :doc:`Gating Controllers and Routes </gates>` (controller attributes, route
  defaults, a rule for many routes, the gate before the firewall, what a gate
  does not cover)
* :doc:`Gating Console Commands </console>` (attributes, a rule for many
  commands, ``debug:feature-flags``)
* :doc:`Gating Admins </admin>` (attributes on admin classes, a rule for many
  admins)
* :doc:`Extending the Bundle </extending>` (replacing or decorating the
  manager, limitations)
* :doc:`Migrating from novaway/feature-flag-bundle </novaway-migration>`
  (configuration, code, semantics, checklist, regression tests)

Technical Requirements
----------------------

VivaceFeatureFlagBundle requires the following:

* PHP 8.2 or higher (Symfony 8 itself requires PHP 8.4);
* Symfony 7.4 or 8.x;
* optionally ``symfony/security-bundle``, to target the logged-in user and
  their roles, including the role hierarchy;
* optionally ``twig/twig`` with ``symfony/twig-bundle``, for the Twig functions
  ``feature_enabled()`` and ``feature_disabled()``;
* optionally ``symfony/console``, for the gate of the console commands and
  ``debug:feature-flags``;
* optionally ``vivace-project/admin-bundle``, for the gate of the admins.

Without SecurityBundle, every context is anonymous: global flags and contexts
you pass explicitly still work. Without Twig, the bundle registers no Twig
functions; without the console, it gates no commands; without the admin, it
gates no admins. None of it is an error.

Installation
------------

Run the following command to install the bundle in your application:

.. code-block:: terminal

    $ composer require vivace-project/feature-flag-bundle

If you use `Symfony Flex`_, it registers the bundle. The bundle has no Flex
recipe, so no configuration file is created: continue with
:doc:`the configuration of your features </configuration>`.

Manual Configuration for Applications Not Using Symfony Flex
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

Register the bundle in the ``config/bundles.php`` file of your application::

    // config/bundles.php
    return [
        // ...
        Vivace\FeatureFlagBundle\VivaceFeatureFlagBundle::class => ['all' => true],
    ];

Then :doc:`configure your features </configuration>` and clear the cache:

.. code-block:: terminal

    $ php bin/console cache:clear
    $ php bin/console debug:config vivace_feature_flag

The second command shows the features as the bundle sees them, with their
descriptions.

.. _`Vivace`: https://vivace-project.org/
.. _`Symfony Flex`: https://symfony.com/doc/current/setup/flex.html
