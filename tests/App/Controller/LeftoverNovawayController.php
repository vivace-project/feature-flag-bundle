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
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Vivace\FeatureFlagBundle\Tests\App\ExecutionLog;

/**
 * What a migration can leave behind (doc/MIGRATING_FROM_NOVAWAY.md): an attribute of the removed package, and an
 * option of Novaway's attribute on the new one.
 */
final class LeftoverNovawayController
{
    // the class does not exist any more: PHP and Symfony ignore the attribute, the gate is gone
    #[Route('/leftover/novaway-attribute')]
    #[\Novaway\Bundle\FeatureFlagBundle\Attribute\FeatureEnabled(name: 'globalOff')]
    public function novawayAttribute(): Response
    {
        ExecutionLog::record(__FUNCTION__);

        return new Response(__FUNCTION__);
    }

    #[Route('/leftover/exception-class')]
    #[FeatureEnabled(name: 'globalOn', exceptionClass: \RuntimeException::class)]
    public function exceptionClass(): Response
    {
        ExecutionLog::record(__FUNCTION__);

        return new Response(__FUNCTION__);
    }
}
