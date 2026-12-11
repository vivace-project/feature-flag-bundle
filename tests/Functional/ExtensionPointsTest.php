<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Functional;

use App\Feature\OverridingFeatureFlagManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Twig\Environment;
use Vivace\FeatureFlagBundle\Tests\App\Kernel;

/**
 * What a project builds on: decorating the manager, the container as Symfony's lint sees it, the descriptions in
 * debug:config.
 */
final class ExtensionPointsTest extends FunctionalTestCase
{
    public function testADecoratedManagerServesPhpTwigAndTheGates(): void
    {
        $client = self::createClient(['config' => ['decorated_manager.yaml']]);

        self::assertInstanceOf(OverridingFeatureFlagManager::class, self::manager());
        self::assertTrue(self::manager()->isEnabled('switchedOnElsewhere'));
        self::assertTrue(self::manager()->isEnabled('globalOn'), 'the configuration still applies');
        self::assertFalse(self::manager()->isEnabled('globalOff'));

        $twig = static::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        self::assertSame('on', $twig->createTemplate("{{ feature_enabled('switchedOnElsewhere') ? 'on' : 'off' }}")->render());

        self::assertSame(200, self::get($client, '/route/switched-on-elsewhere'));
    }

    public function testWithoutTheDecoratorTheFeatureIsUnknown(): void
    {
        $client = self::createClient();

        self::assertFalse(self::manager()->isEnabled('switchedOnElsewhere'));
        self::assertSame(404, self::get($client, '/route/switched-on-elsewhere'));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function containers(): iterable
    {
        yield 'full' => [Kernel::FULL, []];
        yield 'custom provider' => [Kernel::CUSTOM_PROVIDER, []];
        yield 'minimal' => [Kernel::MINIMAL, []];
        yield 'decorated manager' => [Kernel::FULL, ['decorated_manager.yaml']];
        yield 'admin' => [Kernel::ADMIN, []];
        yield 'route gate before the firewall' => [Kernel::FULL, ['before_firewall.yaml']];
    }

    /**
     * @param list<string> $config
     */
    #[DataProvider('containers')]
    public function testTheContainerPassesSymfonysLint(string $variant, array $config): void
    {
        self::bootKernel(['variant' => $variant, 'config' => $config]);
        $tester = new CommandTester((new Application(self::$kernel))->find('lint:container'));

        self::assertSame(0, $tester->execute([]), $tester->getDisplay());
    }

    public function testDebugConfigShowsTheDescriptions(): void
    {
        self::bootKernel();
        $tester = new CommandTester((new Application(self::$kernel))->find('debug:config'));

        self::assertSame(0, $tester->execute(['name' => 'vivace_feature_flag']));
        self::assertStringContainsString("description: 'Mission Documents'", $tester->getDisplay());
        self::assertStringContainsString("description: 'Mission Type Context'", $tester->getDisplay());
    }
}
