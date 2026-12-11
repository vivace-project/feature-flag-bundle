<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Gate;

use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;

/**
 * The conditions of a gate outside HTTP (commands, admins): #[FeatureEnabled] and #[FeatureDisabled] of a class,
 * its parent classes and optionally one of its methods, plus what resolvers add. All must be met (AND).
 *
 * @internal
 */
final class FeatureConditions
{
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
}
