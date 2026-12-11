<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Vivace\FeatureFlagBundle\Tests\App\Kernel;

/**
 * debug:feature-flags: the features with the values of this environment.
 */
final class DebugCommandTest extends FunctionalTestCase
{
    public function testShowsTheResolvedValuesAndWhereTheyComeFrom(): void
    {
        self::setAppFeatures(['test' => true, 'missionTypeContext' => false]);
        $tester = self::debug(['features' => Kernel::JSON_ENV]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        $display = $tester->getDisplay();
        self::assertMatchesRegularExpression('/ test +on \(APP_FEATURES\) .*Test/', $display);
        self::assertMatchesRegularExpression('/ missionTypeContext +off \(APP_FEATURES\) .*Mission Type Context/', $display);
        self::assertMatchesRegularExpression('/ missionFlagsIcons +on  /', $display, 'not in the variable: as configured');
        self::assertMatchesRegularExpression('/ missionDocuments +off +user-123, user-456 +ROLE_BETA_TESTER +pilot +Mission Documents/', $display);
        self::assertStringNotContainsString('[WARNING]', $display);
    }

    public function testWarnsAboutNamesInTheVariableThatAreNotConfigured(): void
    {
        self::setAppFeatures(['test' => true, 'tset' => true, 'removedFeature' => false]);
        $tester = self::debug(['features' => Kernel::JSON_ENV]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('names features that are not configured; they are ignored: tset, removedFeature.', preg_replace('/\s+/', ' ', $tester->getDisplay()));
    }

    public function testAnInvalidVariableIsAnError(): void
    {
        self::setAppFeatures('{"test":"yes"}');
        $tester = self::debug(['features' => Kernel::JSON_ENV]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('must be true or false, got string', preg_replace('/\s+/', ' ', $tester->getDisplay()));
    }

    public function testWithoutJsonEnvTheValuesOfTheEnvironmentVariableProcessors(): void
    {
        self::setAppFeatures(['test' => true]);
        $tester = self::debug(['variant' => Kernel::MINIMAL]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertMatchesRegularExpression('/ test +on  /', $tester->getDisplay());
        self::assertMatchesRegularExpression('/ missionTypeContext +off  /', $tester->getDisplay());
    }

    /**
     * @param array<string, mixed> $options options of bootKernel()
     */
    private static function debug(array $options): CommandTester
    {
        self::ensureKernelShutdown();
        $tester = new CommandTester((new Application(self::bootKernel($options)))->find('debug:feature-flags'));
        $tester->execute([], ['decorated' => false]);

        return $tester;
    }
}
