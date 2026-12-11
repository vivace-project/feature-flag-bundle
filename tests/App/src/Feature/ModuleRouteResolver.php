<?php

declare(strict_types=1);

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
