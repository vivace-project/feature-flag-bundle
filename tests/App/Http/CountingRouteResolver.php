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
 * Records the route of every request it is asked for and adds no condition (config/counting_route_resolver.yaml).
 */
final class CountingRouteResolver implements RouteFeatureResolverInterface
{
    /**
     * @var list<string>
     */
    public static array $routes = [];

    public function conditionsFor(Request $request): iterable
    {
        self::$routes[] = (string) $request->attributes->get('_route');

        return [];
    }
}
