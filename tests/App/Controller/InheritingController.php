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
use Vivace\FeatureFlagBundle\Tests\App\ExecutionLog;

// toggleA (grandparent) and toggleC (parent), plus the method's own attribute
final class InheritingController extends GatedMiddleController
{
    #[Route('/attributes/inherited')]
    public function index(): Response
    {
        ExecutionLog::record('inherited');

        return new Response('inherited');
    }

    #[Route('/attributes/inherited-and-method')]
    #[FeatureDisabled(name: 'toggleB')]
    public function withMethod(): Response
    {
        ExecutionLog::record('inheritedAndMethod');

        return new Response('inheritedAndMethod');
    }
}
