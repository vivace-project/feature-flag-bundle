Extending the Bundle
====================

The bundle has two extension points, both services that you can replace or
decorate: the feature manager and the :ref:`context provider
<feature-flag-own-provider>`.

Replacing or Decorating the Manager
-----------------------------------

The manager is the service ``vivace_feature_flag.manager`` with the alias
``Vivace\FeatureFlagBundle\FeatureFlagManagerInterface``. The Twig functions
and the gates use the alias, so whatever you register there serves them too.

To add features from another source later, decorate the manager:

.. verified: tests/App/config/decorated_manager.yaml

.. code-block:: yaml

    # config/services.yaml
    services:
        App\Feature\OverridingFeatureFlagManager:
            decorates: vivace_feature_flag.manager
            arguments: ['@.inner']

The decorator implements ``FeatureFlagManagerInterface`` and asks the inner
manager for everything it does not decide itself. In this example a fixed list
stands in for the other source::

    // src/Feature/OverridingFeatureFlagManager.php
    namespace App\Feature;

    use Vivace\FeatureFlagBundle\FeatureContext;
    use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;

    final class OverridingFeatureFlagManager implements FeatureFlagManagerInterface
    {
        /**
         * @param list<string> $switchedOn
         */
        public function __construct(
            private readonly FeatureFlagManagerInterface $inner,
            private readonly array $switchedOn = ['switchedOnElsewhere'],
        ) {
        }

        public function isEnabled(string $name, ?FeatureContext $context = null): bool
        {
            return \in_array($name, $this->switchedOn, true) || $this->inner->isEnabled($name, $context);
        }

        public function isDisabled(string $name, ?FeatureContext $context = null): bool
        {
            return !$this->isEnabled($name, $context);
        }
    }

To replace the manager completely, point the alias to your own service
instead:

.. code-block:: yaml

    # config/services.yaml
    services:
        Vivace\FeatureFlagBundle\FeatureFlagManagerInterface: '@App\Feature\MyFeatureFlagManager'

.. tip::

    In tests, mock ``FeatureFlagManagerInterface``: it has two methods.

Limitations
-----------

The bundle is small on purpose: one configuration, one manager, one rule for
every check. It does not include:

* a database, Doctrine entities, an admin interface, a REST API or any other
  HTTP endpoint;
* several managers or storage factories;
* percentage rollouts, schedules, A/B tests or block lists;
* a kill switch that wins over the targeting, or dependencies between
  features;
* auditing, expressions (also no Expression Language functions), a profiler
  panel, or commands that change features;
* configurable exceptions for the gates, which always answer 404 (113 for
  console commands).

Some behavior is decided and documented rather than configurable: a later
configuration file replaces a feature as a whole; ``~`` for ``enabled`` and
numeric identifiers are errors; ``_features``, ``~`` and ``[]`` as route
defaults are errors; gate attributes of parent classes apply; a global flag
never reads the security token, and nothing creates the manager before a
feature is checked; ``json_env`` accepts only booleans and ignores names that
are not configured; a child admin takes the conditions of its parents; the gate
before the firewall is optional and leaves ``_feature_enabled`` of targeted
features and the attributes of controllers to the gate before the controller.
