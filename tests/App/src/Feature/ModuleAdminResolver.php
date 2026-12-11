<?php

declare(strict_types=1);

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
