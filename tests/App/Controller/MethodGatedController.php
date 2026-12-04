<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\App\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Vivace\FeatureFlagBundle\Tests\App\ExecutionLog;

final class MethodGatedController
{
    #[Route('/attributes/ungated')]
    public function ungated(): Response
    {
        return $this->ran(__FUNCTION__);
    }

    #[Route('/attributes/disabled-only')]
    #[FeatureDisabled(name: 'toggleA')]
    public function disabledOnly(): Response
    {
        return $this->ran(__FUNCTION__);
    }

    #[Route('/attributes/repeated')]
    #[FeatureEnabled(name: 'toggleA')]
    #[FeatureEnabled('toggleB')]
    #[FeatureDisabled(name: 'toggleC')]
    public function repeated(): Response
    {
        return $this->ran(__FUNCTION__);
    }

    // route defaults of an attribute route, together with an attribute
    #[Route('/attributes/route-defaults', defaults: ['_feature_enabled' => 'toggleA', '_feature_disabled' => ['toggleB']])]
    #[FeatureEnabled(name: 'toggleC')]
    public function routeDefaults(): Response
    {
        return $this->ran(__FUNCTION__);
    }

    #[Route('/attributes/targeted')]
    #[FeatureEnabled(name: 'forBetaTesters')]
    public function targeted(): Response
    {
        return $this->ran(__FUNCTION__);
    }

    // a feature constant that was removed with its feature: the gate fails with an error instead of opening
    #[Route('/attributes/undefined-constant')]
    #[FeatureDisabled(name: \App\Service\Feature\FeatureFlags::REMOVED_FEATURE)]
    public function undefinedConstant(): Response
    {
        return $this->ran(__FUNCTION__);
    }

    private function ran(string $action): Response
    {
        ExecutionLog::record($action);

        return new Response($action);
    }
}
