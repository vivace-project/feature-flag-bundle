<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\App\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Vivace\FeatureFlagBundle\Tests\App\ExecutionLog;

/**
 * Without attributes: the routes in test_routes.yaml gate it through their defaults.
 */
final class PlainController
{
    public function __invoke(Request $request): Response
    {
        ExecutionLog::record((string) $request->attributes->get('_route'));

        return new Response('ok');
    }
}
