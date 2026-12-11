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

/**
 * Adds conditions to routes by a rule of the project instead of route defaults on each route, e.g. "every route to a
 * controller in App\Controller\Billing\ needs the feature module.billing", also for routes of other packages that
 * cannot name the project's features. Autoconfigured: a service that implements it is used by the route gate.
 *
 * Asked once per request with a route (the router set "_route"), main and sub-requests: after routing, so the request
 * attributes hold "_route", "_controller" and the route defaults. Not asked for requests without a route, such as
 * fragments (render(controller(...))) and error pages. With the option "route_gate.before_firewall" it is asked before
 * the firewall, without a logged-in user: the conditions must follow from the route, never from the user or the
 * session. Return nothing for the routes the rule does not cover.
 */
interface RouteFeatureResolverInterface
{
    /**
     * @return iterable<FeatureEnabled|FeatureDisabled> the conditions that must all be met for the route to answer
     */
    public function conditionsFor(Request $request): iterable;
}
