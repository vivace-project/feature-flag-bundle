<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Functional;

use Vivace\FeatureFlagBundle\EnvironmentOverrides;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\Tests\App\Kernel;

/**
 * The option "json_env" in a real kernel: the defaults stay in the YAML, the variable holds only the switches of an
 * installation.
 */
final class JsonEnvTest extends FunctionalTestCase
{
    public function testWithoutTheVariableTheConfigurationApplies(): void
    {
        foreach ([null, '{}'] as $value) {
            self::setAppFeatures($value);
            self::bootKernel(['features' => Kernel::JSON_ENV]);
            $manager = self::manager();

            self::assertFalse($manager->isEnabled('test', new FeatureContext()), var_export($value, true));
            self::assertTrue($manager->isEnabled('missionTypeContext', new FeatureContext()));
            self::assertTrue($manager->isEnabled('missionFlagsIcons', new FeatureContext()));
            self::ensureKernelShutdown();
        }
    }

    public function testAnEmptyVariableCountsAsAnEmptyObject(): void
    {
        // the manager itself cannot be created here: the %env(...:json:APP_FEATURES)% chains of the test features fail
        // on an empty value, which is what the option avoids
        self::setAppFeatures('');
        self::bootKernel(['features' => Kernel::JSON_ENV]);
        $overrides = static::getContainer()->get('vivace_feature_flag.environment_overrides');

        self::assertInstanceOf(EnvironmentOverrides::class, $overrides);
        self::assertSame([], $overrides->values());
    }

    public function testTheVariableSwitchesTheFeaturesItNames(): void
    {
        self::setAppFeatures(['test' => true, 'missionTypeContext' => false, 'missionDocuments' => false]);
        self::bootKernel(['features' => Kernel::JSON_ENV]);
        $manager = self::manager();

        self::assertTrue($manager->isEnabled('test', new FeatureContext()));
        self::assertFalse($manager->isEnabled('missionTypeContext', new FeatureContext()));
        self::assertTrue($manager->isEnabled('missionFlagsIcons', new FeatureContext()), 'not named: as configured');
        self::assertTrue($manager->isEnabled('missionDocuments', new FeatureContext('user-123')), 'false keeps the targeting');
    }

    public function testANameThatIsNotConfiguredIsIgnored(): void
    {
        self::setAppFeatures(['test' => true, 'nextRelease' => true]);
        self::bootKernel(['features' => Kernel::JSON_ENV]);

        self::assertTrue(self::manager()->isEnabled('test'));
        self::assertFalse(self::manager()->isEnabled('nextRelease'), 'unknown features stay off');
    }

    public function testTheValueIsReadWhenTheContainerCreatesTheManager(): void
    {
        self::setAppFeatures(['test' => true]);
        self::bootKernel(['features' => Kernel::JSON_ENV]);
        self::assertTrue(self::manager()->isEnabled('test'));

        self::setAppFeatures(['test' => false]);
        self::assertTrue(self::manager()->isEnabled('test'), 'a running container keeps its value');
        self::bootKernel(['features' => Kernel::JSON_ENV]);
        self::assertFalse(self::manager()->isEnabled('test'));
    }

    public function testAnInvalidValueFailsOnlyWhatChecksAFeature(): void
    {
        foreach (['{"test":true,', '{"test":"yes"}'] as $value) {
            self::setAppFeatures($value);
            self::ensureKernelShutdown();
            $client = self::createClient(['features' => Kernel::JSON_ENV, 'environment' => 'prod', 'debug' => false]);

            self::assertSame(200, self::get($client, '/route/ungated'), $value);
            self::assertSame(500, self::get($client, '/route/enabled-string'), 'a gated route fails closed');
        }
    }

    public function testAnInvalidValueIsAnErrorThatNamesTheVariable(): void
    {
        self::setAppFeatures('{"test":1}');
        self::bootKernel(['features' => Kernel::JSON_ENV]);

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('The feature "test" in the environment variable "APP_FEATURES"');
        self::manager();
    }

    public function testTheNameMustBeAnEnvironmentVariable(): void
    {
        $this->expectExceptionMessage('"json_env" must be the name of an environment variable');

        self::bootKernel(['config' => ['invalid/json_env_name.yaml']]);
    }
}
