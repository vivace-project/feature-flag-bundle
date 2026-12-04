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

#[FeatureEnabled(name: 'toggleA')]
final class ClassGatedController
{
    #[Route('/attributes/class-only')]
    public function classOnly(): Response
    {
        return $this->ran(__FUNCTION__);
    }

    // toggleA (class) and toggleB: the method's attribute does not replace the class's
    #[Route('/attributes/class-and-method-enabled')]
    #[FeatureEnabled(name: 'toggleB')]
    public function classAndMethodEnabled(): Response
    {
        return $this->ran(__FUNCTION__);
    }

    #[Route('/attributes/class-and-method-disabled')]
    #[FeatureDisabled(name: 'toggleB')]
    public function classAndMethodDisabled(): Response
    {
        return $this->ran(__FUNCTION__);
    }

    private function ran(string $action): Response
    {
        ExecutionLog::record($action);

        return new Response($action);
    }
}
