<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Admin;

use Vivace\AdminBundle\Admin\AdminInterface;
use Vivace\AdminBundle\Security\Handler\SecurityHandlerInterface;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;
use Vivace\FeatureFlagBundle\Gate\FeatureConditions;

/**
 * Decorates the security handler of the admin (the service vivace.admin.security.handler, whichever handler it is): an admin
 * whose conditions (AdminConditions) are not met grants nothing. The Vivace admin then leaves it out of the menu, the dashboard
 * and the search, hides links and buttons to it and refuses its actions; otherwise the decorated handler decides.
 *
 * The features are checked on every call with the current context, so targeting by users, roles and groups works
 * for the logged-in admin user.
 */
final class FeatureSecurityHandler implements SecurityHandlerInterface
{
    /**
     * @param \Closure(): FeatureFlagManagerInterface $features the manager, created only for an admin with conditions
     */
    public function __construct(
        private readonly SecurityHandlerInterface $inner,
        private readonly AdminConditions $conditions,
        private readonly \Closure $features,
    ) {
    }

    public function isGranted(AdminInterface $admin, $attributes, ?object $object = null): bool
    {
        $conditions = $this->conditions->of($admin);
        if ([] !== $conditions && null !== FeatureConditions::firstUnmet(($this->features)(), $conditions)) {
            return false;
        }

        return $this->inner->isGranted($admin, $attributes, $object);
    }

    public function getBaseRole(AdminInterface $admin): string
    {
        return $this->inner->getBaseRole($admin);
    }

    public function buildSecurityInformation(AdminInterface $admin): array
    {
        return $this->inner->buildSecurityInformation($admin);
    }

    public function createObjectSecurity(AdminInterface $admin, object $object): void
    {
        $this->inner->createObjectSecurity($admin, $object);
    }

    public function deleteObjectSecurity(AdminInterface $admin, object $object): void
    {
        $this->inner->deleteObjectSecurity($admin, $object);
    }
}
