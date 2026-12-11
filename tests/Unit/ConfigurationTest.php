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
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Vivace\FeatureFlagBundle\VivaceFeatureFlagBundle;

/**
 * The configuration tree of the bundle, processed like the kernel does it (the YAML and the environment variables in
 * a real kernel: Functional\ConfigurationTest and Functional\EnvironmentTest).
 */
final class ConfigurationTest extends TestCase
{
    private const DEFAULTS = ['enabled' => false, 'description' => null, 'users' => [], 'roles' => [], 'groups' => []];

    public function testWithoutConfigurationThereAreNoFeatures(): void
    {
        self::assertSame(['json_env' => null, 'route_gate' => ['before_firewall' => false], 'features' => []], self::process([]));
    }

    public function testTheRouteGateCanCheckBeforeTheFirewall(): void
    {
        self::assertTrue(self::process(['route_gate' => ['before_firewall' => true]])['route_gate']['before_firewall']);
        self::assertFalse(self::process(['route_gate' => null])['route_gate']['before_firewall']);
    }

    public function testJsonEnvNamesAVariable(): void
    {
        self::assertSame('APP_FEATURES', self::process(['json_env' => 'APP_FEATURES'])['json_env']);
        self::assertNull(self::process(['json_env' => null])['json_env']);
    }

    public function testShortForm(): void
    {
        $features = self::process(['features' => ['on' => true, 'off' => false]])['features'];

        self::assertSame(['enabled' => true] + self::DEFAULTS, $features['on']);
        self::assertSame(self::DEFAULTS, $features['off']);
    }

    public function testLongFormWithDefaults(): void
    {
        $features = self::process(['features' => [
            'empty' => [],
            'described' => ['description' => 'Mission Documents'],
            'full' => [
                'enabled' => true,
                'description' => 'All options',
                'users' => ['user-123', 'user-456'],
                'roles' => ['ROLE_BETA_TESTER'],
                'groups' => ['pilot'],
            ],
        ]])['features'];

        self::assertSame(self::DEFAULTS, $features['empty']);
        self::assertSame(['description' => 'Mission Documents'] + self::DEFAULTS, $features['described']);
        self::assertSame([
            'enabled' => true,
            'description' => 'All options',
            'users' => ['user-123', 'user-456'],
            'roles' => ['ROLE_BETA_TESTER'],
            'groups' => ['pilot'],
        ], $features['full']);
    }

    public function testKeepsTheNamesAsWritten(): void
    {
        $names = ['missionDocuments', 'MissionDocuments', 'mission-documents', 'mission_documents', 'mission.documents', 'Ünïcödé'];
        $features = self::process(['features' => array_fill_keys($names, true)])['features'];

        self::assertSame($names, array_keys($features));
    }

    public function testALaterConfigurationReplacesAFeatureAsAWhole(): void
    {
        $features = self::process(
            ['features' => ['beta' => ['description' => 'Beta', 'users' => ['user-123']], 'other' => true]],
            ['features' => ['beta' => ['enabled' => true, 'roles' => ['ROLE_BETA_TESTER']]]],
            ['features' => ['other' => false]],
        )['features'];

        self::assertSame(['enabled' => true, 'roles' => ['ROLE_BETA_TESTER']] + self::DEFAULTS, $features['beta']);
        self::assertSame(self::DEFAULTS, $features['other']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'empty name' => [['features' => ['' => true]], 'A feature name must not be empty.'];
        yield 'blank name' => [['features' => ['  ' => true]], 'A feature name must not be empty.'];
        yield 'short form null' => [['features' => ['x' => null]], 'path "vivace_feature_flag.features.x.enabled"'];
        yield 'short form string' => [['features' => ['x' => 'yes']], 'Invalid type for path "vivace_feature_flag.features.x.enabled". Expected "bool'];
        yield 'short form integer' => [['features' => ['x' => 1]], 'Invalid type for path "vivace_feature_flag.features.x.enabled". Expected "bool'];
        yield 'enabled null' => [['features' => ['x' => ['enabled' => null]]], 'path "vivace_feature_flag.features.x.enabled"'];
        yield 'enabled string' => [['features' => ['x' => ['enabled' => 'true']]], 'Expected "bool'];
        yield 'enabled integer' => [['features' => ['x' => ['enabled' => 0]]], 'Expected "bool'];
        yield 'description not a string' => [['features' => ['x' => ['description' => 42]]], 'The description must be a string, got 42.'];
        yield 'users true' => [['features' => ['x' => ['users' => true]]], 'Invalid type for path "vivace_feature_flag.features.x.users". Expected "array", but got "bool"'];
        yield 'users not a list' => [['features' => ['x' => ['users' => 'user-123']]], 'Invalid type for path "vivace_feature_flag.features.x.users". Expected "array", but got "string"'];
        yield 'users a map' => [['features' => ['x' => ['users' => ['a' => 'user-123']]]], 'Expected a list of strings, got a map'];
        yield 'numeric user' => [['features' => ['x' => ['users' => [123]]]], 'Expected a non-empty string, got 123 (quote numeric identifiers).'];
        yield 'empty role' => [['features' => ['x' => ['roles' => ['']]]], 'Expected a non-empty string, got ""'];
        yield 'nested group' => [['features' => ['x' => ['groups' => [['pilot']]]]], 'Invalid type for path "vivace_feature_flag.features.x.groups.0".'];
        yield 'unknown option' => [['features' => ['x' => ['enabled' => true, 'percentage' => 10]]], 'Unrecognized option "percentage" under "vivace_feature_flag.features.x"'];
        yield 'option of novaway' => [['features' => ['x' => ['enabled' => true, 'options' => []]]], 'Unrecognized option "options" under "vivace_feature_flag.features.x"'];
        yield 'unknown root option' => [['default_manager' => 'default'], 'Unrecognized option "default_manager" under "vivace_feature_flag"'];
        yield 'features not a map' => [['features' => true], 'Invalid type for path "vivace_feature_flag.features". Expected "array", but got "bool"'];
        yield 'json_env empty' => [['json_env' => ''], '"json_env" must be the name of an environment variable'];
        yield 'json_env with a processor' => [['json_env' => 'json:APP_FEATURES'], '"json_env" must be the name of an environment variable'];
        yield 'json_env as %env()%' => [['json_env' => '%env(APP_FEATURES)%'], '"json_env" must be the name of an environment variable'];
        yield 'json_env not a string' => [['json_env' => 1], '"json_env" must be the name of an environment variable'];
        yield 'before_firewall null' => [['route_gate' => ['before_firewall' => null]], 'path "vivace_feature_flag.route_gate.before_firewall"'];
        yield 'before_firewall string' => [['route_gate' => ['before_firewall' => 'yes']], 'Invalid type for path "vivace_feature_flag.route_gate.before_firewall". Expected "bool'];
        yield 'route_gate unknown option' => [['route_gate' => ['priority' => 20]], 'Unrecognized option "priority" under "vivace_feature_flag.route_gate"'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigurations')]
    public function testRejectsInvalidConfiguration(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);

        self::process($config);
    }

    /**
     * @param array<string, mixed> ...$configs
     *
     * @return array<string, mixed>
     */
    private static function process(array ...$configs): array
    {
        $extension = (new VivaceFeatureFlagBundle())->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $configuration = $extension->getConfiguration([], $container);
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        return (new Processor())->processConfiguration($configuration, $configs);
    }
}
