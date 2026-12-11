<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Functional;

use Vivace\FeatureFlagBundle\Tests\App\ExecutionLog;
use Vivace\FeatureFlagBundle\Tests\App\Http\CountingRouteResolver;

/**
 * Route resolvers of the project (App\Feature\ModuleRouteResolver): their conditions gate the routes they cover, in
 * addition to the route defaults; they are asked once per request with a route, never for a request without one.
 */
final class RouteResolverTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        CountingRouteResolver::$routes = [];
    }

    public function testAResolverGatesRoutesByARuleOfTheProject(): void
    {
        $client = self::createClient();
        self::assertSame(404, self::get($client, '/billing/invoices'));
        self::assertSame(200, self::get($client, '/route/ungated'), 'a route the rule does not cover');
        self::assertSame(['route_ungated'], ExecutionLog::$actions);

        self::setAppFeatures(['module.billing' => true]);
        self::assertSame(200, self::get($client, '/billing/invoices'));
        self::assertSame(['route_ungated', 'invoices'], ExecutionLog::$actions);
    }

    public function testAResolverIsAskedOncePerRequestAlsoWithBothGates(): void
    {
        foreach ([[], ['before_firewall.yaml']] as $config) {
            self::ensureKernelShutdown();
            CountingRouteResolver::$routes = [];
            $client = self::createClient(['config' => ['counting_route_resolver.yaml', ...$config]]);

            self::assertSame(200, self::get($client, '/route/ungated'));
            self::assertSame(['route_ungated'], CountingRouteResolver::$routes, implode(', ', $config));
        }
    }

    public function testAResolverIsNotAskedForARequestWithoutARoute(): void
    {
        self::setAppFeatures(['toggleA' => true]);
        $client = self::createClient(['config' => ['counting_route_resolver.yaml']]);

        // the fragment (render(controller(...))) is a sub-request without a route
        self::assertSame(200, self::get($client, '/twig/fragment'));
        self::assertSame(['twig_fragment'], CountingRouteResolver::$routes);

        // so is the error page of the 404
        CountingRouteResolver::$routes = [];
        self::assertSame(404, self::get($client, '/route/disabled-string'));
        self::assertSame(['route_disabled_string'], CountingRouteResolver::$routes);
    }

    public function testAResolverThatReturnsSomethingElseFailsTheRequest(): void
    {
        $client = self::createClient(['config' => ['invalid_route_resolver.yaml']]);
        $client->catchExceptions(false);

        try {
            self::get($client, '/route/ungated');
            self::fail('No exception.');
        } catch (\LogicException $exception) {
            self::assertStringContainsString('InvalidRouteResolver" must return only', $exception->getMessage());
        }
        self::assertSame([], ExecutionLog::$actions);
    }
}
