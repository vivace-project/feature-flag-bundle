Gating Admins
=============

.. verified: tests/App/src/Admin/ReportAdmin.php

With the admin of Vivace (``vivace-project/admin-bundle``) registered, the
attributes ``#[FeatureEnabled]`` and ``#[FeatureDisabled]`` on an admin class
gate the admin::

    // src/Admin/ReportAdmin.php
    namespace App\Admin;

    use Vivace\AdminBundle\Admin\AbstractAdmin;
    use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
    use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;

    /**
     * @extends AbstractAdmin<object>
     */
    #[FeatureEnabled(name: 'missionTypeContext')]
    #[FeatureDisabled(name: 'legacyMode')]
    final class ReportAdmin extends AbstractAdmin
    {
    }

While a condition is not met:

**The admin grants nothing.**
    The bundle decorates the security handler of the admin (the service
    ``vivace.admin.security.handler``, whichever handler is configured: role,
    ACL, no-op or one of your own). The Vivace admin then leaves it out of the
    menu, the dashboard and the search, hides the links and buttons to it, also
    in the lists of other admins, and refuses its actions.

**Its routes answer 404.**
    A global admin extension adds the conditions to every route of the admin as
    the route defaults ``_feature_enabled`` and ``_feature_disabled``, which the
    :doc:`gate of the routes </gates>` checks before the controller runs, with
    the option :ref:`route_gate.before_firewall <feature-flag-before-firewall>`
    before the login as well. The security handler alone would answer 403 and
    so reveal the admin. Route defaults that are already there are kept.

**Child admins follow their parent.**
    The Vivace admin registers a child admin twice, below its parent and on its
    own routes; both take the conditions of every admin that has it as a child,
    in addition to their own.

The features are checked on every request with the current context, so
``users``, ``roles`` and ``groups`` work for the logged-in user of the admin,
for example for a new admin that only ``ROLE_BETA_TESTER`` sees. Admins without
conditions are not affected, and without the admin bundle, the bundle does
nothing here.

The gate covers the admin, not its data: a form field, a filter or an
autocomplete of another admin, other controllers and an API still show the
entities of a closed admin.

Gating Admins by a Rule
-----------------------

.. verified: tests/App/src/Feature/ModuleAdminResolver.php

For the admins of other packages, or for a rule such as "every admin of the
entities of a module", a service that implements
``Vivace\FeatureFlagBundle\Admin\AdminFeatureResolverInterface`` adds
conditions. The service is autoconfigured::

    // src/Feature/ModuleAdminResolver.php
    namespace App\Feature;

    use Vivace\AdminBundle\Admin\AdminInterface;
    use Vivace\FeatureFlagBundle\Admin\AdminFeatureResolverInterface;
    use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;

    /**
     * Every admin of a module's entity needs the module's feature: an admin of App\Entity\Billing\... needs "module.billing".
     */
    final class ModuleAdminResolver implements AdminFeatureResolverInterface
    {
        public function conditionsFor(AdminInterface $admin): iterable
        {
            if (1 === preg_match('/\\\\Entity\\\\(\w+)\\\\\w+$/D', $admin->getClass(), $module)) {
                yield new FeatureEnabled(name: 'module.'.strtolower($module[1]));
            }
        }
    }

* Its conditions are added to those of the attributes (**AND**); anything but
  ``FeatureEnabled`` and ``FeatureDisabled`` objects is an error.
* The result is kept per admin code for the lifetime of the container. It must
  depend on the admin only (class, code, model class), never on the request or
  the user; the features themselves are checked on every request.
