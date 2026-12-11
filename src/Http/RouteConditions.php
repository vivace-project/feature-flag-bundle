<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Http;

use Symfony\Component\HttpFoundation\Request;
use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Vivace\FeatureFlagBundle\Gate\FeatureConditions;

/**
 * The conditions of the route of a request: its defaults "_feature_enabled" and "_feature_disabled" and, for a request
 * with a route, what the RouteFeatureResolverInterface services add. Kept per request, so the gate before the firewall
 * and the gate before the controller ask the resolvers once.
 *
 * @internal
 */
final class RouteConditions
{
    /** @var \WeakMap<Request, list<FeatureEnabled|FeatureDisabled>> */
    private \WeakMap $known;

    /**
     * @param iterable<RouteFeatureResolverInterface> $resolvers
     */
    public function __construct(
        private readonly iterable $resolvers = [],
    ) {
        $this->known = new \WeakMap();
    }

    /**
     * @return list<FeatureEnabled|FeatureDisabled>
     */
    public function of(Request $request): array
    {
        if (isset($this->known[$request])) {
            return $this->known[$request];
        }

        $conditions = FeatureConditions::ofRoute($request->attributes);
        if ($request->attributes->has('_route')) {
            foreach ($this->resolvers as $resolver) {
                $conditions = [...$conditions, ...FeatureConditions::fromResolver($resolver->conditionsFor($request), $resolver)];
            }
        }

        return $this->known[$request] = $conditions;
    }
}
