<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vivace\FeatureFlagBundle\Tests\App\ExecutionLog;

/**
 * The route defaults _feature_enabled and _feature_disabled (config/test_routes.yaml and an attribute route), also
 * together with attributes: all conditions must be met, otherwise 404 before the controller runs.
 */
final class RouteGateTest extends FunctionalTestCase
{
    /**
     * @return iterable<string, array{string, array<string, bool>, int}>
     */
    public static function requests(): iterable
    {
        yield 'no defaults' => ['/route/ungated', [], 200];

        yield 'enabled, string: on' => ['/route/enabled-string', ['toggleA' => true], 200];
        yield 'enabled, string: off' => ['/route/enabled-string', [], 404];

        yield 'enabled, list: all on' => ['/route/enabled-list', ['toggleA' => true, 'toggleB' => true], 200];
        yield 'enabled, list: one off' => ['/route/enabled-list', ['toggleA' => true], 404];
        yield 'enabled, list: other off' => ['/route/enabled-list', ['toggleB' => true], 404];

        yield 'disabled, string: off' => ['/route/disabled-string', [], 200];
        yield 'disabled, string: on' => ['/route/disabled-string', ['toggleA' => true], 404];

        yield 'disabled, list: all off' => ['/route/disabled-list', [], 200];
        yield 'disabled, list: one on' => ['/route/disabled-list', ['toggleB' => true], 404];

        yield 'enabled and disabled: met' => ['/route/enabled-and-disabled', ['toggleA' => true], 200];
        yield 'enabled and disabled: disabled one on' => ['/route/enabled-and-disabled', ['toggleA' => true, 'toggleB' => true], 404];
        yield 'enabled and disabled: enabled one off' => ['/route/enabled-and-disabled', [], 404];

        // class attribute toggleA, method attribute toggleB, route default: toggleC disabled
        yield 'route and attributes: all met' => ['/route/with-attributes', ['toggleA' => true, 'toggleB' => true], 200];
        yield 'route and attributes: route fails' => ['/route/with-attributes', ['toggleA' => true, 'toggleB' => true, 'toggleC' => true], 404];
        yield 'route and attributes: method fails' => ['/route/with-attributes', ['toggleA' => true], 404];
        yield 'route and attributes: class fails' => ['/route/with-attributes', ['toggleB' => true], 404];

        // #[Route(defaults: [...])]: toggleA enabled, toggleB disabled; method attribute toggleC enabled
        yield 'attribute route: all met' => ['/attributes/route-defaults', ['toggleA' => true, 'toggleC' => true], 200];
        yield 'attribute route: default enabled off' => ['/attributes/route-defaults', ['toggleC' => true], 404];
        yield 'attribute route: default disabled on' => ['/attributes/route-defaults', ['toggleA' => true, 'toggleB' => true, 'toggleC' => true], 404];
        yield 'attribute route: attribute fails' => ['/attributes/route-defaults', ['toggleA' => true], 404];
    }

    /**
     * @param array<string, bool> $features
     */
    #[DataProvider('requests')]
    public function testGates(string $path, array $features, int $status): void
    {
        self::setAppFeatures($features);
        $client = self::createClient();

        self::assertSame($status, self::get($client, $path));
        self::assertCount(200 === $status ? 1 : 0, ExecutionLog::$actions, 'the controller ran or not');
    }

    /**
     * With the gate before the firewall the results are the same: it checks the route first, the gate before the
     * controller checks everything again.
     *
     * @param array<string, bool> $features
     */
    #[DataProvider('requests')]
    public function testGatesTheSameBeforeTheFirewall(string $path, array $features, int $status): void
    {
        self::setAppFeatures($features);
        $client = self::createClient(['config' => ['before_firewall.yaml']]);

        self::assertSame($status, self::get($client, $path));
        self::assertCount(200 === $status ? 1 : 0, ExecutionLog::$actions, 'the controller ran or not');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidRoutes(): iterable
    {
        yield 'integer' => ['/route/invalid-type', 'The route default "_feature_enabled" must be a feature name or a non-empty list of feature names, got int.'];
        yield 'map' => ['/route/invalid-map', 'The route default "_feature_enabled" must be a feature name or a non-empty list of feature names, got a map.'];
        yield 'null' => ['/route/invalid-null', 'The route default "_feature_enabled" must be a feature name or a non-empty list of feature names, got null.'];
        yield 'empty list' => ['/route/invalid-empty', 'The route default "_feature_disabled" must be a feature name or a non-empty list of feature names, got an empty list.'];
        yield 'route default of novaway' => ['/route/novaway', 'The route default "_features" of novaway/feature-flag-bundle is not supported; use "_feature_enabled" and "_feature_disabled"'];
    }

    #[DataProvider('invalidRoutes')]
    public function testAnInvalidRouteDefaultIsAnErrorAndDoesNotOpenTheRoute(string $path, string $message): void
    {
        self::setAppFeatures(['toggleA' => true]);
        $client = self::createClient();
        $client->catchExceptions(false);

        try {
            self::get($client, $path);
            self::fail('No exception.');
        } catch (\LogicException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
        }
        self::assertSame([], ExecutionLog::$actions);
    }

    public function testTheGateAppliesToTheControllerThatRuns(): void
    {
        // without the listener that replaces the controller, the route is ungated
        $client = self::createClient();
        self::assertSame(200, self::get($client, '/route/swap'));

        self::ensureKernelShutdown();
        $client = self::createClient(['config' => ['swap_listener.yaml']]);
        self::assertSame(404, self::get($client, '/route/swap'), 'the replacing controller has #[FeatureEnabled(toggleA)]');
        self::assertSame(['route_swap'], ExecutionLog::$actions, 'only the first, ungated request reached a controller');

        self::setAppFeatures(['toggleA' => true]);
        self::assertSame(200, self::get($client, '/route/swap'));
        self::assertSame(['route_swap', 'classOnly'], ExecutionLog::$actions);
    }

    public function testRoutesWithFeatureDefaultsStillGenerateUrls(): void
    {
        self::bootKernel();
        $router = static::getContainer()->get('router');
        self::assertInstanceOf(UrlGeneratorInterface::class, $router);

        self::assertSame('/route/enabled-list', $router->generate('route_enabled_list'));
        self::assertSame('/missions/documents', $router->generate('mission_documents'));
    }
}
