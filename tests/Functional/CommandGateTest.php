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
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Tester\ApplicationTester;
use Vivace\FeatureFlagBundle\Tests\App\Kernel;

/**
 * The command gate: #[FeatureEnabled] and #[FeatureDisabled] on commands (also inherited and on invokable commands)
 * and the conditions of a project's resolver, through the console application as bin/console runs it.
 */
final class CommandGateTest extends FunctionalTestCase
{
    public function testACommandRunsOnlyWhileItsFeatureIsEnabled(): void
    {
        self::setAppFeatures(['missionTypeContext' => true]);
        $tester = self::console(['command' => 'app:report']);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Report written.', $tester->getDisplay());

        self::setAppFeatures(['missionTypeContext' => false]);
        $tester = self::console(['command' => 'app:report']);
        self::assertSame(ConsoleCommandEvent::RETURN_CODE_DISABLED, $tester->getStatusCode());
        self::assertStringNotContainsString('Report written.', $tester->getDisplay());
        self::assertStringContainsString('The command "app:report" is switched off: the feature "missionTypeContext" is not enabled.', $tester->getErrorOutput());
    }

    /**
     * @return iterable<string, array{array<string, bool>, int}>
     */
    public static function inheritance(): iterable
    {
        yield 'parent enabled, own disabled' => [['toggleC' => true, 'legacyMode' => false], Command::SUCCESS];
        yield 'parent off' => [['toggleC' => false, 'legacyMode' => false], ConsoleCommandEvent::RETURN_CODE_DISABLED];
        yield 'own #[FeatureDisabled] enabled' => [['toggleC' => true, 'legacyMode' => true], ConsoleCommandEvent::RETURN_CODE_DISABLED];
    }

    /**
     * @param array<string, bool> $features
     */
    #[DataProvider('inheritance')]
    public function testTheAttributesOfParentClassesApply(array $features, int $status): void
    {
        self::setAppFeatures($features);

        self::assertSame($status, self::console(['command' => 'test:inheriting'])->getStatusCode());
    }

    public function testAResolverGatesCommandsByARuleOfTheProject(): void
    {
        self::setAppFeatures(['module.billing' => false]);
        $tester = self::console(['command' => 'app:billing:invoice']);
        self::assertSame(ConsoleCommandEvent::RETURN_CODE_DISABLED, $tester->getStatusCode());
        self::assertStringContainsString('the feature "module.billing" is not enabled', $tester->getErrorOutput());

        self::setAppFeatures(['module.billing' => true]);
        self::assertSame(Command::SUCCESS, self::console(['command' => 'app:billing:invoice'])->getStatusCode());
    }

    public function testAnUngatedCommandNeverCreatesTheManager(): void
    {
        // broken JSON fails what checks a feature, nothing else
        self::setAppFeatures('{"missionTypeContext":true,');

        self::assertSame(Command::SUCCESS, self::console(['command' => 'test:plain'])->getStatusCode());
        self::assertSame(Command::SUCCESS, self::console(['command' => 'list'])->getStatusCode());
        $gated = self::console(['command' => 'app:report']);
        self::assertNotContains($gated->getStatusCode(), [Command::SUCCESS, ConsoleCommandEvent::RETURN_CODE_DISABLED], 'fails closed');
        self::assertStringNotContainsString('Report written.', $gated->getDisplay());
    }

    public function testCommandsAreGatedInEveryVariant(): void
    {
        self::setAppFeatures(['missionTypeContext' => false]);

        foreach ([Kernel::MINIMAL, Kernel::CUSTOM_PROVIDER] as $variant) {
            self::assertSame(ConsoleCommandEvent::RETURN_CODE_DISABLED, self::console(['command' => 'app:report'], ['variant' => $variant])->getStatusCode(), $variant);
        }
    }

    public function testAnInvokableCommandIsGatedByItsClassAndMethod(): void
    {
        if (!method_exists(Command::class, 'getCode')) {
            self::markTestSkipped('Invokable commands need Symfony 7.3 or later.');
        }

        foreach ([[true, true, Command::SUCCESS], [false, true, ConsoleCommandEvent::RETURN_CODE_DISABLED], [true, false, ConsoleCommandEvent::RETURN_CODE_DISABLED]] as [$class, $method, $status]) {
            self::setAppFeatures(['toggleA' => $class, 'toggleB' => $method]);
            $tester = self::console(['command' => 'test:invokable'], ['config' => ['commands_invokable.yaml']]);

            self::assertSame($status, $tester->getStatusCode(), $tester->getDisplay().$tester->getErrorOutput());
        }
    }

    /**
     * Runs a command through the console application of a freshly booted kernel (it reads APP_FEATURES anew).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $options options of bootKernel()
     */
    private static function console(array $input, array $options = []): ApplicationTester
    {
        self::ensureKernelShutdown();
        $application = new Application(self::bootKernel($options));
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $tester->run($input, ['capture_stderr_separately' => true]);

        return $tester;
    }
}
