<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle;

use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Evaluates the configured features:
 *
 *     enabled OR userId IN users OR roles ∩ feature roles ≠ ∅ OR groups ∩ feature groups ≠ ∅
 *
 * The service holds only the configuration. The context is passed in or fetched from the provider on each check
 * that needs it, so nothing of a user outlives a request (long-running workers, Messenger).
 *
 * @phpstan-type Feature array{enabled: bool, users: list<string>, roles: list<string>, groups: list<string>}
 */
final class FeatureFlagManager implements FeatureFlagManagerInterface
{
    /** @var array<string, Feature> */
    private readonly array $features;

    /**
     * @param array<string, Feature>  $features      by name; "enabled" is resolved from the environment when the
     *                                               container creates the service
     * @param ?RoleHierarchyInterface $roleHierarchy the application's role hierarchy (SecurityBundle), if there is one
     * @param ?EnvironmentOverrides   $overrides     the switches of the option "json_env", applied once, here
     */
    public function __construct(
        array $features,
        private readonly FeatureContextProviderInterface $contextProvider,
        private readonly ?RoleHierarchyInterface $roleHierarchy = null,
        ?EnvironmentOverrides $overrides = null,
    ) {
        $this->features = null === $overrides ? $features : $overrides->apply($features);
    }

    public function isEnabled(string $name, ?FeatureContext $context = null): bool
    {
        $feature = $this->features[$name] ?? null;
        if (null === $feature) {
            return false;
        }
        if (true === $feature['enabled']) {
            return true;
        }

        // a global flag needs no context: the security token is not even read
        if ([] === $feature['users'] && [] === $feature['roles'] && [] === $feature['groups']) {
            return false;
        }

        $context ??= $this->contextProvider->getContext();

        return (null !== $context->userId && \in_array($context->userId, $feature['users'], true))
            || self::intersects($this->reachableRoles($context->roles), $feature['roles'])
            || self::intersects($context->groups, $feature['groups']);
    }

    public function isDisabled(string $name, ?FeatureContext $context = null): bool
    {
        return !$this->isEnabled($name, $context);
    }

    /**
     * The roles with those they include through the role hierarchy, for an implicit and an explicit context alike.
     *
     * @param list<string> $roles
     *
     * @return array<string>
     */
    private function reachableRoles(array $roles): array
    {
        if ([] === $roles || null === $this->roleHierarchy) {
            return $roles;
        }

        return $this->roleHierarchy->getReachableRoleNames($roles);
    }

    /**
     * @param array<string> $values
     * @param list<string>  $targets
     */
    private static function intersects(array $values, array $targets): bool
    {
        foreach ($values as $value) {
            if (\in_array($value, $targets, true)) {
                return true;
            }
        }

        return false;
    }
}
