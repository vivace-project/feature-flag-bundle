<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle;

use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Extension\AbstractExtension;
use Vivace\FeatureFlagBundle\EventListener\FeatureGateListener;
use Vivace\FeatureFlagBundle\Security\TokenStorageContextProvider;
use Vivace\FeatureFlagBundle\Twig\FeatureFlagExtension;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service_closure;

/**
 * Feature flags from the configuration (vivace_feature_flag.features): global on/off, optionally from the
 * environment, plus users, roles and groups for whom a feature is enabled in addition.
 *
 * @phpstan-type FeatureConfig array{enabled: bool|string, description: ?string, users: list<string>, roles: list<string>, groups: list<string>}
 */
final class VivaceFeatureFlagBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('features')
                    ->info('Features by name (case-sensitive, used exactly as written). "name: true|false" is short for "name: {enabled: true|false}".')
                    // keep the names as written: by default the config component turns "-" into "_" in keys
                    ->normalizeKeys(false)
                    // true is an error, not an empty map (the default equivalent of an array node)
                    ->treatTrueLike(true)
                    ->validate()
                        ->ifTrue(static fn (array $features): bool => [] !== array_filter(array_keys($features), static fn (int|string $name): bool => '' === trim((string) $name)))
                        ->thenInvalid('A feature name must not be empty.')
                    ->end()
                    ->arrayPrototype()
                        // a later configuration file (e.g. of an environment) replaces a feature as a whole
                        ->performNoDeepMerging()
                        ->beforeNormalization()
                            ->ifTrue(static fn (mixed $feature): bool => !\is_array($feature))
                            ->then(static fn (mixed $feature): array => ['enabled' => $feature])
                        ->end()
                        ->children()
                            ->booleanNode('enabled')
                                ->info('Enabled for everyone, also anonymous users; a boolean or %env(bool:...)%. When false, the feature is enabled only for the users, roles and groups listed.')
                                ->defaultFalse()
                                // null is an error, not true (the default equivalent of a boolean node)
                                ->treatNullLike(null)
                                ->validate()
                                    ->ifNull()
                                    ->thenInvalid('"enabled" must be true or false, got null.')
                                ->end()
                            ->end()
                            ->scalarNode('description')
                                ->info('Documentation only, not evaluated.')
                                ->defaultNull()
                                ->validate()
                                    ->ifTrue(static fn (mixed $description): bool => null !== $description && !\is_string($description))
                                    ->thenInvalid('The description must be a string, got %s.')
                                ->end()
                            ->end()
                            ->append($this->identifierList('users', 'User identifiers the feature is enabled for, as the context provider returns them.'))
                            ->append($this->identifierList('roles', 'Roles the feature is enabled for; the role hierarchy applies.'))
                            ->append($this->identifierList('groups', 'Groups the feature is enabled for, as the context provider returns them.'))
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    private function identifierList(string $name, string $info): ArrayNodeDefinition
    {
        return (new ArrayNodeDefinition($name))
            ->info($info.' Exact, case-sensitive strings; no patterns.')
            ->treatTrueLike(true)
            ->validate()
                ->ifTrue(static fn (array $values): bool => !array_is_list($values))
                ->thenInvalid('Expected a list of strings, got a map: %s.')
            ->end()
            ->scalarPrototype()
                ->validate()
                    ->ifTrue(static fn (mixed $value): bool => !\is_string($value) || '' === trim($value))
                    ->thenInvalid('Expected a non-empty string, got %s (quote numeric identifiers).')
                ->end()
            ->end();
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // processed by the tree of configure(); "enabled" may still be the placeholder of an environment variable,
        // which the container resolves when it creates the manager
        /** @var array<string, FeatureConfig> $configured */
        $configured = $config['features'];
        $features = [];
        foreach ($configured as $name => $feature) {
            unset($feature['description']);
            $features[$name] = $feature;
        }

        $services = $container->services();

        $services->set('vivace_feature_flag.manager', FeatureFlagManager::class)
            ->args([
                $features,
                service(FeatureContextProviderInterface::class),
                service('security.role_hierarchy')->nullOnInvalid(),
            ]);
        $services->alias(FeatureFlagManagerInterface::class, 'vivace_feature_flag.manager');

        // without SecurityBundle there is no token storage, and every context is anonymous
        $services->set('vivace_feature_flag.context_provider', TokenStorageContextProvider::class)
            ->args([service('security.token_storage')->nullOnInvalid()]);
        $services->alias(FeatureContextProviderInterface::class, 'vivace_feature_flag.context_provider');

        // the gate and the Twig functions get the manager as a closure: it is created only when a feature is checked
        $services->set('vivace_feature_flag.gate_listener', FeatureGateListener::class)
            ->args([service_closure(FeatureFlagManagerInterface::class)])
            ->tag('kernel.event_listener', ['event' => KernelEvents::CONTROLLER, 'method' => 'onKernelController', 'priority' => FeatureGateListener::PRIORITY]);

        // the extension needs twig/twig; without TwigBundle the tag is simply not collected
        if (class_exists(AbstractExtension::class)) {
            $services->set('vivace_feature_flag.twig_extension', FeatureFlagExtension::class)
                ->args([service_closure(FeatureFlagManagerInterface::class)])
                ->tag('twig.extension');
        }
    }
}
