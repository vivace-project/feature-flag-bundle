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

#[Route('/attributes/invokable')]
#[FeatureEnabled(name: 'toggleA')]
final class InvokableGatedController
{
    #[FeatureDisabled(name: 'toggleB')]
    public function __invoke(): Response
    {
        ExecutionLog::record('invokable');

        return new Response('invokable');
    }
}
