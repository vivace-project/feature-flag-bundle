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
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Extension\AbstractExtension;
use Vivace\AdminBundle\Security\Handler\SecurityHandlerInterface;
use Vivace\FeatureFlagBundle\Admin\AdminConditions;
use Vivace\FeatureFlagBundle\Admin\AdminFeatureResolverInterface;
use Vivace\FeatureFlagBundle\Admin\FeatureAdminExtension;
use Vivace\FeatureFlagBundle\Admin\FeatureSecurityHandler;
use Vivace\FeatureFlagBundle\Console\CommandFeatureResolverInterface;
use Vivace\FeatureFlagBundle\Console\DebugFeatureFlagsCommand;
use Vivace\FeatureFlagBundle\EventListener\CommandGateListener;
use Vivace\FeatureFlagBundle\EventListener\FeatureGateListener;
use Vivace\FeatureFlagBundle\EventListener\RouteGateListener;
use Vivace\FeatureFlagBundle\Http\RouteConditions;
use Vivace\FeatureFlagBundle\Http\RouteFeatureResolverInterface;
use Vivace\FeatureFlagBundle\Security\TokenStorageContextProvider;
use Vivace\FeatureFlagBundle\Twig\FeatureFlagExtension;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service_closure;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * Feature flags from the configuration (vivace_feature_flag.features): global on/off, optionally from the
 * environment, plus users, roles and groups for whom a feature is enabled in addition.
 *
 * @phpstan-type FeatureConfig array{enabled: bool|string, description: ?string, users: list<string>, roles: list<string>, groups: list<string>}
 */
final class VivaceFeatureFlagBundle extends AbstractBundle
{
    /** The tag of the CommandFeatureResolverInterface services (autoconfigured). */
    public const COMMAND_RESOLVER_TAG = 'vivace_feature_flag.command_resolver';

    /** The tag of the AdminFeatureResolverInterface services (autoconfigured). */
    public const ADMIN_RESOLVER_TAG = 'vivace_feature_flag.admin_resolver';

