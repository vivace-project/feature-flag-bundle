<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Gate;

use Symfony\Component\HttpFoundation\ParameterBag;
use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Vivace\FeatureFlagBundle\EventListener\FeatureGateListener;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;

/**
 * The conditions of the gates: #[FeatureEnabled] and #[FeatureDisabled] of a class, its parent classes and optionally
 * one of its methods, the route defaults "_feature_enabled" and "_feature_disabled", plus what resolvers add. All must
 * be met (AND).
 *
 * @internal
 */
final class FeatureConditions
{
    /**
     * The route default of novaway/feature-flag-bundle; left over after a migration it would no longer gate anything.
     */
    private const NOVAWAY_ROUTE_OPTION = '_features';

    /**
     * The gate attributes of a class and its parents (PHP does not inherit attributes; a gate on a base class must
     * not silently fall away), and of the method if one is given.
     *
     * @param class-string $class
     *
     * @return list<FeatureEnabled|FeatureDisabled>
     */
    public static function ofClass(string $class, ?string $method = null): array
    {
        $conditions = [];
        for ($current = $class; false !== $current; $current = get_parent_class($current)) {
            $reflection = new \ReflectionClass($current);
            foreach ([...$reflection->getAttributes(FeatureEnabled::class), ...$reflection->getAttributes(FeatureDisabled::class)] as $attribute) {
                $conditions[] = $attribute->newInstance();
            }
        }

        if (null !== $method && method_exists($class, $method)) {
            $reflection = new \ReflectionMethod($class, $method);
            foreach ([...$reflection->getAttributes(FeatureEnabled::class), ...$reflection->getAttributes(FeatureDisabled::class)] as $attribute) {
                $conditions[] = $attribute->newInstance();
            }
        }

        return $conditions;
    }

    /**
     * The conditions of a route: its defaults "_feature_enabled" and "_feature_disabled" among the request attributes,
     * each a feature name or a non-empty list of names. Anything else, also null or an empty list, is an error in the
     * routing configuration and must not silently open the route; so is the default "_features" of
     * novaway/feature-flag-bundle.
     *
     * @return list<FeatureEnabled|FeatureDisabled>
     */
    public static function ofRoute(ParameterBag $attributes): array
    {
        if ($attributes->has(self::NOVAWAY_ROUTE_OPTION)) {
            throw new \LogicException(\sprintf('The route default "%s" of novaway/feature-flag-bundle is not supported; use "%s" and "%s" (see doc/novaway-migration.rst of vivace-project/feature-flag-bundle).', self::NOVAWAY_ROUTE_OPTION, FeatureGateListener::ROUTE_ENABLED, FeatureGateListener::ROUTE_DISABLED));
        }

        $conditions = [];
        foreach ([FeatureGateListener::ROUTE_ENABLED => true, FeatureGateListener::ROUTE_DISABLED => false] as $option => $enabled) {
            if (!$attributes->has($option)) {
                continue;
            }
            foreach (self::routeNames($attributes->get($option), $option) as $name) {
                $conditions[] = $enabled ? new FeatureEnabled(name: $name) : new FeatureDisabled(name: $name);
            }
        }

        return $conditions;
    }

    /**
     * The conditions a resolver returned, checked: anything but the two attributes is an error, never ignored (an
     * ignored condition would open the gate).
     *
     * @param iterable<mixed> $conditions
     *
     * @return list<FeatureEnabled|FeatureDisabled>
     */
    public static function fromResolver(iterable $conditions, object $resolver): array
    {
        $checked = [];
        foreach ($conditions as $condition) {
            if (!$condition instanceof FeatureEnabled && !$condition instanceof FeatureDisabled) {
                throw new \LogicException(\sprintf('The feature resolver "%s" must return only %s and %s, got %s.', $resolver::class, FeatureEnabled::class, FeatureDisabled::class, get_debug_type($condition)));
            }
            $checked[] = $condition;
        }

        return $checked;
    }

    /**
     * The first condition that is not met, null if all are.
     *
     * @param list<FeatureEnabled|FeatureDisabled> $conditions
     */
    public static function firstUnmet(FeatureFlagManagerInterface $features, array $conditions): FeatureEnabled|FeatureDisabled|null
    {
        foreach ($conditions as $condition) {
            if ($features->isEnabled($condition->name) !== $condition instanceof FeatureEnabled) {
                return $condition;
            }
        }

        return null;
    }

    /**
     * The feature names of a route default: one name or a non-empty list of names.
     *
     * @return list<string>
     */
    private static function routeNames(mixed $value, string $option): array
    {
        $names = \is_array($value) ? $value : [$value];
        if ([] === $names || !array_is_list($names)) {
            throw new \LogicException(\sprintf('The route default "%s" must be a feature name or a non-empty list of feature names, got %s.', $option, [] === $names ? 'an empty list' : 'a map'));
        }
        foreach ($names as $name) {
            if (!\is_string($name) || '' === trim($name)) {
                throw new \LogicException(\sprintf('The route default "%s" must be a feature name or a non-empty list of feature names, got %s.', $option, get_debug_type($name)));
            }
        }

        return $names;
    }
}
