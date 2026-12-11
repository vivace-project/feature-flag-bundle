<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Admin;

use Vivace\AdminBundle\Admin\AbstractAdminExtension;
use Vivace\AdminBundle\Admin\AdminInterface;
use Vivace\AdminBundle\Route\RouteCollectionInterface;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Vivace\FeatureFlagBundle\EventListener\FeatureGateListener;

/**
 * A global admin extension: every route of an admin with conditions (AdminConditions) gets them as the route defaults
 * "_feature_enabled" and "_feature_disabled", so the gate of the bundle answers 404 before the controller runs. The
 * security handler alone would answer 403 and so reveal the admin. Existing defaults are kept and extended.
 *
 * @extends AbstractAdminExtension<object>
 */
final class FeatureAdminExtension extends AbstractAdminExtension
{
    public function __construct(
        private readonly AdminConditions $conditions,
    ) {
    }

    public function configureRoutes(AdminInterface $admin, RouteCollectionInterface $collection): void
    {
        $enabled = [];
        $disabled = [];
        foreach ($this->conditions->of($admin) as $condition) {
            if ($condition instanceof FeatureEnabled) {
                $enabled[] = $condition->name;
            } else {
                $disabled[] = $condition->name;
            }
        }
        if ([] === $enabled && [] === $disabled) {
            return;
        }

        foreach ($collection->getElements() as $route) {
            foreach ([FeatureGateListener::ROUTE_ENABLED => $enabled, FeatureGateListener::ROUTE_DISABLED => $disabled] as $option => $names) {
                if ([] !== $names) {
                    $route->setDefault($option, self::merge($route->getDefault($option), $names));
                }
            }
        }
    }

    /**
     * The names of the admin after those already on the route; whatever is there stays as it is, so an invalid default
     * still fails in the gate instead of being repaired here.
     *
     * @param list<string> $names
     *
     * @return list<mixed>
     */
    private static function merge(mixed $existing, array $names): array
    {
        if (null === $existing) {
            return $names;
        }

        return [...(\is_array($existing) ? array_values($existing) : [$existing]), ...$names];
    }
}
