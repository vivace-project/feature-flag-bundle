<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\EventListener;

use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;
use Vivace\FeatureFlagBundle\Gate\FeatureConditions;
use Vivace\FeatureFlagBundle\Http\RouteConditions;

/**
 * The route gate before the firewall (option "route_gate.before_firewall"): the conditions of the route (its defaults
 * and the route resolvers) are checked on kernel.request, after the router matched and before the firewall
 * authenticates. A route whose feature is off answers 404 to everybody, like an unknown one: no login page, no HTTP
 * basic challenge, no 401 first, and no authenticator checks credentials for it.
 *
 * There is no logged-in user yet. A condition "enabled" of a feature with users, roles or groups is therefore left to
 * the gate before the controller (FeatureGateListener), which checks every condition again, with the user; a feature
 * that is on globally is on for everyone, so a condition "disabled" is final here. The attributes of the controller
 * are checked there as well: the controller is known only then.
 */
final class RouteGateListener
{
    /** After the router (RouterListener, 32), before the firewall (8). */
    public const PRIORITY = 16;

    /**
     * @param \Closure(): FeatureFlagManagerInterface $features the manager, created only for a request with conditions
     * @param list<string>                            $targeted the features with users, roles or groups
     */
    public function __construct(
        private readonly \Closure $features,
        private readonly RouteConditions $conditions,
        private readonly array $targeted = [],
    ) {
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $conditions = array_values(array_filter(
            $this->conditions->of($event->getRequest()),
            fn (FeatureEnabled|FeatureDisabled $condition): bool => $condition instanceof FeatureDisabled || !\in_array($condition->name, $this->targeted, true),
        ));
        if ([] === $conditions) {
            return;
        }

        $unmet = FeatureConditions::firstUnmet(($this->features)(), $conditions);
        if (null !== $unmet) {
            throw new NotFoundHttpException(\sprintf('The feature "%s" is %s.', $unmet->name, $unmet instanceof FeatureEnabled ? 'not enabled' : 'enabled'));
        }
    }
}
