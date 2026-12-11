<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\App\Http;

use Symfony\Component\HttpFoundation\Request;
use Vivace\FeatureFlagBundle\Http\RouteFeatureResolverInterface;

/**
 * Returns a feature name instead of a condition (config/invalid_route_resolver.yaml).
 */
final class InvalidRouteResolver implements RouteFeatureResolverInterface
{
    public function conditionsFor(Request $request): iterable
    {
        yield 'module.billing';
    }
}
