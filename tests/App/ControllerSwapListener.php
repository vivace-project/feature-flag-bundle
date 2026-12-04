<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\App;

use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Vivace\FeatureFlagBundle\Tests\App\Controller\ClassGatedController;

/**
 * A listener of an application that picks the real controller after routing, after other listeners (priority -10):
 * the gate must apply to the controller that runs (ClassGatedController, toggleA), not to the one routed to.
 */
final class ControllerSwapListener
{
    public function onKernelController(ControllerEvent $event): void
    {
        if ('route_swap' === $event->getRequest()->attributes->get('_route')) {
            $event->setController([new ClassGatedController(), 'classOnly']);
        }
    }
}
