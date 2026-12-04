<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Functional;

use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\Tests\App\ExecutionLog;
use Vivace\FeatureFlagBundle\Tests\App\Kernel;

/**
 * FrameworkBundle and the bundle only: no SecurityBundle, no TwigBundle. Every context is anonymous; global flags,
 * given contexts and the gates work.
 */
final class MinimalKernelTest extends FunctionalTestCase
{
    public function testBootsWithoutSecurityAndTwig(): void
    {
        self::setAppFeatures(['test' => true]);
        self::bootKernel(['variant' => Kernel::MINIMAL]);
        $container = static::getContainer();

        self::assertFalse($container->has('twig'));
        self::assertFalse($container->has('security.token_storage'));
        self::assertFalse($container->has('vivace_feature_flag.twig_extension'));

        $manager = self::manager();
        self::assertTrue($manager->isEnabled('test'));
        self::assertTrue($manager->isEnabled('globalOn'));
        self::assertFalse($manager->isEnabled('globalOff'));
        self::assertTrue($manager->isEnabled('forEveryoneAndDave'));
        self::assertFalse($manager->isEnabled('forAlice'), 'anonymous');
        self::assertFalse($manager->isEnabled('missionDocuments'), 'anonymous');
    }

    public function testAGivenContextWithoutRoleHierarchy(): void
    {
        self::bootKernel(['variant' => Kernel::MINIMAL]);
        $manager = self::manager();

        self::assertTrue($manager->isEnabled('forAlice', new FeatureContext('alice')));
        self::assertTrue($manager->isEnabled('forBetaTesters', new FeatureContext(null, ['ROLE_BETA_TESTER'])));
        self::assertFalse($manager->isEnabled('forBetaTesters', new FeatureContext(null, ['ROLE_ADMIN'])), 'no role hierarchy without SecurityBundle');
    }

    public function testGates(): void
    {
        self::setAppFeatures(['toggleA' => true]);
        $client = self::createClient(['variant' => Kernel::MINIMAL]);

        self::assertSame(200, self::get($client, '/route/enabled-string'));
        self::assertSame(404, self::get($client, '/route/enabled-list'));
        self::assertSame(200, self::get($client, '/attributes/class-only'));
        self::assertSame(404, self::get($client, '/attributes/disabled-only'));
        self::assertSame(404, self::get($client, '/route/targeted'));
        self::assertSame(['route_enabled_string', 'classOnly'], ExecutionLog::$actions);
    }
}
