<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Functional;

use Symfony\Component\Dotenv\Dotenv;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\Tests\App\Kernel;

/**
 * %env(bool:default:feature_flag_default:key:<name>:json:APP_FEATURES)% in a real kernel: Symfony's processors
 * resolve it when the container creates the manager; the bundle has no parsing of its own.
 */
final class EnvironmentTest extends FunctionalTestCase
{
    public function testFlagsFromTheDotenvFileOfTheProject(): void
    {
        // the line of a project's .env.local, through Symfony's Dotenv (quotes and JSON as they are written there)
        $variables = (new Dotenv())->parse((string) file_get_contents(\dirname(__DIR__).'/App/.env.local'));
        self::assertSame(['APP_FEATURES' => '{"test":true,"missionTypeContext":true,"missionFlagsIcons":true}'], $variables);
        self::setAppFeatures($variables['APP_FEATURES']);

        foreach ([Kernel::DOCUMENTATION, Kernel::MIGRATION] as $features) {
            self::bootKernel(['features' => $features]);
            $manager = self::manager();

            self::assertTrue($manager->isEnabled('test'), $features);
            self::assertTrue($manager->isEnabled('missionTypeContext'), $features);
            self::assertTrue($manager->isEnabled('missionFlagsIcons'), $features);
            self::assertFalse($manager->isEnabled('missionDocuments', new FeatureContext()), $features);
        }
    }

    public function testAMissingKeyFallsBackToTheDefaultParameter(): void
    {
        self::setAppFeatures(['test' => true]);
        self::bootKernel(['features' => Kernel::MIGRATION]);

        self::assertTrue(self::manager()->isEnabled('test'));
        self::assertFalse(self::manager()->isEnabled('missionTypeContext'));
        self::assertFalse(self::manager()->isEnabled('missionDocuments', new FeatureContext()));
    }

    public function testTheDefaultParameterIsTheFallback(): void
    {
        self::setAppFeatures(['test' => false]);
        self::bootKernel(['features' => Kernel::MIGRATION, 'config' => ['feature_flag_default_true.yaml']]);

        self::assertFalse(self::manager()->isEnabled('test'));
        self::assertTrue(self::manager()->isEnabled('missionTypeContext'));
        self::assertTrue(self::manager()->isEnabled('missionDocuments', new FeatureContext()));
    }

    public function testWithoutTheVariableAllFlagsFromItAreOff(): void
    {
        self::bootKernel(['features' => Kernel::MIGRATION]);

        foreach (['test', 'missionDocuments', 'missionTypeContext', 'missionFlagsIcons'] as $name) {
            self::assertFalse(self::manager()->isEnabled($name, new FeatureContext()), $name);
        }
    }

    public function testFalseInTheVariableTurnsAFlagOff(): void
    {
        self::setAppFeatures(['test' => false, 'missionTypeContext' => true, 'shortFormFromEnv' => true]);
        self::bootKernel();

        self::assertFalse(self::manager()->isEnabled('test'));
        self::assertTrue(self::manager()->isEnabled('missionTypeContext'));
        self::assertTrue(self::manager()->isEnabled('shortFormFromEnv'), 'short form with %env()%');
    }

    public function testTheValueIsReadWhenTheContainerStarts(): void
    {
        self::setAppFeatures(['test' => true]);
        self::bootKernel();
        self::assertTrue(self::manager()->isEnabled('test'));

        // like any environment variable of Symfony: a running container keeps its value, the next process reads anew
        self::setAppFeatures(['test' => false]);
        self::assertTrue(self::manager()->isEnabled('test'));
        self::bootKernel();
        self::assertFalse(self::manager()->isEnabled('test'));
    }

    public function testInvalidJsonFailsOnlyRequestsThatCheckAFeature(): void
    {
        foreach ([true, false] as $debug) {
            self::setAppFeatures('{"test":true,');
            self::ensureKernelShutdown();
            $client = self::createClient(['debug' => $debug, 'environment' => $debug ? 'test' : 'prod']);

            // the manager is not created without a gate, so ungated pages and the error page keep working
            self::assertSame(200, self::get($client, '/route/ungated'), $debug ? 'debug' : 'prod');
            self::assertSame(500, self::get($client, '/route/enabled-string'), 'a gated route fails closed, with an error page');
            self::assertSame(500, self::get($client, '/twig/mission'), 'a template that checks a feature fails');
        }
    }

    public function testInvalidJsonIsAnErrorAndNoSilentDefault(): void
    {
        self::setAppFeatures('{"test":true,');
        self::bootKernel();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('APP_FEATURES');
        self::manager();
    }
}
