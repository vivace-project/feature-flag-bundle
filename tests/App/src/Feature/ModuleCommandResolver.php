<?php

declare(strict_types=1);

namespace App\Feature;

use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Vivace\FeatureFlagBundle\Console\CommandFeatureResolverInterface;
use Symfony\Component\Console\Command\Command;

/**
 * Every command of a module needs the module's feature: App\Command\Billing\... needs "module.billing".
 */
final class ModuleCommandResolver implements CommandFeatureResolverInterface
{
    public function conditionsFor(Command $command, string $class): iterable
    {
        if (1 === preg_match('/^App\\\\Command\\\\(\w+)\\\\/', $class, $module)) {
            yield new FeatureEnabled(name: 'module.'.strtolower($module[1]));
        }
    }
}
