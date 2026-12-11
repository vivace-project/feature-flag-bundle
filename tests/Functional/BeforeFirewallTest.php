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
use Vivace\FeatureFlagBundle\Tests\App\ExecutionLog;

/**
 * The option route_gate.before_firewall: the conditions of a route (defaults and resolvers) are checked before the
 * firewall, so a route whose feature is off answers 404 also to anonymous users on paths that need a login
 * (config/security.yaml: ^/protected/), instead of the firewall's 401. A condition that needs the user ("enabled" of a
 * targeted feature) and the attributes of the controller still wait for the gate before the controller.
 */
final class BeforeFirewallTest extends FunctionalTestCase
{
    /**
     * @return iterable<string, array{string, array<string, bool>, ?string, int, int}> path, features, user, status
     *                                                                                 without and with the option
     */
    public static function requests(): iterable
    {
        yield 'enabled off, anonymous' => ['/protected/enabled', [], null, 401, 404];
        yield 'enabled on, anonymous' => ['/protected/enabled', ['toggleA' => true], null, 401, 401];
        yield 'enabled off, logged in' => ['/protected/enabled', [], 'alice', 404, 404];
        yield 'enabled on, logged in' => ['/protected/enabled', ['toggleA' => true], 'alice', 200, 200];

        yield 'disabled on, anonymous' => ['/protected/disabled', ['toggleB' => true], null, 401, 404];
        yield 'disabled off, logged in' => ['/protected/disabled', [], 'alice', 200, 200];

        yield 'resolver off, anonymous' => ['/protected/billing/invoices', [], null, 401, 404];
        yield 'resolver on, anonymous' => ['/protected/billing/invoices', ['module.billing' => true], null, 401, 401];
        yield 'resolver on, logged in' => ['/protected/billing/invoices', ['module.billing' => true], 'alice', 200, 200];

        // forAlice is off globally and enabled for alice: only the firewall knows who calls
        yield 'targeted, anonymous' => ['/protected/targeted', [], null, 401, 401];
        yield 'targeted, the user' => ['/protected/targeted', [], 'alice', 200, 200];
        yield 'targeted, another user' => ['/protected/targeted', [], 'dave', 404, 404];

        // the attributes belong to the controller, which is known only after the firewall
        yield 'attributes off, anonymous' => ['/protected/attributes', [], null, 401, 401];
        yield 'attributes off, logged in' => ['/protected/attributes', [], 'alice', 404, 404];
        yield 'attributes on, logged in' => ['/protected/attributes', ['toggleA' => true, 'toggleB' => true], 'alice', 200, 200];
    }

    /**
     * @param array<string, bool> $features
     */
    #[DataProvider('requests')]
    public function testTheGateBeforeTheFirewall(string $path, array $features, ?string $user, int $without, int $with): void
    {
        self::setAppFeatures($features);

        foreach ([[[], $without], [['before_firewall.yaml'], $with]] as [$config, $status]) {
            self::ensureKernelShutdown();
            ExecutionLog::reset();
            $client = self::createClient(['config' => $config]);
            $label = [] === $config ? 'without the option' : 'before the firewall';

            self::assertSame($status, self::get($client, $path, $user), $label);
            self::assertCount(200 === $status ? 1 : 0, ExecutionLog::$actions, $label.': the controller ran or not');
            if (404 === $status) {
                self::assertFalse($client->getResponse()->headers->has('WWW-Authenticate'), $label.': no login challenge');
            }
        }
    }

    /**
     * A route default on the check path of an authenticator switches the authenticator off only before the firewall:
     * without the option the authenticator answers before the gate.
     */
    public function testARouteDefaultOnTheCheckPathOfAnAuthenticator(): void
    {
        $client = self::createClient();
        self::assertSame(200, self::get($client, '/login-check'));
        self::assertSame(['authenticated'], ExecutionLog::$actions, 'without the option the authenticator answers first');

        self::ensureKernelShutdown();
        ExecutionLog::reset();
        $client = self::createClient(['config' => ['before_firewall.yaml']]);
        self::assertSame(404, self::get($client, '/login-check'));
        self::assertSame([], ExecutionLog::$actions, 'the authenticator never ran');
    }

    public function testAnInvalidRouteDefaultFailsBeforeTheFirewall(): void
    {
        $client = self::createClient(['config' => ['before_firewall.yaml']]);
        $client->catchExceptions(false);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The route default "_feature_enabled" must be a feature name or a non-empty list of feature names, got int.');

        self::get($client, '/route/invalid-type');
    }
}
