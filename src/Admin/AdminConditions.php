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
use Vivace\AdminBundle\Admin\Pool;
use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Vivace\FeatureFlagBundle\Gate\FeatureConditions;

/**
 * The conditions of an admin: #[FeatureEnabled] and #[FeatureDisabled] of the admin class and its parent
 * classes, those of the AdminFeatureResolverInterface services, and those of every admin that has it as a child.
 *
 * The Vivace admin registers a child admin twice: below its parent (/parent/{id}/child/...) and on its own (/child/...). Both
 * take the parent's conditions, so a child without an attribute cannot stay reachable on its own route while the
 * parent is switched off; and both have the same conditions, whichever is checked first. Kept per admin code.
 *
 * @internal
 */
final class AdminConditions
{
    /** @var array<string, list<FeatureEnabled|FeatureDisabled>> by admin code */
    private array $conditions = [];

    /** @var array<string, list<string>>|null the codes of the admins that have an admin as a child, by its code */
    private ?array $parents = null;

    /**
     * @param iterable<AdminFeatureResolverInterface> $resolvers
     * @param ?\Closure(): Pool                       $pool      to find the parents of a child admin, created only then
     */
    public function __construct(
        private readonly iterable $resolvers = [],
        private readonly ?\Closure $pool = null,
    ) {
    }

    /**
     * @param AdminInterface<object> $admin
     *
     * @return list<FeatureEnabled|FeatureDisabled>
     */
    public function of(AdminInterface $admin): array
    {
        return $this->conditions[$admin->getCode()] ??= $this->collect($admin);
    }

    /**
     * @param AdminInterface<object> $admin
     *
     * @return list<FeatureEnabled|FeatureDisabled>
     */
    private function collect(AdminInterface $admin): array
    {
        $conditions = FeatureConditions::ofClass($admin::class);
        foreach ($this->resolvers as $resolver) {
            $conditions = [...$conditions, ...FeatureConditions::fromResolver($resolver->conditionsFor($admin), $resolver)];
        }

        $parents = [];
        if ($admin->isChild()) {
            $parents[$admin->getParent()->getCode()] = $admin->getParent();
        }
        foreach ($this->parentCodes($admin->getCode()) as $code) {
            if (!isset($parents[$code]) && null !== $this->pool) {
                $parents[$code] = ($this->pool)()->getInstance($code);
            }
        }
        foreach ($parents as $parent) {
            $conditions = [...$conditions, ...$this->of($parent)];
        }

        return $conditions;
    }

    /**
     * @return list<string>
     */
    private function parentCodes(string $code): array
    {
        if (null === $this->pool) {
            return [];
        }
        if (null === $this->parents) {
            $this->parents = [];
            $pool = ($this->pool)();
            foreach ($pool->getAdminServiceCodes() as $parentCode) {
                foreach ($pool->getInstance($parentCode)->getChildren() as $child) {
                    $this->parents[$child->getCode()][] = $parentCode;
                }
            }
        }

        return $this->parents[$code] ?? [];
    }
}
