<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Functional;

use App\Service\Feature\FeatureFlags;
use PHPUnit\Framework\Attributes\DataProvider;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\FeatureFlagManager;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;
use Vivace\FeatureFlagBundle\Tests\App\Kernel;

/**
 * The configuration as YAML files in a kernel: both documented examples, !php/const keys, and the errors that stop
 * the container from building.
 */
final class ConfigurationTest extends FunctionalTestCase
{
    public function testTheManagerIsAutowiredByItsInterface(): void
    {
        self::bootKernel();

        self::assertInstanceOf(FeatureFlagManager::class, static::getContainer()->get(FeatureFlagManagerInterface::class));
        self::assertSame(static::getContainer()->get(FeatureFlagManagerInterface::class), static::getContainer()->get('vivace_feature_flag.manager'));
    }

    public function testTheExampleOfTheReadme(): void
    {
        self::setAppFeatures(['test' => true]);
        self::bootKernel();
        $manager = self::manager();
        $anonymous = new FeatureContext();

        self::assertTrue($manager->isEnabled('test', $anonymous));
        self::assertFalse($manager->isEnabled('missionTypeContext', $anonymous));
        self::assertTrue($manager->isEnabled('missionFlagsIcons', $anonymous));
        self::assertFalse($manager->isEnabled('missionDocuments', $anonymous));
        self::assertTrue($manager->isEnabled('missionDocuments', new FeatureContext('user-456')));
        self::assertTrue($manager->isEnabled('missionDocuments', new FeatureContext('someone', ['ROLE_BETA_TESTER'])));
        self::assertTrue($manager->isEnabled('missionDocuments', new FeatureContext('someone', [], ['pilot'])));
        self::assertFalse($manager->isEnabled('missionDocuments', new FeatureContext('someone', ['ROLE_USER'], ['support'])));
    }

    public function testTheEvaluationTableOfTheReadme(): void
    {
        self::setAppFeatures('{"test":true,"missionTypeContext":true,"missionFlagsIcons":true}');
        self::bootKernel();
        $manager = self::manager();
        $contexts = [
            'anonymous' => new FeatureContext(),
            'user-123' => new FeatureContext('user-123', ['ROLE_USER']),
            'beta tester' => new FeatureContext('someone', ['ROLE_USER', 'ROLE_BETA_TESTER']),
            'pilot' => new FeatureContext('someone', ['ROLE_USER'], ['pilot']),
        ];
        $table = [
            'test' => [true, true, true, true],
            'missionDocuments' => [false, true, true, true],
            'missionTypeContext' => [true, true, true, true],
            'missionFlagsIcons' => [true, true, true, true],
            'unknownFeature' => [false, false, false, false],
        ];

        foreach ($table as $feature => $expected) {
            self::assertSame($expected, array_values(array_map(static fn (FeatureContext $context): bool => $manager->isEnabled($feature, $context), $contexts)), $feature);
        }
    }

    public function testPhpConstantsAsKeys(): void
    {
        self::setAppFeatures([FeatureFlags::MISSION_FLAGS_ICONS => true]);
        self::bootKernel(['features' => Kernel::MIGRATION]);
        $manager = self::manager();

        self::assertTrue($manager->isEnabled(FeatureFlags::MISSION_FLAGS_ICONS));
        self::assertTrue($manager->isEnabled('missionFlagsIcons'));
        self::assertTrue($manager->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext('someone', [], ['pilot'])));
        self::assertFalse($manager->isEnabled('MISSION_FLAGS_ICONS'), 'the constant\'s name is not the feature\'s');
    }

    public function testNamesAreCaseSensitiveAndExact(): void
    {
        self::bootKernel();
        $manager = self::manager();

        self::assertTrue($manager->isEnabled('CaseSensitive'));
        self::assertFalse($manager->isEnabled('casesensitive'));
        self::assertFalse($manager->isEnabled('CASESENSITIVE'));
        self::assertTrue($manager->isEnabled('with-dash.and.dot'));
        self::assertFalse($manager->isEnabled('with_dash.and.dot'));
    }

    public function testDefaultsOfTheLongForm(): void
    {
        self::bootKernel();

        self::assertFalse(self::manager()->isEnabled('withoutEnabled', new FeatureContext()));
        self::assertTrue(self::manager()->isDisabled('withoutEnabled', new FeatureContext()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidFiles(): iterable
    {
        yield 'string for enabled' => ['invalid/enabled_string.yaml', 'Invalid type for path "vivace_feature_flag.features.broken.enabled". Expected "bool'];
        yield 'environment variable without bool:' => ['invalid/env_without_bool.yaml', 'Invalid type for path "vivace_feature_flag.features.broken.enabled". Expected "bool'];
        yield 'unknown option' => ['invalid/unknown_option.yaml', 'Unrecognized option "rollout" under "vivace_feature_flag.features.broken"'];
        yield 'configuration of novaway' => ['invalid/novaway.yaml', 'Unrecognized option'];
        yield 'numeric user' => ['invalid/numeric_user.yaml', 'Expected a non-empty string, got 123 (quote numeric identifiers).'];
        yield 'unknown constant as key' => ['invalid/unknown_constant.yaml', 'FeatureFlags::UNKNOWN'];
    }

    #[DataProvider('invalidFiles')]
    public function testInvalidConfigurationStopsTheContainerBuild(string $file, string $message): void
    {
        try {
            self::bootKernel(['config' => [$file]]);
            self::fail('The kernel booted.');
        } catch (\Throwable $exception) {
            $messages = [];
            for ($e = $exception; null !== $e; $e = $e->getPrevious()) {
                $messages[] = $e->getMessage();
            }
            self::assertStringContainsString($message, implode("\n", $messages));
        }
    }
}