    /** The tag of the RouteFeatureResolverInterface services (autoconfigured). */
    public const ROUTE_RESOLVER_TAG = 'vivace_feature_flag.route_resolver';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('json_env')
                    ->info('Name of an environment variable with a JSON object of feature names and booleans (e.g. APP_FEATURES). A name in it replaces "enabled" of that feature, read when the container creates the manager; missing or empty counts as {}, names that are not configured are ignored.')
                    ->defaultNull()
                    ->validate()
                        ->ifTrue(static fn (mixed $name): bool => null !== $name && (!\is_string($name) || 1 !== preg_match('/^\w+$/D', $name)))
                        ->thenInvalid('"json_env" must be the name of an environment variable (letters, digits, underscores), got %s.')
                    ->end()
                ->end()
                ->arrayNode('route_gate')
                    ->info('The gate of the routes: their defaults "_feature_enabled" and "_feature_disabled" and the route resolvers.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('before_firewall')
                            ->info('Check the conditions of a route before the firewall (kernel.request, after the router), so a route whose feature is off answers 404 to everybody instead of asking for a login first. A condition "enabled" of a feature with users, roles or groups is checked after the firewall only, with the user; the attributes of controllers as well.')
                            ->defaultFalse()
                            // null is an error, not true (the default equivalent of a boolean node); Symfony 6.4
                            // rejects it by type, later versions by the rule
                            ->treatNullLike(null)
                            ->validate()
                                ->ifNull()
                                ->thenInvalid('"before_firewall" must be true or false, got null.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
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

        // the variable is read when the manager is created; "default::" makes a missing or empty one null
        $jsonEnv = $config['json_env'];
        if (\is_string($jsonEnv)) {
            $services->set('vivace_feature_flag.environment_overrides', EnvironmentOverrides::class)
                ->args([$jsonEnv, \sprintf('%%env(default::%s)%%', $jsonEnv)]);
        }

        $services->set('vivace_feature_flag.manager', FeatureFlagManager::class)
            ->args([
                $features,
                service(FeatureContextProviderInterface::class),
                service('security.role_hierarchy')->nullOnInvalid(),
                \is_string($jsonEnv) ? service('vivace_feature_flag.environment_overrides') : null,
            ]);
        $services->alias(FeatureFlagManagerInterface::class, 'vivace_feature_flag.manager');

        // without SecurityBundle there is no token storage, and every context is anonymous
        $services->set('vivace_feature_flag.context_provider', TokenStorageContextProvider::class)
            ->args([service('security.token_storage')->nullOnInvalid()]);
        $services->alias(FeatureContextProviderInterface::class, 'vivace_feature_flag.context_provider');

        // the gates and the Twig functions get the manager as a closure: it is created only when a feature is checked;
        // the conditions of a route (defaults and resolvers of the project) are collected once per request for both gates
        $builder->registerForAutoconfiguration(RouteFeatureResolverInterface::class)
            ->addTag(self::ROUTE_RESOLVER_TAG);
        $services->set('vivace_feature_flag.route_conditions', RouteConditions::class)
            ->args([tagged_iterator(self::ROUTE_RESOLVER_TAG)]);
        $services->set('vivace_feature_flag.gate_listener', FeatureGateListener::class)
            ->args([service_closure(FeatureFlagManagerInterface::class), service('vivace_feature_flag.route_conditions')])
            ->tag('kernel.event_listener', ['event' => KernelEvents::CONTROLLER, 'method' => 'onKernelController', 'priority' => FeatureGateListener::PRIORITY]);

        // before the firewall there is no user: "enabled" of a feature with users, roles or groups waits for the gate above
        $routeGate = $config['route_gate'];
        if (\is_array($routeGate) && true === ($routeGate['before_firewall'] ?? false)) {
            $targeted = array_keys(array_filter($configured, static fn (array $feature): bool => [] !== $feature['users'] || [] !== $feature['roles'] || [] !== $feature['groups']));
            $services->set('vivace_feature_flag.route_gate_listener', RouteGateListener::class)
                ->args([service_closure(FeatureFlagManagerInterface::class), service('vivace_feature_flag.route_conditions'), array_map('strval', $targeted)])
                ->tag('kernel.event_listener', ['event' => KernelEvents::REQUEST, 'method' => 'onKernelRequest', 'priority' => RouteGateListener::PRIORITY]);
        }

        // the command gate needs symfony/console; resolvers of the project are found by autoconfiguration
        if (class_exists(ConsoleEvents::class)) {
            $builder->registerForAutoconfiguration(CommandFeatureResolverInterface::class)
                ->addTag(self::COMMAND_RESOLVER_TAG);
            $services->set('vivace_feature_flag.command_gate_listener', CommandGateListener::class)
                ->args([service_closure(FeatureFlagManagerInterface::class), tagged_iterator(self::COMMAND_RESOLVER_TAG)])
                ->tag('kernel.event_listener', ['event' => ConsoleEvents::COMMAND, 'method' => 'onConsoleCommand', 'priority' => CommandGateListener::PRIORITY]);

            // lazy: the environment variables are resolved only when the command runs
            $services->set('vivace_feature_flag.debug_command', DebugFeatureFlagsCommand::class)
                ->args([$configured, \is_string($jsonEnv) ? service('vivace_feature_flag.environment_overrides') : null])
                ->tag('console.command', ['command' => DebugFeatureFlagsCommand::NAME, 'description' => 'Show the feature flags with their values in this environment']);
        }

        // the bridge to VivaceAdminBundle: without the bundle the decorator is removed (nothing to decorate) and the admin
        // extension is not collected, so an installed but unused package changes nothing
        if (interface_exists(SecurityHandlerInterface::class)) {
            $builder->registerForAutoconfiguration(AdminFeatureResolverInterface::class)
                ->addTag(self::ADMIN_RESOLVER_TAG);
            $services->set('vivace_feature_flag.admin.admin_conditions', AdminConditions::class)
                ->args([tagged_iterator(self::ADMIN_RESOLVER_TAG), service_closure('vivace.admin.pool')]);
            $services->set('vivace_feature_flag.admin.security_handler', FeatureSecurityHandler::class)
                ->decorate('vivace.admin.security.handler', null, 0, ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
                ->args([service('.inner'), service('vivace_feature_flag.admin.admin_conditions'), service_closure(FeatureFlagManagerInterface::class)]);
            $services->set('vivace_feature_flag.admin.admin_extension', FeatureAdminExtension::class)
                ->args([service('vivace_feature_flag.admin.admin_conditions')])
                ->tag('vivace.admin.extension', ['global' => true]);
        }

        // the extension needs twig/twig; without TwigBundle the tag is simply not collected
        if (class_exists(AbstractExtension::class)) {
            $services->set('vivace_feature_flag.twig_extension', FeatureFlagExtension::class)
                ->args([service_closure(FeatureFlagManagerInterface::class)])
                ->tag('twig.extension');
        }
    }
}
