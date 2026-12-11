<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vivace\FeatureFlagBundle\EnvironmentOverrides;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\FeatureContextProviderInterface;
use Vivace\FeatureFlagBundle\FeatureFlagManager;

/**
 * The option "json_env": the JSON of the variable replaces "enabled" of the features it names (in a real kernel:
 * Functional\JsonEnvTest).
 */
final class EnvironmentOverridesTest extends TestCase
{
    private const FEATURES = [
        'on' => ['enabled' => true, 'users' => [], 'roles' => [], 'groups' => []],
        'off' => ['enabled' => false, 'users' => [], 'roles' => [], 'groups' => []],
        'forAlice' => ['enabled' => false, 'users' => ['alice'], 'roles' => [], 'groups' => []],
        '123' => ['enabled' => false, 'users' => [], 'roles' => [], 'groups' => []],
    ];

    /**
     * @return iterable<string, array{?string}>
     */
    public static function nothing(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'blank' => ['  '];
        yield 'empty object' => ['{}'];
        yield 'empty array' => ['[]'];
    }

    #[DataProvider('nothing')]
    public function testMissingOrEmptyChangesNothing(?string $json): void
    {
        $overrides = new EnvironmentOverrides('APP_FEATURES', $json);

        self::assertSame([], $overrides->values());
        self::assertSame(self::FEATURES, $overrides->apply(self::FEATURES));
    }

    public function testANameReplacesEnabledAndKeepsTheTargeting(): void
    {
        $features = (new EnvironmentOverrides('APP_FEATURES', '{"on":false,"off":true,"forAlice":false}'))->apply(self::FEATURES);

        self::assertFalse($features['on']['enabled']);
        self::assertTrue($features['off']['enabled']);
        self::assertSame(['enabled' => false, 'users' => ['alice'], 'roles' => [], 'groups' => []], $features['forAlice']);
    }

    public function testNamesThatAreNotConfiguredAreIgnoredAndListed(): void
    {
        $overrides = new EnvironmentOverrides('APP_FEATURES', '{"on":false,"nextRelease":true,"removed":false}');

        self::assertSame(['nextRelease', 'removed'], $overrides->unknown(self::FEATURES));
        self::assertSame(array_keys(self::FEATURES), array_keys($overrides->apply(self::FEATURES)), 'no feature is added');
    }

    public function testANumericNameIsAString(): void
    {
        $overrides = new EnvironmentOverrides('APP_FEATURES', '{"123":true}');

        self::assertSame(['123' => true], $overrides->values());
        self::assertTrue($overrides->apply(self::FEATURES)['123']['enabled']);
        self::assertSame([], $overrides->unknown(self::FEATURES));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalid(): iterable
    {
        yield 'broken JSON' => ['{"on":true,', 'is not valid JSON'];
        yield 'a list' => ['[true]', 'must hold a JSON object of feature names and booleans, got array'];
        yield 'a string' => ['"on"', 'must hold a JSON object of feature names and booleans, got string'];
        yield 'a boolean' => ['true', 'must hold a JSON object of feature names and booleans, got bool'];
        yield 'a string value' => ['{"on":"false"}', 'The feature "on" in the environment variable "APP_FEATURES" (option "json_env" of vivace_feature_flag) must be true or false, got string.'];
        yield 'a number' => ['{"on":0}', 'must be true or false, got int'];
        yield 'null' => ['{"on":null}', 'must be true or false, got null'];
        yield 'an object' => ['{"on":{"enabled":true}}', 'must be true or false, got array'];
    }

    #[DataProvider('invalid')]
    public function testAnythingButAnObjectOfBooleansIsAnError(string $json, string $message): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage($message);

        (new EnvironmentOverrides('APP_FEATURES', $json))->values();
    }

    public function testTheManagerAppliesThemOnce(): void
    {
        $provider = $this->createStub(FeatureContextProviderInterface::class);
        $provider->method('getContext')->willReturn(new FeatureContext('alice'));
        $manager = new FeatureFlagManager(self::FEATURES, $provider, null, new EnvironmentOverrides('APP_FEATURES', '{"on":false,"off":true}'));

        self::assertFalse($manager->isEnabled('on'));
        self::assertTrue($manager->isEnabled('off'));
        self::assertTrue($manager->isEnabled('forAlice'), 'the targeting stays');
        self::assertTrue((new FeatureFlagManager(self::FEATURES, $provider))->isEnabled('on'), 'without overrides as configured');
    }
}
